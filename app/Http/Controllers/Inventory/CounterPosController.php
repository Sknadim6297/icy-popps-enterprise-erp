<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Counter;
use App\Models\PosSale;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\CounterPosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CounterPosController extends Controller
{
    public function __construct(protected CounterPosService $pos) {}

    public function payload(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Counter::class);
        $data = $this->pos->payload($request->only(['counter_id', 'from', 'to', 'payment_method', 'status', 'search', 'page']));
        $user = $request->user();

        return response()->json([
            ...$data,
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'permissions' => [
                'manage' => $user->can('manage', Counter::class),
                'sell' => $user->can('sell', Counter::class),
                'close_shift' => $user->can('closeShift', Counter::class),
                'approve_discount' => $user->can('approveDiscount', Counter::class),
                'return' => $user->can('returnSale', Counter::class),
            ],
        ]);
    }

    public function storeCounter(Request $request): JsonResponse
    {
        $this->authorize('manage', Counter::class);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:counters,code'],
            'name' => ['required', 'string', 'max:120'],
            'operator_name' => ['required', 'string', 'max:120'],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'location' => ['nullable', 'string', 'max:180'],
        ]);
        $counter = $this->pos->storeCounter($data, $request->user());

        return response()->json(['message' => 'Counter registered.', 'counter' => $counter], 201);
    }

    public function updateCounter(Request $request, Counter $counter): JsonResponse
    {
        $this->authorize('manage', Counter::class);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('counters', 'code')->ignore($counter->id)],
            'name' => ['required', 'string', 'max:120'],
            'operator_name' => ['required', 'string', 'max:120'],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'location' => ['nullable', 'string', 'max:180'],
        ]);

        return response()->json(['message' => 'Counter updated.', 'counter' => $this->pos->updateCounter($counter, $data, $request->user())]);
    }

    public function deactivateCounter(Counter $counter): JsonResponse
    {
        $this->authorize('manage', Counter::class);
        $this->pos->deactivateCounter($counter);

        return response()->json(['message' => 'Counter deactivated.']);
    }

    public function activateCounter(Counter $counter): JsonResponse
    {
        $this->authorize('manage', Counter::class);

        return response()->json(['message' => 'Counter activated.', 'counter' => $this->pos->activateCounter($counter)]);
    }

    public function openShift(Request $request): JsonResponse
    {
        $this->authorize('sell', Counter::class);
        $data = $request->validate([
            'counter_id' => ['required', 'integer', 'exists:counters,id'],
            'operator_name' => ['required', 'string', 'max:120'],
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $shift = $this->pos->openShift($data, $request->user());

        return response()->json(['message' => 'Register shift opened.', 'shift' => $shift], 201);
    }

    public function closeShift(Request $request): JsonResponse
    {
        $this->authorize('closeShift', Counter::class);
        $data = $request->validate([
            'shift_id' => ['required', 'integer', 'exists:pos_counter_shifts,id'],
            'cash_counted' => ['present', 'numeric', 'min:0'],
            'upi_counted' => ['present', 'numeric', 'min:0'],
            'card_counted' => ['present', 'numeric', 'min:0'],
            'variance_reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $shift = $this->pos->closeShift($data, $request->user());

        return response()->json(['message' => 'Register shift closed.', 'shift' => $shift]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $this->authorize('sell', Counter::class);
        $data = $request->validate([
            'counter_id' => ['required', 'integer', 'exists:counters,id'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.frozen_zone_stock_id' => ['required', 'integer', 'exists:frozen_zone_stock,id'],
            'items.*.unit_code' => ['required', 'in:PIECE,PACKET,BOX'],
            'items.*.quantity_units' => ['required', 'integer', 'min:1'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'payment_method' => ['required', 'in:CASH,UPI,CARD'],
            'amount_received' => ['present', 'numeric', 'min:0'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        try {
            $sale = $this->pos->checkout($data, $request->user());
        } catch (QueryException $exception) {
            report($exception);
            return response()->json([
                'message' => 'Checkout could not be completed. No invoice or stock change was saved. Retry the same bill, or contact an administrator if this continues.',
            ], 503);
        }

        return response()->json([
            'message' => "Invoice {$sale->invoice_number} completed.",
            'sale' => $this->pos->saleDetail($sale),
        ], 201);
    }

    public function approveDiscount(PosSale $sale, Request $request): JsonResponse
    {
        $this->authorize('approveDiscount', Counter::class);

        return response()->json([
            'message' => 'Discount approved.',
            'sale' => $this->pos->saleDetail($this->pos->approveDiscount($sale, $request->user())),
        ]);
    }

    public function showSale(PosSale $sale): JsonResponse
    {
        $this->authorize('viewAny', Counter::class);

        return response()->json(['sale' => $this->pos->saleDetail($sale)]);
    }

    public function returnSale(PosSale $sale, Request $request): JsonResponse
    {
        $this->authorize('returnSale', Counter::class);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'refund_method' => ['required', 'in:CASH,UPI,CARD'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'exists:pos_sale_items,id'],
            'items.*.sale_allocation_id' => ['required', 'integer', 'exists:pos_sale_allocations,id'],
            'items.*.qty_pcs' => ['required', 'integer', 'min:1'],
            'items.*.quality_approved' => ['required', 'boolean'],
        ]);
        $return = $this->pos->returnSale($sale, $data, $request->user());

        return response()->json(['message' => "Refund {$return->return_number} recorded.", 'return' => $return]);
    }

    public function printInvoice(PosSale $sale): View
    {
        $this->authorize('viewAny', Counter::class);
        $company = Company::query()->where('is_active', true)->orderBy('id')->first();

        return view('modules.pos-invoice', [
            'sale' => $this->pos->saleDetail($sale),
            'businessName' => $company?->name ?? config('app.name'),
        ]);
    }
}