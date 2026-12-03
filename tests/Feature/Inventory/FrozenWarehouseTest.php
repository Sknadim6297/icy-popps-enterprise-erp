<?php

namespace Tests\Feature\Inventory;

use App\Models\Franchise;
use App\Models\FreezingBatch;
use App\Models\FrozenDispatch;
use App\Models\FrozenZoneStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\Phase3InventorySeeder;
use Database\Seeders\Phase4FreezerSeeder;
use Database\Seeders\Phase5FrozenWarehouseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrozenWarehouseTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $storekeeper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(Phase2ProcurementSeeder::class);
        $this->seed(Phase3InventorySeeder::class);
        $this->seed(Phase4FreezerSeeder::class);
        $this->seed(Phase5FrozenWarehouseSeeder::class);

        $this->owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        $this->storekeeper = User::query()->where('email', 'store@icypopps.local')->firstOrFail();
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $this->owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }
    }

    protected function seedZone(int $added = 210, string $zone = 'DEEP FREEZE 1', float $cost = 5.5): FrozenZoneStock
    {
        $product = Product::query()->whereHas('size', fn ($q) => $q->where('name', 'like', '%40%'))->first()
            ?? Product::query()->firstOrFail();

        return FrozenZoneStock::query()->create([
            'zone_code' => $zone,
            'product_id' => $product->id,
            'flavor_name' => $product->flavor?->name ?? 'KALA KHATTA',
            'size_name' => $product->size?->name ?? '40 ML',
            'existing_pcs' => 0,
            'added_pcs' => $added,
            'net_dispatch_pcs' => 0,
            'mrp' => $product->mrp ?? 15,
            'cost_per_piece' => $cost,
            'pieces_per_packet_snapshot' => $product->pieces_per_packet ?? 36,
            'packets_per_box_snapshot' => $product->packets_per_box ?? 12,
        ]);
    }

    public function test_payload_kpis_from_zone_stock(): void
    {
        $this->seedZone(210);
        $res = $this->actingAs($this->owner)->getJson('/inventory/frozen-payload');
        $res->assertOk()
            ->assertJsonPath('kpis.df1_pcs', 210)
            ->assertJsonPath('kpis.total_units', 210)
            ->assertJsonPath('sidebar_boxes', 0);
        $this->assertCount(3, $res->json('franchises'));
        $this->assertArrayHasKey('valuation', $res->json('kpis'));
        $this->assertArrayHasKey('header', $res->json());
    }

    public function test_franchise_dispatch_deducts_live_and_credits_franchise(): void
    {
        $zone = $this->seedZone(210);
        $fran = Franchise::query()->where('code', 'FRN-01')->firstOrFail();

        $res = $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $fran->id,
            'qty_pcs' => 72,
            'idempotency_key' => 'idem-fran-1',
        ]);

        $res->assertOk()->assertJsonPath('data.qty_pcs', 72);
        $zone->refresh();
        $fran->refresh();
        $this->assertSame(72, (int) $zone->net_dispatch_pcs);
        $this->assertSame(138, $zone->livePcs());
        $this->assertSame(72, (int) $fran->stock_pcs);
        $this->assertTrue(StockMovement::query()->where('type', 'frozen_franchise_out')->where('qty_pcs', -72)->exists());
    }

    public function test_duplicate_idempotency_does_not_double_dispatch(): void
    {
        $zone = $this->seedZone(210);
        $fran = Franchise::query()->where('code', 'FRN-01')->firstOrFail();
        $payload = [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $fran->id,
            'qty_pcs' => 50,
            'idempotency_key' => 'idem-dup-1',
        ];
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', $payload)->assertOk();
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', $payload)->assertOk();

        $zone->refresh();
        $this->assertSame(50, (int) $zone->net_dispatch_pcs);
        $this->assertSame(1, FrozenDispatch::query()->where('idempotency_key', 'idem-dup-1')->count());
    }

    public function test_same_key_different_payload_is_rejected(): void
    {
        $zone = $this->seedZone(210);
        $fran = Franchise::query()->where('code', 'FRN-01')->firstOrFail();

        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $fran->id,
            'qty_pcs' => 50,
            'idempotency_key' => 'idem-mismatch-1',
        ])->assertOk();

        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $fran->id,
            'qty_pcs' => 60,
            'idempotency_key' => 'idem-mismatch-1',
        ])->assertStatus(422);

        $this->assertSame(50, (int) $zone->fresh()->net_dispatch_pcs);
    }

    public function test_cannot_over_dispatch(): void
    {
        $zone = $this->seedZone(50);
        $fran = Franchise::query()->where('code', 'FRN-01')->firstOrFail();

        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $fran->id,
            'qty_pcs' => 51,
            'idempotency_key' => 'idem-over-1',
        ])->assertStatus(422);

        $this->assertSame(50, $zone->fresh()->livePcs());
    }

    public function test_requires_idempotency_key(): void
    {
        $zone = $this->seedZone(50);
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'MELT',
            'frozen_zone_stock_id' => $zone->id,
            'qty_pcs' => 1,
        ])->assertStatus(422);
    }

    public function test_melt_writeoff(): void
    {
        $zone = $this->seedZone(100);
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'MELT',
            'frozen_zone_stock_id' => $zone->id,
            'qty_pcs' => 6,
            'idempotency_key' => 'idem-melt-1',
        ])->assertOk();

        $this->assertSame(94, $zone->fresh()->livePcs());
        $this->assertTrue(StockMovement::query()->where('type', 'frozen_melt_writeoff')->exists());
    }

    public function test_reconcile_adjusts_live_to_physical(): void
    {
        $zone = $this->seedZone(210);
        $this->actingAs($this->owner)->postJson('/inventory/frozen/reconcile', [
            'lines' => [
                ['id' => $zone->id, 'physical_pcs' => 200],
            ],
            'idempotency_key' => 'idem-rec-1',
        ])->assertOk()->assertJsonPath('adjusted', 1);

        $zone->refresh();
        $this->assertSame(200, $zone->livePcs());
        $this->assertTrue(StockMovement::query()->where('type', 'frozen_phys_adjust')->where('qty_pcs', -10)->exists());
    }

    public function test_reconcile_zero_variance_is_idempotent_without_movement(): void
    {
        $zone = $this->seedZone(210);
        $payload = [
            'lines' => [['id' => $zone->id, 'physical_pcs' => 210]],
            'idempotency_key' => 'idem-rec-zero',
        ];

        $this->actingAs($this->owner)->postJson('/inventory/frozen/reconcile', $payload)
            ->assertOk()
            ->assertJsonPath('adjusted', 0);

        $this->actingAs($this->owner)->postJson('/inventory/frozen/reconcile', $payload)
            ->assertOk()
            ->assertJsonPath('replay', true);

        $this->assertSame(210, $zone->fresh()->livePcs());
        $this->assertFalse(StockMovement::query()->where('type', 'frozen_phys_adjust')->exists());
        $this->assertSame(1, FrozenDispatch::query()->where('idempotency_key', 'idem-rec-zero')->count());
    }

    public function test_expired_stock_cannot_be_distributed_but_melt_writeoff_allowed(): void
    {
        $zone = $this->seedZone(100, 'DEEP FREEZE 1', 8.5);
        $batch = FreezingBatch::query()->create([
            'batch_number' => 'FRZB-EXP-1',
            'product_id' => $zone->product_id,
            'freezer_id' => \App\Models\Freezer::query()->where('code', 'DEEP FREEZE 1')->value('id'),
            'liquid_stock_batch_id' => null,
            'flavor_name' => $zone->flavor_name,
            'size_name' => $zone->size_name,
            'qty_pcs' => 100,
            'ready_pcs' => 100,
            'loss_pcs' => 0,
            'unit_cost' => 8.5,
            'status' => 'ready',
            'expiry_date' => now()->subDay()->toDateString(),
            'source_batch_code' => 'BATCH-EXP',
            'started_at' => now()->subDays(2),
            'completed_at' => now()->subDay(),
            'created_by' => $this->owner->id,
        ]);
        $zone->last_freezing_batch_id = $batch->id;
        $zone->save();

        $fran = Franchise::query()->where('code', 'FRN-01')->firstOrFail();
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $fran->id,
            'qty_pcs' => 10,
            'idempotency_key' => 'idem-exp-1',
        ])->assertStatus(422);

        $this->assertSame(100, $zone->fresh()->livePcs());

        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'MELT',
            'frozen_zone_stock_id' => $zone->id,
            'qty_pcs' => 10,
            'idempotency_key' => 'idem-exp-melt-1',
        ])->assertOk();

        $this->assertSame(90, $zone->fresh()->livePcs());
        $this->assertTrue(StockMovement::query()->where('type', 'frozen_melt_writeoff')->where('qty_pcs', -10)->exists());
    }

    public function test_mixed_batch_fefo_cost_and_expiry_without_relying_on_last_batch_only(): void
    {
        $zone = $this->seedZone(0, 'DEEP FREEZE 2', 9.0);
        $freezerId = \App\Models\Freezer::query()->where('code', 'DEEP FREEZE 2')->value('id');

        $expired = FreezingBatch::query()->create([
            'batch_number' => 'FRZB-MIX-EXP',
            'product_id' => $zone->product_id,
            'freezer_id' => $freezerId,
            'liquid_stock_batch_id' => null,
            'flavor_name' => $zone->flavor_name,
            'size_name' => $zone->size_name,
            'qty_pcs' => 100,
            'ready_pcs' => 100,
            'loss_pcs' => 0,
            'unit_cost' => 8.0,
            'status' => 'ready',
            'expiry_date' => now()->subDays(3)->toDateString(),
            'source_batch_code' => 'BATCH-OLD',
            'started_at' => now()->subDays(10),
            'completed_at' => now()->subDays(9),
            'created_by' => $this->owner->id,
        ]);

        $fresh = FreezingBatch::query()->create([
            'batch_number' => 'FRZB-MIX-NEW',
            'product_id' => $zone->product_id,
            'freezer_id' => $freezerId,
            'liquid_stock_batch_id' => null,
            'flavor_name' => $zone->flavor_name,
            'size_name' => $zone->size_name,
            'qty_pcs' => 100,
            'ready_pcs' => 100,
            'loss_pcs' => 0,
            'unit_cost' => 9.0,
            'status' => 'ready',
            'expiry_date' => now()->addYear()->toDateString(),
            'source_batch_code' => 'BATCH-NEW',
            'started_at' => now()->subDays(2),
            'completed_at' => now()->subDay(),
            'created_by' => $this->owner->id,
        ]);

        // Intentionally point last_freezing_batch_id at the fresh batch only.
        $zone->added_pcs = 200;
        $zone->cost_per_piece = 9.0;
        $zone->last_freezing_batch_id = $fresh->id;
        $zone->save();

        $payload = $this->actingAs($this->owner)->getJson('/inventory/frozen-payload')->assertOk()->json();
        $row = collect($payload['zones'])->firstWhere('id', $zone->id);
        $this->assertSame(200, (int) $row['live']);
        $this->assertSame(100, (int) $row['distributable_pcs']);
        $this->assertSame(100, (int) $row['expired_pcs']);
        $this->assertEquals(1700.0, (float) $row['valuation']); // 100*8 + 100*9
        $this->assertNotEquals($expired->id, $zone->last_freezing_batch_id);

        $fran = Franchise::query()->where('code', 'FRN-01')->firstOrFail();

        // Franchise may only take non-expired layer (100 @ 9.00), not the expired 8.00 layer.
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $fran->id,
            'qty_pcs' => 40,
            'idempotency_key' => 'idem-mix-fran-40',
        ])->assertOk()->assertJsonPath('data.unit_cost', 9);

        $zone->refresh();
        $this->assertSame(160, $zone->livePcs());

        $afterFran = $this->actingAs($this->owner)->getJson('/inventory/frozen-payload')->assertOk()->json();
        $row2 = collect($afterFran['zones'])->firstWhere('id', $zone->id);
        $this->assertSame(60, (int) $row2['distributable_pcs']);
        $this->assertSame(100, (int) $row2['expired_pcs']);
        $this->assertEquals(1340.0, (float) $row2['valuation']); // 100*8 + 60*9

        $layers = collect($row2['freezing_batches'])->keyBy('batch_number');
        $this->assertSame(100, (int) $layers['FRZB-MIX-EXP']['remaining_pcs']);
        $this->assertSame(60, (int) $layers['FRZB-MIX-NEW']['remaining_pcs']);

        // Over-issue beyond distributable rejected even though live > qty.
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $fran->id,
            'qty_pcs' => 70,
            'idempotency_key' => 'idem-mix-fran-over',
        ])->assertStatus(422);
        $this->assertSame(160, $zone->fresh()->livePcs());

        // Expiry write-off may consume expired layer at historical 8.00.
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'MELT',
            'frozen_zone_stock_id' => $zone->id,
            'qty_pcs' => 25,
            'idempotency_key' => 'idem-mix-melt-25',
        ])->assertOk()->assertJsonPath('data.unit_cost', 8);

        $zone->refresh();
        $this->assertSame(135, $zone->livePcs());

        $this->actingAs($this->owner)->postJson('/inventory/frozen/reconcile', [
            'lines' => [['id' => $zone->id, 'physical_pcs' => 130]],
            'idempotency_key' => 'idem-mix-rec-5',
        ])->assertOk()->assertJsonPath('adjusted', 1);

        $final = $this->actingAs($this->owner)->getJson('/inventory/frozen-payload')->assertOk()->json();
        $row3 = collect($final['zones'])->firstWhere('id', $zone->id);
        $this->assertSame(130, (int) $row3['live']);
        $layers3 = collect($row3['freezing_batches'])->keyBy('batch_number');
        $this->assertArrayHasKey('FRZB-MIX-EXP', $layers3->all());
        $this->assertArrayHasKey('FRZB-MIX-NEW', $layers3->all());
        $this->assertTrue(
            FrozenDispatch::query()->where('idempotency_key', 'idem-mix-rec-5')
                ->where('notes', 'like', '%remaining layers:%')->exists()
        );
    }

    public function test_payload_sku_pluralization_and_zone_counts(): void
    {
        $this->seedZone(50, 'DEEP FREEZE 1');
        $res = $this->actingAs($this->owner)->getJson('/inventory/frozen-payload')->assertOk()->json();
        $this->assertSame(1, (int) $res['sku_count']);
        $this->assertSame(1, (int) $res['sku_counts']['DEEP FREEZE 1']);
        $this->assertSame(0, (int) $res['sku_counts']['DEEP FREEZE 2']);
        $this->assertSame(0, (int) $res['sku_counts']['UN-FREEZE']);
        $this->assertSame('40 ML Zone', $res['kpis']['df1_badge']);
        $this->assertSame('80 ML Zone', $res['kpis']['df2_badge']);
        $this->assertSame('Ambient', $res['kpis']['unf_badge']);
    }

    public function test_storekeeper_cannot_franchise_or_reconcile(): void
    {
        $zone = $this->seedZone(100);
        $fran = Franchise::query()->where('code', 'FRN-01')->firstOrFail();

        $this->actingAs($this->storekeeper)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $fran->id,
            'qty_pcs' => 10,
            'idempotency_key' => 'idem-sk-fran',
        ])->assertForbidden();

        $this->actingAs($this->storekeeper)->postJson('/inventory/frozen/reconcile', [
            'lines' => [['id' => $zone->id, 'physical_pcs' => 90]],
            'idempotency_key' => 'idem-sk-rec',
        ])->assertForbidden();
    }

    public function test_melt_loss_from_freezing_never_appears_as_live(): void
    {
        $zone = $this->seedZone(210);
        $this->assertSame(210, $zone->livePcs());
        $this->assertSame(0, (int) $zone->existing_pcs);
    }

    public function test_dispatch_to_cart_has_no_stock_mutating_endpoint(): void
    {
        $zone = $this->seedZone(864, 'DEEP FREEZE 2', 8.5);
        $before = $zone->livePcs();

        $this->actingAs($this->owner)->postJson('/inventory/frozen/cart', [
            'frozen_zone_stock_id' => $zone->id,
            'qty_pcs' => 72,
        ])->assertNotFound();

        $this->assertSame($before, $zone->fresh()->livePcs());
        $this->assertSame(0, FrozenDispatch::query()->count());
    }
}
