<?php

namespace App\Http\Controllers\Inventory;

use App\Models\Franchise;
use App\Services\Inventory\FranchisePartnerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FranchisePartnerController
{
    public function __construct(protected FranchisePartnerService $service) {}

    public function payload(Request $request): JsonResponse
    {
        $this->authorize($request, 'viewAny');
        return response()->json([
            ...$this->service->payload($request->only('franchise_id')),
            'permissions' => [
                'manage' => $request->user()->can('manage', Franchise::class),
                'transact' => $request->user()->can('transact', Franchise::class),
                'settle' => $request->user()->can('settle', Franchise::class),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($request, 'manage');
        $data = $this->validateFranchise($request);
        return response()->json(['message' => 'Franchise partner registered.', 'franchise' => $this->service->store($data, $request->user())], 201);
    }

    public function update(Request $request, Franchise $franchise): JsonResponse
    {
        $this->authorize($request, 'manage');
        return response()->json(['message' => 'Franchise partner updated.', 'franchise' => $this->service->update($franchise, $this->validateFranchise($request, $franchise))]);
    }

    public function deactivate(Request $request, Franchise $franchise): JsonResponse
    {
        $this->authorize($request, 'manage');
        $this->service->deactivate($franchise);
        return response()->json(['message' => 'Franchise partner deactivated.']);
    }

    public function sale(Request $request): JsonResponse
    {
        $this->authorize($request, 'transact');
        $data = $request->validate([
            'franchise_id' => ['required', 'integer', 'exists:franchises,id'], 'reported_on' => ['required', 'date'],
            'sold_pcs' => ['required', 'integer', 'min:1'], 'unit_sell_price' => ['required', 'numeric', 'min:0.01'],
            'revenue_model' => ['nullable', Rule::in(['PCT_TURNOVER', 'PER_PIECE', 'FIXED_FEE', 'CUSTOM_HYBRID'])],
            'rate_val' => ['nullable', 'numeric', 'min:0'], 'hybrid_base' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        return response()->json(['message' => 'Franchise sale recorded.', 'sale' => $this->service->sale($data, $request->user())], 201);
    }

    public function stockEvent(Request $request): JsonResponse
    {
        $this->authorize($request, 'transact');
        $data = $request->validate([
            'franchise_id' => ['required', 'integer', 'exists:franchises,id'], 'franchise_stock_layer_id' => ['required', 'integer', 'exists:franchise_stock_layers,id'],
            'event_type' => ['required', Rule::in(['RETURN', 'DAMAGE', 'MISSING'])], 'qty_pcs' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        return response()->json(['message' => 'Franchise stock event recorded.', 'event' => $this->service->stockEvent($data, $request->user())], 201);
    }

    public function settle(Request $request): JsonResponse
    {
        $this->authorize($request, 'settle');
        $data = $request->validate([
            'franchise_id' => ['required', 'integer', 'exists:franchises,id'], 'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', Rule::in(['CASH', 'UPI', 'BANK', 'CARD'])], 'payment_reference' => ['nullable', 'string', 'max:120'],
            'settled_on' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'max:64'],
        ]);
        return response()->json(['message' => 'Franchise settlement recorded.', 'settlement' => $this->service->settle($data, $request->user())], 201);
    }

    private function validateFranchise(Request $request, ?Franchise $franchise = null): array
    {
        return $request->validate([
            'code' => ['nullable', 'string', 'max:32', 'alpha_dash', Rule::unique('franchises', 'code')->ignore($franchise?->id)],
            'name' => ['required', 'string', 'max:160'], 'partner' => ['required', 'string', 'max:160'], 'kyc' => ['required', 'string', 'max:160'],
            'contact_email' => ['nullable', 'email', 'max:160'], 'contact_phone' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:255'],
            'agreement_number' => ['nullable', 'string', 'max:64'], 'agreement_start' => ['nullable', 'date'], 'valid_till' => ['required', 'date'],
            'payment_terms' => ['nullable', 'string', 'max:120'], 'revenue_model' => ['required', Rule::in(['PCT_TURNOVER', 'PER_PIECE', 'FIXED_FEE', 'CUSTOM_HYBRID'])],
            'rate_val' => ['required', 'numeric', 'min:0'], 'hybrid_base' => ['nullable', 'numeric', 'min:0'],
        ]);
    }

    private function authorize(Request $request, string $ability): void
    {
        abort_unless($request->user()->can($ability, Franchise::class), 403);
    }
}
