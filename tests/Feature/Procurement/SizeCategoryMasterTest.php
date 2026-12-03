<?php

namespace Tests\Feature\Procurement;

use App\Models\Flavor;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Size;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SizeCategoryMasterTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(Phase2ProcurementSeeder::class);
        $this->owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $this->owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }
    }

    public function test_create_update_and_deactivate_size_and_category(): void
    {
        $size = $this->actingAs($this->owner)->postJson('/master/sizes', [
            'code' => '55ML',
            'name' => '55 ML',
            'volume_ml' => 55,
        ])->assertCreated()->json('data');

        $this->assertSame(55, (int) $size['volume_ml']);
        $this->assertTrue((bool) $size['is_active']);
        $this->assertStringContainsString('55', (string) $size['label']);

        $this->actingAs($this->owner)->postJson('/master/sizes', [
            'code' => '55ML',
            'name' => 'Duplicate',
        ])->assertStatus(422);

        $updated = $this->actingAs($this->owner)->putJson('/master/sizes/'.$size['id'], [
            'code' => '55ML',
            'name' => '55 ML Special',
            'volume_ml' => 55,
            'is_active' => false,
        ])->assertOk()->json('data');

        $this->assertFalse((bool) $updated['is_active']);
        $this->assertSame('55 ML Special', $updated['name']);

        $category = $this->actingAs($this->owner)->postJson('/master/categories', [
            'code' => 'PREMIUM',
            'name' => 'Premium Ice',
        ])->assertCreated()->json('data');

        $this->actingAs($this->owner)->postJson('/master/categories', [
            'code' => 'PREMIUM',
            'name' => 'Dup',
        ])->assertStatus(422);

        $this->actingAs($this->owner)->putJson('/master/categories/'.$category['id'], [
            'code' => 'PREMIUM',
            'name' => 'Premium Ice Pops',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.name', 'Premium Ice Pops');
    }

    public function test_cannot_delete_size_or_category_referenced_by_product(): void
    {
        $size = Size::query()->firstOrFail();
        $category = ProductCategory::query()->firstOrFail();
        $this->assertTrue($size->products()->exists());
        $this->assertTrue($category->products()->exists());

        $this->actingAs($this->owner)
            ->deleteJson('/master/sizes/'.$size->id)
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Cannot delete size referenced by products. Deactivate instead.']);

        $this->actingAs($this->owner)
            ->deleteJson('/master/categories/'.$category->id)
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Cannot delete category referenced by products. Deactivate instead.']);
    }

    public function test_bootstrap_exposes_sizes_and_categories_for_dropdowns(): void
    {
        $this->actingAs($this->owner)
            ->getJson('/master/bootstrap')
            ->assertOk()
            ->assertJsonStructure(['sizes', 'categories', 'flavors', 'products', 'warehouses']);
    }

    public function test_size_category_product_mapping_po_workflow(): void
    {
        // Use freshly created masters (not relying on UI hardcoded lists).
        $size = $this->actingAs($this->owner)->postJson('/master/sizes', [
            'code' => '45ML',
            'name' => '45 ML',
            'volume_ml' => 45,
        ])->assertCreated()->json('data');

        $category = $this->actingAs($this->owner)->postJson('/master/categories', [
            'code' => 'CORE',
            'name' => 'Core Range',
        ])->assertCreated()->json('data');

        $flavor = Flavor::query()->firstOrFail();

        $product = $this->actingAs($this->owner)->postJson('/master/products', [
            'product_code' => 'CORE-45-001',
            'sku' => 'CORE-45-001',
            'name' => 'Core 45 ML Pop',
            'flavor_id' => $flavor->id,
            'size_id' => $size['id'],
            'category_id' => $category['id'],
            'selling_price' => 18,
            'mrp' => 18,
            'purchase_rate' => 6.5,
            'cost_per_piece' => 6.5,
            'pieces_per_packet' => 36,
            'packets_per_box' => 12,
        ])->assertCreated()->json('data');

        $this->assertSame($size['id'], $product['size_id']);
        $this->assertSame($category['id'], $product['category_id']);

        $persisted = Product::query()->with(['size', 'category'])->findOrFail($product['id']);
        $this->assertSame('45 ML', $persisted->size->name);
        $this->assertSame(45, (int) $persisted->size->volume_ml);
        $this->assertSame('Core Range', $persisted->category->name);

        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();

        $this->actingAs($this->owner)->postJson('/procurement/supplier-products', [
            'supplier_id' => $supplier->id,
            'product_id' => $product['id'],
            'supplier_sku' => 'SUP-CORE-45',
            'rate_per_piece' => 6.5,
            'pieces_per_packet' => 36,
            'packets_per_box' => 12,
            'rate_per_packet' => 234,
            'rate_per_box' => 2808,
            'min_order_qty' => 1,
            'order_unit' => 'boxes',
            'lead_time_days' => 2,
            'effective_date' => now()->toDateString(),
        ])->assertCreated();

        $this->assertTrue(
            SupplierProduct::query()
                ->where('supplier_id', $supplier->id)
                ->where('product_id', $product['id'])
                ->exists()
        );

        $po = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_id' => $product['id'],
                'quantity' => 1,
                'order_unit' => 'boxes',
                'unit_rate' => 6.5,
            ]],
        ])->assertCreated()->json('data');

        $this->assertSame('draft', $po['status']);
        $this->assertSame(432, $po['total_pieces']);
    }

    public function test_inactive_size_cannot_be_used_on_new_product(): void
    {
        $size = $this->actingAs($this->owner)->postJson('/master/sizes', [
            'code' => '99ML',
            'name' => '99 ML',
            'volume_ml' => 99,
            'is_active' => false,
        ])->assertCreated()->json('data');

        $flavor = Flavor::query()->firstOrFail();

        $this->actingAs($this->owner)->postJson('/master/products', [
            'product_code' => 'BAD-99',
            'sku' => 'BAD-99',
            'name' => 'Should Fail',
            'flavor_id' => $flavor->id,
            'size_id' => $size['id'],
            'selling_price' => 10,
            'mrp' => 10,
            'purchase_rate' => 4,
            'cost_per_piece' => 4,
            'pieces_per_packet' => 36,
            'packets_per_box' => 12,
        ])->assertStatus(422);
    }
}
