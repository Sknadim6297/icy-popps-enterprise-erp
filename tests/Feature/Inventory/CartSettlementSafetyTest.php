<?php

namespace Tests\Feature\Inventory;

use App\Models\Cart;
use App\Models\CartSale;
use App\Models\CartShift;
use App\Models\CartShiftSettlementCorrection;
use App\Models\CartStockLayer;
use App\Models\CartStockOperation;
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
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CartSettlementSafetyTest extends TestCase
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
            'batch_number' => 'FRZB-SAFE-1',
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
            'source_batch_code' => 'BATCH-SAFE',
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

    /**
     * @return array{cart: array<string, mixed>, shift: array<string, mixed>}
     */
    protected function openShiftWithSales(int $alloc = 432, int $cashPcs = 400, int $upiPcs = 20, float $openingCash = 500): array
    {
        $cart = $this->actingAs($this->owner)->postJson('/inventory/carts', [
            'vid' => 'QA-SAFE-'.uniqid(),
            'name' => 'Safety Cart',
            'warehouse_id' => $this->warehouse->id,
            'operator_name' => 'QA Op',
            'capacity_pcs' => 864,
        ])->assertCreated()->json('data');

        $this->actingAs($this->owner)->postJson('/inventory/carts/allocate', [
            'cart_id' => $cart['id'],
            'frozen_zone_stock_id' => $this->zone->id,
            'qty_pcs' => $alloc,
            'idempotency_key' => 'safe-alloc-'.$cart['id'],
        ])->assertOk();

        $open = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/open', [
            'cart_id' => $cart['id'],
            'shift_date' => now()->toDateString(),
            'shift_type' => 'MORNING',
            'operator_name' => 'QA Op',
            'opening_cash' => $openingCash,
            'idempotency_key' => 'safe-open-'.$cart['id'],
        ])->assertCreated()->json('data');

        if ($cashPcs > 0) {
            $layerId = (int) CartStockLayer::query()->where('cart_id', $cart['id'])->where('qty_pcs', '>', 0)->value('id');
            $this->actingAs($this->owner)->postJson('/inventory/carts/sales', [
                'cart_id' => $cart['id'], 'cart_stock_layer_id' => $layerId, 'qty_pcs' => $cashPcs,
                'unit_price' => 15, 'payment_mode' => 'CASH', 'idempotency_key' => 'safe-cash-'.$cart['id'],
            ])->assertOk();
        }
        if ($upiPcs > 0) {
            $layerId = (int) CartStockLayer::query()->where('cart_id', $cart['id'])->where('qty_pcs', '>', 0)->value('id');
            $this->actingAs($this->owner)->postJson('/inventory/carts/sales', [
                'cart_id' => $cart['id'], 'cart_stock_layer_id' => $layerId, 'qty_pcs' => $upiPcs,
                'unit_price' => 15, 'payment_mode' => 'UPI', 'idempotency_key' => 'safe-upi-'.$cart['id'],
            ])->assertOk();
        }

        return ['cart' => $cart, 'shift' => $open];
    }

    public function test_blank_settlement_inputs_rejected(): void
    {
        $ctx = $this->openShiftWithSales();

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => null,
            'bank_credited' => 300,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'idempotency_key' => 'safe-blank-1',
        ])->assertStatus(422);

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => '',
            'bank_credited' => '',
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'idempotency_key' => 'safe-blank-2',
        ])->assertStatus(422);

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => 6500,
            'bank_credited' => 300,
            'idempotency_key' => 'safe-blank-3',
        ])->assertStatus(422);

        $this->assertSame('open', CartShift::query()->findOrFail($ctx['shift']['id'])->status);
    }

    public function test_explicit_zero_requires_confirmation_and_reason(): void
    {
        $ctx = $this->openShiftWithSales(100, 10, 0, 0);

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => 150,
            'bank_credited' => 0,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'idempotency_key' => 'safe-zero-no',
        ])->assertStatus(422);

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => 150,
            'bank_credited' => 0,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'zero_collection_confirmed' => true,
            'zero_collection_reason' => '',
            'idempotency_key' => 'safe-zero-empty-reason',
        ])->assertStatus(422);

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => 150,
            'bank_credited' => 0,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'zero_collection_confirmed' => true,
            'zero_collection_reason' => 'No UPI this morning — intentional zero',
            'idempotency_key' => 'safe-zero-ok',
        ])->assertOk();

        $this->assertSame('settled', CartShift::query()->findOrFail($ctx['shift']['id'])->status);
    }

    public function test_balanced_6500_cash_300_upi_zero_variance(): void
    {
        $ctx = $this->openShiftWithSales(432, 400, 20, 500);

        $settle = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => 6500,
            'bank_credited' => 300,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'idempotency_key' => 'safe-balanced',
        ])->assertOk()->json('data');

        $this->assertEquals(0.0, (float) $settle['cash_variance']);
        $this->assertEquals(0.0, (float) $settle['upi_variance']);
        $this->assertEquals(0.0, (float) $settle['total_variance']);
        $this->assertEquals(6000.0, (float) $settle['expected_cash']);
        $this->assertEquals(300.0, (float) $settle['expected_upi']);
        $this->assertEquals(6000.0, (float) $settle['actual_cash']);
        $this->assertEquals(300.0, (float) $settle['actual_upi']);
    }

    public function test_cash_shortage_and_upi_excess_remain_separate(): void
    {
        $ctx = $this->openShiftWithSales(100, 40, 20, 0);

        $settle = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => 500,
            'bank_credited' => 400,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'variance_reason' => 'Cash short / UPI over — keep separate',
            'idempotency_key' => 'safe-split-var',
        ])->assertOk()->json('data');

        $this->assertEquals(-100.0, (float) $settle['cash_variance']);
        $this->assertEquals(100.0, (float) $settle['upi_variance']);
        $this->assertEquals(0.0, (float) $settle['total_variance']);
    }

    public function test_authorized_correction_preserves_history_without_inventory_change(): void
    {
        $ctx = $this->openShiftWithSales(100, 40, 20, 0);

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => 0,
            'bank_credited' => 0,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'zero_collection_confirmed' => true,
            'zero_collection_reason' => 'Accidental zero for test',
            'variance_reason' => 'Accidental blank coerced historically',
            'idempotency_key' => 'safe-accidental-zero',
        ])->assertOk();

        $cartId = (int) $ctx['cart']['id'];
        $beforeCart = (int) Cart::query()->findOrFail($cartId)->livePcs();
        $beforeWh = (int) $this->zone->fresh()->livePcs();
        $beforeSales = (int) CartSale::query()->where('cart_id', $cartId)->sum('qty_pcs');
        $beforeOps = (int) CartStockOperation::query()->where('cart_id', $cartId)->count();

        $correction = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/correct-settlement', [
            'cart_shift_id' => $ctx['shift']['id'],
            'corrected_cash_brought' => 600,
            'corrected_bank_credited' => 300,
            'reason' => 'Owner authorized collection correction after accidental zero settle',
            'idempotency_key' => 'safe-corr-1',
        ])->assertOk()->json('data');

        $this->assertEquals(0.0, (float) $correction['original_cash_brought']);
        $this->assertEquals(0.0, (float) $correction['original_bank_credited']);
        $this->assertEquals(600.0, (float) $correction['corrected_cash_brought']);
        $this->assertEquals(300.0, (float) $correction['corrected_bank_credited']);
        $this->assertEquals(0.0, (float) $correction['corrected_cash_variance']);
        $this->assertEquals(0.0, (float) $correction['corrected_upi_variance']);

        $shift = CartShift::query()->findOrFail($ctx['shift']['id']);
        $this->assertEquals(600.0, (float) $shift->cash_brought);
        $this->assertEquals(300.0, (float) $shift->bank_credited);
        $this->assertSame('settled', $shift->status);
        $this->assertSame(1, CartShiftSettlementCorrection::query()->where('cart_shift_id', $shift->id)->count());

        $this->assertSame($beforeCart, (int) Cart::query()->findOrFail($cartId)->livePcs());
        $this->assertSame($beforeWh, (int) $this->zone->fresh()->livePcs());
        $this->assertSame($beforeSales, (int) CartSale::query()->where('cart_id', $cartId)->sum('qty_pcs'));
        $this->assertSame($beforeOps, (int) CartStockOperation::query()->where('cart_id', $cartId)->count());

        $detail = $this->actingAs($this->owner)->getJson('/inventory/carts/shifts/'.$shift->id)->assertOk()->json();
        $this->assertCount(1, $detail['settlement_corrections']);
        $this->assertEquals(0.0, (float) $detail['settlement_corrections'][0]['original_cash_brought']);
    }

    public function test_original_variances_remain_separate_after_correction_and_multiple_corrections(): void
    {
        $ctx = $this->openShiftWithSales(432, 400, 20, 500);

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => 0,
            'bank_credited' => 0,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'zero_collection_confirmed' => true,
            'zero_collection_reason' => 'Collection omitted in historical fixture',
            'variance_reason' => 'Historic collection omission',
            'idempotency_key' => 'audit-original-settle',
        ])->assertOk();

        $shift = CartShift::query()->findOrFail($ctx['shift']['id']);
        $beforeCart = (int) Cart::query()->findOrFail($ctx['cart']['id'])->livePcs();

        $first = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/correct-settlement', [
            'cart_shift_id' => $shift->id,
            'corrected_cash_brought' => 6500,
            'corrected_bank_credited' => 300,
            'reason' => 'Collection amounts accidentally omitted during initial test settlement.',
            'notes' => 'Manual QA verification of Module 6.',
            'idempotency_key' => 'audit-correct-first',
        ])->assertOk()->json('data');

        $this->assertEquals(-6500.0, (float) $first['original_cash_variance']);
        $this->assertEquals(-300.0, (float) $first['original_upi_variance']);
        $this->assertEquals(-6800.0, (float) $first['original_total_variance']);
        $this->assertEquals(0.0, (float) $first['corrected_cash_variance']);
        $this->assertEquals(0.0, (float) $first['corrected_upi_variance']);
        $this->assertEquals(0.0, (float) $first['corrected_total_variance']);

        $second = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/correct-settlement', [
            'cart_shift_id' => $shift->id,
            'corrected_cash_brought' => 6600,
            'corrected_bank_credited' => 300,
            'reason' => 'Second authorized verification correction',
            'idempotency_key' => 'audit-correct-second',
        ])->assertOk()->json('data');

        $this->assertEquals(-6500.0, (float) $second['original_cash_variance']);
        $this->assertEquals(-300.0, (float) $second['original_upi_variance']);
        $this->assertEquals(-6800.0, (float) $second['original_total_variance']);
        $this->assertEquals(100.0, (float) $second['corrected_cash_variance']);

        $detail = $this->actingAs($this->owner)->getJson('/inventory/carts/shifts/'.$shift->id)->assertOk()->json();
        $this->assertEquals(-6800.0, (float) $detail['shift']['original_total_variance']);
        $this->assertEquals(-6500.0, (float) $detail['shift']['original_cash_variance']);
        $this->assertEquals(-300.0, (float) $detail['shift']['original_upi_variance']);
        $this->assertEquals(100.0, (float) $detail['shift']['cash_variance']);
        $this->assertEquals(100.0, (float) $detail['settlement_corrections'][1]['corrected_cash_variance']);
        $this->assertSame($beforeCart, (int) Cart::query()->findOrFail($ctx['cart']['id'])->livePcs());

        Artisan::call('cart:settlement-repair-snapshots', ['--shift' => $shift->shift_number]);
        $this->assertStringContainsString('DRY-RUN mode', Artisan::output());
        $this->assertSame(2, CartShiftSettlementCorrection::query()->where('cart_shift_id', $shift->id)->count());
    }

    public function test_duplicate_correction_idempotent_and_unauthorized_blocked(): void
    {
        $ctx = $this->openShiftWithSales(50, 10, 0, 0);

        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/settle', [
            'cart_shift_id' => $ctx['shift']['id'],
            'cash_brought' => 100,
            'bank_credited' => 0,
            'physical_confirmed' => true,
            'confirm_final_summary' => true,
            'zero_collection_confirmed' => true,
            'zero_collection_reason' => 'No UPI',
            'variance_reason' => 'Cash short for corr test',
            'idempotency_key' => 'safe-settle-corr-dup',
        ])->assertOk();

        $first = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/correct-settlement', [
            'cart_shift_id' => $ctx['shift']['id'],
            'corrected_cash_brought' => 150,
            'corrected_bank_credited' => 0,
            'reason' => 'Fix cash brought',
            'zero_collection_confirmed' => true,
            'idempotency_key' => 'safe-corr-dup-key',
        ])->assertOk()->json('data');

        $replay = $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/correct-settlement', [
            'cart_shift_id' => $ctx['shift']['id'],
            'corrected_cash_brought' => 150,
            'corrected_bank_credited' => 0,
            'reason' => 'Fix cash brought',
            'zero_collection_confirmed' => true,
            'idempotency_key' => 'safe-corr-dup-key',
        ])->assertOk()->json('data');

        $this->assertSame($first['correction_number'], $replay['correction_number']);
        $this->assertSame(1, CartShiftSettlementCorrection::query()->where('cart_shift_id', $ctx['shift']['id'])->count());

        // Same amounts again with new key → no duplicate financial effect
        $this->actingAs($this->owner)->postJson('/inventory/carts/shifts/correct-settlement', [
            'cart_shift_id' => $ctx['shift']['id'],
            'corrected_cash_brought' => 150,
            'corrected_bank_credited' => 0,
            'reason' => 'No-op attempt',
            'zero_collection_confirmed' => true,
            'idempotency_key' => 'safe-corr-noop',
        ])->assertStatus(422);

        $this->actingAs($this->sales)->postJson('/inventory/carts/shifts/correct-settlement', [
            'cart_shift_id' => $ctx['shift']['id'],
            'corrected_cash_brought' => 200,
            'corrected_bank_credited' => 0,
            'reason' => 'Unauthorized',
            'zero_collection_confirmed' => true,
            'idempotency_key' => 'safe-corr-unauth',
        ])->assertStatus(403);
    }
}
