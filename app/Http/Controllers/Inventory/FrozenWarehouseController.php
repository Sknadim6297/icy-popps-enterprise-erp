<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\FrozenZoneStock;
use App\Services\Inventory\FrozenWarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FrozenWarehouseController extends Controller
{
    public function __construct(
        protected FrozenWarehouseService $warehouse
    ) {}

    public function modulePayload(Request $request): JsonResponse
    {
        $this->authorize('viewAny', FrozenZoneStock::class);

        $payload = $this->warehouse->payload();
        $user = $request->user();

        return response()->json([
            ...$payload,
            'permissions' => [
                'view' => $user->can('viewAny', FrozenZoneStock::class),
                'dispatch_franchise' => $user->can('dispatchFranchise', FrozenZoneStock::class),
                'writeoff_melt' => $user->can('writeoffMelt', FrozenZoneStock::class),
                'reconcile' => $user->can('reconcile', FrozenZoneStock::class),
            ],
        ]);
    }

    public function dispatch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action_type' => ['required', 'in:FRANCHISE,MELT'],
            'frozen_zone_stock_id' => ['required', 'integer', 'exists:frozen_zone_stock,id'],
            'franchise_id' => ['nullable', 'integer', 'exists:franchises,id'],
            'qty_pcs' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        if ($data['action_type'] === 'FRANCHISE') {
            $this->authorize('dispatchFranchise', FrozenZoneStock::class);
            if (empty($data['franchise_id'])) {
                return response()->json(['message' => 'Target franchise outlet is required.'], 422);
            }
            $dispatch = $this->warehouse->dispatchFranchise($data, $request->user());
        } else {
            $this->authorize('writeoffMelt', FrozenZoneStock::class);
            $dispatch = $this->warehouse->writeoffMelt($data, $request->user());
        }

        return response()->json([
            'message' => 'Stock updated',
            'data' => [
                'dispatch_number' => $dispatch->dispatch_number,
                'action_type' => $dispatch->action_type,
                'qty_pcs' => (int) $dispatch->qty_pcs,
                'unit_cost' => (float) $dispatch->unit_cost,
                'total_cost' => round((int) $dispatch->qty_pcs * (float) $dispatch->unit_cost, 2),
                'zone' => $dispatch->zone_code,
                'live' => $dispatch->zoneStock?->livePcs(),
            ],
            'payload' => $this->warehouse->payload(),
        ]);
    }

    public function reconcile(Request $request): JsonResponse
    {
        $this->authorize('reconcile', FrozenZoneStock::class);

        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.id' => ['required', 'integer', 'exists:frozen_zone_stock,id'],
            'lines.*.physical_pcs' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        $result = $this->warehouse->reconcilePhysical(
            $data['lines'],
            $request->user(),
            $data['idempotency_key']
        );

        $message = ($result['replay'] ?? false)
            ? 'Reconcile already applied (idempotent replay).'
            : ($result['adjusted'] > 0
                ? "Reconciled {$result['adjusted']} SKU variance(s)."
                : 'Book stock matches physical count.');

        return response()->json([
            'message' => $message,
            'adjusted' => $result['adjusted'],
            'replay' => (bool) ($result['replay'] ?? false),
            'payload' => $this->warehouse->payload(),
        ]);
    }
}
