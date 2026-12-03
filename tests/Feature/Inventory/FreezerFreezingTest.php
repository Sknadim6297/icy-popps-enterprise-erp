<?php

namespace Tests\Feature\Inventory;

use App\Enums\FreezingBatchStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Freezer;
use App\Models\FreezingBatch;
use App\Models\FrozenZoneStock;
use App\Models\LiquidStockBatch;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\Phase3InventorySeeder;
use Database\Seeders\Phase4FreezerSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FreezerFreezingTest extends TestCase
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

        $this->owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        $this->storekeeper = User::query()->where('email', 'store@icypopps.local')->firstOrFail();
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $this->owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }
    }

    protected function seedLiquid(int $pcs = 1000, string $sizeHint = '40'): LiquidStockBatch
    {
        $product = Product::query()->whereHas('size', fn ($q) => $q->where('name', 'like', "%{$sizeHint}%"))->first()
            ?? Product::query()->firstOrFail();
        $wh = Warehouse::query()->firstOrFail();

        return LiquidStockBatch::query()->create([
            'batch_code' => 'BATCH-TEST-FRZ',
            'product_id' => $product->id,
            'flavor_name' => $product->flavor?->name ?? 'KALA KHATTA',
            'size_name' => $product->size?->name ?? '40 ML',
            'warehouse_id' => $wh->id,
            'expiry_date' => '2027-06-30',
            'available_pcs' => $pcs,
            'held_pcs' => 0,
            'cost_per_piece' => $product->purchase_rate ?? 5.5,
            'pieces_per_packet_snapshot' => $product->pieces_per_packet ?? 36,
            'packets_per_box_snapshot' => $product->packets_per_box ?? 12,
            'status' => 'available',
            'is_family_pack' => false,
        ]);
    }

    public function test_freezers_seeded_with_box_capacity_as_pcs(): void
    {
        $df1 = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();
        $this->assertSame(20 * 432, (int) $df1->capacity_pcs);
        $this->assertFalse($df1->is_ambient);
        $this->assertTrue(Freezer::query()->where('code', 'UN-FREEZE')->where('is_ambient', true)->exists());
    }

    public function test_start_freezing_deducts_liquid_and_occupies_capacity(): void
    {
        $liquid = $this->seedLiquid(1000);
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();

        $batch = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $freezer->id,
            'quantity' => 432,
            'start_time' => '08:30',
            'end_time' => '15:30',
            'idempotency_key' => 'frz-1',
        ])->assertCreated()->json('data');

        $this->assertSame('in_process', $batch['status']);
        $liquid->refresh();
        $this->assertSame(568, (int) $liquid->available_pcs);
        $this->assertTrue(StockMovement::query()->where('type', 'freeze_out')->exists());

        $dup = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $freezer->id,
            'quantity' => 432,
            'start_time' => '08:30',
            'end_time' => '15:30',
            'idempotency_key' => 'frz-1',
        ])->assertCreated()->json('data');
        $this->assertSame($batch['id'], $dup['id']);
        $this->assertSame(568, (int) $liquid->fresh()->available_pcs);
    }

    public function test_cannot_exceed_liquid_or_capacity(): void
    {
        $liquid = $this->seedLiquid(100);
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $freezer->id,
            'quantity' => 200,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'idempotency_key' => 'frz-over-liquid',
        ])->assertStatus(422);

        $freezer->update(['capacity_pcs' => 400, 'capacity_boxes' => 1]);
        $liquid2 = $this->seedLiquid(1000);
        $liquid2->update(['batch_code' => 'BATCH-CAP']);

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid2->id,
            'freezer_id' => $freezer->id,
            'quantity' => 500,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'idempotency_key' => 'frz-over-cap',
        ])->assertStatus(422);
    }

    public function test_complete_credits_frozen_zone_and_excludes_loss(): void
    {
        $liquid = $this->seedLiquid(500);
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();

        $batch = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $freezer->id,
            'quantity' => 432,
            'start_time' => '08:00',
            'end_time' => '14:00',
            'idempotency_key' => 'frz-complete-1',
        ])->json('data');

        $done = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches/'.$batch['id'].'/complete', [
            'loss_pcs' => 12,
        ])->assertOk()->json('data');

        $this->assertSame('ready', $done['status']);
        $this->assertSame(420, $done['ready_pcs']);
        $this->assertSame(12, $done['loss_pcs']);

        $zone = FrozenZoneStock::query()->where('zone_code', 'DEEP FREEZE 1')->firstOrFail();
        $this->assertSame(420, $zone->livePcs());
        $this->assertTrue(StockMovement::query()->where('type', 'freeze_ready_in')->exists());

        // Duplicate complete is safe
        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches/'.$batch['id'].'/complete', [
            'loss_pcs' => 12,
        ])->assertOk();
        $this->assertSame(420, FrozenZoneStock::query()->where('zone_code', 'DEEP FREEZE 1')->first()->livePcs());
    }

    public function test_cannot_use_unfreeze_as_blast_target(): void
    {
        $liquid = $this->seedLiquid(100);
        $unfreeze = Freezer::query()->where('code', 'UN-FREEZE')->firstOrFail();

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $unfreeze->id,
            'quantity' => 50,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'idempotency_key' => 'frz-unfreeze-bad',
        ])->assertStatus(422);
    }

    public function test_family_pack_grn_credits_unfreeze_not_liquid(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->whereHas('flavor', fn ($q) => $q->where('name', 'like', '%FAMILY%'))->first()
            ?? Product::query()->firstOrFail();

        // Ensure product looks like family pack for GRN
        $product->flavor?->update(['name' => 'FAMILY PACK (11 PCS)']);
        $product->load('flavor');

        $po = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'submit' => true,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 12,
                'order_unit' => 'pcs',
                'unit_rate' => 85,
            ]],
        ])->json('data');

        $this->actingAs($this->owner)->postJson('/procurement/purchase-orders/'.$po['id'].'/approve')->assertOk();

        $grn = $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 12,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-FP-TEST',
            'expiry_date' => '2027-12-01',
            'post' => true,
        ])->assertCreated()->json('data');

        $this->assertTrue((bool) $grn['is_family_pack']);
        $this->assertSame(0, (int) LiquidStockBatch::query()->where('is_family_pack', true)->sum('available_pcs'));
        $this->assertSame(12, FrozenZoneStock::query()->where('zone_code', 'UN-FREEZE')->get()->sum(fn ($z) => $z->livePcs()));
    }

    public function test_storekeeper_cannot_complete(): void
    {
        $liquid = $this->seedLiquid(200);
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();

        $batch = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $freezer->id,
            'quantity' => 100,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'idempotency_key' => 'frz-auth-1',
        ])->json('data');

        $this->actingAs($this->storekeeper)
            ->postJson('/inventory/freezing-batches/'.$batch['id'].'/complete', ['loss_pcs' => 0])
            ->assertForbidden();
    }

    public function test_log_temp_and_register_freezer(): void
    {
        $df1 = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();
        $before = (float) $df1->temp_c;

        $this->actingAs($this->owner)
            ->postJson('/inventory/freezers/'.$df1->id.'/log-temp', ['temp_c' => -22.5])
            ->assertOk();

        $df1->refresh();
        $this->assertSame(-22.5, (float) $df1->temp_c);
        $this->assertNotEquals($before, (float) $df1->temp_c);

        $this->actingAs($this->owner)->postJson('/inventory/freezers', [
            'code' => 'DEEP FREEZE 3',
            'dedicated_sku_zone' => 'Multi-Flavour Reserve',
            'capacity_boxes' => 10,
            'temp_c' => -20,
        ])->assertCreated();

        $this->assertSame(10 * 432, (int) Freezer::query()->where('code', 'DEEP FREEZE 3')->value('capacity_pcs'));
    }

    public function test_module_payload(): void
    {
        $this->actingAs($this->owner)
            ->getJson('/inventory/freezer-payload')
            ->assertOk()
            ->assertJsonStructure([
                'freezers',
                'liquid_batches',
                'freezing_batches',
                'frozen_zone_stock',
                'header' => ['liquid_pcs', 'frozen_pcs', 'running_batches', 'frozen_boxes'],
                'permissions',
            ]);
    }

    public function test_freezer_occupancy_pct_uses_combined_load_without_double_count(): void
    {
        $liquid = $this->seedLiquid(864, '80');
        $liquid->update([
            'batch_code' => 'BATCH-CAP-BAR',
            'size_name' => '80 ML',
            'available_pcs' => 864,
        ]);
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 2')->firstOrFail();
        $this->assertSame(15 * 432, (int) $freezer->capacity_pcs); // 6480 in seed; live may differ

        $batch = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $freezer->id,
            'quantity' => 864,
            'start_time' => '08:00',
            'end_time' => '15:00',
            'idempotency_key' => 'cap-bar-864',
        ])->assertCreated()->json('data');

        $row = collect($this->actingAs($this->owner)->getJson('/inventory/freezer-payload')->json('freezers'))
            ->firstWhere('code', 'DEEP FREEZE 2');
        $this->assertSame(864, (int) $row['occupied_pcs']);
        $cap = (int) $row['capacity_pcs'];
        $this->assertGreaterThan(0, $cap);
        $this->assertSame((int) round((864 / $cap) * 100), (int) $row['occupancy_pct']);

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches/'.$batch['id'].'/complete', [
            'loss_pcs' => 0,
        ])->assertOk();

        $row2 = collect($this->actingAs($this->owner)->getJson('/inventory/freezer-payload')->json('freezers'))
            ->firstWhere('code', 'DEEP FREEZE 2');
        // Ready stock replaces processing — still 864, not 1728.
        $this->assertSame(864, (int) $row2['occupied_pcs']);
        $this->assertSame((int) round((864 / $cap) * 100), (int) $row2['occupancy_pct']);
    }

    public function test_header_totals_reflect_zero_liquid_after_full_issue(): void
    {
        $liquid = $this->seedLiquid(432, '80');
        $liquid->update([
            'batch_code' => 'BATCH-HDR-ZERO',
            'size_name' => '80 ML',
            'flavor_name' => 'Strawberry',
            'available_pcs' => 432,
        ]);
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 2')->firstOrFail();

        $before = $this->actingAs($this->owner)->getJson('/inventory/freezer-payload')->assertOk()->json('header');
        $this->assertSame(432, (int) $before['liquid_pcs']);
        $this->assertSame(0, (int) $before['frozen_pcs']);

        $batch = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $freezer->id,
            'quantity' => 432,
            'start_time' => '08:30',
            'end_time' => '15:30',
            'idempotency_key' => 'hdr-zero-start',
        ])->assertCreated()->json('data');

        $mid = $this->actingAs($this->owner)->getJson('/inventory/freezer-payload')->assertOk()->json('header');
        $this->assertSame(0, (int) $mid['liquid_pcs']);
        $this->assertSame(0, (int) $mid['frozen_pcs']);
        $this->assertSame(1, (int) $mid['running_batches']);

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches/'.$batch['id'].'/complete', [
            'loss_pcs' => 0,
        ])->assertOk();

        $after = $this->actingAs($this->owner)->getJson('/inventory/freezer-payload')->assertOk()->json('header');
        $this->assertSame(0, (int) $after['liquid_pcs']);
        $this->assertSame(432, (int) $after['frozen_pcs']);
        $this->assertSame(0, (int) $after['running_batches']);
        $this->assertSame(1, (int) $after['frozen_boxes']);
    }

    public function test_start_batch_rejected_without_eligible_liquid(): void
    {
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();
        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => 999999,
            'freezer_id' => $freezer->id,
            'quantity' => 10,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'idempotency_key' => 'hdr-no-liquid',
        ])->assertStatus(422);
    }
}
