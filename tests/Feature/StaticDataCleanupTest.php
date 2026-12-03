<?php

namespace Tests\Feature;

use App\Models\FrozenZoneStock;
use App\Models\GrnReceipt;
use App\Models\LiquidStockBatch;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\Phase3InventorySeeder;
use Database\Seeders\Phase4FreezerSeeder;
use Database\Seeders\Phase5FrozenWarehouseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class StaticDataCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(Phase2ProcurementSeeder::class);
        $this->seed(Phase3InventorySeeder::class);
        $this->seed(Phase4FreezerSeeder::class);
        $this->seed(Phase5FrozenWarehouseSeeder::class);
    }

    public function test_completed_module_payloads_do_not_invent_fake_stock_when_empty(): void
    {
        $owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();

        $this->assertSame(0, PurchaseOrder::query()->count());
        $this->assertSame(0, GrnReceipt::query()->count());
        $this->assertSame(0, LiquidStockBatch::query()->count());
        $this->assertSame(0, FrozenZoneStock::query()->count());

        $this->actingAs($owner)->getJson('/procurement/module-payload')
            ->assertOk()
            ->assertJsonPath('purchase_orders', []);

        $m3 = $this->actingAs($owner)->getJson('/inventory/module-payload')->assertOk();
        $this->assertSame([], $m3->json('liquid_batches') ?? []);

        $m5 = $this->actingAs($owner)->getJson('/inventory/frozen-payload')->assertOk();
        $this->assertSame(0, (int) $m5->json('kpis.total_units'));
        $this->assertSame([], $m5->json('zones'));
    }

    public function test_cleanup_command_dry_run_and_execute_preserve_masters(): void
    {
        $owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        // Create a disposable PO-like path is heavy; seed a zone then clean.
        $product = Product::query()->firstOrFail();
        FrozenZoneStock::query()->create([
            'zone_code' => 'DEEP FREEZE 1',
            'product_id' => $product->id,
            'flavor_name' => $product->flavor?->name ?? 'TEST',
            'size_name' => $product->size?->name ?? '40 ML',
            'existing_pcs' => 0,
            'added_pcs' => 10,
            'net_dispatch_pcs' => 0,
            'mrp' => $product->mrp ?? 15,
            'cost_per_piece' => $product->purchase_rate ?? 5.5,
            'pieces_per_packet_snapshot' => $product->pieces_per_packet ?? 36,
            'packets_per_box_snapshot' => $product->packets_per_box ?? 12,
        ]);

        $this->assertSame(1, FrozenZoneStock::query()->count());

        Artisan::call('erp:cleanup-demo-transactions');
        $this->assertSame(1, FrozenZoneStock::query()->count(), 'dry-run must not delete');

        Artisan::call('erp:cleanup-demo-transactions', ['--execute' => true]);
        $this->assertSame(0, FrozenZoneStock::query()->count());
        $this->assertGreaterThan(0, \App\Models\Product::query()->count());
        $this->assertGreaterThan(0, \App\Models\Freezer::query()->count());
        $this->assertGreaterThan(0, \App\Models\Supplier::query()->count());
        $this->assertNotNull($owner->fresh());
    }

    public function test_erp_prototype_js_has_empty_initial_business_arrays(): void
    {
        $js = file_get_contents(public_path('assets/js/erp-prototype.js'));
        $this->assertStringContainsString('function emptyErpState()', $js);
        $this->assertStringContainsString('const INITIAL_FROZEN_ZONES = [];', $js);
        $this->assertStringNotContainsString("flavour: 'KALA KHATTA',     size: '40 ML', existing: 670", $js);
        $this->assertStringNotContainsString('existing: 670', $js);
        $this->assertStringNotContainsString("balance: 845200", $js);
        $this->assertStringContainsString('blockUnimplemented', $js);
    }
}
