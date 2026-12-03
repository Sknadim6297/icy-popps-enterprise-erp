<?php

namespace Tests\Feature\Inventory;

use App\Models\Franchise;
use App\Models\Freezer;
use App\Models\FreezingBatch;
use App\Models\FrozenDispatch;
use App\Models\FrozenZoneStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Inventory\FreezingService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\Phase3InventorySeeder;
use Database\Seeders\Phase4FreezerSeeder;
use Database\Seeders\Phase5FrozenWarehouseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolated Module 5 conservation scenarios A–D (never against live icy_popps_erp).
 *
 * Opening: Strawberry 80 ML — 864 pcs @ ₹8.50 = ₹7,344 in DEEP FREEZE 2.
 */
class FrozenConservationE2ETest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected FrozenZoneStock $zone;

    protected Freezer $df2;

    protected Franchise $franchise;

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
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $this->owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }

        $product = Product::query()->whereHas('size', fn ($q) => $q->where('name', 'like', '%80%'))->first()
            ?? Product::query()->firstOrFail();

        $this->df2 = Freezer::query()->where('code', 'DEEP FREEZE 2')->firstOrFail();
        // Fixture matches owner Mod5 capacity profile (seed defaults may differ).
        $this->df2->capacity_pcs = 8640;
        $this->df2->save();
        $this->franchise = Franchise::query()->where('is_active', true)->firstOrFail();

        $b41 = FreezingBatch::query()->create([
            'batch_number' => 'FRZB-41',
            'product_id' => $product->id,
            'freezer_id' => $this->df2->id,
            'liquid_stock_batch_id' => null,
            'flavor_name' => 'Strawberry',
            'size_name' => '80 ML',
            'qty_pcs' => 432,
            'ready_pcs' => 432,
            'loss_pcs' => 0,
            'unit_cost' => 8.50,
            'status' => 'ready',
            'expiry_date' => '2027-12-03',
            'source_batch_code' => 'BATCH-STRAWBER-2612',
            'started_at' => now()->subDays(2),
            'completed_at' => now()->subDay(),
            'created_by' => $this->owner->id,
        ]);

        FreezingBatch::query()->create([
            'batch_number' => 'FRZB-42',
            'product_id' => $product->id,
            'freezer_id' => $this->df2->id,
            'liquid_stock_batch_id' => null,
            'flavor_name' => 'Strawberry',
            'size_name' => '80 ML',
            'qty_pcs' => 432,
            'ready_pcs' => 432,
            'loss_pcs' => 0,
            'unit_cost' => 8.50,
            'status' => 'ready',
            'expiry_date' => '2027-12-03',
            'source_batch_code' => 'BATCH-STRAWBER-2612',
            'started_at' => now()->subDays(2),
            'completed_at' => now()->subDay(),
            'created_by' => $this->owner->id,
        ]);

        $this->zone = FrozenZoneStock::query()->create([
            'zone_code' => 'DEEP FREEZE 2',
            'product_id' => $product->id,
            'flavor_name' => 'Strawberry',
            'size_name' => '80 ML',
            'existing_pcs' => 0,
            'added_pcs' => 864,
            'net_dispatch_pcs' => 0,
            'mrp' => 25,
            'cost_per_piece' => 8.50,
            'pieces_per_packet_snapshot' => 36,
            'packets_per_box_snapshot' => 12,
            'last_freezing_batch_id' => $b41->id,
        ]);
    }

    public function test_scenario_a_frozen_inventory_verification(): void
    {
        $payload = $this->actingAs($this->owner)->getJson('/inventory/frozen-payload')->assertOk()->json();

        $this->assertSame(864, (int) $payload['kpis']['df2_pcs']);
        $this->assertSame(864, (int) $payload['kpis']['total_units']);
        $this->assertSame(24, (int) $payload['kpis']['total_packets']);
        $this->assertSame(2, (int) $payload['kpis']['total_boxes']);
        $this->assertEquals(7344.0, (float) $payload['kpis']['valuation']);

        $svc = app(FreezingService::class);
        $this->assertSame(864, $svc->occupiedPcs($this->df2));
        $this->assertSame(8640, (int) $this->df2->capacity_pcs);
        $this->assertSame(7776, $svc->remainingCapacity($this->df2));
        $this->assertSame(10, (int) round(100 * $svc->occupiedPcs($this->df2) / (int) $this->df2->capacity_pcs));

        $zoneRow = collect($payload['zones'])->firstWhere('id', $this->zone->id);
        $this->assertNotNull($zoneRow);
        $batchNums = collect($zoneRow['freezing_batches'])->pluck('batch_number')->all();
        $this->assertContains('FRZB-41', $batchNums);
        $this->assertContains('FRZB-42', $batchNums);
    }

    public function test_scenarios_b_c_d_conservation_chain(): void
    {
        $svc = app(FreezingService::class);

        // B — franchise issue 216
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $this->zone->id,
            'franchise_id' => $this->franchise->id,
            'qty_pcs' => 216,
            'idempotency_key' => 'e2e-m5-fran-216',
        ])->assertOk();

        $this->zone->refresh();
        $this->franchise->refresh();
        $this->assertSame(648, $this->zone->livePcs());
        $this->assertSame(216, (int) $this->franchise->stock_pcs);
        $this->assertEquals(5508.0, round($this->zone->livePcs() * (float) $this->zone->cost_per_piece, 2));
        $this->assertEquals(1836.0, round(216 * 8.50, 2));
        $this->assertSame(648, $svc->occupiedPcs($this->df2));
        $this->assertSame(7992, $svc->remainingCapacity($this->df2));
        $this->assertTrue(StockMovement::query()->where('type', 'frozen_franchise_out')->where('qty_pcs', -216)->exists());

        // Replay B
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $this->zone->id,
            'franchise_id' => $this->franchise->id,
            'qty_pcs' => 216,
            'idempotency_key' => 'e2e-m5-fran-216',
        ])->assertOk();
        $this->assertSame(648, $this->zone->fresh()->livePcs());
        $this->assertSame(1, FrozenDispatch::query()->where('idempotency_key', 'e2e-m5-fran-216')->count());

        // C — melt write-off 12
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'MELT',
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => 12,
            'idempotency_key' => 'e2e-m5-melt-12',
        ])->assertOk();

        $this->zone->refresh();
        $this->assertSame(636, $this->zone->livePcs());
        $this->assertEquals(102.0, round(12 * 8.50, 2));
        $this->assertEquals(5406.0, round($this->zone->livePcs() * (float) $this->zone->cost_per_piece, 2));
        $this->assertSame(636, $svc->occupiedPcs($this->df2));
        $this->assertSame(8004, $svc->remainingCapacity($this->df2));
        $this->assertTrue(StockMovement::query()->where('type', 'frozen_melt_writeoff')->where('qty_pcs', -12)->exists());

        // D — physical shortage 6 (636 → 630)
        $this->actingAs($this->owner)->postJson('/inventory/frozen/reconcile', [
            'lines' => [['id' => $this->zone->id, 'physical_pcs' => 630]],
            'idempotency_key' => 'e2e-m5-rec-6',
        ])->assertOk()->assertJsonPath('adjusted', 1);

        $this->zone->refresh();
        $this->assertSame(630, $this->zone->livePcs());
        $this->assertEquals(51.0, round(6 * 8.50, 2));
        $this->assertEquals(5355.0, round($this->zone->livePcs() * (float) $this->zone->cost_per_piece, 2));
        $this->assertSame(630, $svc->occupiedPcs($this->df2));
        $this->assertSame(8010, $svc->remainingCapacity($this->df2));
        $this->assertTrue(StockMovement::query()->where('type', 'frozen_phys_adjust')->where('qty_pcs', -6)->exists());

        // Conservation identity
        $this->assertSame(864, 216 + 12 + 6 + 630);
        $this->assertEquals(7344.0, 1836.0 + 102.0 + 51.0 + 5355.0);

        $payload = $this->actingAs($this->owner)->getJson('/inventory/frozen-payload')->assertOk()->json();
        $this->assertSame(630, (int) $payload['kpis']['total_units']);
        $this->assertEquals(5355.0, (float) $payload['kpis']['valuation']);
    }

    public function test_negative_rejects_do_not_mutate_stock(): void
    {
        $before = $this->zone->livePcs();

        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $this->zone->id,
            'franchise_id' => $this->franchise->id,
            'qty_pcs' => 900,
            'idempotency_key' => 'e2e-m5-over',
        ])->assertStatus(422);

        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'MELT',
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => 0,
            'idempotency_key' => 'e2e-m5-zero',
        ])->assertStatus(422);

        $this->assertSame($before, $this->zone->fresh()->livePcs());
        $this->assertSame(0, FrozenDispatch::query()->count());
    }
}
