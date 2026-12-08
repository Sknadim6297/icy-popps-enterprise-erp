<?php

namespace App\Services\Inventory;

use App\Enums\FreezingBatchStatus;
use App\Models\Freezer;
use App\Models\FreezerLog;
use App\Models\FreezingBatch;
use App\Models\FrozenZoneStock;
use App\Models\GrnReceipt;
use App\Models\LiquidStockBatch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Accounting\AccountingPostingService;
use App\Services\Procurement\PackagingConverter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FreezingService
{
    public const PCS_PER_BOX = 432;

    public function __construct(
        protected PackagingConverter $converter,
        protected AuditLogger $audit,
        protected AccountingPostingService $accounting
    ) {}

    public function registerFreezer(array $data, User $user): Freezer
    {
        $code = strtoupper(trim($data['code']));
        $boxes = max(1, (int) $data['capacity_boxes']);
        $isAmbient = $code === 'UN-FREEZE' || ! empty($data['is_ambient']);

        $freezer = Freezer::query()->create([
            'code' => $code,
            'dedicated_sku_zone' => $data['dedicated_sku_zone'],
            'location' => $data['location'] ?? 'Central Cold Storage (Kolkata)',
            'warehouse_id' => $data['warehouse_id'] ?? null,
            'capacity_boxes' => $boxes,
            'capacity_pcs' => $boxes * self::PCS_PER_BOX,
            'temp_c' => $data['temp_c'] ?? ($isAmbient ? 24 : -20),
            'maintenance_note' => $data['maintenance_note'] ?? 'Newly Registered • Healthy',
            'is_ambient' => $isAmbient,
            'is_active' => true,
        ]);

        $this->audit->log('freezer.registered', "Registered freezer {$freezer->code}", $freezer, 'freezer-freezing');

        return $freezer;
    }

    public function logTemp(Freezer $freezer, User $user, ?float $temp = null): Freezer
    {
        if ($freezer->is_ambient) {
            throw ValidationException::withMessages(['freezer' => 'Ambient UN-FREEZE rack does not use blast temp logging.']);
        }
        if ($temp === null) {
            throw ValidationException::withMessages([
                'temp_c' => 'Manual temperature (°C) is required. Values are operator-entered, not live sensor feeds.',
            ]);
        }

        return DB::transaction(function () use ($freezer, $user, $temp) {
            $freezer = Freezer::query()->whereKey($freezer->id)->lockForUpdate()->firstOrFail();
            $newTemp = (float) $temp;

            $freezer->temp_c = $newTemp;
            $freezer->save();

            FreezerLog::query()->create([
                'freezer_id' => $freezer->id,
                'temp_c' => $newTemp,
                'logged_by' => $user->id,
                'logged_at' => now(),
                'notes' => 'Manual temperature entry (operator verified — not a live sensor feed)',
            ]);

            $this->audit->log(
                'freezer.temp_logged',
                "{$freezer->code} manual temp entry {$newTemp}°C",
                $freezer,
                'freezer-freezing'
            );

            return $freezer->fresh();
        });
    }

    public function occupiedPcs(Freezer $freezer): int
    {
        $zoneLive = FrozenZoneStock::query()
            ->where('zone_code', $freezer->code)
            ->get()
            ->sum(fn (FrozenZoneStock $z) => $z->livePcs());

        $processing = FreezingBatch::query()
            ->where('freezer_id', $freezer->id)
            ->where('status', '!=', FreezingBatchStatus::Ready->value)
            ->sum('qty_pcs');

        return (int) $zoneLive + (int) $processing;
    }

    public function remainingCapacity(Freezer $freezer): int
    {
        return max(0, (int) $freezer->capacity_pcs - $this->occupiedPcs($freezer));
    }

    /**
     * Start freezing: deduct liquid, create In Process batch (prototype Start Batch).
     * Optional pending-only create via $startImmediately=false.
     *
     * @param  array{
     *   liquid_stock_batch_id:int,
     *   freezer_id:int,
     *   quantity:int,
     *   start_time:string,
     *   end_time:string,
     *   idempotency_key?:?string,
     *   start_immediately?:bool
     * }  $data
     */
    public function createBatch(array $data, User $user): FreezingBatch
    {
        $key = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : '';
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }

        try {
            return DB::transaction(function () use ($data, $user, $key) {
                $existing = FreezingBatch::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertIdempotentPayloadMatch($existing, $data);

                    return $existing->load(['freezer', 'liquidBatch', 'product']);
                }

                /** @var LiquidStockBatch $liquid */
                $liquid = LiquidStockBatch::query()->whereKey($data['liquid_stock_batch_id'])->lockForUpdate()->firstOrFail();
                /** @var Freezer $freezer */
                $freezer = Freezer::query()->whereKey($data['freezer_id'])->lockForUpdate()->firstOrFail();

                if (! $freezer->is_active) {
                    throw ValidationException::withMessages(['freezer_id' => 'Freezer is inactive.']);
                }
                if ($freezer->is_ambient) {
                    throw ValidationException::withMessages(['freezer_id' => 'UN-FREEZE is ambient storage — use family-pack routing, not blast freezing.']);
                }
                if ($liquid->is_family_pack || stripos($liquid->flavor_name, 'FAMILY PACK') !== false) {
                    throw ValidationException::withMessages(['liquid_stock_batch_id' => 'Family Pack must route to UN-FREEZE, not blast freezers.']);
                }
                if ($liquid->status !== 'available' || (int) $liquid->available_pcs < 1) {
                    throw ValidationException::withMessages(['liquid_stock_batch_id' => 'Liquid batch is not available.']);
                }
                if ($liquid->expiry_date && $liquid->expiry_date->lt(now()->startOfDay())) {
                    throw ValidationException::withMessages(['liquid_stock_batch_id' => 'Expired liquid stock cannot be issued for freezing.']);
                }

                $expectedZone = $this->zoneForSize((string) $liquid->size_name);
                if ($freezer->code !== $expectedZone) {
                    throw ValidationException::withMessages([
                        'freezer_id' => "{$liquid->size_name} stock must freeze in {$expectedZone} (selected {$freezer->code}).",
                    ]);
                }

                $qty = (int) $data['quantity'];
                if ($qty < 1) {
                    throw ValidationException::withMessages(['quantity' => 'Quantity must be at least 1.']);
                }
                if ($qty > (int) $liquid->available_pcs) {
                    throw ValidationException::withMessages(['quantity' => 'Not enough pieces in selected liquid batch.']);
                }

                $remaining = $this->remainingCapacity($freezer);
                if ($qty > $remaining) {
                    throw ValidationException::withMessages([
                        'quantity' => "Exceeds freezer capacity. Remaining: {$remaining} pcs.",
                    ]);
                }

                $startImmediately = array_key_exists('start_immediately', $data) ? (bool) $data['start_immediately'] : true;

                // Deduct liquid only when starting (In Process) — matches prototype Start Batch
                if ($startImmediately) {
                    $liquid->available_pcs = (int) $liquid->available_pcs - $qty;
                    if ($liquid->available_pcs === 0 && (int) $liquid->held_pcs === 0) {
                        $liquid->status = 'depleted';
                    }
                    $liquid->save();
                }

                $batch = FreezingBatch::query()->create([
                    'batch_number' => $this->nextBatchNumber(),
                    'freezer_id' => $freezer->id,
                    'liquid_stock_batch_id' => $liquid->id,
                    'product_id' => $liquid->product_id,
                    'flavor_name' => $liquid->flavor_name,
                    'size_name' => $liquid->size_name,
                    'source_batch_code' => $liquid->batch_code,
                    'expiry_date' => $liquid->expiry_date,
                    'qty_pcs' => $qty,
                    'loss_pcs' => 0,
                    'ready_pcs' => 0,
                    'unit_cost' => $liquid->cost_per_piece,
                    'pieces_per_packet_snapshot' => $liquid->pieces_per_packet_snapshot,
                    'packets_per_box_snapshot' => $liquid->packets_per_box_snapshot,
                    'start_time' => $data['start_time'],
                    'end_time' => $data['end_time'],
                    'status' => $startImmediately ? FreezingBatchStatus::InProcess : FreezingBatchStatus::Pending,
                    'created_by' => $user->id,
                    'started_by' => $startImmediately ? $user->id : null,
                    'started_at' => $startImmediately ? now() : null,
                    'idempotency_key' => $key,
                ]);

                if ($startImmediately) {
                    $this->recordMovement(
                        'freeze_out',
                        $liquid,
                        -$qty,
                        $batch,
                        $user,
                        "Issued to {$freezer->code} [{$batch->batch_number}]"
                    );
                }

                $this->audit->log(
                    'freezing.started',
                    $startImmediately
                        ? "Issued {$qty} liquid pcs ({$liquid->flavor_name}) to {$freezer->code} [{$batch->batch_number}]"
                        : "Created pending freezing batch {$batch->batch_number}",
                    $batch,
                    'freezer-freezing'
                );

                return $batch->fresh(['freezer', 'liquidBatch', 'product']);
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = FreezingBatch::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                $this->assertIdempotentPayloadMatch($existing, $data);

                return $existing->load(['freezer', 'liquidBatch', 'product']);
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function assertIdempotentPayloadMatch(FreezingBatch $existing, array $data): void
    {
        $mismatches = [];
        if ((int) $existing->liquid_stock_batch_id !== (int) $data['liquid_stock_batch_id']) {
            $mismatches[] = 'liquid_stock_batch_id';
        }
        if ((int) $existing->freezer_id !== (int) $data['freezer_id']) {
            $mismatches[] = 'freezer_id';
        }
        if ((int) $existing->qty_pcs !== (int) $data['quantity']) {
            $mismatches[] = 'quantity';
        }
        if ($mismatches !== []) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key already used with a different payload ('.implode(', ', $mismatches).').',
            ]);
        }
    }

    public function advanceToInProcess(FreezingBatch $batch, User $user): FreezingBatch
    {
        return DB::transaction(function () use ($batch, $user) {
            $batch = FreezingBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($batch->status !== FreezingBatchStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only Pending batches can be started.']);
            }

            /** @var LiquidStockBatch $liquid */
            $liquid = LiquidStockBatch::query()->whereKey($batch->liquid_stock_batch_id)->lockForUpdate()->firstOrFail();
            $freezer = Freezer::query()->whereKey($batch->freezer_id)->lockForUpdate()->firstOrFail();

            $qty = (int) $batch->qty_pcs;
            if ((int) $liquid->available_pcs < $qty) {
                throw ValidationException::withMessages(['quantity' => 'Insufficient liquid stock to start batch.']);
            }
            if ($qty > $this->remainingCapacity($freezer)) {
                throw ValidationException::withMessages(['quantity' => 'Exceeds freezer remaining capacity.']);
            }

            $liquid->available_pcs = (int) $liquid->available_pcs - $qty;
            if ($liquid->available_pcs === 0 && (int) $liquid->held_pcs === 0) {
                $liquid->status = 'depleted';
            }
            $liquid->save();

            $batch->status = FreezingBatchStatus::InProcess;
            $batch->started_by = $user->id;
            $batch->started_at = now();
            $batch->save();

            $this->recordMovement('freeze_out', $liquid, -$qty, $batch, $user, "Started {$batch->batch_number}");
            $this->audit->log('freezing.advanced', "Started {$batch->batch_number}", $batch, 'freezer-freezing');

            return $batch->fresh(['freezer', 'liquidBatch']);
        });
    }

    public function complete(FreezingBatch $batch, User $user, int $lossPcs = 0): FreezingBatch
    {
        return DB::transaction(function () use ($batch, $user, $lossPcs) {
            $batch = FreezingBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->status === FreezingBatchStatus::Ready) {
                if ((int) $batch->loss_pcs !== $lossPcs) {
                    throw ValidationException::withMessages([
                        'loss_pcs' => 'Batch already completed with a different loss quantity.',
                    ]);
                }

                return $batch->fresh(['freezer']); // idempotent retry
            }
            if ($batch->status !== FreezingBatchStatus::InProcess) {
                throw ValidationException::withMessages(['status' => 'Only In Process batches can be completed.']);
            }
            if ($lossPcs < 0 || $lossPcs > (int) $batch->qty_pcs) {
                throw ValidationException::withMessages(['loss_pcs' => 'Loss must be between 0 and batch quantity.']);
            }

            $ready = (int) $batch->qty_pcs - $lossPcs;
            $freezer = Freezer::query()->whereKey($batch->freezer_id)->lockForUpdate()->firstOrFail();
            $zone = $freezer->code;
            $expectedZone = $this->zoneForSize((string) $batch->size_name);
            if ($zone !== $expectedZone) {
                throw ValidationException::withMessages([
                    'freezer_id' => "Batch freezer {$zone} does not match required zone {$expectedZone} for {$batch->size_name}.",
                ]);
            }
            $batch->loss_pcs = $lossPcs;
            $batch->ready_pcs = $ready;
            $batch->status = FreezingBatchStatus::Ready;
            $batch->completed_by = $user->id;
            $batch->completed_at = now();
            $batch->save();

            if ($ready > 0) {
                $row = $this->creditFrozenZone($batch, $zone, $ready);
                $this->recordFrozenIn($batch, $row, $ready, $user);
            }

            if ($lossPcs > 0) {
                $lossAmount = $this->accounting->amountForUnits((string) $batch->unit_cost, $lossPcs);
                $this->accounting->post([
                    'entry_date' => $batch->completed_at->toDateString(), 'source_type' => FreezingBatch::class, 'source_id' => $batch->id,
                    'source_key' => 'freezing-loss:'.$batch->id, 'narration' => 'Freezing loss '.$batch->batch_number,
                    'lines' => [
                        ['account_code' => '5020', 'debit' => $lossAmount, 'credit' => '0'],
                        ['account_code' => '1200', 'debit' => '0', 'credit' => $lossAmount],
                    ],
                ], $user);
                $this->audit->log(
                    'freezing.loss',
                    "Melt/damage {$lossPcs} pcs on {$batch->batch_number}",
                    $batch,
                    'freezer-freezing',
                    ['loss_pcs' => $lossPcs, 'unit_cost' => (float) $batch->unit_cost]
                );
            }

            $this->audit->log(
                'freezing.completed',
                "Completed {$batch->batch_number}: +{$ready} Ready Frozen pcs credited to {$zone}",
                $batch,
                'freezer-freezing'
            );

            return $batch->fresh(['freezer']);
        });
    }

    /**
     * Route family-pack liquid to UN-FREEZE ambient zone (no blast freezing).
     */
    public function routeFamilyPackToUnfreeze(LiquidStockBatch $liquid, User $user, ?int $qty = null): FrozenZoneStock
    {
        return DB::transaction(function () use ($liquid, $user, $qty) {
            $liquid = LiquidStockBatch::query()->whereKey($liquid->id)->lockForUpdate()->firstOrFail();
            if (! $liquid->is_family_pack && stripos($liquid->flavor_name, 'FAMILY PACK') === false) {
                throw ValidationException::withMessages(['batch' => 'Only Family Pack liquid can route to UN-FREEZE.']);
            }

            $moveQty = $qty ?? (int) $liquid->available_pcs;
            if ($moveQty < 1 || $moveQty > (int) $liquid->available_pcs) {
                throw ValidationException::withMessages(['quantity' => 'Invalid quantity for UN-FREEZE routing.']);
            }

            $unfreeze = Freezer::query()->where('code', 'UN-FREEZE')->where('is_active', true)->first();
            if (! $unfreeze) {
                throw ValidationException::withMessages(['freezer' => 'UN-FREEZE zone is not registered.']);
            }

            $liquid->available_pcs = (int) $liquid->available_pcs - $moveQty;
            if ($liquid->available_pcs === 0 && (int) $liquid->held_pcs === 0) {
                $liquid->status = 'depleted';
            }
            $liquid->save();

            $product = Product::query()->findOrFail($liquid->product_id);
            $row = FrozenZoneStock::query()
                ->where('zone_code', 'UN-FREEZE')
                ->where('product_id', $liquid->product_id)
                ->lockForUpdate()
                ->first();
            if (! $row) {
                $row = new FrozenZoneStock([
                    'zone_code' => 'UN-FREEZE',
                    'product_id' => $liquid->product_id,
                    'existing_pcs' => 0,
                    'added_pcs' => 0,
                    'net_dispatch_pcs' => 0,
                ]);
            }
            $row->flavor_name = $liquid->flavor_name;
            $row->size_name = $liquid->size_name;
            $row->added_pcs = (int) $row->added_pcs + $moveQty;
            $row->mrp = $product->mrp ?? $row->mrp;
            $row->cost_per_piece = $liquid->cost_per_piece;
            $row->pieces_per_packet_snapshot = $liquid->pieces_per_packet_snapshot;
            $row->packets_per_box_snapshot = $liquid->packets_per_box_snapshot;
            $row->last_grn_receipt_id = $liquid->grn_receipt_id;
            $row->save();

            StockMovement::query()->create([
                'movement_number' => $this->nextMovementNumber(),
                'type' => 'unfreeze_route_out',
                'liquid_stock_batch_id' => $liquid->id,
                'product_id' => $liquid->product_id,
                'warehouse_id' => $liquid->warehouse_id,
                'qty_pcs' => -$moveQty,
                'unit_cost' => $liquid->cost_per_piece,
                'total_cost' => $this->converter->lineAmount($moveQty, number_format((float) $liquid->cost_per_piece, 4, '.', '')),
                'reference_type' => FrozenZoneStock::class,
                'reference_id' => $row->id,
                'created_by' => $user->id,
                'notes' => 'Family Pack routed to UN-FREEZE ambient',
            ]);

            $this->audit->log(
                'unfreeze.routed',
                "Routed {$moveQty} Family Pack pcs to UN-FREEZE from liquid {$liquid->batch_code}",
                $row,
                'freezer-freezing'
            );

            return $row->fresh();
        });
    }

    /**
     * Called from GRN post for family packs — credit UN-FREEZE instead of (or after) liquid.
     */
    public function creditUnfreezeFromGrn(GrnReceipt $grn, int $pcs, User $user): ?FrozenZoneStock
    {
        if ($pcs < 1 || ! $grn->is_family_pack) {
            return null;
        }

        $unfreeze = Freezer::query()->where('code', 'UN-FREEZE')->where('is_active', true)->lockForUpdate()->first();
        if (! $unfreeze) {
            return null;
        }

        $product = Product::query()->findOrFail($grn->product_id);
        $row = FrozenZoneStock::query()
            ->where('zone_code', 'UN-FREEZE')
            ->where('product_id', $grn->product_id)
            ->lockForUpdate()
            ->first();

        if (! $row) {
            $row = new FrozenZoneStock([
                'zone_code' => 'UN-FREEZE',
                'product_id' => $grn->product_id,
                'existing_pcs' => 0,
                'added_pcs' => 0,
                'net_dispatch_pcs' => 0,
            ]);
        }

        $row->flavor_name = $grn->flavor_name;
        $row->size_name = $grn->size_name;
        $row->added_pcs = (int) $row->added_pcs + $pcs;
        $row->mrp = $product->mrp ?? 220;
        $row->cost_per_piece = $grn->unit_rate_snapshot;
        $row->pieces_per_packet_snapshot = $grn->pieces_per_packet_snapshot;
        $row->packets_per_box_snapshot = $grn->packets_per_box_snapshot;
        $row->last_grn_receipt_id = $grn->id;
        $row->save();

        $this->audit->log(
            'unfreeze.grn_credit',
            "GRN {$grn->grn_number}: +{$pcs} Family Pack pcs to UN-FREEZE",
            $row,
            'freezer-freezing'
        );

        return $row;
    }

    public function zoneForSize(string $sizeName): string
    {
        if (str_contains($sizeName, '80')) {
            return 'DEEP FREEZE 2';
        }
        if (str_contains($sizeName, '70')) {
            return 'UN-FREEZE';
        }

        return 'DEEP FREEZE 1';
    }

    protected function creditFrozenZone(FreezingBatch $batch, string $zone, int $ready): FrozenZoneStock
    {
        $product = Product::query()->findOrFail($batch->product_id);
        $row = FrozenZoneStock::query()
            ->where('zone_code', $zone)
            ->where('product_id', $batch->product_id)
            ->lockForUpdate()
            ->first();

        if (! $row) {
            $row = new FrozenZoneStock([
                'zone_code' => $zone,
                'product_id' => $batch->product_id,
                'existing_pcs' => 0,
                'added_pcs' => 0,
                'net_dispatch_pcs' => 0,
            ]);
        }

        $row->flavor_name = $batch->flavor_name;
        $row->size_name = $batch->size_name;
        $row->added_pcs = (int) $row->added_pcs + $ready;
        $row->mrp = $product->mrp ?? $row->mrp;
        $row->cost_per_piece = $batch->unit_cost;
        $row->pieces_per_packet_snapshot = $batch->pieces_per_packet_snapshot;
        $row->packets_per_box_snapshot = $batch->packets_per_box_snapshot;
        $row->last_freezing_batch_id = $batch->id;
        $row->save();

        return $row;
    }

    protected function recordMovement(
        string $type,
        LiquidStockBatch $liquid,
        int $qtyPcs,
        FreezingBatch $batch,
        User $user,
        string $notes
    ): void {
        StockMovement::query()->create([
            'movement_number' => $this->nextMovementNumber(),
            'type' => $type,
            'liquid_stock_batch_id' => $liquid->id,
            'product_id' => $liquid->product_id,
            'warehouse_id' => $liquid->warehouse_id,
            'qty_pcs' => $qtyPcs,
            'unit_cost' => $liquid->cost_per_piece,
            'total_cost' => $this->converter->lineAmount(abs($qtyPcs), number_format((float) $liquid->cost_per_piece, 4, '.', '')),
            'reference_type' => FreezingBatch::class,
            'reference_id' => $batch->id,
            'created_by' => $user->id,
            'notes' => $notes,
        ]);
    }

    protected function recordFrozenIn(FreezingBatch $batch, FrozenZoneStock $row, int $ready, User $user): void
    {
        $warehouseId = $batch->freezer?->warehouse_id
            ?? LiquidStockBatch::query()->whereKey($batch->liquid_stock_batch_id)->value('warehouse_id')
            ?? 1;

        StockMovement::query()->create([
            'movement_number' => $this->nextMovementNumber(),
            'type' => 'freeze_ready_in',
            'liquid_stock_batch_id' => $batch->liquid_stock_batch_id,
            'product_id' => $batch->product_id,
            'warehouse_id' => $warehouseId,
            'qty_pcs' => $ready,
            'unit_cost' => $batch->unit_cost,
            'total_cost' => $this->converter->lineAmount($ready, number_format((float) $batch->unit_cost, 4, '.', '')),
            'reference_type' => FreezingBatch::class,
            'reference_id' => $batch->id,
            'created_by' => $user->id,
            'notes' => "Ready frozen to {$row->zone_code}",
        ]);
    }

    public function nextBatchNumber(): string
    {
        $numbers = FreezingBatch::query()->pluck('batch_number');
        $max = 40;
        foreach ($numbers as $number) {
            if (preg_match('/FRZB-(\d+)/', (string) $number, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return 'FRZB-'.($max + 1);
    }

    public function nextMovementNumber(): string
    {
        $prefix = 'SM-'.now()->format('Ymd').'-';
        $last = StockMovement::query()
            ->where('movement_number', 'like', $prefix.'%')
            ->orderByDesc('movement_number')
            ->value('movement_number');
        $seq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
