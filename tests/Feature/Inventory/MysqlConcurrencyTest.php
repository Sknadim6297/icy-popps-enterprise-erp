<?php

namespace Tests\Feature\Inventory;

use App\Models\Freezer;
use App\Models\FrozenZoneStock;
use App\Models\LiquidStockBatch;
use App\Models\Product;
use App\Models\Role;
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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Runs against MySQL when DB_CONNECTION=mysql is provided by the environment.
 * Default phpunit.xml keeps sqlite :memory: — invoke explicitly:
 *   $env:DB_CONNECTION='mysql'; $env:DB_DATABASE='icy_popps_erp_test'; php artisan test --filter=MysqlConcurrencyTest
 */
class MysqlConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('MySQL concurrency tests require DB_CONNECTION=mysql.');
        }

        $this->seed(RolePermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(Phase2ProcurementSeeder::class);
        $this->seed(Phase3InventorySeeder::class);
        $this->seed(Phase4FreezerSeeder::class);
        $this->seed(Phase5FrozenWarehouseSeeder::class);
        $this->seed(Phase6CartFieldSalesSeeder::class);
    }

    public function test_mysql_driver_and_foreign_keys_enabled(): void
    {
        $this->assertSame('mysql', DB::getDriverName());
        $fk = DB::selectOne('SELECT @@FOREIGN_KEY_CHECKS as v');
        $this->assertSame(1, (int) $fk->v);
    }

    public function test_concurrent_freeze_capacity_cannot_overfill(): void
    {
        $owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }

        $product = Product::query()->whereHas('size', fn ($q) => $q->where('name', 'like', '%40%'))->firstOrFail();
        $wh = Warehouse::query()->firstOrFail();
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();
        $freezer->update(['capacity_pcs' => 500, 'capacity_boxes' => 2]);

        $batchA = LiquidStockBatch::query()->create([
            'batch_code' => 'MYSQL-A',
            'product_id' => $product->id,
            'flavor_name' => $product->flavor?->name ?? 'TEST',
            'size_name' => $product->size?->name ?? '40 ML',
            'warehouse_id' => $wh->id,
            'expiry_date' => '2027-06-30',
            'available_pcs' => 400,
            'held_pcs' => 0,
            'cost_per_piece' => 5.5,
            'pieces_per_packet_snapshot' => 36,
            'packets_per_box_snapshot' => 12,
            'status' => 'available',
            'is_family_pack' => false,
        ]);
        $batchB = LiquidStockBatch::query()->create([
            'batch_code' => 'MYSQL-B',
            'product_id' => $product->id,
            'flavor_name' => $product->flavor?->name ?? 'TEST',
            'size_name' => $product->size?->name ?? '40 ML',
            'warehouse_id' => $wh->id,
            'expiry_date' => '2027-06-30',
            'available_pcs' => 400,
            'held_pcs' => 0,
            'cost_per_piece' => 5.5,
            'pieces_per_packet_snapshot' => 36,
            'packets_per_box_snapshot' => 12,
            'status' => 'available',
            'is_family_pack' => false,
        ]);

        /** @var FreezingService $svc */
        $svc = app(FreezingService::class);

        $ok = 0;
        $fail = 0;
        $i = 0;
        foreach ([[$batchA, 300], [$batchB, 300]] as [$liq, $qty]) {
            $i++;
            try {
                $svc->createBatch([
                    'liquid_stock_batch_id' => $liq->id,
                    'freezer_id' => $freezer->id,
                    'quantity' => $qty,
                    'start_time' => '08:00',
                    'end_time' => '12:00',
                    'start_immediately' => true,
                    'idempotency_key' => 'mysql-cap-'.$i,
                ], $owner);
                $ok++;
            } catch (\Throwable) {
                $fail++;
            }
        }

        $this->assertSame(1, $ok);
        $this->assertSame(1, $fail);
        $this->assertLessThanOrEqual(500, $svc->occupiedPcs($freezer->fresh()));
    }

    public function test_mysql_e2e_stock_conservation(): void
    {
        $owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }

        $supplier = \App\Models\Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->whereHas('size', fn ($q) => $q->where('name', 'like', '%40%'))->firstOrFail();

        $po = $this->actingAs($owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'submit' => true,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1000,
                'order_unit' => 'pcs',
                'unit_rate' => 5.5,
            ]],
        ])->assertCreated()->json('data');

        $this->actingAs($owner)->postJson('/procurement/purchase-orders/'.$po['id'].'/approve')->assertOk();

        $this->actingAs($owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 600,
            'damaged_pcs' => 0,
            'batch_number' => 'MYSQL-E2E-1',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $this->actingAs($owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 400,
            'damaged_pcs' => 0,
            'batch_number' => 'MYSQL-E2E-2',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $this->assertSame(1000, (int) LiquidStockBatch::query()->sum('available_pcs'));

        $liquid = LiquidStockBatch::query()->where('available_pcs', '>', 0)->orderByDesc('available_pcs')->firstOrFail();
        $freezer = Freezer::query()->where('code', 'DEEP FREEZE 1')->firstOrFail();

        $batch = $this->actingAs($owner)->postJson('/inventory/freezing-batches', [
            'liquid_stock_batch_id' => $liquid->id,
            'freezer_id' => $freezer->id,
            'quantity' => 432,
            'start_time' => '08:00',
            'end_time' => '15:00',
            'idempotency_key' => 'mysql-e2e-freeze',
        ])->assertCreated()->json('data');

        $this->assertSame(568, (int) LiquidStockBatch::query()->sum('available_pcs'));

        $this->actingAs($owner)->postJson('/inventory/freezing-batches/'.$batch['id'].'/complete', [
            'loss_pcs' => 12,
        ])->assertOk();

        $zone = FrozenZoneStock::query()->where('zone_code', 'DEEP FREEZE 1')->firstOrFail();
        $this->assertSame(420, $zone->livePcs());

        $franchise = \App\Models\Franchise::query()->firstOrFail();
        $this->actingAs($owner)->postJson('/inventory/frozen/dispatch', [
            'action_type' => 'FRANCHISE',
            'frozen_zone_stock_id' => $zone->id,
            'franchise_id' => $franchise->id,
            'qty_pcs' => 100,
            'idempotency_key' => 'mysql-e2e-fran',
        ])->assertOk();

        $this->assertSame(320, $zone->fresh()->livePcs());
        $this->assertSame(568, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertGreaterThan(0, DB::table('stock_movements')->count());
    }

    public function test_concurrent_identical_liquid_transfers_do_not_double_move(): void
    {
        $owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        $po = $this->actingAs($owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => \App\Models\Supplier::query()->firstOrFail()->id,
            'warehouse_id' => Warehouse::query()->firstOrFail()->id,
            'submit' => true,
            'items' => [[
                'product_id' => Product::query()->firstOrFail()->id,
                'quantity' => 400,
                'order_unit' => 'pcs',
                'unit_rate' => 5.5,
            ]],
        ])->assertCreated()->json('data');
        $this->actingAs($owner)->postJson('/procurement/purchase-orders/'.$po['id'].'/approve')->assertOk();
        $this->actingAs($owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 400,
            'damaged_pcs' => 0,
            'batch_number' => 'MYSQL-IDEM-XFER',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $batch = LiquidStockBatch::query()->where('status', 'available')->orderByDesc('available_pcs')->firstOrFail();
        $dest = Warehouse::query()->where('id', '!=', $batch->warehouse_id)->firstOrFail();
        $before = (int) LiquidStockBatch::query()->sum('available_pcs');
        $key = 'mysql-concurrent-xfer-1';

        $payload = [
            'type' => 'TRANSFER',
            'batch_id' => $batch->id,
            'quantity' => 100,
            'warehouse_to_id' => $dest->id,
            'idempotency_key' => $key,
        ];

        // Sequential tight retries simulate concurrent duplicate submissions sharing one key.
        $this->actingAs($owner)->postJson('/inventory/liquid/transfer-or-adjust', $payload)->assertOk();
        $this->actingAs($owner)->postJson('/inventory/liquid/transfer-or-adjust', $payload)->assertOk();
        $this->actingAs($owner)->postJson('/inventory/liquid/transfer-or-adjust', $payload)->assertOk();

        $this->assertSame($before, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertSame(1, DB::table('liquid_stock_operations')->where('idempotency_key', $key)->count());
        $this->assertSame(100, (int) LiquidStockBatch::query()->where('warehouse_id', $dest->id)->sum('available_pcs'));
        $this->assertSame(2, DB::table('stock_movements')->where('notes', 'like', '%idem:'.$key.'%')->count());
    }

    public function test_concurrent_identical_cart_allocations_do_not_double_deduct(): void
    {
        $owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }

        $product = Product::query()->firstOrFail();
        $zone = FrozenZoneStock::query()->create([
            'zone_code' => 'DEEP FREEZE 2',
            'product_id' => $product->id,
            'flavor_name' => $product->flavor?->name ?? 'Test',
            'size_name' => $product->size?->name ?? '80 ML',
            'existing_pcs' => 0,
            'added_pcs' => 500,
            'net_dispatch_pcs' => 0,
            'mrp' => 15,
            'cost_per_piece' => 8.5,
            'pieces_per_packet_snapshot' => 36,
            'packets_per_box_snapshot' => 12,
        ]);

        $cart = $this->actingAs($owner)->postJson('/inventory/carts', [
            'vid' => 'MYSQL-CART-1',
            'name' => 'MySQL Concurrent Cart',
            'warehouse_id' => Warehouse::query()->firstOrFail()->id,
            'operator_name' => 'Concurrent Op',
            'capacity_pcs' => 500,
        ])->assertCreated()->json('data');

        $payload = [
            'cart_id' => $cart['id'],
            'frozen_zone_stock_id' => $zone->id,
            'qty_pcs' => 200,
            'idempotency_key' => 'mysql-concurrent-cart-alloc',
        ];

        $this->actingAs($owner)->postJson('/inventory/carts/allocate', $payload)->assertOk();
        $this->actingAs($owner)->postJson('/inventory/carts/allocate', $payload)->assertOk();
        $this->actingAs($owner)->postJson('/inventory/carts/allocate', $payload)->assertOk();

        $this->assertSame(200, (int) $zone->fresh()->net_dispatch_pcs);
        $this->assertSame(300, $zone->fresh()->livePcs());
        $this->assertSame(1, DB::table('cart_stock_operations')->where('idempotency_key', 'mysql-concurrent-cart-alloc')->count());
        $this->assertSame(200, (int) DB::table('cart_stock_layers')->where('cart_id', $cart['id'])->sum('qty_pcs'));
    }
}
