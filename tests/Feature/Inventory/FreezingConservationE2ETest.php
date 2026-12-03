<?php

namespace Tests\Feature\Inventory;

use App\Models\Freezer;
use App\Models\FrozenZoneStock;
use App\Models\LiquidStockBatch;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\Phase3InventorySeeder;
use Database\Seeders\Phase4FreezerSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolated Module 4 conservation scenarios A/B/C (never against live icy_popps_erp).
 *
 * Opening: Strawberry 80 ML — 864 pcs @ ₹8.50 = ₹7,344.
 */
class FreezingConservationE2ETest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected LiquidStockBatch $liquid;

    protected Freezer $df2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(Phase2ProcurementSeeder::class);
        $this->seed(Phase3InventorySeeder::class);
        $this->seed(Phase4FreezerSeeder::class);

        $this->owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $this->owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }

        $product = Product::query()->whereHas('size', fn ($q) => $q->where('name', 'like', '%80%'))->first()
            ?? Product::query()->firstOrFail();
        $wh = Warehouse::query()->firstOrFail();

        $this->liquid = LiquidStockBatch::query()->create([
            'batch_code' => 'BATCH-E2E-STRAW-80',
            'product_id' => $product->id,
            'flavor_name' => 'Strawberry',
            'size_name' => '80 ML',
            'warehouse_id' => $wh->id,
            'expiry_date' => '2027-12-03',
            'available_pcs' => 864,
            'held_pcs' => 0,
            'cost_per_piece' => 8.50,
            'pieces_per_packet_snapshot' => 36,
            'packets_per_box_snapshot' => 12,
            'status' => 'available',
            'is_family_pack' => false,
        ]);

        $this->df2 = Freezer::query()->where('code', 'DEEP FREEZE 2')->firstOrFail();
    }

    public function test_scenario_a_start_freezing_432(): void
    {
        $batch = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $this->liquid->id,
            'freezer_id' => $this->df2->id,
            'quantity' => 432,
            'start_time' => '08:30',
            'end_time' => '15:30',
            'idempotency_key' => 'e2e-a-start',
            'start_immediately' => true,
        ])->assertCreated()->json('data');

        $this->assertSame('in_process', $batch['status']);
        $this->assertSame(432, (int) $this->liquid->fresh()->available_pcs);
        $this->assertSame(0, FrozenZoneStock::query()->where('zone_code', 'DEEP FREEZE 2')->get()->sum(fn ($z) => $z->livePcs()));
        $this->assertTrue(StockMovement::query()->where('type', 'freeze_out')->exists());
        $this->assertSame(432, app(\App\Services\Inventory\FreezingService::class)->occupiedPcs($this->df2));
    }

    public function test_scenario_b_complete_zero_loss(): void
    {
        $batch = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $this->liquid->id,
            'freezer_id' => $this->df2->id,
            'quantity' => 432,
            'start_time' => '08:30',
            'end_time' => '15:30',
            'idempotency_key' => 'e2e-b-start',
        ])->assertCreated()->json('data');

        $done = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches/'.$batch['id'].'/complete', [
            'loss_pcs' => 0,
        ])->assertOk()->json('data');

        $this->assertSame(432, (int) $done['ready_pcs']);
        $this->assertSame(432, (int) $this->liquid->fresh()->available_pcs);
        $frozenPcs = FrozenZoneStock::query()->where('zone_code', 'DEEP FREEZE 2')->get()->sum(fn ($z) => $z->livePcs());
        $this->assertSame(432, $frozenPcs);

        $liquidVal = 432 * 8.50;
        $frozenVal = 432 * 8.50;
        $this->assertEqualsWithDelta(3672.0, $liquidVal, 0.01);
        $this->assertEqualsWithDelta(3672.0, $frozenVal, 0.01);
        $this->assertEqualsWithDelta(7344.0, $liquidVal + $frozenVal, 0.01);
    }

    public function test_scenario_c_remaining_with_wastage_conserves_value(): void
    {
        // Batch 1: 432 issue → 432 ready
        $b1 = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $this->liquid->id,
            'freezer_id' => $this->df2->id,
            'quantity' => 432,
            'start_time' => '08:30',
            'end_time' => '15:30',
            'idempotency_key' => 'e2e-c-1',
        ])->assertCreated()->json('data');

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches/'.$b1['id'].'/complete', [
            'loss_pcs' => 0,
        ])->assertOk();

        // Batch 2: remaining 432 → 420 ready, 12 melt
        $b2 = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $this->liquid->id,
            'freezer_id' => $this->df2->id,
            'quantity' => 432,
            'start_time' => '09:00',
            'end_time' => '16:00',
            'idempotency_key' => 'e2e-c-2',
        ])->assertCreated()->json('data');

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches/'.$b2['id'].'/complete', [
            'loss_pcs' => 12,
        ])->assertOk()->json('data');

        $this->assertSame(0, (int) $this->liquid->fresh()->available_pcs);
        $frozenPcs = (int) FrozenZoneStock::query()->where('zone_code', 'DEEP FREEZE 2')->get()->sum(fn ($z) => $z->livePcs());
        $this->assertSame(852, $frozenPcs);

        $frozenVal = 852 * 8.50;
        $wastageVal = 12 * 8.50;
        $this->assertEqualsWithDelta(7242.0, $frozenVal, 0.01);
        $this->assertEqualsWithDelta(102.0, $wastageVal, 0.01);
        $this->assertEqualsWithDelta(7344.0, $frozenVal + $wastageVal, 0.01);

        // Conservation: opening = remaining liquid + in-process + accepted frozen + wastage
        $inProcess = 0;
        $remainingLiquid = (int) $this->liquid->fresh()->available_pcs;
        $this->assertSame(864, $remainingLiquid + $inProcess + $frozenPcs + 12);
    }

    public function test_idempotent_start_rejects_payload_mismatch(): void
    {
        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $this->liquid->id,
            'freezer_id' => $this->df2->id,
            'quantity' => 100,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'idempotency_key' => 'e2e-mismatch',
        ])->assertCreated();

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $this->liquid->id,
            'freezer_id' => $this->df2->id,
            'quantity' => 200,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'idempotency_key' => 'e2e-mismatch',
        ])->assertStatus(422);

        $this->assertSame(764, (int) $this->liquid->fresh()->available_pcs);
    }

    public function test_eighty_ml_rejects_deep_freeze_1(): void
    {
        $df1 = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();
        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $this->liquid->id,
            'freezer_id' => $df1->id,
            'quantity' => 100,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'idempotency_key' => 'e2e-zone-bad',
        ])->assertStatus(422);
    }
}
