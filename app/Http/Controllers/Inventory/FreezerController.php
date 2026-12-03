<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\FreezingBatchStatus;
use App\Http\Controllers\Controller;
use App\Models\Freezer;
use App\Models\FreezingBatch;
use App\Models\FrozenZoneStock;
use App\Models\LiquidStockBatch;
use App\Services\Inventory\FreezingService;
use App\Services\Procurement\PackagingConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FreezerController extends Controller
{
    public function __construct(
        protected FreezingService $freezing,
        protected PackagingConverter $converter
    ) {}

    public function modulePayload(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Freezer::class);

        $freezers = Freezer::query()->where('is_active', true)->orderBy('id')->get()->map(function (Freezer $f) {
            // occupiedPcs = zone live + non-ready processing (combined once — do not add again in UI).
            $occupied = $this->freezing->occupiedPcs($f);
            $cap = max(0, (int) $f->capacity_pcs);
            $pct = $cap > 0 ? (int) round(($occupied / $cap) * 100) : 0;

            return [
                'id' => $f->id,
                'code' => $f->code,
                'dedicated' => $f->dedicated_sku_zone,
                'location' => $f->location,
                'capacity_pcs' => $cap,
                'capacity_boxes' => (int) $f->capacity_boxes,
                'occupied_pcs' => $occupied,
                'remaining_pcs' => max(0, $cap - $occupied),
                'occupancy_pct' => $pct,
                'temp_c' => (float) $f->temp_c,
                'maintenance' => $f->maintenance_note,
                'is_ambient' => $f->is_ambient,
            ];
        });

        $liquid = LiquidStockBatch::query()
            ->with('warehouse')
            ->where('status', 'available')
            ->where('available_pcs', '>', 0)
            ->where('is_family_pack', false)
            ->where(function ($q) {
                $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', now()->toDateString());
            })
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (LiquidStockBatch $b) => [
                'id' => $b->id,
                'flavour' => $b->flavor_name,
                'size' => $b->size_name,
                'batch' => $b->batch_code,
                'expiry' => optional($b->expiry_date)->format('Y-m-d'),
                'location' => $b->warehouse?->name,
                'pcs' => (int) $b->available_pcs,
                'rate' => (float) $b->cost_per_piece,
                'pieces_per_packet' => (int) $b->pieces_per_packet_snapshot,
                'packets_per_box' => (int) $b->packets_per_box_snapshot,
            ]);

        $familyLiquid = LiquidStockBatch::query()
            ->where('status', 'available')
            ->where('available_pcs', '>', 0)
            ->where(function ($q) {
                $q->where('is_family_pack', true)
                    ->orWhere('flavor_name', 'like', '%FAMILY PACK%');
            })
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (LiquidStockBatch $b) => [
                'id' => $b->id,
                'flavour' => $b->flavor_name,
                'size' => $b->size_name,
                'batch' => $b->batch_code,
                'pcs' => (int) $b->available_pcs,
            ]);

        $batches = FreezingBatch::query()
            ->with('freezer')
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (FreezingBatch $b) => [
                'id' => $b->id,
                'batch_number' => $b->batch_number,
                'freezer' => $b->freezer?->code,
                'freezer_id' => $b->freezer_id,
                'flavour' => $b->flavor_name,
                'size' => $b->size_name,
                'pcs' => (int) $b->qty_pcs,
                'ready_pcs' => (int) $b->ready_pcs,
                'loss_pcs' => (int) $b->loss_pcs,
                'window' => trim(($b->start_time ?? '').' - '.($b->end_time ?? '')),
                'status' => $b->status->value,
                'status_label' => $b->status->label(),
                'badge' => $b->status->badgeClass(),
            ]);

        $frozen = FrozenZoneStock::query()->get()->map(fn (FrozenZoneStock $z) => [
            'zone' => $z->zone_code,
            'flavour' => $z->flavor_name,
            'size' => $z->size_name,
            'live_pcs' => $z->livePcs(),
            'cost' => (float) $z->cost_per_piece,
        ]);

        $liquidPcs = (int) $liquid->sum('pcs');
        $frozenPcs = (int) $frozen->sum('live_pcs');
        $runningBatches = (int) $batches->filter(
            fn ($b) => ($b['status'] ?? '') !== FreezingBatchStatus::Ready->value
        )->count();

        return response()->json([
            'freezers' => $freezers,
            'liquid_batches' => $liquid,
            'family_pack_liquid' => $familyLiquid,
            'freezing_batches' => $batches,
            'frozen_zone_stock' => $frozen,
            'header' => [
                'liquid_pcs' => $liquidPcs,
                'frozen_pcs' => $frozenPcs,
                'running_batches' => $runningBatches,
                'frozen_boxes' => intdiv($frozenPcs, FreezingService::PCS_PER_BOX),
            ],
            'permissions' => [
                'create_freezer' => $request->user()->can('create', Freezer::class),
                'log_temp' => $request->user()->can('logTemp', Freezer::class),
                'start' => $request->user()->can('startBatch', Freezer::class),
                'complete' => $request->user()->can('completeBatch', Freezer::class),
                'unfreeze_route' => $request->user()->can('routeUnfreeze', Freezer::class),
            ],
            'note' => 'Freezing converts liquid to ready frozen stock (not manufacturing). 40ML→DEEP FREEZE 1, 80ML→DEEP FREEZE 2. Family Pack→UN-FREEZE. Thaw-back to liquid is not defined and is blocked.',
        ]);
    }

    public function storeFreezer(Request $request): JsonResponse
    {
        $this->authorize('create', Freezer::class);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', 'unique:freezers,code'],
            'dedicated_sku_zone' => ['required', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:160'],
            'capacity_boxes' => ['required', 'integer', 'min:1'],
            'temp_c' => ['required', 'numeric'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'maintenance_note' => ['nullable', 'string', 'max:255'],
        ]);

        $freezer = $this->freezing->registerFreezer($data, $request->user());

        return response()->json(['data' => $freezer], 201);
    }

    public function logTemp(Request $request, Freezer $freezer): JsonResponse
    {
        $this->authorize('logTemp', $freezer);
        $data = $request->validate([
            'temp_c' => ['required', 'numeric', 'between:-40,10'],
        ]);
        $freezer = $this->freezing->logTemp($freezer, $request->user(), (float) $data['temp_c']);

        return response()->json(['data' => $freezer]);
    }

    public function startBatch(Request $request): JsonResponse
    {
        $this->authorize('startBatch', Freezer::class);
        $data = $request->validate([
            'liquid_stock_batch_id' => ['required', 'exists:liquid_stock_batches,id'],
            'freezer_id' => ['required', 'exists:freezers,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'start_time' => ['required', 'string', 'max:8'],
            'end_time' => ['required', 'string', 'max:8'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'start_immediately' => ['sometimes', 'boolean'],
        ]);

        $batch = $this->freezing->createBatch($data, $request->user());

        return response()->json(['data' => $batch], 201);
    }

    public function advance(Request $request, FreezingBatch $freezingBatch): JsonResponse
    {
        $this->authorize('startBatch', Freezer::class);
        $batch = $this->freezing->advanceToInProcess($freezingBatch, $request->user());

        return response()->json(['data' => $batch]);
    }

    public function complete(Request $request, FreezingBatch $freezingBatch): JsonResponse
    {
        $this->authorize('completeBatch', Freezer::class);
        $data = $request->validate([
            'loss_pcs' => ['required', 'integer', 'min:0'],
        ]);
        $batch = $this->freezing->complete($freezingBatch, $request->user(), (int) $data['loss_pcs']);

        return response()->json(['data' => $batch]);
    }

    public function routeUnfreeze(Request $request): JsonResponse
    {
        $this->authorize('routeUnfreeze', Freezer::class);
        $data = $request->validate([
            'liquid_stock_batch_id' => ['required', 'exists:liquid_stock_batches,id'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);
        $liquid = LiquidStockBatch::query()->findOrFail($data['liquid_stock_batch_id']);
        $row = $this->freezing->routeFamilyPackToUnfreeze(
            $liquid,
            $request->user(),
            $data['quantity'] ?? null
        );

        return response()->json(['data' => $row]);
    }
}
