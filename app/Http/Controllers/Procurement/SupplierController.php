<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Supplier::class);

        $q = Supplier::query();
        if ($search = $request->string('q')->toString()) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('gstin', 'like', "%{$search}%");
            });
        }
        if ($request->filled('is_active')) {
            $q->where('is_active', $request->boolean('is_active'));
        }

        $paginator = $q->orderBy('name')->paginate(20);
        $canBank = $request->user()->can('viewBank', Supplier::class);

        $paginator->getCollection()->transform(function (Supplier $s) use ($canBank) {
            return $canBank ? $s->toArrayWithBank() : $s->toArray();
        });

        return response()->json($paginator);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Supplier::class);
        $data = $this->validated($request);
        $supplier = Supplier::query()->create($data);
        $this->audit->log('supplier.created', "Created supplier {$supplier->code}", $supplier, 'supplier-purchase');

        return response()->json(['data' => $supplier], 201);
    }

    public function show(Request $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('view', $supplier);
        $supplier->load(['purchaseOrders' => fn ($q) => $q->latest()->limit(20), 'products.product']);

        $payload = $request->user()->can('viewBank', Supplier::class)
            ? $supplier->toArrayWithBank()
            : $supplier->toArray();

        $payload['purchase_orders'] = $supplier->purchaseOrders;
        $payload['mapped_products'] = $supplier->products;

        return response()->json(['data' => $payload]);
    }

    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('update', $supplier);
        $data = $this->validated($request, $supplier->id);
        $supplier->update($data);
        $this->audit->log('supplier.updated', "Updated supplier {$supplier->code}", $supplier, 'supplier-purchase');

        return response()->json(['data' => $supplier->fresh()]);
    }

    public function destroy(Request $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('delete', $supplier);
        if ($supplier->purchaseOrders()->exists()) {
            return response()->json(['message' => 'Cannot delete supplier with purchase history. Deactivate instead.'], 422);
        }
        $supplier->delete();

        return response()->json(['message' => 'Deleted']);
    }

    protected function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('suppliers', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:160'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'mobile' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:160'],
            'address' => ['nullable', 'string'],
            'gstin' => ['nullable', 'string', 'max:32'],
            'pan' => ['nullable', 'string', 'max:16'],
            'opening_balance' => ['nullable', 'numeric'],
            'payment_terms' => ['nullable', 'string', 'max:160'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_no' => ['nullable', 'string', 'max:64'],
            'bank_ifsc' => ['nullable', 'string', 'max:32'],
            'on_time_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
