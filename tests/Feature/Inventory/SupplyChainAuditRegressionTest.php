<?php

namespace Tests\Feature\Inventory;

use App\Enums\PurchaseOrderStatus;
use App\Models\Freezer;
use App\Models\FrozenZoneStock;
use App\Models\LiquidStockBatch;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SupplierClaim;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\Phase3InventorySeeder;
use Database\Seeders\Phase4FreezerSeeder;
use Database\Seeders\Phase5FrozenWarehouseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplyChainAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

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
    }

    protected function makeApprovedPo(int $qtyPcs = 1000, ?Product $product = null, float $rate = 5.5): array
    {
        $product ??= Product::query()->whereHas('size', fn ($q) => $q->where('name', 'like', '%40%'))->firstOrFail();
        $supplier = \App\Models\Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();

        $po = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'submit' => true,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => $qtyPcs,
                'order_unit' => 'pcs',
                'unit_rate' => $rate,
            ]],
        ])->assertCreated()->json('data');

        $this->actingAs($this->owner)
            ->postJson('/procurement/purchase-orders/'.$po['id'].'/approve')
            ->assertOk();

        return $po;
    }

    public function test_partial_grn_does_not_invent_shortage_claim(): void
    {
        $po = $this->makeApprovedPo(1000);

        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 400,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-AUDIT-PART',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $this->assertSame(0, SupplierClaim::query()->count());
        $this->assertSame(400, (int) LiquidStockBatch::query()->sum('available_pcs'));
    }

    public function test_damage_advances_po_received_and_claims_damage_only(): void
    {
        $po = $this->makeApprovedPo(1000);

        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 980,
            'damaged_pcs' => 20,
            'batch_number' => 'BATCH-AUDIT-DMG',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $poModel = PurchaseOrder::query()->with('items')->findOrFail($po['id']);
        $this->assertSame(980, (int) $poModel->items->first()->received_pieces);
        $this->assertSame(960, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $claim = SupplierClaim::query()->firstOrFail();
        $this->assertSame(20, (int) $claim->pcs);
        $this->assertSame('damage', $claim->reason);
    }

    public function test_wrong_freezer_zone_rejected(): void
    {
        $po = $this->makeApprovedPo(500);
        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 500,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-AUDIT-ZONE',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $liquid = LiquidStockBatch::query()->where('status', 'available')->firstOrFail();
        $wrong = Freezer::query()->where('code', 'DEEP FREEZE 2')->firstOrFail();

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $wrong->id,
            'quantity' => 100,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'idempotency_key' => 'audit-zone-wrong',
        ])->assertStatus(422);
    }

    public function test_end_to_end_stock_conservation_example_quantities(): void
    {
        $po = $this->makeApprovedPo(1000);

        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 600,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-E2E-1',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 400,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-E2E-2',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $this->assertSame(PurchaseOrderStatus::FullyReceived, PurchaseOrder::query()->findOrFail($po['id'])->status);
        $this->assertSame(1000, (int) LiquidStockBatch::query()->sum('available_pcs'));

        $liquid = LiquidStockBatch::query()->where('available_pcs', '>', 0)->orderByDesc('available_pcs')->firstOrFail();
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();

        $batch = $this->actingAs($this->owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $freezer->id,
            'quantity' => 432,
            'start_time' => '08:00',
            'end_time' => '15:00',
            'idempotency_key' => 'audit-e2e-freeze',
        ])->assertCreated()->json('data');

        $this->assertSame(568, (int) LiquidStockBatch::query()->sum('available_pcs'));

        $this->actingAs($this->owner)->postJson('/inventory/freezing-batches/'.$batch['id'].'/complete', [
            'loss_pcs' => 12,
        ])->assertOk();

        $zone = FrozenZoneStock::query()->where('zone_code', 'DEEP FREEZE 1')->firstOrFail();
        $this->assertSame(420, $zone->livePcs());

        $franchise = \App\Models\Franchise::query()->firstOrFail();
        $this->actingAs($this->owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $franchise->id,
            'qty_pcs' => 100,
            'idempotency_key' => 'e2e-fran-1',
        ])->assertOk();

        $this->assertSame(320, $zone->fresh()->livePcs());
        $this->assertSame(568, (int) LiquidStockBatch::query()->sum('available_pcs'));

        $payload = $this->actingAs($this->owner)->getJson('/inventory/frozen-payload')->assertOk()->json();
        $this->assertSame(12, (int) $payload['wastage']['pcs']);
        $this->assertGreaterThan(0, (float) $payload['wastage']['value']);
    }
}
