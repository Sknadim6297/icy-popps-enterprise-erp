<?php

namespace App\Services\Inventory;

use App\Models\LiquidStockBatch;
use App\Models\LiquidStockOperation;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuditLogger;
use App\Services\Procurement\PackagingConverter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LiquidStockService
{
    public function __construct(
        protected PackagingConverter $converter,
        protected AuditLogger $audit
    ) {}

    /**
     * Warehouse transfer or leakage/spoilage write-off (idempotent).
     *
     * @param  array{type:string, batch_id:int, quantity:int, warehouse_to_id?:?int, notes?:?string, idempotency_key:string}  $data
     * @return array{type:string, source:LiquidStockBatch, destination?:LiquidStockBatch, movements:array<int, StockMovement>, idempotent_replay?:bool, operation_id?:int}
     */
    public function transferOrAdjust(array $data, User $user): array
    {
        $idem = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idem === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }

        $payloadHash = $this->payloadHash($data);

        $existing = LiquidStockOperation::query()->where('idempotency_key', $idem)->first();
        if ($existing) {
            return $this->replayOrReject($existing, $payloadHash);
        }

        try {
            return DB::transaction(function () use ($data, $user, $idem, $payloadHash) {
                $locked = LiquidStockOperation::query()
                    ->where('idempotency_key', $idem)
                    ->lockForUpdate()
                    ->first();
                if ($locked) {
                    return $this->replayOrReject($locked, $payloadHash);
                }

                return $this->executeAndRecord($data, $user, $idem, $payloadHash);
            });
        } catch (UniqueConstraintViolationException $e) {
            $winner = LiquidStockOperation::query()->where('idempotency_key', $idem)->firstOrFail();

            return $this->replayOrReject($winner, $payloadHash);
        }
    }

    /**
     * @param  array{type:string, batch_id:int, quantity:int, warehouse_to_id?:?int, notes?:?string}  $data
     * @return array{type:string, source:LiquidStockBatch, destination?:LiquidStockBatch, movements:array<int, StockMovement>, operation_id:int}
     */
    protected function executeAndRecord(array $data, User $user, string $idem, string $payloadHash): array
    {
        /** @var LiquidStockBatch $source */
        $source = LiquidStockBatch::query()->whereKey($data['batch_id'])->lockForUpdate()->firstOrFail();
        $qty = (int) $data['quantity'];
        $type = strtoupper((string) $data['type']);

        if ($qty < 1) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be at least 1.']);
        }
        if ((int) $source->available_pcs < $qty) {
            throw ValidationException::withMessages(['quantity' => 'Exceeds available liquid stock.']);
        }
        if ($source->status !== 'available') {
            throw ValidationException::withMessages(['batch_id' => 'Batch is not available for transfer/adjust.']);
        }

        $source->available_pcs = (int) $source->available_pcs - $qty;
        if ($source->available_pcs === 0 && (int) $source->held_pcs === 0) {
            $source->status = 'depleted';
        }
        $source->save();

        $unitCost = number_format((float) $source->cost_per_piece, 4, '.', '');
        $total = $this->converter->lineAmount($qty, $unitCost);
        $dest = null;
        $movements = [];

        if ($type === 'TRANSFER') {
            $destId = (int) ($data['warehouse_to_id'] ?? 0);
            if ($destId < 1 || $destId === (int) $source->warehouse_id) {
                throw ValidationException::withMessages(['warehouse_to_id' => 'Select a different destination warehouse.']);
            }
            if (! Warehouse::query()->whereKey($destId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['warehouse_to_id' => 'Destination warehouse not found.']);
            }
            if (! $user->canAccessWarehouse($destId)) {
                throw ValidationException::withMessages(['warehouse_to_id' => 'Warehouse access denied.']);
            }

            $dest = LiquidStockBatch::query()->create([
                'batch_code' => $source->batch_code,
                'product_id' => $source->product_id,
                'flavor_name' => $source->flavor_name,
                'size_name' => $source->size_name,
                'warehouse_id' => $destId,
                'grn_receipt_id' => $source->grn_receipt_id,
                'purchase_order_id' => $source->purchase_order_id,
                'expiry_date' => $source->expiry_date,
                'available_pcs' => $qty,
                'held_pcs' => 0,
                'cost_per_piece' => $source->cost_per_piece,
                'pieces_per_packet_snapshot' => $source->pieces_per_packet_snapshot,
                'packets_per_box_snapshot' => $source->packets_per_box_snapshot,
                'status' => 'available',
                'is_family_pack' => $source->is_family_pack,
                'destination_hint' => $source->destination_hint,
            ]);

            $out = $this->move('transfer_out', $source, -$qty, $user, $total, $unitCost, $destId, $data['notes'] ?? 'Warehouse transfer out', $idem);
            $in = $this->move('transfer_in', $dest, $qty, $user, $total, $unitCost, null, $data['notes'] ?? 'Warehouse transfer in', $idem);
            $movements = [$out, $in];

            $this->audit->log(
                'liquid.transfer',
                "Transferred {$qty} liquid pcs ({$source->flavor_name}) to warehouse #{$destId}",
                $dest,
                'grn-liquid-stock',
                ['idempotency_key' => $idem]
            );

            $result = [
                'type' => 'TRANSFER',
                'source' => $source->fresh(),
                'destination' => $dest,
                'movements' => $movements,
            ];
        } elseif ($type === 'ADJUST') {
            $mv = $this->move('adjust_out', $source, -$qty, $user, $total, $unitCost, null, $data['notes'] ?? 'Leakage / spoilage write-off', $idem);
            $movements = [$mv];

            $this->audit->log(
                'liquid.adjust',
                "Wrote off {$qty} liquid pcs ({$source->flavor_name})",
                $source,
                'grn-liquid-stock',
                ['idempotency_key' => $idem]
            );

            $result = [
                'type' => 'ADJUST',
                'source' => $source->fresh(),
                'movements' => $movements,
            ];
        } else {
            throw ValidationException::withMessages(['type' => 'Action type must be TRANSFER or ADJUST.']);
        }

        $serializable = $this->serializeResult($result);
        $operation = LiquidStockOperation::query()->create([
            'idempotency_key' => $idem,
            'payload_hash' => $payloadHash,
            'action_type' => $type,
            'source_batch_id' => $source->id,
            'destination_batch_id' => $dest?->id,
            'quantity' => $qty,
            'warehouse_to_id' => $type === 'TRANSFER' ? (int) ($data['warehouse_to_id'] ?? null) : null,
            'request_payload' => $this->canonicalRequest($data),
            'result_payload' => $serializable,
            'created_by' => $user->id,
        ]);

        $result['operation_id'] = $operation->id;

        return $result;
    }

    /**
     * @return array{type:string, source:LiquidStockBatch, destination?:LiquidStockBatch, movements:array<int, StockMovement>, idempotent_replay:bool, operation_id:int}
     */
    protected function replayOrReject(LiquidStockOperation $existing, string $payloadHash): array
    {
        if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key already used with a different payload.',
            ]);
        }

        $payload = $existing->result_payload ?? [];
        $source = LiquidStockBatch::query()->find($payload['source_id'] ?? $existing->source_batch_id);
        $destination = ! empty($payload['destination_id'])
            ? LiquidStockBatch::query()->find($payload['destination_id'])
            : ($existing->destination_batch_id ? LiquidStockBatch::query()->find($existing->destination_batch_id) : null);
        $movementIds = $payload['movement_ids'] ?? [];
        $movements = StockMovement::query()->whereIn('id', $movementIds)->orderBy('id')->get()->all();

        $out = [
            'type' => $existing->action_type,
            'source' => $source,
            'movements' => $movements,
            'idempotent_replay' => true,
            'operation_id' => $existing->id,
        ];
        if ($destination) {
            $out['destination'] = $destination;
        }

        return $out;
    }

    /**
     * @param  array{type:string, batch_id:int|string, quantity:int|string, warehouse_to_id?:int|string|null, notes?:?string}  $data
     */
    protected function payloadHash(array $data): string
    {
        return hash('sha256', json_encode($this->canonicalRequest($data), JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param  array{type:string, batch_id:int|string, quantity:int|string, warehouse_to_id?:int|string|null, notes?:?string}  $data
     * @return array{type:string, batch_id:int, quantity:int, warehouse_to_id:?int, notes:string}
     */
    protected function canonicalRequest(array $data): array
    {
        $type = strtoupper((string) ($data['type'] ?? ''));

        return [
            'type' => $type,
            'batch_id' => (int) ($data['batch_id'] ?? 0),
            'quantity' => (int) ($data['quantity'] ?? 0),
            'warehouse_to_id' => $type === 'TRANSFER' ? (int) ($data['warehouse_to_id'] ?? 0) ?: null : null,
            'notes' => trim((string) ($data['notes'] ?? '')),
        ];
    }

    /**
     * @param  array{type:string, source:LiquidStockBatch, destination?:?LiquidStockBatch, movements:array<int, StockMovement>}  $result
     * @return array{type:string, source_id:int, destination_id:?int, movement_ids:array<int, int>}
     */
    protected function serializeResult(array $result): array
    {
        return [
            'type' => $result['type'],
            'source_id' => (int) $result['source']->id,
            'destination_id' => isset($result['destination']) ? (int) $result['destination']->id : null,
            'movement_ids' => array_map(fn (StockMovement $m) => (int) $m->id, $result['movements']),
        ];
    }

    protected function move(
        string $type,
        LiquidStockBatch $batch,
        int $qtyPcs,
        User $user,
        string $totalCost,
        string $unitCost,
        ?int $warehouseToId,
        string $notes,
        ?string $idempotencyKey = null
    ): StockMovement {
        $prefix = 'SM-'.now()->format('Ymd').'-';
        $count = StockMovement::query()->where('movement_number', 'like', $prefix.'%')->count() + 1;
        if ($idempotencyKey) {
            $notes = trim($notes.' [idem:'.$idempotencyKey.']');
        }

        return StockMovement::query()->create([
            'movement_number' => $prefix.str_pad((string) $count, 4, '0', STR_PAD_LEFT),
            'type' => $type,
            'liquid_stock_batch_id' => $batch->id,
            'product_id' => $batch->product_id,
            'warehouse_id' => $batch->warehouse_id,
            'warehouse_to_id' => $warehouseToId,
            'qty_pcs' => $qtyPcs,
            'unit_cost' => $unitCost,
            'total_cost' => $totalCost,
            'created_by' => $user->id,
            'notes' => $notes,
        ]);
    }
}
