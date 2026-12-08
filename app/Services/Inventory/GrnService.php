<?php

namespace App\Services\Inventory;

use App\Enums\GrnStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\GrnReceipt;
use App\Models\LiquidStockBatch;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\SupplierClaim;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Accounting\AccountingPostingService;
use App\Services\Procurement\PackagingConverter;
use App\Services\Procurement\PurchaseOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GrnService
{
    public function __construct(
        protected PackagingConverter $converter,
        protected PurchaseOrderService $orders,
        protected AuditLogger $audit,
        protected AccountingPostingService $accounting
    ) {}

    /**
     * Create a draft GRN (no inventory impact).
     *
     * @param  array{
     *   purchase_order_id:int,
     *   received_pcs:int,
     *   damaged_pcs:int,
     *   batch_number:string,
     *   expiry_date:string,
     *   idempotency_key?:?string,
     *   remarks?:?string
     * }  $data
     */
    public function createDraft(array $data, User $user): GrnReceipt
    {
        if (! empty($data['idempotency_key'])) {
            $existing = GrnReceipt::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing->load(['purchaseOrder', 'warehouse', 'product', 'supplier']);
            }
        }

        return DB::transaction(function () use ($data, $user) {
            /** @var PurchaseOrder $po */
            $po = PurchaseOrder::query()->with('items')->whereKey($data['purchase_order_id'])->lockForUpdate()->firstOrFail();
            $this->assertPoReceivable($po);

            $item = $this->resolveOpenItem($po);
            $ordered = (int) $item->total_pieces;
            $prevReceived = (int) $item->received_pieces;
            $remaining = max(0, $ordered - $prevReceived);

            if ($remaining < 1) {
                throw ValidationException::withMessages(['purchase_order_id' => 'This PO has no remaining quantity to receive.']);
            }

            $received = max(0, (int) $data['received_pcs']);
            $damaged = max(0, (int) $data['damaged_pcs']);

            if ($received < 1) {
                throw ValidationException::withMessages(['received_pcs' => 'Physical received quantity must be at least 1.']);
            }
            if ($damaged > $received) {
                throw ValidationException::withMessages(['damaged_pcs' => 'Damaged pcs cannot exceed physical received pcs.']);
            }

            $accepted = $received - $damaged;
            $stocked = min($accepted, $remaining);
            $excess = max(0, $accepted - $remaining);
            // Variance shortage vs remaining (informational). Supplier debit notes claim damaged
            // always; under-receipt shortage is claimed only when this GRN closes the PO line
            // (received covers no further intentional partial — i.e. accepted+damage path when
            // remaining after stocked is still open only if received < remaining intentionally).
            $shortage = max(0, $remaining - $received);
            $closesLine = ($stocked + $damaged + $prevReceived) >= $ordered || $received >= $remaining;
            $claimPcs = $damaged + ($closesLine ? $shortage : 0);

            $rate = number_format((float) $item->unit_rate, 4, '.', '');
            $acceptedValue = $this->converter->lineAmount($stocked, $rate);
            $claimValue = $claimPcs > 0 ? $this->converter->lineAmount($claimPcs, $rate) : '0.00';

            $isFamily = stripos($item->flavor_name, 'FAMILY PACK') !== false;

            $grn = GrnReceipt::query()->create([
                'grn_number' => $this->nextGrnNumber(),
                'purchase_order_id' => $po->id,
                'purchase_order_item_id' => $item->id,
                'supplier_id' => $po->supplier_id,
                'warehouse_id' => $po->warehouse_id,
                'product_id' => $item->product_id,
                'flavor_name' => $item->flavor_name,
                'size_name' => $item->size_name,
                'status' => GrnStatus::Draft,
                'ordered_pcs' => $ordered,
                'previously_received_pcs' => $prevReceived,
                'received_pcs' => $received,
                'damaged_pcs' => $damaged,
                'accepted_pcs' => $accepted,
                'stocked_pcs' => $stocked,
                'shortage_pcs' => $shortage,
                'excess_pcs' => $excess,
                'excess_approved_pcs' => 0,
                'batch_number' => trim($data['batch_number']),
                'expiry_date' => $data['expiry_date'],
                'pieces_per_packet_snapshot' => (int) $item->pieces_per_packet_snapshot,
                'packets_per_box_snapshot' => (int) $item->packets_per_box_snapshot,
                'unit_rate_snapshot' => $rate,
                'accepted_value' => $acceptedValue,
                'claim_value' => $claimValue,
                'is_family_pack' => $isFamily,
                'destination_hint' => $isFamily ? 'UN-FREEZE' : null,
                'created_by' => $user->id,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'remarks' => $data['remarks'] ?? null,
            ]);

            $this->audit->log('grn.created', "Created draft GRN {$grn->grn_number} for {$po->po_number} (no stock impact)", $grn, 'grn-liquid-stock');

            return $grn->fresh(['purchaseOrder', 'warehouse', 'product', 'supplier']);
        });
    }

    /**
     * Post draft GRN to liquid stock (idempotent). Damaged never enters sellable stock.
     * Excess is held, not available, until approveExcess.
     */
    public function post(GrnReceipt $grn, User $user): GrnReceipt
    {
        return DB::transaction(function () use ($grn, $user) {
            /** @var GrnReceipt $grn */
            $grn = GrnReceipt::query()->whereKey($grn->id)->lockForUpdate()->firstOrFail();

            if ($grn->status === GrnStatus::Posted) {
                return $grn->fresh(['purchaseOrder', 'warehouse', 'product', 'supplier', 'liquidBatches']);
            }
            if ($grn->status !== GrnStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'Only draft GRNs can be posted.']);
            }

            /** @var PurchaseOrder $po */
            $po = PurchaseOrder::query()->with('items')->whereKey($grn->purchase_order_id)->lockForUpdate()->firstOrFail();
            $this->assertPoReceivable($po);

            /** @var PurchaseOrderItem $item */
            $item = PurchaseOrderItem::query()->whereKey($grn->purchase_order_item_id)->lockForUpdate()->firstOrFail();
            $remaining = max(0, (int) $item->total_pieces - (int) $item->received_pieces);
            if ($grn->stocked_pcs > $remaining) {
                throw ValidationException::withMessages(['received_pcs' => 'Remaining PO quantity changed; recreate GRN.']);
            }

            $availableBatch = null;
            if ($grn->stocked_pcs > 0) {
                if ($grn->is_family_pack) {
                    // Prototype: Family Pack skips liquid and credits UN-FREEZE ambient zone (Module 4).
                    $zone = app(FreezingService::class)->creditUnfreezeFromGrn($grn, (int) $grn->stocked_pcs, $user);
                    if (! $zone) {
                        throw ValidationException::withMessages([
                            'is_family_pack' => 'UN-FREEZE ambient zone is not registered. Family Pack GRN cannot be posted.',
                        ]);
                    }
                    StockMovement::query()->create([
                        'movement_number' => $this->nextMovementNumber(),
                        'type' => 'grn_unfreeze_in',
                        'liquid_stock_batch_id' => null,
                        'product_id' => $grn->product_id,
                        'warehouse_id' => $grn->warehouse_id,
                        'qty_pcs' => $grn->stocked_pcs,
                        'unit_cost' => $grn->unit_rate_snapshot,
                        'total_cost' => $grn->accepted_value,
                        'reference_type' => GrnReceipt::class,
                        'reference_id' => $grn->id,
                        'created_by' => $user->id,
                        'notes' => "GRN {$grn->grn_number} Family Pack → UN-FREEZE",
                    ]);
                } else {
                    $availableBatch = LiquidStockBatch::query()->create([
                        'batch_code' => $grn->batch_number,
                        'product_id' => $grn->product_id,
                        'flavor_name' => $grn->flavor_name,
                        'size_name' => $grn->size_name,
                        'warehouse_id' => $grn->warehouse_id,
                        'grn_receipt_id' => $grn->id,
                        'purchase_order_id' => $grn->purchase_order_id,
                        'expiry_date' => $grn->expiry_date,
                        'available_pcs' => $grn->stocked_pcs,
                        'held_pcs' => 0,
                        'cost_per_piece' => $grn->unit_rate_snapshot,
                        'pieces_per_packet_snapshot' => $grn->pieces_per_packet_snapshot,
                        'packets_per_box_snapshot' => $grn->packets_per_box_snapshot,
                        'status' => 'available',
                        'is_family_pack' => $grn->is_family_pack,
                        'destination_hint' => $grn->destination_hint,
                    ]);

                    $this->recordMovement(
                        'grn_in',
                        $availableBatch,
                        $grn->stocked_pcs,
                        $grn,
                        $user,
                        "GRN {$grn->grn_number} accepted stock in"
                    );
                }
            }

            if ($grn->excess_pcs > 0) {
                if ($grn->is_family_pack) {
                    // Family Pack excess stays pending on the GRN — never enters liquid available stock.
                    $this->audit->log(
                        'grn.excess_held',
                        "Held {$grn->excess_pcs} Family Pack excess pcs from {$grn->grn_number} (pending UN-FREEZE release)",
                        $grn,
                        'grn-liquid-stock'
                    );
                } else {
                    $heldBatch = LiquidStockBatch::query()->create([
                        'batch_code' => $grn->batch_number.'-X',
                        'product_id' => $grn->product_id,
                        'flavor_name' => $grn->flavor_name,
                        'size_name' => $grn->size_name,
                        'warehouse_id' => $grn->warehouse_id,
                        'grn_receipt_id' => $grn->id,
                        'purchase_order_id' => $grn->purchase_order_id,
                        'expiry_date' => $grn->expiry_date,
                        'available_pcs' => 0,
                        'held_pcs' => $grn->excess_pcs,
                        'cost_per_piece' => $grn->unit_rate_snapshot,
                        'pieces_per_packet_snapshot' => $grn->pieces_per_packet_snapshot,
                        'packets_per_box_snapshot' => $grn->packets_per_box_snapshot,
                        'status' => 'held_excess',
                        'is_family_pack' => false,
                        'destination_hint' => $grn->destination_hint,
                    ]);

                    $this->audit->log(
                        'grn.excess_held',
                        "Held {$grn->excess_pcs} excess pcs from {$grn->grn_number} (not available)",
                        $heldBatch,
                        'grn-liquid-stock'
                    );
                }
            }

            // Advance PO by stocked + damaged (physical accounted). Excess never closes PO qty.
            $item->received_pieces = (int) $item->received_pieces + (int) $grn->stocked_pcs + (int) $grn->damaged_pcs;
            $item->save();

            $po->received_pieces = (int) $po->items()->sum('received_pieces');
            $po->save();

            // Match createDraft claim rule: shortage only when this GRN closes the PO line.
            $ordered = (int) $grn->ordered_pcs;
            $prevReceived = (int) $grn->previously_received_pcs;
            $remainingAtDraft = max(0, $ordered - $prevReceived);
            $closesLine = ((int) $grn->stocked_pcs + (int) $grn->damaged_pcs + $prevReceived) >= $ordered
                || (int) $grn->received_pcs >= $remainingAtDraft;
            $claimPcs = (int) $grn->damaged_pcs + ($closesLine ? (int) $grn->shortage_pcs : 0);
            if ($claimPcs > 0) {
                $rate = number_format((float) $grn->unit_rate_snapshot, 4, '.', '');
                $claimAmount = $this->converter->lineAmount($claimPcs, $rate);
                SupplierClaim::query()->create([
                    'claim_number' => $this->nextClaimNumber(),
                    'supplier_id' => $grn->supplier_id,
                    'purchase_order_id' => $grn->purchase_order_id,
                    'grn_receipt_id' => $grn->id,
                    'item_label' => trim($grn->flavor_name.' '.$grn->size_name),
                    'pcs' => $claimPcs,
                    'amount' => $claimAmount,
                    'reason' => $grn->damaged_pcs > 0 && $closesLine && (int) $grn->shortage_pcs > 0
                        ? 'mixed'
                        : ((int) $grn->damaged_pcs > 0 ? 'damage' : 'shortage'),
                    'status' => 'open',
                    'created_by' => $user->id,
                ]);
            }

            $totalOrdered = (int) $po->items()->sum('total_pieces');
            $totalReceived = (int) $po->items()->sum('received_pieces');
            $newStatus = $totalReceived >= $totalOrdered
                ? PurchaseOrderStatus::FullyReceived
                : PurchaseOrderStatus::PartiallyReceived;

            $po->refresh();
            if ($po->status !== $newStatus) {
                $this->orders->markReceiving($po, $newStatus, $user, "GRN {$grn->grn_number} posted");
            }

            $grn->status = GrnStatus::Posted;
            $grn->posted_by = $user->id;
            $grn->posted_at = now();
            $grn->save();

            if ((string) $grn->accepted_value !== '0.00') {
                $this->accounting->post([
                    'entry_date' => $grn->posted_at->toDateString(), 'source_type' => GrnReceipt::class, 'source_id' => $grn->id,
                    'source_key' => 'grn:'.$grn->id, 'narration' => 'Accepted GRN '.$grn->grn_number,
                    'lines' => [
                        ['account_code' => '1200', 'debit' => (string) $grn->accepted_value, 'credit' => '0'],
                        ['account_code' => '2010', 'debit' => '0', 'credit' => (string) $grn->accepted_value],
                    ],
                ], $user);
            }

            $this->audit->log(
                'grn.posted',
                "Posted GRN {$grn->grn_number}: +{$grn->stocked_pcs} pcs liquid (accepted_value {$grn->accepted_value}; A/P deferred to Accounts)",
                $grn,
                'grn-liquid-stock',
                ['stocked_pcs' => $grn->stocked_pcs, 'excess_pcs' => $grn->excess_pcs, 'damaged_pcs' => $grn->damaged_pcs]
            );

            return $grn->fresh(['purchaseOrder', 'warehouse', 'product', 'supplier', 'liquidBatches', 'claims']);
        });
    }

    /** Create draft and post in one authorized action (prototype "Post GRN to Stock"). */
    public function createAndPost(array $data, User $user): GrnReceipt
    {
        $draft = $this->createDraft($data, $user);

        return $this->post($draft, $user);
    }

    /**
     * Release held excess into available liquid stock.
     */
    public function approveExcess(GrnReceipt $grn, User $user, ?int $pcs = null): GrnReceipt
    {
        return DB::transaction(function () use ($grn, $user, $pcs) {
            $grn = GrnReceipt::query()->whereKey($grn->id)->lockForUpdate()->firstOrFail();
            if ($grn->status !== GrnStatus::Posted) {
                throw ValidationException::withMessages(['status' => 'GRN must be posted before approving excess.']);
            }

            $pending = (int) $grn->excess_pcs - (int) $grn->excess_approved_pcs;
            if ($pending < 1) {
                throw ValidationException::withMessages(['excess_pcs' => 'No pending excess to approve.']);
            }

            $release = $pcs === null ? $pending : min($pending, max(0, $pcs));
            if ($release < 1) {
                throw ValidationException::withMessages(['excess_pcs' => 'Release quantity must be at least 1.']);
            }

            $this->accounting->requireRecognizedGrn($grn);
            $rate = (string) $grn->unit_rate_snapshot;
            $value = $this->converter->lineAmount($release, $rate);
            $approved = (int) $grn->excess_approved_pcs + $release;
            if ($value === '0.00') {
                throw ValidationException::withMessages(['excess_pcs' => 'Approved excess requires a positive inventory value.']);
            }
            $this->accounting->post([
                'entry_date' => now()->toDateString(), 'source_type' => GrnReceipt::class, 'source_id' => $grn->id,
                'source_key' => 'grn-excess:'.$grn->id.':'.$approved,
                'narration' => 'Approved excess for '.$grn->grn_number,
                'lines' => [
                    ['account_code' => '1200', 'debit' => $value, 'credit' => '0'],
                    ['account_code' => '2010', 'debit' => '0', 'credit' => $value],
                ],
            ], $user);

            if ($grn->is_family_pack) {
                $zone = app(FreezingService::class)->creditUnfreezeFromGrn($grn, $release, $user);
                if (! $zone) {
                    throw ValidationException::withMessages([
                        'excess_pcs' => 'UN-FREEZE ambient zone is not registered. Cannot release Family Pack excess.',
                    ]);
                }
                StockMovement::query()->create([
                    'movement_number' => $this->nextMovementNumber(),
                    'type' => 'excess_release_unfreeze',
                    'liquid_stock_batch_id' => null,
                    'product_id' => $grn->product_id,
                    'warehouse_id' => $grn->warehouse_id,
                    'qty_pcs' => $release,
                    'unit_cost' => $grn->unit_rate_snapshot,
                    'total_cost' => $value,
                    'reference_type' => GrnReceipt::class,
                    'reference_id' => $grn->id,
                    'created_by' => $user->id,
                    'notes' => "Approved Family Pack excess from {$grn->grn_number} → UN-FREEZE",
                ]);
            } else {
                /** @var LiquidStockBatch|null $held */
                $held = LiquidStockBatch::query()
                    ->where('grn_receipt_id', $grn->id)
                    ->where('status', 'held_excess')
                    ->lockForUpdate()
                    ->first();

                if (! $held || (int) $held->held_pcs < $release) {
                    throw ValidationException::withMessages(['excess_pcs' => 'Held excess batch not found or insufficient.']);
                }

                $held->held_pcs = (int) $held->held_pcs - $release;
                if ($held->held_pcs === 0) {
                    $held->status = 'depleted';
                }
                $held->save();

                $available = LiquidStockBatch::query()->create([
                    'batch_code' => $grn->batch_number.'-EX'.($grn->excess_approved_pcs ? '-'.$approved : ''),
                    'product_id' => $grn->product_id,
                    'flavor_name' => $grn->flavor_name,
                    'size_name' => $grn->size_name,
                    'warehouse_id' => $grn->warehouse_id,
                    'grn_receipt_id' => $grn->id,
                    'purchase_order_id' => $grn->purchase_order_id,
                    'expiry_date' => $grn->expiry_date,
                    'available_pcs' => $release,
                    'held_pcs' => 0,
                    'cost_per_piece' => $grn->unit_rate_snapshot,
                    'pieces_per_packet_snapshot' => $grn->pieces_per_packet_snapshot,
                    'packets_per_box_snapshot' => $grn->packets_per_box_snapshot,
                    'status' => 'available',
                    'is_family_pack' => false,
                    'destination_hint' => $grn->destination_hint,
                ]);

                $this->recordMovement('excess_release', $available, $release, $grn, $user, "Approved excess from {$grn->grn_number}");
            }

            $grn->excess_approved_pcs = $approved;
            $grn->accepted_value = bcadd((string) $grn->accepted_value, $value, 2);
            $grn->save();

            $this->audit->log('grn.excess_approved', "Approved {$release} excess pcs on {$grn->grn_number}", $grn, 'grn-liquid-stock');

            return $grn->fresh(['liquidBatches']);
        });
    }

    protected function assertPoReceivable(PurchaseOrder $po): void
    {
        $ok = in_array($po->status, [
            PurchaseOrderStatus::Approved,
            PurchaseOrderStatus::SentToSupplier,
            PurchaseOrderStatus::Confirmed,
            PurchaseOrderStatus::PartiallyReceived,
        ], true);

        if (! $ok) {
            throw ValidationException::withMessages([
                'purchase_order_id' => "PO {$po->po_number} is not open for GRN ({$po->status->label()}).",
            ]);
        }
    }

    protected function resolveOpenItem(PurchaseOrder $po): PurchaseOrderItem
    {
        $item = $po->items->first(function (PurchaseOrderItem $i) {
            return (int) $i->received_pieces < (int) $i->total_pieces;
        }) ?? $po->items->first();

        if (! $item) {
            throw ValidationException::withMessages(['purchase_order_id' => 'PO has no line items.']);
        }

        return $item;
    }

    protected function recordMovement(
        string $type,
        LiquidStockBatch $batch,
        int $qtyPcs,
        GrnReceipt $grn,
        User $user,
        string $notes
    ): StockMovement {
        return StockMovement::query()->create([
            'movement_number' => $this->nextMovementNumber(),
            'type' => $type,
            'liquid_stock_batch_id' => $batch->id,
            'product_id' => $batch->product_id,
            'warehouse_id' => $batch->warehouse_id,
            'qty_pcs' => $qtyPcs,
            'unit_cost' => $batch->cost_per_piece,
            'total_cost' => $this->converter->lineAmount($qtyPcs, number_format((float) $batch->cost_per_piece, 4, '.', '')),
            'reference_type' => GrnReceipt::class,
            'reference_id' => $grn->id,
            'created_by' => $user->id,
            'notes' => $notes,
        ]);
    }

    public function nextGrnNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "GRN-{$year}-";
        // Numeric max — string orderByDesc breaks when legacy numbers lack zero-padding
        // (e.g. GRN-2026-002 > GRN-2026-0003 lexicographically, causing duplicate 0003).
        $maxSeq = GrnReceipt::withTrashed()
            ->where('grn_number', 'like', $prefix.'%')
            ->pluck('grn_number')
            ->map(function (string $number) use ($prefix): int {
                $suffix = substr($number, strlen($prefix));

                return ctype_digit($suffix) ? (int) $suffix : 0;
            })
            ->max();

        $seq = ((int) $maxSeq) + 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function nextClaimNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "CLM-{$year}-";
        $last = SupplierClaim::query()->where('claim_number', 'like', $prefix.'%')->orderByDesc('claim_number')->value('claim_number');
        $seq = 10;
        if ($last && preg_match('/CLM-\d{4}-(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }

    public function nextMovementNumber(): string
    {
        $prefix = 'SM-'.now()->format('Ymd').'-';
        $count = StockMovement::query()->where('movement_number', 'like', $prefix.'%')->count() + 1;

        return $prefix.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
    }
}
