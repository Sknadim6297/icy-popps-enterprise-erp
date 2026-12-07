<?php

namespace Tests\Feature\Inventory;

use App\Models\Cart;
use App\Models\CartSale;
use App\Models\CartShift;
use App\Models\CartStockLayer;
use App\Models\CartStockOperation;
use App\Models\Freezer;
use App\Models\FreezingBatch;
use App\Models\FrozenZoneStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\FreezingService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\Phase3InventorySeeder;
use Database\Seeders\Phase4FreezerSeeder;
use Database\Seeders\Phase5FrozenWarehouseSeeder;
use Database\Seeders\Phase6CartFieldSalesSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolated Module 6 conservation scenarios A–F (never against live icy_popps_erp).
 *
 * Opening warehouse: Strawberry 80ML — 864 pcs @ ₹8.50 = ₹7,344 in DEEP FREEZE 2.
 * Isolated sale price fixture: ₹15/pc (does not mutate live product master).
 */
class CartFieldSalesE2ETest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected FrozenZoneStock $zone;

    protected Freezer $df2;

    protected Warehouse $warehouse;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(Phase2ProcurementSeeder::class);
        $this->seed(Phase3InventorySeeder::class);
        $this->seed(Phase4FreezerSeeder::class);
        $this->seed(Phase5FrozenWarehouseSeeder::class);
        $this->seed(Phase6CartFieldSalesSeeder::class);

        $this->owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $this->owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }

        $this->product = Product::query()->whereHas('size', fn ($q) => $q->where('name', 'like', '%80%'))->first()
            ?? Product::query()->firstOrFail();
        $this->product->selling_price = 15;
        $this->product->mrp = 15;
        $this->product->save();

        $this->df2 = Freezer::query()->where('code', 'DEEP FREEZE 2')->firstOrFail();
        $this->df2->capacity_pcs = 8640;
        $this->df2->save();

        $this->warehouse = Warehouse::query()->firstOrFail();

        $b41 = FreezingBatch::query()->create([
            'batch_number' => 'FRZB-41',
            'product_id' => $this->product->id,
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
            'product_id' => $this->product->id,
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
            'product_id' => $this->product->id,
            'flavor_name' => 'Strawberry',
            'size_name' => '80 ML',
            'existing_pcs' => 0,
            'added_pcs' => 864,
            'net_dispatch_pcs' => 0,
            'mrp' => 15,
            'cost_per_piece' => 8.50,
            'pieces_per_packet_snapshot' => 36,
            'packets_per_box_snapshot' => 12,
            'last_freezing_batch_id' => $b41->id,
        ]);
    }

    protected function registerTestCart(string $vid = 'QA-CART-001'): Cart
    {
        $res = $this->actingAs($this->owner)->postJson('/inventory/carts', [
            'vid' => $vid,
            'name' => 'Isolated QA Cart',
            'warehouse_id' => $this->warehouse->id,
            'operator_name' => 'QA Operator',
            'route_zone' => 'Test Route',
            'capacity_pcs' => 864,
            'idempotency_key' => 'reg-'.$vid,
        ]);
        $res->assertCreated();

        return Cart::query()->findOrFail($res->json('data.id'));
    }

    public function test_scenarios_a_through_f_stock_and_cost_conservation(): void
    {
        $svc = app(FreezingService::class);
        $cart = $this->registerTestCart();

        // A — Allocate 432 pcs
        $this->actingAs($this->owner)->postJson('/inventory/carts/allocate', [
            'cart_id' => $cart->id,
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => 432,
            'idempotency_key' => 'e2e-m6-alloc-432',
        ])->assertOk()->assertJsonPath('data.qty_pcs', 432);

        $this->zone->refresh();
        $this->assertSame(432, $this->zone->livePcs());
        $this->assertSame(432, $cart->livePcs());
        $this->assertEquals(3672.0, round($this->zone->livePcs() * 8.5, 2));
        $cartVal = (float) CartStockLayer::query()->where('cart_id', $cart->id)->get()
            ->sum(fn ($l) => $l->qty_pcs * (float) $l->unit_cost);
        $this->assertEquals(3672.0, round($cartVal, 2));
        $this->assertSame(432, $svc->occupiedPcs($this->df2));
        $this->assertSame(5, (int) round(100 * $svc->occupiedPcs($this->df2) / (int) $this->df2->capacity_pcs));
        $this->assertTrue(StockMovement::query()->where('type', 'frozen_cart_out')->where('qty_pcs', -432)->exists());
        $this->assertSame(1, CartStockOperation::query()->where('idempotency_key', 'e2e-m6-alloc-432')->count());

        // Duplicate allocate replay
        $this->actingAs($this->owner)->postJson('/inventory/carts/allocate', [
            'cart_id' => $cart->id,
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => 432,
            'idempotency_key' => 'e2e-m6-alloc-432',
        ])->assertOk();
        $this->assertSame(432, $this->zone->fresh()->livePcs());

        // Same key different payload rejected
        $this->actingAs($this->owner)->postJson('/inventory/carts/allocate', [
            'cart_id' => $cart->id,
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => 100,
            'idempotency_key' => 'e2e-m6-alloc-432',
        ])->assertStatus(422);

        // B — Daily opening
        $open = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/open', [
            'cart_id' => $cart->id,
            'shift_date' => now()->toDateString(),
            'shift_type' => 'MORNING',
            'operator_name' => 'QA Operator',
            'opening_cash' => 0,
            'idempotency_key' => 'e2e-m6-open-1',
        ])->assertCreated();
        $shiftId = (int) $open->json('data.id');
        $this->assertSame(432, (int) CartShift::query()->findOrFail($shiftId)->opening_stock_pcs);
        $this->assertSame(432, $cart->livePcs());

        // C — Field sales 200 cash + 100 UPI @ ₹15
        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart->id)->where('qty_pcs', '>', 0)->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/sales', [
            'cart_id' => $cart->id,
            'cart_stock_layer_id' => $layerId,
            'qty_pcs' => 200,
            'unit_price' => 15,
            'payment_mode' => 'CASH',
            'idempotency_key' => 'e2e-m6-sale-cash',
        ])->assertOk();
        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart->id)->where('qty_pcs', '>', 0)->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/sales', [
            'cart_id' => $cart->id,
            'cart_stock_layer_id' => $layerId,
            'qty_pcs' => 100,
            'unit_price' => 15,
            'payment_mode' => 'UPI',
            'idempotency_key' => 'e2e-m6-sale-upi',
        ])->assertOk();

        $shift = CartShift::query()->findOrFail($shiftId);
        $this->assertSame(132, $cart->livePcs());
        $this->assertEquals(4500.0, (float) $shift->sale_amount);
        $this->assertEquals(3000.0, (float) $shift->cash_sale_amount);
        $this->assertEquals(1500.0, (float) $shift->upi_sale_amount);
        $this->assertEquals(2550.0, (float) $shift->cogs_amount);
        $this->assertSame(432, $this->zone->fresh()->livePcs());

        // D — Return 100 quality-approved
        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart->id)->where('qty_pcs', '>', 0)->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/return', [
            'cart_id' => $cart->id,
            'cart_stock_layer_id' => $layerId,
            'qty_pcs' => 100,
            'quality_ok' => true,
            'idempotency_key' => 'e2e-m6-ret-100',
        ])->assertOk();

        $this->assertSame(32, $cart->livePcs());
        $this->assertSame(532, $this->zone->fresh()->livePcs());
        $this->assertEquals(4522.0, round($this->zone->fresh()->livePcs() * 8.5, 2));
        $cartVal = (float) CartStockLayer::query()->where('cart_id', $cart->id)->get()
            ->sum(fn ($l) => $l->qty_pcs * (float) $l->unit_cost);
        $this->assertEquals(272.0, round($cartVal, 2));
        $this->assertSame(532, $svc->occupiedPcs($this->df2));

        // E — Damage 12 + Missing 2
        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart->id)->where('qty_pcs', '>', 0)->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/loss', [
            'cart_id' => $cart->id,
            'cart_stock_layer_id' => $layerId,
            'qty_pcs' => 12,
            'operation_type' => 'DAMAGE',
            'notes' => 'Isolated damage',
            'idempotency_key' => 'e2e-m6-dmg-12',
        ])->assertOk()->assertJsonPath('data.total_cost', 102);

        $this->assertSame(20, $cart->livePcs());

        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart->id)->where('qty_pcs', '>', 0)->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/loss', [
            'cart_id' => $cart->id,
            'cart_stock_layer_id' => $layerId,
            'qty_pcs' => 2,
            'operation_type' => 'MISSING',
            'notes' => 'Isolated missing',
            'idempotency_key' => 'e2e-m6-miss-2',
        ])->assertOk()->assertJsonPath('data.total_cost', 17);

        $this->assertSame(18, $cart->livePcs());
        $cartVal = (float) CartStockLayer::query()->where('cart_id', $cart->id)->get()
            ->sum(fn ($l) => $l->qty_pcs * (float) $l->unit_cost);
        $this->assertEquals(153.0, round($cartVal, 2));

        // F — Close / settle
        $settle = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $shiftId,
            'cash_brought' => 3000,
            'bank_credited' => 1500,
            'physical_closing_pcs' => 18,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'idempotency_key' => 'e2e-m6-settle-1',
        ])->assertOk();

        $shift = CartShift::query()->findOrFail($shiftId);
        $this->assertSame('settled', $shift->status);
        $this->assertSame(18, (int) $shift->closing_stock_pcs);
        $this->assertEquals(0.0, (float) $shift->cash_variance);
        $this->assertEquals(4500.0, (float) $shift->sale_amount);
        $this->assertEquals(1500.0, (float) $shift->upi_sale_amount);

        // Duplicate settle safely replayed
        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $shiftId,
            'cash_brought' => 3000,
            'bank_credited' => 1500,
            'physical_closing_pcs' => 18,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'idempotency_key' => 'e2e-m6-settle-1',
        ])->assertOk();

        // Second settle with new key rejected (already settled)
        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $shiftId,
            'cash_brought' => 3000,
            'bank_credited' => 1500,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'idempotency_key' => 'e2e-m6-settle-2',
        ])->assertStatus(422);

        // Final conservation
        $wh = $this->zone->fresh()->livePcs();
        $cartPcs = $cart->livePcs();
        $sold = (int) CartSale::query()->where('cart_id', $cart->id)->sum('qty_pcs');
        $dmg = (int) CartStockOperation::query()->where('cart_id', $cart->id)->where('operation_type', 'DAMAGE')->sum('qty_pcs');
        $miss = (int) CartStockOperation::query()->where('cart_id', $cart->id)->where('operation_type', 'MISSING')->sum('qty_pcs');
        $this->assertSame(864, $wh + $cartPcs + $sold + $dmg + $miss);
        $this->assertSame(532, $wh);
        $this->assertSame(18, $cartPcs);
        $this->assertSame(300, $sold);
        $this->assertSame(12, $dmg);
        $this->assertSame(2, $miss);

        $whVal = round($wh * 8.5, 2);
        $cartVal = round($cartPcs * 8.5, 2);
        $cogs = 2550.0;
        $dmgVal = 102.0;
        $missVal = 17.0;
        $this->assertEquals(7344.0, round($whVal + $cartVal + $cogs + $dmgVal + $missVal, 2));
        $this->assertSame($settle->json('data.id'), $shiftId);
    }

    public function test_inactive_cart_rejected_and_transfer_works(): void
    {
        $a = $this->registerTestCart('QA-CART-A');
        $b = $this->registerTestCart('QA-CART-B');

        $this->actingAs($this->owner)->postJson('/inventory/carts/allocate', [
            'cart_id' => $a->id,
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => 50,
            'idempotency_key' => 'xfer-alloc-50',
        ])->assertOk();

        $layerId = (int) CartStockLayer::query()->where('cart_id', $a->id)->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/transfer', [
            'cart_id' => $a->id,
            'destination_cart_id' => $b->id,
            'cart_stock_layer_id' => $layerId,
            'qty_pcs' => 20,
            'idempotency_key' => 'xfer-20',
        ])->assertOk();

        $this->assertSame(30, $a->livePcs());
        $this->assertSame(20, $b->livePcs());

        $a->is_active = false;
        $a->status = 'inactive';
        $a->save();

        $this->actingAs($this->owner)->postJson('/inventory/carts/allocate', [
            'cart_id' => $a->id,
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => 10,
            'idempotency_key' => 'inactive-alloc',
        ])->assertStatus(422);
    }

    public function test_cart_management_capacity_and_missing_reason_guards(): void
    {
        $a = $this->registerTestCart('QA-CART-A');
        $b = $this->registerTestCart('QA-CART-B');

        $this->actingAs($this->owner)->putJson('/inventory/carts/'.$a->id, [
            'vid' => 'QA-CART-A-EDIT',
            'name' => 'Edited QA Cart',
            'warehouse_id' => $this->warehouse->id,
            'operator_name' => 'Edited Operator',
            'route_zone' => 'Edited Route',
            'capacity_pcs' => 700,
        ])->assertOk();
        $this->assertSame('QA-CART-A-EDIT', $a->fresh()->vid);

        $this->actingAs($this->owner)->postJson('/inventory/carts/allocate', [
            'cart_id' => $a->id,
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => 100,
            'idempotency_key' => 'guard-alloc-100',
        ])->assertOk();

        $layerId = (int) CartStockLayer::query()->where('cart_id', $a->id)->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/loss', [
            'cart_id' => $a->id,
            'cart_stock_layer_id' => $layerId,
            'qty_pcs' => 5,
            'operation_type' => 'MISSING',
            'notes' => '',
            'idempotency_key' => 'missing-no-reason',
        ])->assertStatus(422);

        $b->capacity_pcs = 10;
        $b->save();
        $this->actingAs($this->owner)->postJson('/inventory/carts/transfer', [
            'cart_id' => $a->id,
            'destination_cart_id' => $b->id,
            'cart_stock_layer_id' => $layerId,
            'qty_pcs' => 36,
            'idempotency_key' => 'transfer-capacity-guard',
        ])->assertStatus(422);

        $this->actingAs($this->owner)->deleteJson('/inventory/carts/'.$b->id)->assertOk();
        $this->assertFalse((bool) $b->fresh()->is_active);
        $this->assertSame(100, $a->livePcs());
    }

    public function test_payload_empty_cart_state_and_permissions(): void
    {
        $res = $this->actingAs($this->owner)->getJson('/inventory/cart-payload');
        $res->assertOk()
            ->assertJsonPath('header.cart_count', 0)
            ->assertJsonPath('header.frozen_pcs', 864)
            ->assertJsonPath('permissions.allocate', true);
        $this->assertSame([], $res->json('carts'));
    }
}
