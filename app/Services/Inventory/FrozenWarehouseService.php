<?php

namespace App\Services\Inventory;

use App\Enums\FreezingBatchStatus;
use App\Models\Franchise;
use App\Models\FranchiseStockLayer;
use App\Models\CartStockLayer;
use App\Models\CartStockOperation;
use App\Models\Freezer;
use App\Models\FreezingBatch;
use App\Models\FrozenDispatch;
use App\Models\FrozenZoneStock;
use App\Models\LiquidStockBatch;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuditLogger;
use App\Services\Accounting\AccountingPostingService;
use App\Services\Procurement\PackagingConverter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FrozenWarehouseService
{
    public function __construct(
        protected PackagingConverter $converter,
        protected AuditLogger $audit,
        protected AccountingPostingService $accounting
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $rows = FrozenZoneStock::query()
            ->with('lastFreezingBatch')
            ->orderBy('zone_code')
            ->orderBy('flavor_name')
            ->get();

        $zones = $rows->map(fn (FrozenZoneStock $z) => $this->serializeZone($z))->values()->all();

        $df1 = $rows->where('zone_code', 'DEEP FREEZE 1')->sum(fn (FrozenZoneStock $z) => $z->livePcs());
        $df2 = $rows->where('zone_code', 'DEEP FREEZE 2')->sum(fn (FrozenZoneStock $z) => $z->livePcs());
        $unf = $rows->where('zone_code', 'UN-FREEZE')->sum(fn (FrozenZoneStock $z) => $z->livePcs());
        $total = (int) $df1 + (int) $df2 + (int) $unf;

        $valuation = round(collect($zones)->sum(fn (array $z) => (float) $z['valuation']), 2);

        $df1Break = $this->converter->breakdown((int) $df1);
        $df2Break = $this->converter->breakdown((int) $df2);
        $totalBreak = $this->converter->breakdown($total);

        $franchises = Franchise::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(fn (Franchise $f) => [
                'id' => $f->id,
                'code' => $f->code,
                'name' => $f->name,
                'partner' => $f->partner,
                'stock_pcs' => (int) $f->stock_pcs,
                'turnover' => (float) $f->turnover,
                'receivable' => (float) $f->receivable,
                'label' => "{$f->code} — {$f->name} ({$f->partner})",
            ])
            ->values()
            ->all();

        $liquidPcs = (int) LiquidStockBatch::query()
            ->where('status', 'available')
            ->where('available_pcs', '>', 0)
            ->where('is_family_pack', false)
            ->sum('available_pcs');

        $running = (int) FreezingBatch::query()
            ->where('status', '!=', FreezingBatchStatus::Ready->value)
            ->count();

        $wastage = $this->wastageTotals();

        $movements = StockMovement::query()
            ->whereIn('type', ['frozen_franchise_out', 'frozen_melt_writeoff', 'frozen_phys_adjust', 'freeze_ready_in'])
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (StockMovement $m) => [
                'number' => $m->movement_number,
                'type' => $m->type,
                'qty_pcs' => (int) $m->qty_pcs,
                'unit_cost' => (float) $m->unit_cost,
                'total_cost' => (float) $m->total_cost,
                'notes' => $m->notes,
                'at' => optional($m->created_at)->toDateTimeString(),
            ])
            ->values()
            ->all();

        $skuDf1 = $rows->where('zone_code', 'DEEP FREEZE 1')->count();
        $skuDf2 = $rows->where('zone_code', 'DEEP FREEZE 2')->count();
        $skuUnf = $rows->where('zone_code', 'UN-FREEZE')->count();

        return [
            'zones' => $zones,
            'kpis' => [
                'df1_pcs' => (int) $df1,
                'df1_sub' => $df1Break['pkts_text'].' • '.$df1Break['boxes_text'],
                'df1_badge' => '40 ML Zone',
                'df2_pcs' => (int) $df2,
                'df2_sub' => $df2Break['pkts_text'].' • '.$df2Break['boxes_text'],
                'df2_badge' => '80 ML Zone',
                'unf_packs' => (int) $unf,
                'unf_badge' => 'Ambient',
                'total_units' => $total,
                'total_packets' => (int) ($totalBreak['packets'] ?? intdiv($total, 36)),
                'total_boxes' => intdiv($total, FreezingService::PCS_PER_BOX),
                'valuation' => $valuation,
                'valuation_text' => '₹'.number_format($valuation, 2, '.', ','),
            ],
            'franchises' => $franchises,
            'total_live_pcs' => $total,
            'sidebar_boxes' => intdiv($total, FreezingService::PCS_PER_BOX),
            'wastage' => $wastage,
            'movements' => $movements,
            'header' => [
                'liquid_pcs' => $liquidPcs,
                'frozen_pcs' => $total,
                'running_batches' => $running,
                'frozen_boxes' => intdiv($total, FreezingService::PCS_PER_BOX),
            ],
            'sku_count' => count($zones),
            'sku_counts' => [
                'ALL' => count($zones),
                'DEEP FREEZE 1' => $skuDf1,
                'DEEP FREEZE 2' => $skuDf2,
                'UN-FREEZE' => $skuUnf,
            ],
            'note' => 'Dispatch to Cart navigates to Module 6 (stock posting deferred). Valuation uses FEFO layer historical cost, not MRP.',
        ];
    }

    /**
     * @return array{pcs:int,value:float}
     */
    public function wastageTotals(): array
    {
        $grnRows = DB::table('grn_receipts')
            ->where('status', 'posted')
            ->selectRaw('COALESCE(SUM(damaged_pcs), 0) as pcs, COALESCE(SUM(damaged_pcs * unit_rate_snapshot), 0) as value')
            ->first();

        $freezeRows = DB::table('freezing_batches')
            ->where('status', 'ready')
            ->selectRaw('COALESCE(SUM(loss_pcs), 0) as pcs, COALESCE(SUM(loss_pcs * unit_cost), 0) as value')
            ->first();

        $meltRows = DB::table('frozen_dispatches')
            ->where('action_type', 'MELT')
            ->selectRaw('COALESCE(SUM(qty_pcs), 0) as pcs, COALESCE(SUM(qty_pcs * unit_cost), 0) as value')
            ->first();

        $pcs = (int) ($grnRows->pcs ?? 0) + (int) ($freezeRows->pcs ?? 0) + (int) ($meltRows->pcs ?? 0);
        $value = (float) ($grnRows->value ?? 0) + (float) ($freezeRows->value ?? 0) + (float) ($meltRows->value ?? 0);

        return ['pcs' => $pcs, 'value' => round($value, 2)];
    }

    public function dispatchFranchise(array $data, User $user): FrozenDispatch
    {
        return $this->dispatch('FRANCHISE', $data, $user);
    }

    public function writeoffMelt(array $data, User $user): FrozenDispatch
    {
        return $this->dispatch('MELT', $data, $user);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function dispatch(string $action, array $data, User $user): FrozenDispatch
    {
        $qty = (int) ($data['qty_pcs'] ?? 0);
        if ($qty < 1) {
            throw ValidationException::withMessages(['qty_pcs' => 'Quantity must be at least 1 pcs.']);
        }

        $key = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : '';
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }

        try {
            return DB::transaction(function () use ($action, $data, $user, $qty, $key) {
                $existing = FrozenDispatch::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertDispatchPayloadMatch($existing, $action, $data, $qty);

                    return $existing->load(['franchise', 'zoneStock']);
                }

                $zone = FrozenZoneStock::query()->whereKey($data['frozen_zone_stock_id'])->lockForUpdate()->firstOrFail();

                $live = $zone->livePcs();
                if ($qty > $live) {
                    throw ValidationException::withMessages(['qty_pcs' => "Insufficient live stock. Available: {$live} pcs."]);
                }

                $allowExpired = $action === 'MELT';
                $allocation = $this->allocateFromRemainingLayers($zone, $qty, $allowExpired);
                if ($allocation['qty'] < $qty) {
                    $msg = $allowExpired
                        ? "Insufficient live stock. Available: {$live} pcs."
                        : 'Expired or insufficient non-expired frozen stock cannot enter normal distribution.';
                    throw ValidationException::withMessages(['frozen_zone_stock_id' => $msg]);
                }

                $franchise = null;
                if ($action === 'FRANCHISE') {
                    $franchise = Franchise::query()->whereKey($data['franchise_id'])->lockForUpdate()->firstOrFail();
                    if (! $franchise->is_active) {
                        throw ValidationException::withMessages(['franchise_id' => 'Franchise outlet is inactive.']);
                    }
                }

                $warehouseId = null;
                foreach ($allocation['lines'] as $layer) {
                    $layerWarehouseId = $this->resolveAllocatedWarehouse($zone, $layer);
                    if ($warehouseId !== null && $warehouseId !== $layerWarehouseId) {
                        throw ValidationException::withMessages(['frozen_zone_stock_id' => 'Allocated frozen batches belong to different warehouses. No stock was changed.']);
                    }
                    $warehouseId = $layerWarehouseId;
                }

                $zone->net_dispatch_pcs = (int) $zone->net_dispatch_pcs + $qty;
                $zone->save();

                if ($franchise) {
                    $franchise->stock_pcs = (int) $franchise->stock_pcs + $qty;
                    $franchise->save();
                }

                $unitCost = $allocation['unit_cost'];
                $allocNote = $allocation['note'];
                $prefix = $action === 'FRANCHISE' ? 'FRN' : 'MLT';
                $baseNote = $action === 'FRANCHISE'
                    ? "Allocated to {$franchise->code} {$franchise->name}"
                    : 'Melted / damaged / expired write-off';

                $dispatch = FrozenDispatch::query()->create([
                    'dispatch_number' => $this->nextDispatchNumber($prefix),
                    'action_type' => $action,
                    'frozen_zone_stock_id' => $zone->id,
                    'zone_code' => $zone->zone_code,
                    'product_id' => $zone->product_id,
                    'flavor_name' => $zone->flavor_name,
                    'size_name' => $zone->size_name,
                    'qty_pcs' => $qty,
                    'unit_cost' => $unitCost,
                    'mrp' => $zone->mrp,
                    'franchise_id' => $franchise?->id,
                    'created_by' => $user->id,
                    'idempotency_key' => $key,
                    'notes' => $baseNote.' | '.$allocNote,
                ]);

                if ($franchise) {
                    foreach ($allocation['lines'] as $layer) {
                        $batch = FreezingBatch::query()
                            ->where('batch_number', $layer['batch_number'])
                            ->where('product_id', $zone->product_id)
                            ->whereHas('freezer', fn ($q) => $q->where('code', $zone->zone_code))
                            ->first();
                        FranchiseStockLayer::query()->create([
                            'franchise_id' => $franchise->id, 'frozen_dispatch_id' => $dispatch->id,
                            'product_id' => $zone->product_id, 'freezing_batch_id' => $batch?->id,
                            'zone_code' => $zone->zone_code, 'batch_number' => $layer['batch_number'],
                            'source_batch_code' => $batch?->source_batch_code, 'expiry_date' => $layer['expiry'],
                            'unit_cost' => $layer['unit_cost'], 'received_pcs' => $layer['qty'], 'available_pcs' => $layer['qty'],
                        ]);
                    }
                }

                $this->recordMovement(
                    $action === 'FRANCHISE' ? 'frozen_franchise_out' : 'frozen_melt_writeoff',
                    $zone,
                    -$qty,
                    $dispatch,
                    $user,
                    $dispatch->notes,
                    $unitCost,
                    $warehouseId
                );

                $this->syncZoneWeightedCost($zone);
                $zone->save();

                $this->audit->log(
                    $action === 'FRANCHISE' ? 'frozen.franchise_dispatch' : 'frozen.melt_writeoff',
                    $action === 'FRANCHISE'
                        ? "Allocated {$qty} pcs ({$zone->flavor_name} {$zone->size_name}) from {$zone->zone_code} to {$franchise->code} ({$allocNote})"
                        : "Wrote off {$qty} melted/expired pcs ({$zone->flavor_name}) from {$zone->zone_code} ({$allocNote})",
                    $dispatch,
                    'frozen-warehouse'
                );

                return $dispatch->fresh(['franchise', 'zoneStock']);
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = FrozenDispatch::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                $this->assertDispatchPayloadMatch($existing, $action, $data, $qty);

                return $existing->load(['franchise', 'zoneStock']);
            }
            throw $e;
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            throw ValidationException::withMessages(['frozen_zone_stock_id' => 'Frozen stock warehouse ownership could not be verified. No stock was changed.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function assertDispatchPayloadMatch(FrozenDispatch $existing, string $action, array $data, int $qty): void
    {
        $mismatches = [];
        if ($existing->action_type !== $action) {
            $mismatches[] = 'action_type';
        }
        if ((int) $existing->frozen_zone_stock_id !== (int) $data['frozen_zone_stock_id']) {
            $mismatches[] = 'frozen_zone_stock_id';
        }
        if ((int) $existing->qty_pcs !== $qty) {
            $mismatches[] = 'qty_pcs';
        }
        if ($action === 'FRANCHISE' && (int) $existing->franchise_id !== (int) ($data['franchise_id'] ?? 0)) {
            $mismatches[] = 'franchise_id';
        }
        if ($mismatches !== []) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key already used with a different payload ('.implode(', ', $mismatches).').',
            ]);
        }
    }

    /**
     * @param  array<int, array{id:int, physical_pcs:int}>  $lines
     * @return array{adjusted:int, dispatches: array<int, FrozenDispatch>, replay:bool}
     */
    public function reconcilePhysical(array $lines, User $user, ?string $idempotencyKey = null): array
    {
        $key = $idempotencyKey !== null ? trim($idempotencyKey) : '';
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'No zone lines provided.']);
        }

        $payloadHash = hash('sha256', json_encode(array_values($lines)));

        try {
            return DB::transaction(function () use ($lines, $user, $key, $payloadHash) {
                $existing = FrozenDispatch::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    if (! str_contains((string) $existing->notes, 'idem_hash:'.$payloadHash)) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'Idempotency key already used with a different payload.',
                        ]);
                    }

                    return ['adjusted' => 0, 'dispatches' => [$existing], 'replay' => true];
                }

                $adjusted = 0;
                $dispatches = [];
                $keyAssigned = false;

                foreach ($lines as $line) {
                    $zone = FrozenZoneStock::query()->whereKey($line['id'])->lockForUpdate()->first();
                    if (! $zone) {
                        continue;
                    }

                    $physical = max(0, (int) ($line['physical_pcs'] ?? 0));
                    $live = $zone->livePcs();
                    $diff = $physical - $live;
                    if ($diff === 0) {
                        continue;
                    }

                    if ($diff > 0) {
                        throw ValidationException::withMessages(['lines' => 'Positive stock adjustments require approved valuation and counter-account policy.']);
                    }

                    $layersBefore = $this->remainingLayers($zone);
                    if (array_sum(array_column($layersBefore, 'remaining_pcs')) !== $live) {
                        throw ValidationException::withMessages(['lines' => 'Frozen stock layer quantities must reconcile before posting a shortage.']);
                    }
                    $layersAfter = $layersBefore;
                    $this->consumeLayersInPlace($layersAfter, -$diff, allowExpired: true, expiredFirst: false);
                    $cost = '0.0000';
                    foreach ($layersBefore as $index => $layer) {
                        $removed = $layer['remaining_pcs'] - $layersAfter[$index]['remaining_pcs'];
                        if ($removed === 0) continue;
                        $rate = $this->accounting->recognizedStockLayerCost($layer['batch_id']);
                        $cost = bcadd($cost, bcmul($rate, (string) $removed, 4), 4);
                    }
                    $loss = $this->accounting->amountForUnits($cost, 1);
                    if ($loss === '0.00') {
                        throw ValidationException::withMessages(['lines' => 'Frozen shortage requires a positive inventory value.']);
                    }
                    $unitCost = (float) bcdiv($cost, (string) -$diff, 4);

                    // Layer replay consumes the movement; keep the opening quantity intact.
                    $zone->net_dispatch_pcs = (int) $zone->net_dispatch_pcs - $diff;
                    $zone->save();

                    $dispatch = FrozenDispatch::query()->create([
                        'dispatch_number' => $this->nextDispatchNumber('REC'),
                        'action_type' => 'RECONCILE',
                        'frozen_zone_stock_id' => $zone->id,
                        'zone_code' => $zone->zone_code,
                        'product_id' => $zone->product_id,
                        'flavor_name' => $zone->flavor_name,
                        'size_name' => $zone->size_name,
                        'qty_pcs' => abs($diff),
                        'unit_cost' => $unitCost,
                        'mrp' => $zone->mrp,
                        'franchise_id' => null,
                        'created_by' => $user->id,
                        'idempotency_key' => $keyAssigned ? null : $key,
                        'notes' => "Physical reconcile: system {$live} → physical {$physical} (Δ {$diff}) | idem_hash:{$payloadHash}",
                    ]);
                    $keyAssigned = true;

                    $this->recordMovement(
                        'frozen_phys_adjust',
                        $zone,
                        $diff,
                        $dispatch,
                        $user,
                        $dispatch->notes,
                        $unitCost,
                        $this->resolveZoneWarehouse($zone),
                        $loss
                    );

                    $this->accounting->post([
                        'entry_date' => now()->toDateString(), 'source_type' => FrozenDispatch::class, 'source_id' => $dispatch->id,
                        'source_key' => 'frozen-shortage:'.$dispatch->id, 'narration' => 'Frozen shortage '.$dispatch->dispatch_number,
                        'lines' => [
                            ['account_code' => '5020', 'debit' => $loss, 'credit' => '0'],
                            ['account_code' => '1200', 'debit' => '0', 'credit' => $loss],
                        ],
                    ], $user);

                    $this->syncZoneWeightedCost($zone);
                    $zone->save();
                    $layersAfter = $this->remainingLayers($zone);
                    $trace = $this->formatLayersNote($layersAfter);
                    $dispatch->notes = "Physical reconcile: system {$live} → physical {$physical} (Δ {$diff}) | remaining layers: {$trace} | idem_hash:{$payloadHash}";
                    $dispatch->save();

                    $this->audit->log('frozen.reconcile', $dispatch->notes, $dispatch, 'frozen-warehouse');

                    $adjusted++;
                    $dispatches[] = $dispatch;
                }

                if (! $keyAssigned) {
                    $zone = FrozenZoneStock::query()->whereKey($lines[0]['id'])->lockForUpdate()->firstOrFail();
                    $marker = FrozenDispatch::query()->create([
                        'dispatch_number' => $this->nextDispatchNumber('REC'),
                        'action_type' => 'RECONCILE',
                        'frozen_zone_stock_id' => $zone->id,
                        'zone_code' => $zone->zone_code,
                        'product_id' => $zone->product_id,
                        'flavor_name' => $zone->flavor_name,
                        'size_name' => $zone->size_name,
                        'qty_pcs' => 0,
                        'unit_cost' => $zone->cost_per_piece,
                        'mrp' => $zone->mrp,
                        'franchise_id' => null,
                        'created_by' => $user->id,
                        'idempotency_key' => $key,
                        'notes' => "Physical reconcile: zero variance (no stock movement) | idem_hash:{$payloadHash}",
                    ]);
                    $dispatches[] = $marker;
                }

                return ['adjusted' => $adjusted, 'dispatches' => $dispatches, 'replay' => false];
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = FrozenDispatch::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                if (! str_contains((string) $existing->notes, 'idem_hash:'.$payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key already used with a different payload.']);
                }
                return ['adjusted' => 0, 'dispatches' => [$existing], 'replay' => true];
            }
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeZone(FrozenZoneStock $z): array
    {
        $live = $z->livePcs();
        $ppp = max(1, (int) $z->pieces_per_packet_snapshot);
        $ppb = max(1, (int) $z->packets_per_box_snapshot);
        $break = $this->converter->breakdown($live, $ppp, $ppb);
        $isUnfreeze = $z->zone_code === 'UN-FREEZE';

        $layers = $this->remainingLayers($z);
        $valuation = round(array_sum(array_map(
            fn (array $l) => $l['remaining_pcs'] * $l['unit_cost'],
            $layers
        )), 2);
        $weightedCost = $this->weightedUnitCost($layers) ?? (float) $z->cost_per_piece;

        $batchRows = $this->readyBatches($z);
        $earliestOpen = collect($layers)
            ->filter(fn (array $l) => $l['expiry'] !== null)
            ->sortBy('expiry')
            ->first();
        $expiry = $earliestOpen['expiry'] ?? null;

        $distributable = array_sum(array_map(
            fn (array $l) => $l['expired'] ? 0 : $l['remaining_pcs'],
            $layers
        ));
        $expiredPcs = array_sum(array_map(
            fn (array $l) => $l['expired'] ? $l['remaining_pcs'] : 0,
            $layers
        ));

        return [
            'id' => $z->id,
            'zone' => $z->zone_code,
            'flavour' => $z->flavor_name,
            'size' => $z->size_name,
            'existing' => (int) $z->existing_pcs,
            'added' => (int) $z->added_pcs,
            'netSale' => (int) $z->net_dispatch_pcs,
            'live' => $live,
            'mrp' => (float) $z->mrp,
            'cost_per_piece' => $weightedCost,
            'valuation' => $valuation,
            'pkts_text' => $isUnfreeze ? '—' : $break['pkts_text'],
            'boxes_text' => $isUnfreeze ? '—' : $break['boxes_text'],
            'product_id' => $z->product_id,
            'expiry' => $expiry,
            'source_batch' => $batchRows->pluck('source_batch_code')->filter()->unique()->values()->all(),
            'freezing_batches' => collect($layers)->map(fn (array $l) => [
                'id' => $l['batch_id'],
                'batch_number' => $l['batch_number'],
                'ready_pcs' => $l['original_pcs'],
                'remaining_pcs' => $l['remaining_pcs'],
                'loss_pcs' => $l['loss_pcs'],
                'expiry' => $l['expiry'],
                'unit_cost' => $l['unit_cost'],
                'source_batch_code' => $l['source_batch_code'],
                'expired' => $l['expired'],
            ])->values()->all(),
            'distributable_pcs' => (int) $distributable,
            'expired_pcs' => (int) $expiredPcs,
            'expired' => $expiredPcs > 0 && $distributable === 0,
            'has_expired_layers' => $expiredPcs > 0,
        ];
    }

    /**
     * Remaining inventory layers. Consumption is replayed from Mod5 movements so franchise
     * (non-expired FEFO) and melt (expired-first) attribution stay correct — not last_freezing_batch_id.
     *
     * @return array<int, array{
     *   batch_id:?int,
     *   batch_number:string,
     *   original_pcs:int,
     *   remaining_pcs:int,
     *   loss_pcs:int,
     *   unit_cost:float,
     *   expiry:?string,
     *   expired:bool,
     *   source_batch_code:?string
     * }>
     */
    public function remainingLayers(FrozenZoneStock $zone): array
    {
        $layers = $this->initialLayers($zone);

        $dispatchIds = FrozenDispatch::query()->where('frozen_zone_stock_id', $zone->id)->pluck('id');
        $cartOperationIds = CartStockOperation::query()->where('frozen_zone_stock_id', $zone->id)->where('operation_type', 'RETURN')->pluck('id');
        $movements = StockMovement::query()
            ->where(function ($query) use ($dispatchIds, $cartOperationIds) {
                $query->where(function ($dispatches) use ($dispatchIds) {
                    $dispatches->where('reference_type', FrozenDispatch::class)
                        ->whereIn('reference_id', $dispatchIds)
                        ->whereIn('type', ['frozen_franchise_out', 'frozen_melt_writeoff', 'frozen_phys_adjust', 'frozen_cart_out', 'frozen_pos_out', 'frozen_pos_return', 'frozen_franchise_return']);
                })->orWhere(function ($returns) use ($cartOperationIds) {
                    $returns->where('reference_type', CartStockOperation::class)
                        ->whereIn('reference_id', $cartOperationIds)
                        ->where('type', 'cart_return_to_frozen');
                });
            })
            ->with('reference')
            ->orderBy('id')
            ->get();

        foreach ($movements as $movement) {
            $qty = (int) $movement->qty_pcs;
            if (in_array($movement->type, ['frozen_franchise_out', 'frozen_cart_out', 'frozen_pos_out'], true)) {
                $this->consumeLayersInPlace($layers, abs($qty), allowExpired: false, expiredFirst: false);
            } elseif ($movement->type === 'frozen_melt_writeoff') {
                $this->consumeLayersInPlace($layers, abs($qty), allowExpired: true, expiredFirst: true);
            } elseif ($movement->type === 'frozen_phys_adjust') {
                if ($qty < 0) {
                    $this->consumeLayersInPlace($layers, abs($qty), allowExpired: true, expiredFirst: false);
                } elseif ($qty > 0) {
                    $layers[] = [
                        'batch_id' => null,
                        'batch_number' => 'EXISTING',
                        'original_pcs' => $qty,
                        'remaining_pcs' => $qty,
                        'loss_pcs' => 0,
                        'unit_cost' => (float) $movement->unit_cost,
                        'expiry' => null,
                        'expired' => false,
                        'source_batch_code' => null,
                    ];
                }
            } elseif (in_array($movement->type, ['frozen_pos_return', 'frozen_franchise_return', 'cart_return_to_frozen'], true) && $qty > 0) {
                $reference = $movement->reference;
                $sourceLayer = in_array($movement->type, ['frozen_pos_return', 'frozen_franchise_return'], true)
                    ? null
                    : CartStockLayer::query()->find($reference?->cart_stock_layer_id);
                $batchId = in_array($movement->type, ['frozen_pos_return', 'frozen_franchise_return'], true)
                    ? $reference?->freezing_batch_id
                    : $sourceLayer?->freezing_batch_id;
                $batchNumber = in_array($movement->type, ['frozen_pos_return', 'frozen_franchise_return'], true)
                    ? $reference?->batch_number
                    : $sourceLayer?->freezing_batch_number;
                foreach ($layers as &$layer) {
                    $matches = $batchId
                        ? (int) ($layer['batch_id'] ?? 0) === (int) $batchId
                        : (($layer['batch_number'] ?? null) === $batchNumber);
                    if ($matches) {
                        $layer['remaining_pcs'] = min((int) $layer['original_pcs'], (int) $layer['remaining_pcs'] + $qty);
                        break;
                    }
                }
                unset($layer);
            }
        }

        return array_values(array_filter($layers, fn (array $l) => $l['remaining_pcs'] > 0));
    }

    /**
     * @return array<int, array{
     *   batch_id:?int,
     *   batch_number:string,
     *   original_pcs:int,
     *   remaining_pcs:int,
     *   loss_pcs:int,
     *   unit_cost:float,
     *   expiry:?string,
     *   expired:bool,
     *   source_batch_code:?string
     * }>
     */
    protected function initialLayers(FrozenZoneStock $zone): array
    {
        $batches = $this->readyBatches($zone)
            ->sortBy(fn (FreezingBatch $b) => sprintf(
                '%s|%010d',
                optional($b->expiry_date)->format('Y-m-d') ?? '9999-99-99',
                (int) $b->id
            ))
            ->values();

        $layers = [];
        foreach ($batches as $batch) {
            $original = (int) $batch->ready_pcs;
            if ($original <= 0) {
                continue;
            }
            $expiry = optional($batch->expiry_date)->format('Y-m-d');
            $layers[] = [
                'batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'original_pcs' => $original,
                'remaining_pcs' => $original,
                'loss_pcs' => (int) $batch->loss_pcs,
                'unit_cost' => (float) $batch->unit_cost,
                'expiry' => $expiry,
                'expired' => $expiry !== null && $expiry < now()->toDateString(),
                'source_batch_code' => $batch->source_batch_code,
            ];
        }

        $covered = (int) $batches->sum(fn (FreezingBatch $b) => (int) $b->ready_pcs);
        $orphan = max(0, (int) $zone->added_pcs - $covered);
        if ($orphan > 0) {
            $layers[] = [
                'batch_id' => null,
                'batch_number' => 'UNATTRIBUTED',
                'original_pcs' => $orphan,
                'remaining_pcs' => $orphan,
                'loss_pcs' => 0,
                'unit_cost' => (float) $zone->cost_per_piece,
                'expiry' => null,
                'expired' => false,
                'source_batch_code' => null,
            ];
        }

        // Opening existing before reconcile credits (positive phys adjust adds EXISTING via movement replay).
        $existingOpening = (int) $zone->existing_pcs;
        foreach (StockMovement::query()
            ->where('reference_type', FrozenDispatch::class)
            ->whereIn('reference_id', FrozenDispatch::query()->where('frozen_zone_stock_id', $zone->id)->pluck('id'))
            ->where('type', 'frozen_phys_adjust')
            ->where('qty_pcs', '>', 0)
            ->get() as $credit) {
            $existingOpening -= (int) $credit->qty_pcs;
        }
        if ($existingOpening > 0) {
            $layers[] = [
                'batch_id' => null,
                'batch_number' => 'EXISTING',
                'original_pcs' => $existingOpening,
                'remaining_pcs' => $existingOpening,
                'loss_pcs' => 0,
                'unit_cost' => (float) $zone->cost_per_piece,
                'expiry' => null,
                'expired' => false,
                'source_batch_code' => null,
            ];
        }

        return $layers;
    }

    /**
     * @param  array<int, array{remaining_pcs:int, expired:bool, expiry:?string}>  $layers
     */
    protected function consumeLayersInPlace(array &$layers, int $qty, bool $allowExpired, bool $expiredFirst): void
    {
        if ($qty <= 0) {
            return;
        }

        $order = range(0, count($layers) - 1);
        usort($order, function (int $i, int $j) use ($layers, $expiredFirst) {
            $a = $layers[$i];
            $b = $layers[$j];
            if ($expiredFirst && $a['expired'] !== $b['expired']) {
                return $a['expired'] ? -1 : 1;
            }

            return strcmp($a['expiry'] ?? '9999-99-99', $b['expiry'] ?? '9999-99-99');
        });

        $need = $qty;
        foreach ($order as $idx) {
            if ($need <= 0) {
                break;
            }
            if (! $allowExpired && ($layers[$idx]['expired'] ?? false)) {
                continue;
            }
            $take = min($layers[$idx]['remaining_pcs'], $need);
            $layers[$idx]['remaining_pcs'] -= $take;
            $need -= $take;
        }
    }

    /**
     * @return array{qty:int, unit_cost:float, total_cost:float, note:string, lines:array<int, array{batch_number:string, qty:int, unit_cost:float, expiry:?string}>}
     */
    public function allocateFromRemainingLayers(FrozenZoneStock $zone, int $qty, bool $allowExpired): array
    {
        $layers = $this->remainingLayers($zone);

        if ($allowExpired) {
            usort($layers, function (array $a, array $b) {
                if ($a['expired'] !== $b['expired']) {
                    return $a['expired'] ? -1 : 1;
                }
                return strcmp($a['expiry'] ?? '9999-99-99', $b['expiry'] ?? '9999-99-99');
            });
        }

        $need = $qty;
        $lines = [];
        $totalCost = 0.0;

        foreach ($layers as $layer) {
            if ($need <= 0) {
                break;
            }
            if (! $allowExpired && $layer['expired']) {
                continue;
            }
            $take = min($layer['remaining_pcs'], $need);
            if ($take <= 0) {
                continue;
            }
            $lines[] = [
                'batch_number' => $layer['batch_number'],
                'qty' => $take,
                'unit_cost' => $layer['unit_cost'],
                'expiry' => $layer['expiry'],
            ];
            $totalCost += $take * $layer['unit_cost'];
            $need -= $take;
        }

        $taken = $qty - $need;
        $unit = $taken > 0 ? round($totalCost / $taken, 4) : 0.0;
        $noteParts = array_map(
            fn (array $l) => "{$l['batch_number']}:{$l['qty']}@{$l['unit_cost']}",
            $lines
        );

        return [
            'qty' => $taken,
            'unit_cost' => $unit,
            'total_cost' => round($totalCost, 2),
            'note' => ($allowExpired ? 'Write-off layers' : 'FEFO').' '.implode(', ', $noteParts),
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<int, array{remaining_pcs:int, unit_cost:float}>  $layers
     */
    protected function weightedUnitCost(array $layers): ?float
    {
        $pcs = array_sum(array_column($layers, 'remaining_pcs'));
        if ($pcs <= 0) {
            return null;
        }
        $value = 0.0;
        foreach ($layers as $layer) {
            $value += $layer['remaining_pcs'] * $layer['unit_cost'];
        }

        return round($value / $pcs, 4);
    }

    public function syncZoneWeightedCost(FrozenZoneStock $zone): void
    {
        // Recompute from projected remaining after current zone field values.
        $weighted = $this->weightedUnitCost($this->remainingLayers($zone));
        if ($weighted !== null) {
            $zone->cost_per_piece = $weighted;
        }
    }

    /**
     * @param  array<int, array{batch_number:string, remaining_pcs:int, unit_cost:float, expiry:?string}>  $layers
     */
    protected function formatLayersNote(array $layers): string
    {
        if ($layers === []) {
            return 'none';
        }

        return implode(', ', array_map(
            fn (array $l) => "{$l['batch_number']}:{$l['remaining_pcs']}@{$l['unit_cost']}".($l['expiry'] ? " exp {$l['expiry']}" : ''),
            $layers
        ));
    }

    /**
     * @return Collection<int, FreezingBatch>
     */
    protected function readyBatches(FrozenZoneStock $zone): Collection
    {
        return FreezingBatch::query()
            ->where('product_id', $zone->product_id)
            ->where('status', FreezingBatchStatus::Ready->value)
            ->where('ready_pcs', '>', 0)
            ->whereHas('freezer', fn ($q) => $q->where('code', $zone->zone_code))
            ->orderBy('id')
            ->get();
    }

    protected function recordMovement(
        string $type,
        FrozenZoneStock $zone,
        int $qtyPcs,
        FrozenDispatch $dispatch,
        User $user,
        string $notes,
        ?float $unitCost = null,
        ?int $warehouseId = null,
        ?string $totalCost = null
    ): void {
        $warehouseId ??= $this->resolveZoneWarehouse($zone);

        $cost = $unitCost ?? (float) $zone->cost_per_piece;

        $movement = StockMovement::query()->create([
            'movement_number' => $this->nextMovementNumber(),
            'type' => $type,
            'liquid_stock_batch_id' => null,
            'product_id' => $zone->product_id,
            'warehouse_id' => $warehouseId,
            'qty_pcs' => $qtyPcs,
            'unit_cost' => $cost,
            'total_cost' => $totalCost ?? $this->converter->lineAmount(
                abs($qtyPcs),
                number_format((float) $cost, 4, '.', '')
            ),
            'reference_type' => FrozenDispatch::class,
            'reference_id' => $dispatch->id,
            'created_by' => $user->id,
            'notes' => $notes,
        ]);
        if ($type === 'frozen_melt_writeoff' && $qtyPcs < 0) {
            $loss = $this->accounting->amountForUnits(number_format($cost, 4, '.', ''), abs($qtyPcs));
            if ($loss !== '0.00') {
                $this->accounting->post([
                    'entry_date' => $movement->created_at->toDateString(), 'source_type' => FrozenDispatch::class, 'source_id' => $dispatch->id,
                    'source_key' => 'frozen-writeoff:'.$dispatch->id, 'narration' => 'Frozen warehouse write-off '.$dispatch->dispatch_number,
                    'lines' => [
                        ['account_code' => '5020', 'debit' => $loss, 'credit' => '0'],
                        ['account_code' => '1200', 'debit' => '0', 'credit' => $loss],
                    ],
                ], $user);
            }
        }
    }

    protected function resolveAllocatedWarehouse(FrozenZoneStock $zone, array $layer): int
    {
        $batch = FreezingBatch::query()
            ->where('batch_number', $layer['batch_number'])
            ->where('product_id', $zone->product_id)
            ->whereHas('freezer', fn ($query) => $query->where('code', $zone->zone_code))
            ->first();

        if (! $batch && ! in_array($layer['batch_number'], ['EXISTING', 'UNATTRIBUTED'], true)) {
            throw ValidationException::withMessages(['frozen_zone_stock_id' => 'An allocated frozen batch could not be verified. No stock was changed.']);
        }

        return $this->resolveZoneWarehouse($zone, $batch);
    }

    public function resolveZoneWarehouse(FrozenZoneStock $zone, ?FreezingBatch $batch = null): int
    {
        $freezer = Freezer::query()->where('code', $zone->zone_code)->where('is_active', true)->first();
        if (! $freezer) {
            throw ValidationException::withMessages(['frozen_zone_stock_id' => 'Frozen storage zone is inactive or unavailable. No stock was changed.']);
        }

        $warehouseId = $freezer->warehouse_id;
        if ($warehouseId === null && $batch) {
            $warehouseId = StockMovement::query()
                ->where('reference_type', FreezingBatch::class)
                ->where('reference_id', $batch->id)
                ->where('type', 'freeze_ready_in')
                ->orderByDesc('id')
                ->value('warehouse_id');
        }

        if ($warehouseId === null || ! Warehouse::query()->whereKey($warehouseId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['frozen_zone_stock_id' => 'Frozen stock has no verified active warehouse ownership. No stock was changed.']);
        }

        return (int) $warehouseId;
    }

    public function nextDispatchNumber(string $prefix): string
    {
        return 'FZ-'.$prefix.'-'.now()->format('Ymd').'-'.substr((string) Str::ulid(), -16);
    }

    public function nextMovementNumber(): string
    {
        return 'SM-'.now()->format('Ymd').'-'.substr((string) Str::ulid(), -16);
    }
}
