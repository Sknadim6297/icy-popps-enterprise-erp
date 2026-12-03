<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierPriceHistory;
use App\Models\SupplierProduct;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierProductController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('supplier.view')
            || $request->user()->hasPermission('module.supplier-purchase.view'), 403);

        $q = SupplierProduct::query()->with(['supplier', 'product.flavor', 'product.size']);
        if ($request->filled('supplier_id')) {
            $q->where('supplier_id', $request->integer('supplier_id'));
        }
        if ($request->filled('product_id')) {
            $q->where('product_id', $request->integer('product_id'));
        }

        return response()->json($q->orderByDesc('id')->paginate(30));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('supplier.edit'), 403);

        $data = $this->validated($request);
        $this->assertRateConsistency($data);

        $mapping = DB::transaction(function () use ($data, $request) {
            $mapping = SupplierProduct::query()->create($data);
            SupplierPriceHistory::query()->create([
                'supplier_product_id' => $mapping->id,
                'rate_per_piece' => $mapping->rate_per_piece,
                'rate_per_packet' => $mapping->rate_per_packet,
                'rate_per_box' => $mapping->rate_per_box,
                'pieces_per_packet' => $mapping->pieces_per_packet,
                'packets_per_box' => $mapping->packets_per_box,
                'effective_from' => $mapping->effective_date ?? now()->toDateString(),
                'changed_by' => $request->user()->id,
            ]);

            return $mapping;
        });

        $this->audit->log('supplier_product.created', 'Mapped supplier product', $mapping, 'supplier-purchase');

        return response()->json(['data' => $mapping->load(['supplier', 'product'])], 201);
    }

    public function update(Request $request, SupplierProduct $supplierProduct): JsonResponse
    {
        abort_unless($request->user()->hasPermission('supplier.edit'), 403);

        $data = $this->validated($request, false);
        $this->assertRateConsistency($data + [
            'pieces_per_packet' => $data['pieces_per_packet'] ?? $supplierProduct->pieces_per_packet,
            'packets_per_box' => $data['packets_per_box'] ?? $supplierProduct->packets_per_box,
            'rate_per_piece' => $data['rate_per_piece'] ?? $supplierProduct->rate_per_piece,
            'rate_per_packet' => $data['rate_per_packet'] ?? $supplierProduct->rate_per_packet,
            'rate_per_box' => $data['rate_per_box'] ?? $supplierProduct->rate_per_box,
        ]);

        $mapping = DB::transaction(function () use ($supplierProduct, $data, $request) {
            $old = $supplierProduct->replicate();
            $supplierProduct->update($data);

            if (
                (string) $old->rate_per_piece !== (string) $supplierProduct->rate_per_piece
                || (int) $old->pieces_per_packet !== (int) $supplierProduct->pieces_per_packet
                || (int) $old->packets_per_box !== (int) $supplierProduct->packets_per_box
            ) {
                SupplierPriceHistory::query()
                    ->where('supplier_product_id', $supplierProduct->id)
                    ->whereNull('effective_to')
                    ->update(['effective_to' => now()->toDateString()]);

                SupplierPriceHistory::query()->create([
                    'supplier_product_id' => $supplierProduct->id,
                    'rate_per_piece' => $supplierProduct->rate_per_piece,
                    'rate_per_packet' => $supplierProduct->rate_per_packet,
                    'rate_per_box' => $supplierProduct->rate_per_box,
                    'pieces_per_packet' => $supplierProduct->pieces_per_packet,
                    'packets_per_box' => $supplierProduct->packets_per_box,
                    'effective_from' => now()->toDateString(),
                    'changed_by' => $request->user()->id,
                ]);
            }

            return $supplierProduct;
        });

        return response()->json(['data' => $mapping->fresh(['supplier', 'product', 'priceHistories'])]);
    }

    protected function validated(Request $request, bool $creating = true): array
    {
        $rules = [
            'supplier_id' => [$creating ? 'required' : 'sometimes', 'exists:suppliers,id'],
            'product_id' => [$creating ? 'required' : 'sometimes', 'exists:products,id'],
            'supplier_sku' => ['nullable', 'string', 'max:64'],
            'rate_per_piece' => [$creating ? 'required' : 'sometimes', 'numeric', 'gt:0'],
            'rate_per_packet' => ['nullable', 'numeric', 'min:0'],
            'rate_per_box' => ['nullable', 'numeric', 'min:0'],
            'pieces_per_packet' => [$creating ? 'required' : 'sometimes', 'integer', 'min:1'],
            'packets_per_box' => [$creating ? 'required' : 'sometimes', 'integer', 'min:1'],
            'min_order_qty' => ['nullable', 'integer', 'min:1'],
            'order_unit' => ['nullable', 'in:pcs,packets,boxes'],
            'lead_time_days' => ['nullable', 'integer', 'min:0'],
            'effective_date' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ];

        return $request->validate($rules);
    }

    protected function assertRateConsistency(array $data): void
    {
        $ppp = (int) ($data['pieces_per_packet'] ?? 0);
        $ppb = (int) ($data['packets_per_box'] ?? 0);
        $piece = (string) ($data['rate_per_piece'] ?? '0');

        if (! empty($data['rate_per_packet'])) {
            $expected = bcmul($piece, (string) $ppp, 4);
            if (bccomp((string) $data['rate_per_packet'], $expected, 4) !== 0) {
                throw ValidationException::withMessages([
                    'rate_per_packet' => "Rate per packet must equal rate_per_piece × pieces_per_packet ({$expected}).",
                ]);
            }
        }

        if (! empty($data['rate_per_box'])) {
            $expected = bcmul($piece, (string) ($ppp * $ppb), 4);
            if (bccomp((string) $data['rate_per_box'], $expected, 4) !== 0) {
                throw ValidationException::withMessages([
                    'rate_per_box' => "Rate per box must equal rate_per_piece × pieces_per_box ({$expected}).",
                ]);
            }
        }
    }
}
