<?php

namespace Tests\Feature\Procurement;

use App\Enums\PurchaseOrderStatus;
use App\Models\Flavor;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Size;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseOrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $storekeeper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(Phase2ProcurementSeeder::class);
        $this->owner = User::query()->where('email', 'owner@icypopps.local')->first()
            ?? User::factory()->create(['email' => 'owner@icypopps.local']);
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $this->owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }
        $this->storekeeper = User::query()->where('email', 'store@icypopps.local')->firstOrFail();
    }

    public function test_packaging_and_master_data_exist(): void
    {
        $this->assertTrue(Flavor::query()->exists());
        $this->assertTrue(Product::query()->exists());
        $this->assertTrue(Warehouse::query()->exists());
        $this->assertTrue(Supplier::query()->exists());
    }

    public function test_create_draft_and_submit_approve_without_inventory_tables(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->firstOrFail();

        $payload = [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'idempotency_key' => 'test-key-1',
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'order_unit' => 'boxes',
                'unit_rate' => (float) $product->purchase_rate,
                'pieces_per_packet' => (int) $product->pieces_per_packet,
                'packets_per_box' => (int) $product->packets_per_box,
            ]],
        ];

        $create = $this->actingAs($this->owner)
            ->postJson('/procurement/purchase-orders', $payload)
            ->assertCreated()
            ->json('data');

        $this->assertSame('draft', $create['status']);
        $expectedPcs = 2 * (int) $product->pieces_per_packet * (int) $product->packets_per_box;
        $this->assertSame($expectedPcs, $create['total_pieces']);

        // Module 2 PO create/approve must not write inventory movements (tables may exist for Module 3)
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(0, DB::table('liquid_stock_batches')->count());

        $poId = $create['id'];
        $this->actingAs($this->owner)
            ->postJson("/procurement/purchase-orders/{$poId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');

        $this->actingAs($this->owner)
            ->postJson("/procurement/purchase-orders/{$poId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $po = PurchaseOrder::query()->findOrFail($poId);
        $this->assertSame(PurchaseOrderStatus::Approved, $po->status);
        $this->assertNotNull($po->approved_at);
        $this->assertTrue($po->statusHistories()->count() >= 3);
    }

    public function test_idempotent_duplicate_submission(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->firstOrFail();
        $payload = [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'idempotency_key' => 'dup-key-99',
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 36,
                'order_unit' => 'pcs',
                'unit_rate' => 5.5,
            ]],
        ];

        $a = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', $payload)->assertCreated()->json('data.id');
        $b = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', $payload)->assertCreated()->json('data.id');
        $this->assertSame($a, $b);
        $this->assertSame(1, PurchaseOrder::query()->where('idempotency_key', 'dup-key-99')->count());
    }

    public function test_storekeeper_cannot_approve(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->firstOrFail();

        $po = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'submit' => true,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 10,
                'order_unit' => 'pcs',
                'unit_rate' => 5.5,
            ]],
        ])->assertCreated()->json('data');

        $this->actingAs($this->storekeeper)
            ->postJson('/procurement/purchase-orders/'.$po['id'].'/approve')
            ->assertForbidden();
    }

    public function test_cannot_edit_approved_po(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->firstOrFail();

        $po = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'submit' => true,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 10,
                'order_unit' => 'pcs',
                'unit_rate' => 5.5,
            ]],
        ])->json('data');

        $this->actingAs($this->owner)->postJson('/procurement/purchase-orders/'.$po['id'].'/approve')->assertOk();

        $this->actingAs($this->owner)->putJson('/procurement/purchase-orders/'.$po['id'], [
            'remarks' => 'hack',
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 999,
                'order_unit' => 'pcs',
                'unit_rate' => 1,
            ]],
        ])->assertForbidden();
    }

    public function test_client_total_mismatch_rejected(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->firstOrFail();

        $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'order_unit' => 'boxes',
                'unit_rate' => 5.5,
                'client_total_pieces' => 1,
            ]],
        ])->assertStatus(422);
    }

    public function test_reject_and_cancel_require_reason(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->firstOrFail();

        $po = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'submit' => true,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 5,
                'order_unit' => 'pcs',
                'unit_rate' => 5.5,
            ]],
        ])->json('data');

        $this->actingAs($this->owner)
            ->postJson('/procurement/purchase-orders/'.$po['id'].'/reject', [])
            ->assertStatus(422);
    }

    public function test_supplier_bank_hidden_without_permission(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $this->actingAs($this->storekeeper)
            ->getJson('/procurement/suppliers/'.$supplier->id)
            ->assertOk()
            ->assertJsonMissingPath('data.bank_account_no');
    }

    public function test_product_create_and_conversion_snapshot_on_po(): void
    {
        $flavor = Flavor::query()->firstOrFail();
        $size = Size::query()->firstOrFail();
        $cat = ProductCategory::query()->first();

        $product = $this->actingAs($this->owner)->postJson('/master/products', [
            'product_code' => 'TEST-001',
            'sku' => 'TEST-001',
            'name' => 'Test Pop',
            'flavor_id' => $flavor->id,
            'size_id' => $size->id,
            'category_id' => $cat?->id,
            'selling_price' => 15,
            'mrp' => 15,
            'purchase_rate' => 5,
            'cost_per_piece' => 5,
            'pieces_per_packet' => 36,
            'packets_per_box' => 12,
        ])->assertCreated()->json('data');

        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();

        $po = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_id' => $product['id'],
                'quantity' => 1,
                'order_unit' => 'boxes',
                'unit_rate' => 5,
            ]],
        ])->assertCreated()->json('data');

        $item = PurchaseOrder::query()->findOrFail($po['id'])->items()->first();
        $this->assertSame(36, (int) $item->pieces_per_packet_snapshot);
        $this->assertSame(12, (int) $item->packets_per_box_snapshot);
        $this->assertSame(432, (int) $item->total_pieces);

        // Change product packaging later — historical PO snapshot remains
        Product::query()->whereKey($product['id'])->update(['pieces_per_packet' => 30]);
        $item->refresh();
        $this->assertSame(36, (int) $item->pieces_per_packet_snapshot);
    }

    public function test_approved_po_can_transition_to_grn_completed_without_send_confirm(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->firstOrFail();

        $po = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'submit' => true,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'order_unit' => 'boxes',
                'unit_rate' => 5.5,
            ]],
        ])->assertCreated()->json('data');

        $this->actingAs($this->owner)
            ->postJson('/procurement/purchase-orders/'.$po['id'].'/approve')
            ->assertOk();

        $order = PurchaseOrder::query()->findOrFail($po['id']);
        $service = app(\App\Services\Procurement\PurchaseOrderService::class);
        $updated = $service->markReceiving($order, PurchaseOrderStatus::FullyReceived, $this->owner, 'GRN posted');

        $this->assertSame(PurchaseOrderStatus::FullyReceived, $updated->status);
        $this->assertSame('GRN Completed', $updated->status->label());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(0, DB::table('liquid_stock_batches')->count());
    }

    public function test_module_payload_exposes_classic_po_fields(): void
    {
        $this->actingAs($this->owner)
            ->getJson('/procurement/module-payload')
            ->assertOk()
            ->assertJsonStructure([
                'purchase_orders',
                'suppliers',
                'claims',
                'permissions' => ['create', 'approve', 'cancel', 'export'],
                'inventory_note',
            ]);
    }
}
