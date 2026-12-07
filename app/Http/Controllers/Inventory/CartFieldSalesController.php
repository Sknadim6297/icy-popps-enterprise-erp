<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Services\Inventory\CartFieldSalesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartFieldSalesController extends Controller
{
    public function __construct(
        protected CartFieldSalesService $carts
    ) {}

    public function modulePayload(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Cart::class);
        $cartId = $request->integer('cart_id') ?: null;
        $payload = $this->carts->payload($cartId ?: null);
        $user = $request->user();

        return response()->json([
            ...$payload,
            'permissions' => [
                'view' => $user->can('viewAny', Cart::class),
                'register' => $user->can('register', Cart::class),
                'allocate' => $user->can('allocate', Cart::class),
                'shift' => $user->can('openShift', Cart::class),
                'sale' => $user->can('sale', Cart::class),
                'price_override' => $user->can('overrideSalePrice', Cart::class),
                'return' => $user->can('returnStock', Cart::class),
                'loss' => $user->can('loss', Cart::class),
                'settle' => $user->can('settle', Cart::class),
                'correct_settlement' => $user->can('correctSettlement', Cart::class),
                'transfer' => $user->can('transfer', Cart::class),
            ],
        ]);
    }

    public function shiftDetail(int $shift): JsonResponse
    {
        $this->authorize('viewAny', Cart::class);

        return response()->json($this->carts->shiftDetail($shift));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('register', Cart::class);
        $data = $request->validate([
            'vid' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'operator_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'route_zone' => ['nullable', 'string', 'max:120'],
            'capacity_pcs' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);
        $cart = $this->carts->registerCart($data, $request->user());

        return response()->json([
            'message' => "Cart {$cart->vid} registered",
            'data' => ['id' => $cart->id, 'vid' => $cart->vid],
            'payload' => $this->carts->payload($cart->id),
        ], 201);
    }

    public function update(Request $request, Cart $cart): JsonResponse
    {
        $this->authorize('register', Cart::class);
        $data = $request->validate([
            'vid' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'operator_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'route_zone' => ['nullable', 'string', 'max:120'],
            'capacity_pcs' => ['nullable', 'integer', 'min:1'],
        ]);
        $cart = $this->carts->updateCart($cart, $data, $request->user());

        return response()->json([
            'message' => "Cart {$cart->vid} updated",
            'data' => ['id' => $cart->id, 'vid' => $cart->vid],
            'payload' => $this->carts->payload($cart->id),
        ]);
    }

    public function deactivate(Request $request, Cart $cart): JsonResponse
    {
        $this->authorize('register', Cart::class);
        $cart = $this->carts->deactivateCart($cart, $request->user());

        return response()->json([
            'message' => "Cart {$cart->vid} deactivated",
            'payload' => $this->carts->payload($cart->id),
        ]);
    }

    public function allocate(Request $request): JsonResponse
    {
        $this->authorize('allocate', Cart::class);
        $data = $request->validate([
            'cart_id' => ['required', 'integer', 'exists:carts,id'],
            'frozen_zone_stock_id' => ['required', 'integer', 'exists:frozen_zone_stock,id'],
            'qty_pcs' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $op = $this->carts->allocateFromWarehouse($data, $request->user());

        return response()->json([
            'message' => "Allocated {$op->qty_pcs} pcs to cart",
            'data' => ['id' => $op->id, 'operation_number' => $op->operation_number, 'qty_pcs' => $op->qty_pcs],
            'payload' => $this->carts->payload((int) $data['cart_id']),
        ]);
    }

    public function openShift(Request $request): JsonResponse
    {
        $this->authorize('openShift', Cart::class);
        $data = $request->validate([
            'cart_id' => ['required', 'integer', 'exists:carts,id'],
            'shift_date' => ['required', 'date'],
            'shift_type' => ['required', 'in:MORNING,EVENING'],
            'operator_name' => ['required', 'string', 'max:120'],
            'opening_cash' => ['nullable', 'numeric', 'min:0'],
            'route_zone' => ['nullable', 'string'],
            'dispatch_time' => ['nullable', 'string', 'max:8'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $shift = $this->carts->openShift($data, $request->user());

        return response()->json([
            'message' => "Shift {$shift->shift_number} opened",
            'data' => ['id' => $shift->id, 'shift_number' => $shift->shift_number],
            'payload' => $this->carts->payload((int) $data['cart_id']),
        ], 201);
    }

    public function sale(Request $request): JsonResponse
    {
        $this->authorize('sale', Cart::class);
        $data = $request->validate([
            'cart_id' => ['required', 'integer', 'exists:carts,id'],
            'cart_stock_layer_id' => ['required', 'integer', 'exists:cart_stock_layers,id'],
            'qty_pcs' => ['required', 'integer', 'min:1'],
            'unit_price' => ['required', 'numeric', 'min:0.01'],
            'payment_mode' => ['required', 'in:CASH,UPI,OTHER'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $sale = $this->carts->recordSale($data, $request->user());

        return response()->json([
            'message' => "Sale {$sale->sale_number} recorded",
            'data' => ['id' => $sale->id, 'sale_amount' => (float) $sale->sale_amount],
            'payload' => $this->carts->payload((int) $data['cart_id']),
        ]);
    }

    public function returnStock(Request $request): JsonResponse
    {
        $this->authorize('returnStock', Cart::class);
        $data = $request->validate([
            'cart_id' => ['required', 'integer', 'exists:carts,id'],
            'cart_stock_layer_id' => ['required', 'integer', 'exists:cart_stock_layers,id'],
            'qty_pcs' => ['required', 'integer', 'min:1'],
            'quality_ok' => ['required', 'boolean'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $op = $this->carts->returnToWarehouse($data, $request->user());

        return response()->json([
            'message' => "Returned {$op->qty_pcs} pcs to warehouse",
            'data' => ['id' => $op->id],
            'payload' => $this->carts->payload((int) $data['cart_id']),
        ]);
    }

    public function loss(Request $request): JsonResponse
    {
        $this->authorize('loss', Cart::class);
        $data = $request->validate([
            'cart_id' => ['required', 'integer', 'exists:carts,id'],
            'cart_stock_layer_id' => ['required', 'integer', 'exists:cart_stock_layers,id'],
            'qty_pcs' => ['required', 'integer', 'min:1'],
            'operation_type' => ['required', 'in:MELT,DAMAGE,MISSING'],
            'notes' => ['required_if:operation_type,MISSING', 'nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $op = $this->carts->writeoffLoss($data, $request->user());

        return response()->json([
            'message' => "{$op->operation_type} {$op->qty_pcs} pcs recorded",
            'data' => ['id' => $op->id, 'total_cost' => (float) $op->total_cost],
            'payload' => $this->carts->payload((int) $data['cart_id']),
        ]);
    }

    public function settle(Request $request): JsonResponse
    {
        $this->authorize('settle', Cart::class);
        $data = $request->validate([
            'cart_shift_id' => ['required', 'integer', 'exists:cart_shifts,id'],
            'cash_brought' => ['present'],
            'bank_credited' => ['present'],
            'physical_confirmed' => ['accepted'],
            'confirm_final_summary' => ['accepted'],
            'zero_collection_confirmed' => ['nullable', 'boolean'],
            'zero_collection_reason' => ['nullable', 'string', 'max:500'],
            'variance_reason' => ['nullable', 'string', 'max:500'],
            'physical_closing_pcs' => ['nullable', 'integer', 'min:0'],
            'physical_lines' => ['nullable', 'array'],
            'physical_lines.*.cart_stock_layer_id' => ['required_with:physical_lines', 'integer', 'exists:cart_stock_layers,id'],
            'physical_lines.*.physical_pcs' => ['required_with:physical_lines', 'integer', 'min:0'],
            'physical_lines.*.reason' => ['nullable', 'string', 'max:255'],
            'physical_lines.*.approved' => ['nullable', 'boolean'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $shift = $this->carts->settleShift($data, $request->user());

        return response()->json([
            'message' => "Shift {$shift->shift_number} settled. Cart reconciliation saved — GL journals deferred to Module 9; payroll not auto-posted.",
            'data' => [
                'id' => $shift->id,
                'cash_variance' => (float) $shift->cash_variance,
                'upi_variance' => (float) $shift->upi_variance,
                'total_variance' => (float) $shift->total_variance,
                'closing_stock_pcs' => (int) $shift->closing_stock_pcs,
                'expected_cash' => (float) $shift->cash_sale_amount,
                'expected_upi' => (float) $shift->upi_sale_amount,
                'actual_cash' => round((float) $shift->cash_brought - (float) $shift->opening_cash, 2),
                'actual_upi' => (float) $shift->bank_credited,
            ],
            'payload' => $this->carts->payload((int) $shift->cart_id),
        ]);
    }

    public function correctSettlement(Request $request): JsonResponse
    {
        $this->authorize('correctSettlement', Cart::class);
        $data = $request->validate([
            'cart_shift_id' => ['required', 'integer', 'exists:cart_shifts,id'],
            'corrected_cash_brought' => ['present'],
            'corrected_bank_credited' => ['present'],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'zero_collection_confirmed' => ['nullable', 'boolean'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $correction = $this->carts->correctSettlement($data, $request->user());
        $shift = $correction->shift()->firstOrFail();
        $detail = $this->carts->shiftDetail((int) $shift->id);
        $historical = $detail['shift'];

        return response()->json([
            'message' => "Settlement correction {$correction->correction_number} saved. Inventory unchanged; GL/payroll deferred.",
            'data' => [
                'correction_number' => $correction->correction_number,
                'original_cash_brought' => (float) ($historical['original_cash_brought'] ?? $correction->original_cash_brought),
                'original_bank_credited' => (float) ($historical['original_bank_credited'] ?? $correction->original_bank_credited),
                'original_cash_variance' => (float) ($historical['original_cash_variance'] ?? $correction->original_cash_variance),
                'original_upi_variance' => (float) ($historical['original_upi_variance'] ?? $correction->original_upi_variance),
                'original_total_variance' => (float) ($historical['original_total_variance'] ?? $correction->original_total_variance),
                'corrected_cash_brought' => (float) $correction->corrected_cash_brought,
                'corrected_bank_credited' => (float) $correction->corrected_bank_credited,
                'corrected_cash_variance' => (float) $correction->corrected_cash_variance,
                'corrected_upi_variance' => (float) $correction->corrected_upi_variance,
                'corrected_total_variance' => (float) $correction->corrected_total_variance,
            ],
            'payload' => $this->carts->payload((int) $shift->cart_id),
            'detail' => $detail,
        ]);
    }

    public function transfer(Request $request): JsonResponse
    {
        $this->authorize('transfer', Cart::class);
        $data = $request->validate([
            'cart_id' => ['required', 'integer', 'exists:carts,id'],
            'destination_cart_id' => ['required', 'integer', 'exists:carts,id'],
            'cart_stock_layer_id' => ['required', 'integer', 'exists:cart_stock_layers,id'],
            'qty_pcs' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        $op = $this->carts->transferBetweenCarts($data, $request->user());

        return response()->json([
            'message' => "Transferred {$op->qty_pcs} pcs",
            'data' => ['id' => $op->id],
            'payload' => $this->carts->payload((int) $data['cart_id']),
        ]);
    }
}
