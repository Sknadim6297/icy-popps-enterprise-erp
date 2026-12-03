<?php

namespace App\Services\Procurement;

use App\Enums\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusHistory;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PurchaseOrderService
{
    public function __construct(
        protected PackagingConverter $converter,
        protected AuditLogger $audit
    ) {}

    /**
     * @param  array{
     *   supplier_id:int,
     *   warehouse_id:int,
     *   order_date?:string,
     *   expected_delivery_date?:?string,
     *   payment_terms?:?string,
     *   discount_amount?:numeric,
     *   transport_charges?:numeric,
     *   other_charges?:numeric,
     *   remarks?:?string,
     *   idempotency_key?:?string,
     *   items: list<array>
     * }  $data
     */
    public function createDraft(array $data, User $user): PurchaseOrder
    {
        if (! empty($data['idempotency_key'])) {
            $existing = PurchaseOrder::query()
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing) {
                return $existing->load(['items', 'supplier', 'warehouse']);
            }
        }

        return DB::transaction(function () use ($data, $user) {
            $po = PurchaseOrder::query()->create([
                'po_number' => $this->nextPoNumber(),
                'order_date' => $data['order_date'] ?? now()->toDateString(),
                'supplier_id' => $data['supplier_id'],
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                'warehouse_id' => $data['warehouse_id'],
                'payment_terms' => $data['payment_terms'] ?? null,
                'discount_amount' => $data['discount_amount'] ?? 0,
                'transport_charges' => $data['transport_charges'] ?? 0,
                'other_charges' => $data['other_charges'] ?? 0,
                'status' => PurchaseOrderStatus::Draft,
                'created_by' => $user->id,
                'remarks' => $data['remarks'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            $this->syncItems($po, $data['items']);
            $this->recalculateTotals($po);
            $this->recordStatus($po, null, PurchaseOrderStatus::Draft, $user, 'Draft created');
            $this->audit->log('po.created', "Created draft PO {$po->po_number}", $po, 'supplier-purchase');

            return $po->fresh(['items', 'supplier', 'warehouse']);
        });
    }

    public function updateDraft(PurchaseOrder $po, array $data, User $user): PurchaseOrder
    {
        if ($po->status !== PurchaseOrderStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => 'Only draft purchase orders can be edited.',
            ]);
        }

        return DB::transaction(function () use ($po, $data, $user) {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            $po->fill([
                'order_date' => $data['order_date'] ?? $po->order_date,
                'supplier_id' => $data['supplier_id'] ?? $po->supplier_id,
                'expected_delivery_date' => array_key_exists('expected_delivery_date', $data)
                    ? $data['expected_delivery_date']
                    : $po->expected_delivery_date,
                'warehouse_id' => $data['warehouse_id'] ?? $po->warehouse_id,
                'payment_terms' => array_key_exists('payment_terms', $data)
                    ? $data['payment_terms']
                    : $po->payment_terms,
                'discount_amount' => $data['discount_amount'] ?? $po->discount_amount,
                'transport_charges' => $data['transport_charges'] ?? $po->transport_charges,
                'other_charges' => $data['other_charges'] ?? $po->other_charges,
                'remarks' => array_key_exists('remarks', $data) ? $data['remarks'] : $po->remarks,
            ]);
            $po->save();

            if (isset($data['items'])) {
                $po->items()->delete();
                $this->syncItems($po, $data['items']);
            }

            $this->recalculateTotals($po);
            $this->audit->log('po.updated', "Updated draft PO {$po->po_number}", $po, 'supplier-purchase');

            return $po->fresh(['items', 'supplier', 'warehouse']);
        });
    }

    public function submitForApproval(PurchaseOrder $po, User $user): PurchaseOrder
    {
        return $this->transition($po, PurchaseOrderStatus::PendingApproval, $user, 'Submitted for approval');
    }

    public function approve(PurchaseOrder $po, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $user) {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $this->assertTransition($po, PurchaseOrderStatus::Approved);

            $from = $po->status;
            $po->status = PurchaseOrderStatus::Approved;
            $po->approved_by = $user->id;
            $po->approved_at = now();
            $po->save();

            $this->recordStatus($po, $from, PurchaseOrderStatus::Approved, $user, 'Approved');
            $this->audit->log('po.approved', "Approved PO {$po->po_number} (no inventory impact)", $po, 'supplier-purchase');

            return $po->fresh(['items', 'supplier', 'warehouse']);
        });
    }

    public function reject(PurchaseOrder $po, User $user, string $reason): PurchaseOrder
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Rejection reason is required.']);
        }

        return DB::transaction(function () use ($po, $user, $reason) {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $this->assertTransition($po, PurchaseOrderStatus::Rejected);

            $from = $po->status;
            $po->status = PurchaseOrderStatus::Rejected;
            $po->rejected_by = $user->id;
            $po->rejected_at = now();
            $po->rejection_reason = $reason;
            $po->save();

            $this->recordStatus($po, $from, PurchaseOrderStatus::Rejected, $user, $reason);
            $this->audit->log('po.rejected', "Rejected PO {$po->po_number}: {$reason}", $po, 'supplier-purchase');

            return $po->fresh(['items', 'supplier', 'warehouse']);
        });
    }

    public function sendToSupplier(PurchaseOrder $po, User $user): PurchaseOrder
    {
        return $this->transition($po, PurchaseOrderStatus::SentToSupplier, $user, 'Sent to supplier');
    }

    public function confirm(PurchaseOrder $po, User $user): PurchaseOrder
    {
        return $this->transition($po, PurchaseOrderStatus::Confirmed, $user, 'Supplier confirmed');
    }

    public function cancel(PurchaseOrder $po, User $user, string $reason): PurchaseOrder
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Cancellation reason is required.']);
        }

        return DB::transaction(function () use ($po, $user, $reason) {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $this->assertTransition($po, PurchaseOrderStatus::Cancelled);

            $from = $po->status;
            $po->status = PurchaseOrderStatus::Cancelled;
            $po->cancelled_by = $user->id;
            $po->cancelled_at = now();
            $po->cancellation_reason = $reason;
            $po->save();

            $this->recordStatus($po, $from, PurchaseOrderStatus::Cancelled, $user, $reason);
            $this->audit->log('po.cancelled', "Cancelled PO {$po->po_number}: {$reason}", $po, 'supplier-purchase');

            return $po->fresh(['items', 'supplier', 'warehouse']);
        });
    }

    /**
     * GRN integration hook — only GRN module should call this.
     */
    public function markReceiving(PurchaseOrder $po, PurchaseOrderStatus $status, User $user, string $notes = ''): PurchaseOrder
    {
        if (! $status->isReceivingStatus()) {
            throw new InvalidArgumentException('Invalid receiving status.');
        }

        return $this->transition($po, $status, $user, $notes ?: 'Updated by GRN');
    }

    protected function transition(PurchaseOrder $po, PurchaseOrderStatus $to, User $user, string $notes): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $to, $user, $notes) {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            $this->assertTransition($po, $to);

            $from = $po->status;
            $po->status = $to;
            $po->save();

            $this->recordStatus($po, $from, $to, $user, $notes);
            $this->audit->log('po.status', "PO {$po->po_number}: {$from->value} → {$to->value}", $po, 'supplier-purchase', [
                'from' => $from->value,
                'to' => $to->value,
            ]);

            return $po->fresh(['items', 'supplier', 'warehouse']);
        });
    }

    protected function assertTransition(PurchaseOrder $po, PurchaseOrderStatus $to): void
    {
        if (! $po->status->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => "Cannot transition from {$po->status->label()} to {$to->label()}.",
            ]);
        }
    }

    /**
     * @param  list<array>  $items
     */
    protected function syncItems(PurchaseOrder $po, array $items): void
    {
        if (count($items) < 1) {
            throw ValidationException::withMessages(['items' => 'At least one line item is required.']);
        }

        foreach ($items as $row) {
            /** @var Product $product */
            $product = Product::query()->with(['flavor', 'size'])->findOrFail($row['product_id']);

            $ppp = (int) ($row['pieces_per_packet'] ?? $product->pieces_per_packet);
            $ppb = (int) ($row['packets_per_box'] ?? $product->packets_per_box);

            $boxes = (int) ($row['qty_boxes'] ?? 0);
            $packets = (int) ($row['qty_packets'] ?? 0);
            $pieces = (int) ($row['qty_pieces'] ?? 0);

            if (isset($row['quantity'], $row['order_unit']) && $boxes === 0 && $packets === 0 && $pieces === 0) {
                $total = $this->converter->toPieces((int) $row['quantity'], (string) $row['order_unit'], $ppp, $ppb);
                $pieces = $total;
                $boxes = 0;
                $packets = 0;
            } else {
                $total = $this->converter->mixToPieces($boxes, $packets, $pieces, $ppp, $ppb);
            }

            $rate = number_format((float) $row['unit_rate'], 4, '.', '');
            if (bccomp($rate, '0', 4) <= 0) {
                throw ValidationException::withMessages(['unit_rate' => 'Purchase rate must be greater than zero.']);
            }

            // Server-side amount — never trust client line_total
            $lineDiscount = number_format((float) ($row['line_discount'] ?? 0), 2, '.', '');
            $gross = $this->converter->lineAmount($total, $rate);
            $lineTotal = bcsub($gross, $lineDiscount, 2);
            if (bccomp($lineTotal, '0', 2) < 0) {
                throw ValidationException::withMessages(['line_discount' => 'Line discount cannot exceed line amount.']);
            }

            // Optional client total_pieces check
            if (isset($row['client_total_pieces']) && (int) $row['client_total_pieces'] !== $total) {
                throw ValidationException::withMessages([
                    'items' => 'Client quantity does not match server packaging conversion.',
                ]);
            }

            PurchaseOrderItem::query()->create([
                'purchase_order_id' => $po->id,
                'product_id' => $product->id,
                'flavor_id' => $product->flavor_id,
                'size_id' => $product->size_id,
                'product_name' => $product->name,
                'flavor_name' => $product->flavor->name,
                'size_name' => $product->size->name,
                'sku' => $product->sku,
                'qty_boxes' => $boxes,
                'qty_packets' => $packets,
                'qty_pieces' => $pieces,
                'total_pieces' => $total,
                'pieces_per_packet_snapshot' => $ppp,
                'packets_per_box_snapshot' => $ppb,
                'order_unit' => $row['order_unit'] ?? 'pcs',
                'unit_rate' => $rate,
                'line_discount' => $lineDiscount,
                'line_total' => $lineTotal,
            ]);
        }
    }

    public function recalculateTotals(PurchaseOrder $po): void
    {
        $po->load('items');
        $subtotal = '0.00';
        $totalPieces = 0;

        foreach ($po->items as $item) {
            $subtotal = bcadd($subtotal, (string) $item->line_total, 2);
            $totalPieces += (int) $item->total_pieces;
        }

        $discount = number_format((float) $po->discount_amount, 2, '.', '');
        $transport = number_format((float) $po->transport_charges, 2, '.', '');
        $other = number_format((float) $po->other_charges, 2, '.', '');

        $total = bcadd(bcadd(bcsub($subtotal, $discount, 2), $transport, 2), $other, 2);

        $po->forceFill([
            'subtotal' => $subtotal,
            'total_amount' => $total,
            'total_pieces' => $totalPieces,
        ])->save();
    }

    protected function recordStatus(
        PurchaseOrder $po,
        ?PurchaseOrderStatus $from,
        PurchaseOrderStatus $to,
        User $user,
        string $notes
    ): void {
        PurchaseOrderStatusHistory::query()->create([
            'purchase_order_id' => $po->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'changed_by' => $user->id,
            'notes' => $notes,
        ]);
    }

    public function nextPoNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "PO-{$year}-";

        $last = PurchaseOrder::withTrashed()
            ->where('po_number', 'like', $prefix.'%')
            ->orderByDesc('po_number')
            ->value('po_number');

        $seq = 101;
        if ($last && preg_match('/PO-\d{4}-(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }
}
