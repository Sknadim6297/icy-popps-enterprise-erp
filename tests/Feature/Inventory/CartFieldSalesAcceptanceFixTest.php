<?php

namespace Tests\Feature\Inventory;

use App\Models\Cart;
use App\Models\CartShift;
use App\Models\CartStockLayer;
use App\Models\Freezer;
use App\Models\FreezingBatch;
use App\Models\FrozenZoneStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\Phase3InventorySeeder;
use Database\Seeders\Phase4FreezerSeeder;
use Database\Seeders\Phase5FrozenWarehouseSeeder;
use Database\Seeders\Phase6CartFieldSalesSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartFieldSalesAcceptanceFixTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $sales;

    protected FrozenZoneStock $zone;

    protected Warehouse $warehouse;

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
        $this->owner->roles()->syncWithoutDetaching([$ownerRole->id]);

        $this->sales = User::query()->where('email', 'store@icypopps.local')->firstOrFail();
        $salesRole = Role::query()->where('slug', 'sales')->first();
        if ($salesRole) {
            $this->sales->roles()->sync([$salesRole->id]);
        }

        $product = Product::query()->whereHas('size', fn ($q) => $q->where('name', 'like', '%80%'))->first()
            ?? Product::query()->firstOrFail();
        $product->selling_price = 15;
        $product->mrp = 15;
        $product->save();

        $df2 = Freezer::query()->where('code', 'DEEP FREEZE 2')->firstOrFail();
        $df2->capacity_pcs = 8640;
        $df2->save();
        $this->warehouse = Warehouse::query()->firstOrFail();

        FreezingBatch::query()->create([
            'batch_number' => 'FRZB-ACC-1',
            'product_id' => $product->id,
            'freezer_id' => $df2->id,
            'flavor_name' => 'Strawberry',
            'size_name' => '80 ML',
            'qty_pcs' => 864,
            'ready_pcs' => 864,
            'loss_pcs' => 0,
            'unit_cost' => 8.5,
            'status' => 'ready',
            'expiry_date' => '2027-12-03',
            'source_batch_code' => 'BATCH-ACC',
            'started_at' => now()->subDay(),
            'completed_at' => now()->subHour(),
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
            'mrp' => 15,
            'cost_per_piece' => 8.5,
            'pieces_per_packet_snapshot' => 36,
            'packets_per_box_snapshot' => 12,
        ]);
    }

    protected function registerAndAllocate(int $qty = 432): array
    {
        $cart = $this->actingAs($this->owner)->postJson('/inventory/carts', [
            'vid' => 'QA-ACC-'.uniqid(),
            'name' => 'Acceptance Cart',
            'warehouse_id' => $this->warehouse->id,
            'operator_name' => 'QA Op',
            'capacity_pcs' => 864,
        ])->assertCreated()->json('data');

        $this->actingAs($this->owner)->postJson('/inventory/carts/allocate', [
            'cart_id' => $cart['id'],
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => $qty,
            'idempotency_key' => 'acc-alloc-'.$cart['id'],
        ])->assertOk();

        return $cart;
    }

    public function test_pending_settlement_kpi_not_premature_deficit(): void
    {
        $cart = $this->registerAndAllocate(100);
        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/open', [
            'cart_id' => $cart['id'],
            'shift_date' => now()->toDateString(),
            'shift_type' => 'MORNING',
            'operator_name' => 'QA Op',
            'opening_cash' => 500,
            'idempotency_key' => 'acc-open-1',
        ])->assertCreated();

        $payload = $this->actingAs($this->owner)->getJson('/inventory/cart-payload?cart_id='.$cart['id'])->assertOk()->json();
        $this->assertSame('pending', $payload['kpis']['collection_status']);
        $this->assertNull($payload['kpis']['actual_cash']);
        $this->assertNull($payload['kpis']['total_variance']);
        $this->assertSame(500.0, (float) $payload['kpis']['opening_cash']);
    }

    public function test_separate_cash_and_upi_variance_zero(): void
    {
        $cart = $this->registerAndAllocate(432);
        $open = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/open', [
            'cart_id' => $cart['id'],
            'shift_date' => now()->toDateString(),
            'shift_type' => 'MORNING',
            'operator_name' => 'QA Op',
            'opening_cash' => 500,
            'idempotency_key' => 'acc-open-2',
        ])->assertCreated()->json('data');

        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart['id'])->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/sales', [
            'cart_id' => $cart['id'], 'cart_stock_layer_id' => $layerId, 'qty_pcs' => 400,
            'unit_price' => 15, 'payment_mode' => 'CASH', 'idempotency_key' => 'acc-cash',
        ])->assertOk();
        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart['id'])->where('qty_pcs', '>', 0)->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/sales', [
            'cart_id' => $cart['id'], 'cart_stock_layer_id' => $layerId, 'qty_pcs' => 20,
            'unit_price' => 15, 'payment_mode' => 'UPI', 'idempotency_key' => 'acc-upi',
        ])->assertOk();

        $settle = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $open['id'],
            'cash_brought' => 6500,
            'bank_credited' => 300,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'idempotency_key' => 'acc-settle-balanced',
        ])->assertOk()->json('data');

        $this->assertEquals(0.0, (float) $settle['cash_variance']);
        $this->assertEquals(0.0, (float) $settle['upi_variance']);
        $this->assertEquals(0.0, (float) $settle['total_variance']);

        $shift = CartShift::query()->findOrFail($open['id']);
        $this->assertSame('settled', $shift->status);
        $this->assertTrue((bool) $shift->collection_entered);
    }

    public function test_cash_shortage_not_hidden_by_upi_excess(): void
    {
        $cart = $this->registerAndAllocate(100);
        $open = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/open', [
            'cart_id' => $cart['id'],
            'shift_date' => now()->toDateString(),
            'shift_type' => 'MORNING',
            'operator_name' => 'QA Op',
            'opening_cash' => 0,
            'idempotency_key' => 'acc-open-3',
        ])->assertCreated()->json('data');

        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart['id'])->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/sales', [
            'cart_id' => $cart['id'], 'cart_stock_layer_id' => $layerId, 'qty_pcs' => 40,
            'unit_price' => 15, 'payment_mode' => 'CASH', 'idempotency_key' => 'acc-c2',
        ])->assertOk();
        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart['id'])->where('qty_pcs', '>', 0)->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/sales', [
            'cart_id' => $cart['id'], 'cart_stock_layer_id' => $layerId, 'qty_pcs' => 20,
            'unit_price' => 15, 'payment_mode' => 'UPI', 'idempotency_key' => 'acc-u2',
        ])->assertOk();

        // Cash short 100, UPI excess 100 → total 0 but cash variance remains -100.
        $settle = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $open['id'],
            'cash_brought' => 500,
            'bank_credited' => 400,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'variance_reason' => 'Cash shortage offset by UPI excess — both remain visible',
            'idempotency_key' => 'acc-settle-offset',
        ])->assertOk()->json('data');

        $this->assertEquals(-100.0, (float) $settle['cash_variance']);
        $this->assertEquals(100.0, (float) $settle['upi_variance']);
        $this->assertEquals(0.0, (float) $settle['total_variance']);
    }

    public function test_unauthorized_price_override_rejected_for_sales_role(): void
    {
        $cart = $this->registerAndAllocate(50);
        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/open', [
            'cart_id' => $cart['id'],
            'shift_date' => now()->toDateString(),
            'shift_type' => 'MORNING',
            'operator_name' => 'QA Op',
            'opening_cash' => 0,
            'idempotency_key' => 'acc-open-price',
        ])->assertCreated();

        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart['id'])->value('id');
        $this->actingAs($this->sales)->postJson('/inventory/carts/sales', [
            'cart_id' => $cart['id'],
            'cart_stock_layer_id' => $layerId,
            'qty_pcs' => 1,
            'unit_price' => 99,
            'payment_mode' => 'CASH',
            'idempotency_key' => 'acc-price-hack',
        ])->assertStatus(422);
    }

    public function test_completed_shift_history_and_detail_persist(): void
    {
        $cart = $this->registerAndAllocate(36);
        $open = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/open', [
            'cart_id' => $cart['id'],
            'shift_date' => now()->toDateString(),
            'shift_type' => 'EVENING',
            'operator_name' => 'QA Op',
            'opening_cash' => 0,
            'idempotency_key' => 'acc-open-hist',
        ])->assertCreated()->json('data');

        $layerId = (int) CartStockLayer::query()->where('cart_id', $cart['id'])->value('id');
        $this->actingAs($this->owner)->postJson('/inventory/carts/sales', [
            'cart_id' => $cart['id'], 'cart_stock_layer_id' => $layerId, 'qty_pcs' => 10,
            'unit_price' => 15, 'payment_mode' => 'CASH', 'idempotency_key' => 'acc-sale-hist',
        ])->assertOk();

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $open['id'],
            'cash_brought' => 150,
            'bank_credited' => 0,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'zero_collection_confirmed' => true,
            'zero_collection_reason' => 'No UPI sales expected for this evening shift',
            'idempotency_key' => 'acc-settle-hist',
        ])->assertOk();

        $payload = $this->actingAs($this->owner)->getJson('/inventory/cart-payload?cart_id='.$cart['id'])->assertOk()->json();
        $this->assertNull($payload['open_shift']);
        $this->assertNotEmpty($payload['shift_history']);
        $this->assertSame($open['id'], $payload['shift_history'][0]['id']);

        $detail = $this->actingAs($this->owner)->getJson('/inventory/carts/shifts/'.$open['id'])->assertOk()->json();
        $this->assertTrue($detail['read_only']);
        $this->assertCount(1, $detail['sales']);

        // New shift can open; history remains.
        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/open', [
            'cart_id' => $cart['id'],
            'shift_date' => now()->toDateString(),
            'shift_type' => 'MORNING',
            'operator_name' => 'QA Op',
            'opening_cash' => 0,
            'idempotency_key' => 'acc-open-next',
        ])->assertCreated();

        $this->assertSame(2, CartShift::query()->where('cart_id', $cart['id'])->count());
        $this->assertSame(1, CartShift::query()->where('cart_id', $cart['id'])->where('status', 'settled')->count());
    }

    public function test_payload_exposes_available_stock_and_header_frozen(): void
    {
        $cart = $this->registerAndAllocate(50);
        $payload = $this->actingAs($this->owner)->getJson('/inventory/cart-payload?cart_id='.$cart['id'])->assertOk()->json();
        $this->assertSame(50, (int) $payload['kpis']['cart_live_pcs']);
        $this->assertSame(814, (int) $payload['header']['frozen_pcs']);
        $this->assertSame(50, (int) $payload['sku_rows'][0]['available']);
    }
}
