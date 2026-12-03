<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Flavor;
use App\Models\PackagingUnit;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrderItem;
use App\Models\Size;
use App\Models\Warehouse;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MasterDataController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function bootstrap(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage', 'module.supplier-purchase.view');

        return response()->json([
            'flavors' => Flavor::query()->orderBy('name')->get(),
            'sizes' => Size::query()->orderBy('name')->get(),
            'categories' => ProductCategory::query()->orderBy('name')->get(),
            'packaging_units' => PackagingUnit::query()->orderBy('id')->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            // Full active catalog for Module 2 flavour/size → product resolution (not paginated).
            'products' => Product::query()->with(['flavor', 'size', 'category'])->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function storeFlavor(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:flavors,code'],
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $flavor = Flavor::query()->create($data);
        $this->audit->log('flavor.created', "Created flavor {$flavor->name}", $flavor, 'supplier-purchase');

        return response()->json(['data' => $flavor], 201);
    }

    public function updateFlavor(Request $request, Flavor $flavor): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:32', Rule::unique('flavors', 'code')->ignore($flavor->id)],
            'name' => ['sometimes', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $flavor->update($data);

        return response()->json(['data' => $flavor->fresh()]);
    }

    public function destroyFlavor(Request $request, Flavor $flavor): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        if ($flavor->products()->exists()) {
            return response()->json(['message' => 'Cannot delete flavor referenced by products.'], 422);
        }
        $flavor->delete();

        return response()->json(['message' => 'Deleted']);
    }

    public function storeSize(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $this->validateSize($request);
        $data = $this->normalizeSizePayload($data);
        $data['is_active'] = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
        $size = Size::query()->create($data);
        $this->audit->log('size.created', "Created size {$size->name}", $size, 'supplier-purchase');

        return response()->json(['data' => $size->fresh()], 201);
    }

    public function updateSize(Request $request, Size $size): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $this->validateSize($request, $size->id);
        $data = $this->normalizeSizePayload($data, $size);
        $size->update($data);
        $this->audit->log('size.updated', "Updated size {$size->name}", $size, 'supplier-purchase');

        return response()->json(['data' => $size->fresh()]);
    }

    public function destroySize(Request $request, Size $size): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        if ($size->products()->exists()) {
            return response()->json(['message' => 'Cannot delete size referenced by products. Deactivate instead.'], 422);
        }
        $size->delete();
        $this->audit->log('size.deleted', "Deleted size {$size->name}", $size, 'supplier-purchase');

        return response()->json(['message' => 'Deleted']);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $this->validateCategory($request);
        $data['is_active'] = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
        $cat = ProductCategory::query()->create($data);
        $this->audit->log('category.created', "Created category {$cat->name}", $cat, 'supplier-purchase');

        return response()->json(['data' => $cat->fresh()], 201);
    }

    public function updateCategory(Request $request, ProductCategory $category): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $this->validateCategory($request, $category->id);
        $category->update($data);
        $this->audit->log('category.updated', "Updated category {$category->name}", $category, 'supplier-purchase');

        return response()->json(['data' => $category->fresh()]);
    }

    public function destroyCategory(Request $request, ProductCategory $category): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        if ($category->products()->exists()) {
            return response()->json(['message' => 'Cannot delete category referenced by products. Deactivate instead.'], 422);
        }
        $category->delete();
        $this->audit->log('category.deleted', "Deleted category {$category->name}", $category, 'supplier-purchase');

        return response()->json(['message' => 'Deleted']);
    }

    public function storeWarehouse(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:warehouses,code'],
            'name' => ['required', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:160'],
            'address' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $wh = Warehouse::query()->create($data);
        $this->audit->log('warehouse.created', "Created warehouse {$wh->name}", $wh, 'supplier-purchase');

        return response()->json(['data' => $wh], 201);
    }

    public function updateWarehouse(Request $request, Warehouse $warehouse): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:32', Rule::unique('warehouses', 'code')->ignore($warehouse->id)],
            'name' => ['sometimes', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:160'],
            'address' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $warehouse->update($data);

        return response()->json(['data' => $warehouse->fresh()]);
    }

    public function destroyWarehouse(Request $request, Warehouse $warehouse): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        if ($warehouse->purchaseOrders()->exists()) {
            return response()->json(['message' => 'Cannot delete warehouse referenced by purchase orders.'], 422);
        }
        $warehouse->delete();

        return response()->json(['message' => 'Deleted']);
    }

    public function indexProducts(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage', 'module.supplier-purchase.view');

        $q = Product::query()->with(['flavor', 'size', 'category']);
        if ($search = $request->string('q')->toString()) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('product_code', 'like', "%{$search}%");
            });
        }
        if ($request->filled('is_active')) {
            $q->where('is_active', $request->boolean('is_active'));
        }
        if ($request->filled('flavor_id')) {
            $q->where('flavor_id', $request->integer('flavor_id'));
        }

        return response()->json($q->orderBy('name')->paginate(20));
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $this->validateProduct($request);
        $product = Product::query()->create($data);
        $this->audit->log('product.created', "Created product {$product->sku}", $product, 'supplier-purchase');

        return response()->json(['data' => $product->load(['flavor', 'size', 'category'])], 201);
    }

    public function updateProduct(Request $request, Product $product): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        $data = $this->validateProduct($request, $product->id);
        $product->update($data);
        $this->audit->log('product.updated', "Updated product {$product->sku}", $product, 'supplier-purchase');

        return response()->json(['data' => $product->fresh(['flavor', 'size', 'category'])]);
    }

    public function destroyProduct(Request $request, Product $product): JsonResponse
    {
        $this->authorizePermission($request, 'product.manage');
        if (PurchaseOrderItem::query()->where('product_id', $product->id)->exists()) {
            return response()->json(['message' => 'Cannot delete product referenced by purchase orders.'], 422);
        }
        if ($product->supplierProducts()->exists()) {
            return response()->json(['message' => 'Cannot delete product mapped to suppliers. Deactivate instead.'], 422);
        }
        $product->delete();

        return response()->json(['message' => 'Deleted']);
    }

    protected function validateSize(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('sizes', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:120'],
            'volume_ml' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'label' => ['nullable', 'string', 'max:120'],
            'mrp_default' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeSizePayload(array $data, ?Size $existing = null): array
    {
        if (! array_key_exists('label', $data) || $data['label'] === null || $data['label'] === '') {
            $name = $data['name'] ?? $existing?->name;
            $volume = array_key_exists('volume_ml', $data) ? $data['volume_ml'] : $existing?->volume_ml;
            if ($name && $volume && stripos((string) $name, 'ml') !== false) {
                $data['label'] = $name;
            } elseif ($volume) {
                $data['label'] = trim(($name ? $name.' ' : '').'('.$volume.' ML)');
            } else {
                $data['label'] = $name ?: null;
            }
        }

        return $data;
    }

    protected function validateCategory(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('product_categories', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    protected function validateProduct(Request $request, ?int $ignoreId = null): array
    {
        $requireActive = $ignoreId === null;

        $flavorRule = $requireActive
            ? Rule::exists('flavors', 'id')->where('is_active', true)
            : Rule::exists('flavors', 'id');
        $sizeRule = $requireActive
            ? Rule::exists('sizes', 'id')->where('is_active', true)
            : Rule::exists('sizes', 'id');
        $categoryRule = $requireActive
            ? Rule::exists('product_categories', 'id')->where('is_active', true)
            : Rule::exists('product_categories', 'id');

        return $request->validate([
            'product_code' => ['required', 'string', 'max:64', Rule::unique('products', 'product_code')->ignore($ignoreId)],
            'sku' => ['required', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:160'],
            'flavor_id' => ['required', $flavorRule],
            'size_id' => ['required', $sizeRule],
            'category_id' => ['nullable', $categoryRule],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'mrp' => ['required', 'numeric', 'min:0'],
            'purchase_rate' => ['required', 'numeric', 'min:0'],
            'cost_per_piece' => ['required', 'numeric', 'min:0'],
            'barcode' => ['nullable', 'string', 'max:120'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'min_stock' => ['nullable', 'integer', 'min:0'],
            'max_stock' => ['nullable', 'integer', 'min:0'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'batch_tracking' => ['sometimes', 'boolean'],
            'expiry_tracking' => ['sometimes', 'boolean'],
            'pieces_per_packet' => ['required', 'integer', 'min:1'],
            'packets_per_box' => ['required', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    protected function authorizePermission(Request $request, string ...$permissions): void
    {
        $user = $request->user();
        foreach ($permissions as $permission) {
            if ($user && $user->hasPermission($permission)) {
                return;
            }
        }
        abort(403);
    }
}
