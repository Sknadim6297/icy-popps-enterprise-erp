<?php

namespace App\Services\Inventory;

use App\Models\Company;
use App\Models\Counter;
use App\Models\Freezer;
use App\Models\FreezingBatch;
use App\Models\FrozenDispatch;
use App\Models\FrozenZoneStock;
use App\Models\PosCounterShift;
use App\Models\PosSale;
use App\Models\PosSaleAllocation;
use App\Models\PosSaleItem;
use App\Models\PosSaleReturn;
use App\Models\PosSaleReturnItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuditLogger;
use App\Services\Accounting\AccountingPostingService;
use App\Services\Inventory\FreezingService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CounterPosService
{
    public function __construct(
        protected FrozenWarehouseService $frozen,
        protected AuditLogger $audit,
        protected AccountingPostingService $accounting
    ) {}

    public function payload(array $filters = []): array
    {
        $counters = Counter::query()->with('warehouse')->orderBy('code')->get();
        $counterId = isset($filters['counter_id']) ? (int) $filters['counter_id'] : null;
        $counter = $counterId ? $counters->firstWhere('id', $counterId) : $counters->firstWhere('is_active', true);
        $zones = collect();
        $products = collect();

        if ($counter) {
            $zoneCodes = $this->zoneCodesForWarehouse((int) $counter->warehouse_id);
            $zones = FrozenZoneStock::query()->whereIn('zone_code', $zoneCodes)->with(['product.category', 'product.flavor', 'product.size'])->orderBy('zone_code')->get();
            $products = $zones->map(function (FrozenZoneStock $zone) {
                $layers = $this->frozen->remainingLayers($zone);
                $available = array_sum(array_map(fn ($layer) => $layer['expired'] ? 0 : (int) $layer['remaining_pcs'], $layers));
                $product = $zone->product;
                if (! $product || ! $product->is_active || $available < 1) {
                    return null;
                }

                return [
                    'product_id' => $product->id,
                    'zone_stock_id' => $zone->id,
                    'zone' => $zone->zone_code,
                    'code' => $product->product_code,
                    'name' => $product->name,
                    'category_id' => $product->category_id,
                    'category' => $product->category?->name,
                    'flavor_id' => $product->flavor_id,
                    'flavor' => $product->flavor?->name ?? $zone->flavor_name,
                    'size_id' => $product->size_id,
                    'size' => $product->size?->name ?? $zone->size_name,
                    'price_per_piece' => (float) $product->selling_price,
                    'mrp_per_piece' => (float) $product->mrp,
                    'available_pcs' => $available,
                    'pieces_per_packet' => (int) $product->pieces_per_packet,
                    'packets_per_box' => (int) $product->packets_per_box,
                    'batch_layers' => count(array_filter($layers, fn ($layer) => ! $layer['expired'] && $layer['remaining_pcs'] > 0)),
                ];
            })->filter()->values();
        }

        $sales = $this->salesQuery($filters)->with(['counter', 'items'])->orderByDesc('sold_at')->paginate(15);
        $today = now()->toDateString();
        $todaySales = PosSale::query()->whereDate('sold_at', $today)->where('status', 'completed');
        $todayReturns = PosSaleReturn::query()->whereDate('processed_at', $today)->where('status', 'completed');
        $gross = (float) (clone $todaySales)->sum('subtotal');
        $collectedSales = (float) (clone $todaySales)->sum('total_amount');
        $discounts = (float) (clone $todaySales)->sum('discount_amount');
        $refunds = (float) (clone $todayReturns)->sum('refund_amount');
        $units = (int) PosSaleItem::query()->whereHas('sale', fn ($q) => $q->whereDate('sold_at', $today)->where('status', 'completed'))->sum('quantity_pcs');
        $returnedUnits = (int) PosSaleReturnItem::query()->whereHas('saleReturn', fn ($q) => $q->whereDate('processed_at', $today))->sum('qty_pcs');
        $activeShift = $counter ? PosCounterShift::query()->where('counter_id', $counter->id)->where('status', 'open')->first() : null;
        $shiftHistory = PosCounterShift::query()->with('counter')->where('status', 'closed')
            ->when($counterId, fn ($query) => $query->where('counter_id', $counterId))
            ->orderByDesc('closed_at')->limit(20)->get();

        return [
            'counters' => $counters->map(fn (Counter $c) => [
                'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'operator_name' => $c->operator_name,
                'warehouse_id' => $c->warehouse_id, 'warehouse' => $c->warehouse?->name, 'location' => $c->location,
                'is_active' => (bool) $c->is_active,
            ])->values(),
            'selected_counter_id' => $counter?->id,
            'products' => $products,
            'filters' => [
                'categories' => $products->pluck('category')->filter()->unique()->sort()->values(),
                'flavors' => $products->pluck('flavor')->filter()->unique()->sort()->values(),
                'sizes' => $products->pluck('size')->filter()->unique()->sort()->values(),
            ],
            'active_shift' => $activeShift ? [...$this->serializeShift($activeShift), ...$this->shiftExpected($activeShift)] : null,
            'shift_history' => $shiftHistory->map(fn (PosCounterShift $shift) => [
                'id' => $shift->id, 'counter_code' => $shift->counter?->code, 'operator_name' => $shift->operator_name,
                'opened_at' => $shift->opened_at?->toDateTimeString(), 'closed_at' => $shift->closed_at?->toDateTimeString(),
                'expected_cash' => (float) $shift->expected_cash, 'cash_counted' => (float) $shift->cash_counted,
                'cash_variance' => (float) $shift->cash_variance, 'expected_upi' => (float) $shift->expected_upi,
                'upi_counted' => (float) $shift->upi_counted, 'upi_variance' => (float) $shift->upi_variance,
                'expected_card' => (float) $shift->expected_card, 'card_counted' => (float) $shift->card_counted,
                'card_variance' => (float) $shift->card_variance, 'variance_reason' => $shift->variance_reason,
            ])->values(),
            'history' => $sales->through(fn (PosSale $sale) => $this->serializeSaleSummary($sale)),
            'kpis' => [
                'active_counters' => $counters->where('is_active', true)->count(),
                'gross_sales' => round($gross, 2), 'discounts' => round($discounts, 2),
                'refunds' => round($refunds, 2), 'net_sales' => round($collectedSales - $refunds, 2),
                'units_sold' => $units, 'units_returned' => $returnedUnits,
                'cash_collected' => round($this->todayNetPayment('CASH'), 2),
                'upi_collected' => round($this->todayNetPayment('UPI'), 2),
                'card_collected' => round($this->todayNetPayment('CARD'), 2),
                'cogs' => round($this->todayCogs(), 2),
                'gross_profit' => round(($collectedSales - $refunds) - $this->todayCogs(), 2),
            ],
            'business' => ['name' => Company::query()->where('is_active', true)->orderBy('id')->value('name') ?? config('app.name')],
        ];
    }

    public function storeCounter(array $data, User $user): Counter
    {
        $counter = Counter::query()->create([
            'code' => strtoupper(trim($data['code'])), 'name' => trim($data['name']),
            'operator_name' => trim($data['operator_name']), 'warehouse_id' => $data['warehouse_id'],
            'location' => $data['location'] ?? null, 'is_active' => true, 'created_by' => $user->id,
        ]);
        $this->audit->log('pos.counter.register', "Registered counter {$counter->code}", $counter, 'counter-pos');

        return $counter;
    }

    public function updateCounter(Counter $counter, array $data, User $user): Counter
    {
        return DB::transaction(function () use ($counter, $data) {
            $locked = Counter::query()->whereKey($counter->id)->lockForUpdate()->firstOrFail();
            if (PosCounterShift::query()->where('counter_id', $locked->id)->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['counter' => 'Close the active register shift before editing this counter.']);
            }
            $locked->fill([
                'code' => strtoupper(trim($data['code'])), 'name' => trim($data['name']),
                'operator_name' => trim($data['operator_name']), 'warehouse_id' => $data['warehouse_id'],
                'location' => $data['location'] ?? null,
            ])->save();
            $this->audit->log('pos.counter.update', "Updated counter {$locked->code}", $locked, 'counter-pos');

            return $locked->fresh('warehouse');
        });
    }

    public function deactivateCounter(Counter $counter): void
    {
        DB::transaction(function () use ($counter) {
            $locked = Counter::query()->whereKey($counter->id)->lockForUpdate()->firstOrFail();
            if (PosCounterShift::query()->where('counter_id', $locked->id)->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['counter' => 'Close the active register shift before deactivating this counter.']);
            }
            $locked->is_active = false;
            $locked->save();
            $this->audit->log('pos.counter.deactivate', "Deactivated counter {$locked->code}", $locked, 'counter-pos');
        });
    }

    public function activateCounter(Counter $counter): Counter
    {
        return DB::transaction(function () use ($counter) {
            $locked = Counter::query()->whereKey($counter->id)->lockForUpdate()->firstOrFail();
            $locked->is_active = true;
            $locked->save();
            $this->audit->log('pos.counter.activate', "Activated counter {$locked->code}", $locked, 'counter-pos');

            return $locked->fresh('warehouse');
        });
    }

    public function openShift(array $data, User $user): PosCounterShift
    {
        $payloadHash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($data, $user, $payloadHash) {
            $existing = PosCounterShift::query()->where('open_idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
            if ($existing) {
                if ((int) $existing->counter_id !== (int) $data['counter_id']
                    || $existing->operator_name !== trim($data['operator_name'])
                    || (float) $existing->opening_cash !== (float) $data['opening_cash']) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Key was already used with a different opening request.']);
                }
                return $existing;
            }
            $counter = Counter::query()->whereKey($data['counter_id'])->lockForUpdate()->firstOrFail();
            if (! $counter->is_active) {
                throw ValidationException::withMessages(['counter_id' => 'Counter is inactive.']);
            }
            if (PosCounterShift::query()->where('counter_id', $counter->id)->where('status', 'open')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['counter_id' => 'This counter already has an open register shift.']);
            }
            $shift = PosCounterShift::query()->create([
                'counter_id' => $counter->id, 'opened_by' => $user->id, 'operator_name' => trim($data['operator_name']),
                'opening_cash' => $data['opening_cash'], 'status' => 'open', 'open_idempotency_key' => $data['idempotency_key'],
                'open_payload_hash' => $payloadHash, 'opened_at' => now(),
            ]);
            $this->audit->log('pos.shift.open', "Opened POS shift for {$counter->code}", $shift, 'counter-pos');

            return $shift;
        });
    }

    public function checkout(array $data, User $user): PosSale
    {
        $payloadHash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($data, $user, $payloadHash) {
                $duplicate = PosSale::query()->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
                if ($duplicate) {
                    if (! hash_equals($duplicate->payload_hash, $payloadHash)) {
                        throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used with a different bill.']);
                    }
                    return $duplicate->load('items.allocations');
                }

                $counter = Counter::query()->whereKey($data['counter_id'])->lockForUpdate()->firstOrFail();
                if (! $counter->is_active) {
                    throw ValidationException::withMessages(['counter_id' => 'Counter is inactive.']);
                }
                $shift = PosCounterShift::query()->where('counter_id', $counter->id)->where('status', 'open')->lockForUpdate()->firstOrFail();
                $lines = $this->priceAndValidateLines($counter, $data['items']);
                $subtotal = round(array_sum(array_column($lines, 'gross_amount')), 2);
                $discountPercent = round((float) ($data['discount_percent'] ?? 0), 2);
                if ($discountPercent < 0 || $discountPercent > 50) {
                    throw ValidationException::withMessages(['discount_percent' => 'Discount must be between 0 and 50 percent.']);
                }
                $discountAmount = round($subtotal * $discountPercent / 100, 2);
                $total = round($subtotal - $discountAmount, 2);
                $payment = strtoupper($data['payment_method']);
                $received = (float) $data['amount_received'];
                if ($payment === 'CASH' && $received < $total) {
                    throw ValidationException::withMessages(['amount_received' => 'Cash received must cover the amount payable.']);
                }
                if ($payment !== 'CASH' && abs($received - $total) > 0.009) {
                    throw ValidationException::withMessages(['amount_received' => 'Recorded collection must equal the amount payable.']);
                }

                $sale = PosSale::query()->create([
                    'invoice_number' => $this->nextInvoiceNumber(), 'counter_id' => $counter->id, 'shift_id' => $shift->id,
                    'sold_by' => $user->id, 'operator_name' => $shift->operator_name, 'sold_at' => now(),
                    'subtotal' => $subtotal, 'discount_percent' => $discountPercent, 'discount_amount' => $discountAmount,
                    'total_amount' => $total, 'cash_received' => $payment === 'CASH' ? $received : null,
                    'change_given' => $payment === 'CASH' ? round($received - $total, 2) : 0,
                    'payment_method' => $payment, 'payment_reference' => $data['payment_reference'] ?? null,
                    'cogs_amount' => 0, 'gross_profit' => 0,
                    'discount_approval_status' => $discountPercent > 10 ? 'pending' : 'not_required',
                    'status' => 'completed', 'idempotency_key' => $data['idempotency_key'], 'payload_hash' => $payloadHash,
                ]);

                $totalCogs = 0.0;
                $discountAllocated = 0.0;
                foreach ($lines as $index => $line) {
                    $lineDiscount = $index === array_key_last($lines)
                        ? round(max(0, $discountAmount - $discountAllocated), 2)
                        : min(round(max(0, $discountAmount - $discountAllocated), 2), round($discountAmount * $line['gross_amount'] / max($subtotal, 0.01), 2));
                    $discountAllocated += $lineDiscount;
                    $net = round($line['gross_amount'] - $lineDiscount, 2);
                    $zone = FrozenZoneStock::query()->whereKey($line['zone_stock_id'])->lockForUpdate()->firstOrFail();
                    $allocation = $this->frozen->allocateFromRemainingLayers($zone, $line['quantity_pcs'], false);
                    if ($allocation['qty'] !== $line['quantity_pcs']) {
                        throw ValidationException::withMessages(['items' => "Insufficient non-expired stock for {$line['name']}. Available: {$allocation['qty']} pcs."]);
                    }
                    $warehouseId = $this->resolveZoneWarehouse($zone, (int) $counter->warehouse_id);
                    $item = PosSaleItem::query()->create([
                        'pos_sale_id' => $sale->id, 'product_id' => $line['product_id'], 'frozen_zone_stock_id' => $zone->id,
                        'product_code' => $line['code'], 'product_name' => $line['name'], 'flavor_name' => $line['flavor'],
                        'size_name' => $line['size'], 'unit_code' => $line['unit_code'], 'pieces_per_unit' => $line['pieces_per_unit'],
                        'quantity_units' => $line['quantity_units'], 'quantity_pcs' => $line['quantity_pcs'],
                        'unit_price' => $line['unit_price'], 'gross_amount' => $line['gross_amount'],
                        'discount_amount' => $lineDiscount, 'net_amount' => $net,
                        'cogs_amount' => $allocation['total_cost'], 'gross_profit' => round($net - $allocation['total_cost'], 2),
                    ]);
                    foreach ($allocation['lines'] as $allocatedLayer) {
                        $batch = $this->resolveAllocatedBatch($zone, $counter, $allocatedLayer);
                        PosSaleAllocation::query()->create([
                            'pos_sale_item_id' => $item->id, 'freezing_batch_id' => $batch?->id,
                            'batch_number' => $allocatedLayer['batch_number'], 'source_batch_code' => $batch?->source_batch_code,
                            'expiry_date' => $allocatedLayer['expiry'], 'qty_pcs' => $allocatedLayer['qty'],
                            'unit_cost' => $allocatedLayer['unit_cost'], 'total_cost' => round($allocatedLayer['qty'] * $allocatedLayer['unit_cost'], 2),
                        ]);
                    }
                    $dispatch = FrozenDispatch::query()->create([
                        'dispatch_number' => $this->frozen->nextDispatchNumber('POS'), 'action_type' => 'POS',
                        'frozen_zone_stock_id' => $zone->id, 'zone_code' => $zone->zone_code, 'product_id' => $line['product_id'],
                        'flavor_name' => $line['flavor'], 'size_name' => $line['size'], 'qty_pcs' => $line['quantity_pcs'],
                        'unit_cost' => $allocation['unit_cost'], 'mrp' => $line['mrp'], 'created_by' => $user->id,
                        'idempotency_key' => hash('sha256', $data['idempotency_key'].':'.$index),
                        'notes' => "Counter POS {$sale->invoice_number}; FEFO {$allocation['note']}",
                    ]);
                    $zone->net_dispatch_pcs = (int) $zone->net_dispatch_pcs + $line['quantity_pcs'];
                    $zone->save();
                    $this->recordMovement('frozen_pos_out', $zone, -$line['quantity_pcs'], $dispatch, $user, $dispatch->notes, $warehouseId, $allocation['unit_cost']);
                    $this->frozen->syncZoneWeightedCost($zone);
                    $zone->save();
                    $totalCogs += $allocation['total_cost'];
                }

                $sale->cogs_amount = round($totalCogs, 2);
                $sale->gross_profit = round($total - $totalCogs, 2);
                $sale->save();
                $cashAccount = match ($payment) { 'CASH' => '1010', 'UPI' => '1030', 'CARD' => '1040' };
                $journalLines = [
                    ['account_code' => $cashAccount, 'debit' => (string) $sale->total_amount, 'credit' => '0'],
                    ['account_code' => '4010', 'debit' => '0', 'credit' => (string) $sale->subtotal],
                ];
                if ((string) $sale->discount_amount !== '0.00') $journalLines[] = ['account_code' => '5030', 'debit' => (string) $sale->discount_amount, 'credit' => '0'];
                if ((string) $sale->cogs_amount !== '0.00') {
                    $journalLines[] = ['account_code' => '5010', 'debit' => (string) $sale->cogs_amount, 'credit' => '0'];
                    $journalLines[] = ['account_code' => '1200', 'debit' => '0', 'credit' => (string) $sale->cogs_amount];
                }
                $this->accounting->post([
                    'entry_date' => $sale->sold_at->toDateString(), 'source_type' => PosSale::class, 'source_id' => $sale->id,
                    'source_key' => 'pos-sale:'.$sale->id, 'narration' => 'POS '.$sale->invoice_number,
                    'lines' => $journalLines,
                ], $user);
                $this->audit->log('pos.sale', "Completed {$sale->invoice_number} for {$total} via {$payment}", $sale, 'counter-pos');

                return $sale->fresh('items.allocations');
            });
        } catch (UniqueConstraintViolationException $exception) {
            $sale = PosSale::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if (! $sale) {
                throw $exception;
            }
            if (! hash_equals($sale->payload_hash, $payloadHash)) {
                throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used with a different bill.']);
            }
            return $sale->load('items.allocations');
        }
    }

    public function closeShift(array $data, User $user): PosCounterShift
    {
        $payloadHash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($data, $user, $payloadHash) {
            $shift = PosCounterShift::query()->whereKey($data['shift_id'])->lockForUpdate()->firstOrFail();
            if ($shift->status === 'closed') {
                if ($shift->close_idempotency_key !== $data['idempotency_key']
                    || ! hash_equals((string) $shift->close_payload_hash, $payloadHash)
                    || (float) $shift->cash_counted !== (float) $data['cash_counted']
                    || (float) $shift->upi_counted !== (float) $data['upi_counted']
                    || (float) $shift->card_counted !== (float) $data['card_counted']) {
                    throw ValidationException::withMessages(['shift_id' => 'This shift is already closed.']);
                }
                return $shift;
            }
            $sales = PosSale::query()->where('shift_id', $shift->id)->where('status', 'completed');
            $refunds = PosSaleReturn::query()->whereHas('sale', fn ($q) => $q->where('shift_id', $shift->id));
            $expected = [];
            foreach (['CASH', 'UPI', 'CARD'] as $method) {
                $expected[$method] = round((float) (clone $sales)->where('payment_method', $method)->sum('total_amount')
                    - (float) (clone $refunds)->where('refund_method', $method)->sum('refund_amount'), 2);
            }
            $cashExpected = round((float) $shift->opening_cash + $expected['CASH'], 2);
            $cashVariance = round((float) $data['cash_counted'] - $cashExpected, 2);
            $upiVariance = round((float) $data['upi_counted'] - $expected['UPI'], 2);
            $cardVariance = round((float) $data['card_counted'] - $expected['CARD'], 2);
            if ((abs($cashVariance) >= .01 || abs($upiVariance) >= .01 || abs($cardVariance) >= .01) && trim((string) ($data['variance_reason'] ?? '')) === '') {
                throw ValidationException::withMessages(['variance_reason' => 'A reason is required for collection variance.']);
            }
            $shift->fill([
                'expected_cash' => $cashExpected, 'expected_upi' => $expected['UPI'], 'expected_card' => $expected['CARD'],
                'cash_counted' => $data['cash_counted'], 'upi_counted' => $data['upi_counted'], 'card_counted' => $data['card_counted'],
                'cash_variance' => $cashVariance, 'upi_variance' => $upiVariance, 'card_variance' => $cardVariance,
                'variance_reason' => $data['variance_reason'] ?? null, 'status' => 'closed', 'closed_by' => $user->id,
                'close_idempotency_key' => $data['idempotency_key'], 'close_payload_hash' => $payloadHash, 'closed_at' => now(),
            ])->save();
            $this->audit->log('pos.shift.close', "Closed POS shift #{$shift->id}", $shift, 'counter-pos');

            return $shift->fresh();
        });
    }

    public function approveDiscount(PosSale $sale, User $user): PosSale
    {
        return DB::transaction(function () use ($sale, $user) {
            $locked = PosSale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($locked->discount_approval_status !== 'pending') {
                throw ValidationException::withMessages(['sale' => 'This invoice has no pending discount approval.']);
            }
            $locked->discount_approval_status = 'approved';
            $locked->discount_approved_by = $user->id;
            $locked->discount_approved_at = now();
            $locked->save();
            $this->audit->log('pos.discount.approve', "Approved discount on {$locked->invoice_number}", $locked, 'counter-pos');

            return $locked->fresh('items.allocations');
        });
    }

    public function returnSale(PosSale $sale, array $data, User $user): PosSaleReturn
    {
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($sale, $data, $user, $hash) {
                $existing = PosSaleReturn::query()->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
                if ($existing) {
                    if ((int) $existing->pos_sale_id !== (int) $sale->id || ! hash_equals($existing->payload_hash, $hash)) {
                        throw ValidationException::withMessages(['idempotency_key' => 'Return key was used with a different request.']);
                    }
                    return $existing->load('items');
                }
                $lockedSale = PosSale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
                if ($lockedSale->status !== 'completed') {
                    throw ValidationException::withMessages(['sale' => 'Only completed invoices can be returned.']);
                }
                $this->accounting->requirePostedPosSale($lockedSale);
                $refund = 0.0;
                $prepared = [];
                $seenAllocations = [];
                $plannedRefunds = [];
                $plannedQuantities = [];
                foreach ($data['items'] as $requested) {
                    $item = PosSaleItem::query()->whereKey($requested['sale_item_id'])->where('pos_sale_id', $lockedSale->id)->lockForUpdate()->firstOrFail();
                    $allocation = PosSaleAllocation::query()->whereKey($requested['sale_allocation_id'])
                        ->where('pos_sale_item_id', $item->id)->lockForUpdate()->firstOrFail();
                    if (isset($seenAllocations[$allocation->id])) {
                        throw ValidationException::withMessages(['items' => 'Each sold batch allocation may appear only once in a return request.']);
                    }
                    $seenAllocations[$allocation->id] = true;
                    $alreadyReturned = (int) PosSaleReturnItem::query()->where('pos_sale_allocation_id', $allocation->id)->sum('qty_pcs');
                    $qty = (int) $requested['qty_pcs'];
                    if ($qty < 1 || $alreadyReturned + $qty > (int) $allocation->qty_pcs) {
                        throw ValidationException::withMessages(['items' => "Return quantity exceeds remaining sold quantity for batch {$allocation->batch_number}."]);
                    }
                    $previousRefund = (float) PosSaleReturnItem::query()->where('pos_sale_item_id', $item->id)->sum('refund_amount') + (float) ($plannedRefunds[$item->id] ?? 0);
                    $previousQty = (int) PosSaleReturnItem::query()->where('pos_sale_item_id', $item->id)->sum('qty_pcs') + (int) ($plannedQuantities[$item->id] ?? 0);
                    $amount = $previousQty + $qty >= (int) $item->quantity_pcs
                        ? round(max(0, (float) $item->net_amount - $previousRefund), 2)
                        : min(round(max(0, (float) $item->net_amount - $previousRefund), 2), round((float) $item->net_amount / max(1, (int) $item->quantity_pcs) * $qty, 2));
                    $refund += $amount;
                    $plannedRefunds[$item->id] = ($plannedRefunds[$item->id] ?? 0) + $amount;
                    $plannedQuantities[$item->id] = ($plannedQuantities[$item->id] ?? 0) + $qty;
                    $prepared[] = [$item, $allocation, $qty, $amount, (bool) $requested['quality_approved']];
                }
                if ($prepared === []) {
                    throw ValidationException::withMessages(['items' => 'At least one invoice item is required.']);
                }
                $return = PosSaleReturn::query()->create([
                    'return_number' => $this->nextReturnNumber(), 'pos_sale_id' => $lockedSale->id, 'processed_by' => $user->id,
                    'reason' => trim($data['reason']), 'refund_method' => $data['refund_method'], 'refund_amount' => round($refund, 2),
                    'status' => 'completed', 'idempotency_key' => $data['idempotency_key'], 'payload_hash' => $hash, 'processed_at' => now(),
                ]);
                foreach ($prepared as [$item, $allocation, $qty, $amount, $qualityApproved]) {
                    $returnItem = PosSaleReturnItem::query()->create([
                        'pos_sale_return_id' => $return->id, 'pos_sale_item_id' => $item->id, 'pos_sale_allocation_id' => $allocation->id,
                        'qty_pcs' => $qty, 'refund_amount' => $amount, 'quality_approved' => $qualityApproved,
                    ]);
                    $restocked = $qualityApproved ? $this->restoreSaleLayer($lockedSale, $item, $allocation, $qty, $user) : 0;
                    $returnItem->restocked_pcs = $restocked;
                    $returnItem->save();
                    if ($restocked > 0) {
                        $restockedCost = $this->accounting->addAmounts([$restockedCost ?? '0.00', $this->accounting->amountForUnits((string) $allocation->unit_cost, $restocked)]);
                    }
                }
                $refundAccount = match ($data['refund_method']) { 'CASH' => '1010', 'UPI' => '1030', 'CARD' => '1040' };
                $returnLines = [
                    ['account_code' => '5030', 'debit' => (string) $return->refund_amount, 'credit' => '0'],
                    ['account_code' => $refundAccount, 'debit' => '0', 'credit' => (string) $return->refund_amount],
                ];
                if (($restockedCost ?? '0.00') !== '0.00') {
                    $returnLines[] = ['account_code' => '1200', 'debit' => $restockedCost, 'credit' => '0'];
                    $returnLines[] = ['account_code' => '5010', 'debit' => '0', 'credit' => $restockedCost];
                }
                $this->accounting->post([
                    'entry_date' => $return->processed_at->toDateString(), 'source_type' => PosSaleReturn::class, 'source_id' => $return->id,
                    'source_key' => 'pos-return:'.$return->id, 'narration' => 'POS refund '.$return->return_number, 'lines' => $returnLines,
                ], $user);
                $this->audit->log('pos.sale.return', "Recorded {$return->return_number} for {$lockedSale->invoice_number}", $return, 'counter-pos');

                return $return->fresh('items');
            });
        } catch (UniqueConstraintViolationException $exception) {
            $return = PosSaleReturn::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if (! $return) {
                throw $exception;
            }
            if ((int) $return->pos_sale_id !== (int) $sale->id || ! hash_equals($return->payload_hash, $hash)) {
                throw ValidationException::withMessages(['idempotency_key' => 'Return key was used with a different request.']);
            }
            return $return->load('items');
        }
    }

    public function saleDetail(PosSale $sale): array
    {
        $sale->load(['counter.warehouse', 'items.allocations', 'returns.items.saleAllocation']);
        $returnedByAllocation = $sale->returns->flatMap(fn (PosSaleReturn $return) => $return->items)
            ->groupBy('pos_sale_allocation_id')
            ->map(fn ($items) => (int) $items->sum('qty_pcs'));
        return [
            'id' => $sale->id, 'invoice_number' => $sale->invoice_number, 'counter' => $sale->counter?->name,
            'counter_code' => $sale->counter?->code, 'warehouse' => $sale->counter?->warehouse?->name,
            'operator_name' => $sale->operator_name, 'sold_at' => $sale->sold_at?->toDateTimeString(),
            'subtotal' => (float) $sale->subtotal, 'discount_percent' => (float) $sale->discount_percent,
            'discount_amount' => (float) $sale->discount_amount, 'total_amount' => (float) $sale->total_amount,
            'payment_method' => $sale->payment_method, 'payment_reference' => $sale->payment_reference,
            'cash_received' => $sale->cash_received === null ? null : (float) $sale->cash_received,
            'change_given' => (float) $sale->change_given, 'cogs_amount' => (float) $sale->cogs_amount,
            'gross_profit' => (float) $sale->gross_profit, 'status' => $sale->status,
            'discount_approval_status' => $sale->discount_approval_status,
            'items' => $sale->items->map(fn (PosSaleItem $item) => [
                'id' => $item->id, 'product_id' => $item->product_id, 'product_name' => $item->product_name,
                'flavor_name' => $item->flavor_name, 'size_name' => $item->size_name, 'zone_stock_id' => $item->frozen_zone_stock_id,
                'unit_code' => $item->unit_code, 'pieces_per_unit' => $item->pieces_per_unit,
                'quantity_units' => $item->quantity_units, 'quantity_pcs' => $item->quantity_pcs,
                'unit_price' => (float) $item->unit_price, 'gross_amount' => (float) $item->gross_amount,
                'discount_amount' => (float) $item->discount_amount, 'net_amount' => (float) $item->net_amount,
                'cogs_amount' => (float) $item->cogs_amount, 'allocations' => $item->allocations->map(fn (PosSaleAllocation $a) => [
                    'id' => $a->id, 'batch_number' => $a->batch_number, 'source_batch_code' => $a->source_batch_code,
                    'expiry_date' => optional($a->expiry_date)->format('Y-m-d'), 'qty_pcs' => $a->qty_pcs,
                    'returned_pcs' => $returnedByAllocation->get($a->id, 0),
                    'unit_cost' => (float) $a->unit_cost,
                ])->values(),
            ])->values(),
            'returns' => $sale->returns->map(fn (PosSaleReturn $r) => [
                'return_number' => $r->return_number, 'reason' => $r->reason, 'refund_method' => $r->refund_method,
                'refund_amount' => (float) $r->refund_amount, 'processed_at' => $r->processed_at?->toDateTimeString(),
                'items' => $r->items->map(fn (PosSaleReturnItem $i) => [
                    'sale_item_id' => $i->pos_sale_item_id, 'sale_allocation_id' => $i->pos_sale_allocation_id,
                    'batch_number' => $i->saleAllocation?->batch_number, 'qty_pcs' => $i->qty_pcs,
                    'refund_amount' => (float) $i->refund_amount, 'quality_approved' => $i->quality_approved,
                    'restocked_pcs' => $i->restocked_pcs,
                ])->values(),
            ])->values(),
        ];
    }

    protected function priceAndValidateLines(Counter $counter, array $items): array
    {
        if ($items === [] || count($items) > 50) {
            throw ValidationException::withMessages(['items' => 'A bill must contain between 1 and 50 line items.']);
        }
        $zoneCodes = $this->zoneCodesForWarehouse((int) $counter->warehouse_id);
        $lines = [];
        foreach ($items as $line) {
            $product = Product::query()->whereKey($line['product_id'])->where('is_active', true)->firstOrFail();
            if ((float) $product->selling_price <= 0) {
                throw ValidationException::withMessages(['items' => "Selling price is not configured for {$product->name}."]);
            }
            $zone = FrozenZoneStock::query()->whereKey($line['frozen_zone_stock_id'])->where('product_id', $product->id)->whereIn('zone_code', $zoneCodes)->firstOrFail();
            $unitCode = strtoupper($line['unit_code']);
            $piecesPerUnit = match ($unitCode) {
                'PIECE' => 1,
                'PACKET' => (int) $product->pieces_per_packet,
                'BOX' => (int) $product->pieces_per_packet * (int) $product->packets_per_box,
                default => 0,
            };
            $quantityUnits = (int) $line['quantity_units'];
            if ($piecesPerUnit < 1 || $quantityUnits < 1) {
                throw ValidationException::withMessages(['items' => "Invalid packaging conversion for {$product->name}."]);
            }
            $qty = $piecesPerUnit * $quantityUnits;
            $eligible = array_sum(array_map(fn ($layer) => $layer['expired'] ? 0 : (int) $layer['remaining_pcs'], $this->frozen->remainingLayers($zone)));
            if ($eligible < $qty) {
                throw ValidationException::withMessages(['items' => "Insufficient non-expired stock for {$product->name}. Available: {$eligible} pcs."]);
            }
            $unitPrice = round((float) $product->selling_price * $piecesPerUnit, 2);
            $lines[] = [
                'product_id' => $product->id, 'zone_stock_id' => $zone->id, 'code' => $product->product_code,
                'name' => $product->name, 'flavor' => $zone->flavor_name, 'size' => $zone->size_name,
                'unit_code' => $unitCode, 'pieces_per_unit' => $piecesPerUnit, 'quantity_units' => $quantityUnits,
                'quantity_pcs' => $qty, 'unit_price' => $unitPrice, 'gross_amount' => round($unitPrice * $quantityUnits, 2),
                'mrp' => (float) $product->mrp,
            ];
        }
        return $lines;
    }

    protected function zoneCodesForWarehouse(int $warehouseId)
    {
        return Freezer::query()->where('is_active', true)->where(function ($query) use ($warehouseId) {
            $query->where('warehouse_id', $warehouseId)->orWhere(function ($legacy) use ($warehouseId) {
                $legacy->whereNull('warehouse_id')->whereExists(function ($evidence) use ($warehouseId) {
                    $evidence->selectRaw('1')->from('freezing_batches as fb')
                        ->join('stock_movements as sm', function ($join) {
                            $join->on('sm.reference_id', '=', 'fb.id')
                                ->where('sm.reference_type', FreezingBatch::class)
                                ->where('sm.type', 'freeze_ready_in');
                        })
                        ->whereColumn('fb.freezer_id', 'freezers.id')
                        ->where('fb.ready_pcs', '>', 0)
                        ->where('sm.warehouse_id', $warehouseId);
                });
            });
        })->orderBy('id')->pluck('code');
    }

    protected function restoreSaleLayer(PosSale $sale, PosSaleItem $item, PosSaleAllocation $allocation, int $qty, User $user): int
    {
        if ($allocation->expiry_date && $allocation->expiry_date->lt(now()->startOfDay())) {
            return 0;
        }
        $zone = FrozenZoneStock::query()->whereKey($item->frozen_zone_stock_id)->lockForUpdate()->firstOrFail();
        $freezer = Freezer::query()->where('code', $zone->zone_code)->first();
        if ($freezer) {
            $remainingCapacity = app(FreezingService::class)->remainingCapacity($freezer);
            if ($qty > $remainingCapacity) {
                throw ValidationException::withMessages(['items' => "Returned batch exceeds {$zone->zone_code} capacity. Available: {$remainingCapacity} pcs."]);
            }
        }
        $dispatch = FrozenDispatch::query()->create([
            'dispatch_number' => $this->frozen->nextDispatchNumber('POSRET'), 'action_type' => 'POS_RETURN',
            'frozen_zone_stock_id' => $zone->id, 'zone_code' => $zone->zone_code, 'product_id' => $item->product_id,
            'flavor_name' => $item->flavor_name, 'size_name' => $item->size_name, 'qty_pcs' => $qty,
            'unit_cost' => $allocation->unit_cost, 'mrp' => 0, 'freezing_batch_id' => $allocation->freezing_batch_id,
            'batch_number' => $allocation->batch_number, 'source_batch_code' => $allocation->source_batch_code,
            'expiry_date' => $allocation->expiry_date, 'created_by' => $user->id,
            'idempotency_key' => substr('posret-'.$sale->id.'-'.$allocation->id.'-'.Str::random(8), 0, 64),
            'notes' => "POS return {$sale->invoice_number}; batch {$allocation->batch_number}",
        ]);
        $zone->net_dispatch_pcs = max(0, (int) $zone->net_dispatch_pcs - $qty);
        $zone->save();
        $counter = Counter::query()->whereKey($sale->counter_id)->firstOrFail();
        $warehouseId = $this->resolveZoneWarehouse($zone, (int) $counter->warehouse_id);
        if ($allocation->freezing_batch_id) {
            $batch = FreezingBatch::query()->whereKey($allocation->freezing_batch_id)->where('product_id', $item->product_id)
                ->whereHas('freezer', fn ($query) => $query->where('code', $zone->zone_code))->first();
            if (! $batch || $this->resolveBatchWarehouse($batch, $counter) !== $warehouseId) {
                throw ValidationException::withMessages(['items' => 'The returned batch does not belong to this counter warehouse.']);
            }
        }
        $this->recordMovement('frozen_pos_return', $zone, $qty, $dispatch, $user, $dispatch->notes, $warehouseId, (float) $allocation->unit_cost);
        $this->frozen->syncZoneWeightedCost($zone);
        $zone->save();

        return $qty;
    }

    protected function salesQuery(array $filters)
    {
        return PosSale::query()
            ->withSum('returns as refunds_total', 'refund_amount')
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('sold_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('sold_at', '<=', $filters['to']))
            ->when(! empty($filters['counter_id']), fn ($q) => $q->where('counter_id', $filters['counter_id']))
            ->when(! empty($filters['payment_method']), fn ($q) => $q->where('payment_method', strtoupper($filters['payment_method'])))
            ->when(($filters['status'] ?? '') === 'completed', fn ($q) => $q->whereDoesntHave('returns'))
            ->when(($filters['status'] ?? '') === 'partial', fn ($q) => $q->whereHas('returns')->whereRaw('COALESCE((SELECT SUM(refund_amount) FROM pos_sale_returns WHERE pos_sale_returns.pos_sale_id = pos_sales.id), 0) < pos_sales.total_amount'))
            ->when(($filters['status'] ?? '') === 'returned', fn ($q) => $q->whereRaw('COALESCE((SELECT SUM(refund_amount) FROM pos_sale_returns WHERE pos_sale_returns.pos_sale_id = pos_sales.id), 0) >= pos_sales.total_amount'))
            ->when(! empty($filters['search']), fn ($q) => $q->where('invoice_number', 'like', '%'.$filters['search'].'%'));
    }

    protected function serializeSaleSummary(PosSale $sale): array
    {
        return [
            'id' => $sale->id, 'invoice_number' => $sale->invoice_number, 'counter' => $sale->counter?->name,
            'operator_name' => $sale->operator_name, 'sold_at' => $sale->sold_at?->toDateTimeString(),
            'item_count' => $sale->items->count(), 'subtotal' => (float) $sale->subtotal,
            'gross_amount' => (float) $sale->subtotal,
            'refunds' => (float) ($sale->refunds_total ?? 0),
            'net_amount' => round((float) $sale->total_amount - (float) ($sale->refunds_total ?? 0), 2),
            'display_status' => (float) ($sale->refunds_total ?? 0) >= (float) $sale->total_amount && (float) $sale->refunds_total > 0
                ? 'returned'
                : ((float) ($sale->refunds_total ?? 0) > 0 ? 'partially returned' : $sale->status),
            'payment_method' => $sale->payment_method, 'status' => $sale->status,
            'discount_approval_status' => $sale->discount_approval_status,
        ];
    }

    protected function serializeShift(PosCounterShift $shift): array
    {
        return [
            'id' => $shift->id, 'counter_id' => $shift->counter_id, 'operator_name' => $shift->operator_name,
            'opening_cash' => (float) $shift->opening_cash, 'opened_at' => $shift->opened_at?->toDateTimeString(), 'status' => $shift->status,
        ];
    }

    protected function shiftExpected(PosCounterShift $shift): array
    {
        $sales = PosSale::query()->where('shift_id', $shift->id)->where('status', 'completed');
        $returns = PosSaleReturn::query()->whereHas('sale', fn ($query) => $query->where('shift_id', $shift->id));
        $expected = [];
        foreach (['CASH', 'UPI', 'CARD'] as $method) {
            $expected[$method] = round((float) (clone $sales)->where('payment_method', $method)->sum('total_amount')
                - (float) (clone $returns)->where('refund_method', $method)->sum('refund_amount'), 2);
        }
        return [
            'expected_cash' => round((float) $shift->opening_cash + $expected['CASH'], 2),
            'expected_upi' => $expected['UPI'], 'expected_card' => $expected['CARD'],
        ];
    }

    protected function todayNetPayment(string $method): float
    {
        $sales = (float) PosSale::query()->whereDate('sold_at', now()->toDateString())->where('status', 'completed')->where('payment_method', $method)->sum('total_amount');
        $refunds = (float) PosSaleReturn::query()->whereDate('processed_at', now()->toDateString())->where('refund_method', $method)->where('status', 'completed')->sum('refund_amount');
        return $sales - $refunds;
    }

    protected function todayCogs(): float
    {
        $sales = (float) PosSale::query()->whereDate('sold_at', now()->toDateString())->where('status', 'completed')->sum('cogs_amount');
        $refunds = (float) DB::table('pos_sale_return_items as returned')
            ->join('pos_sale_allocations as allocated', 'allocated.id', '=', 'returned.pos_sale_allocation_id')
            ->join('pos_sale_returns as returns', 'returns.id', '=', 'returned.pos_sale_return_id')
            ->join('pos_sales as sales', 'sales.id', '=', 'returns.pos_sale_id')
            ->whereDate('returns.processed_at', now()->toDateString())
            ->sum(DB::raw('returned.restocked_pcs * allocated.unit_cost'));
        return max(0, $sales - $refunds);
    }

    protected function recordMovement(string $type, FrozenZoneStock $zone, int $qty, FrozenDispatch $dispatch, User $user, string $notes, int $warehouseId, float $unitCost): void
    {
        StockMovement::query()->create([
            'movement_number' => $this->frozen->nextMovementNumber(), 'type' => $type, 'product_id' => $zone->product_id,
            'warehouse_id' => $warehouseId, 'qty_pcs' => $qty, 'unit_cost' => $unitCost,
            'total_cost' => round(abs($qty) * $unitCost, 2), 'reference_type' => FrozenDispatch::class,
            'reference_id' => $dispatch->id, 'created_by' => $user->id, 'notes' => $notes,
        ]);
    }

    protected function resolveZoneWarehouse(FrozenZoneStock $zone, int $warehouseId): int
    {
        $freezer = Freezer::query()->where('code', $zone->zone_code)->where('is_active', true)->first();
        if (! $freezer) {
            throw ValidationException::withMessages(['items' => 'The frozen storage zone is inactive or unavailable.']);
        }
        if ($freezer->warehouse_id !== null) {
            if ((int) $freezer->warehouse_id !== $warehouseId) {
                throw ValidationException::withMessages(['items' => 'Frozen stock is not assigned to this counter warehouse.']);
            }
            return $warehouseId;
        }
        $hasLedgerOwnership = DB::table('freezing_batches as fb')
            ->join('stock_movements as sm', function ($join) {
                $join->on('sm.reference_id', '=', 'fb.id')
                    ->where('sm.reference_type', FreezingBatch::class)
                    ->where('sm.type', 'freeze_ready_in');
            })
            ->where('fb.freezer_id', $freezer->id)
            ->where('fb.product_id', $zone->product_id)
            ->where('fb.ready_pcs', '>', 0)
            ->where('sm.warehouse_id', $warehouseId)
            ->exists();
        if (! $hasLedgerOwnership) {
            throw ValidationException::withMessages(['items' => 'Frozen stock has no verified ownership record for this counter warehouse.']);
        }
        return $warehouseId;
    }

    protected function resolveAllocatedBatch(FrozenZoneStock $zone, Counter $counter, array $layer): ?FreezingBatch
    {
        $batch = FreezingBatch::query()
            ->where('batch_number', $layer['batch_number'])
            ->where('product_id', $zone->product_id)
            ->whereHas('freezer', fn ($query) => $query->where('code', $zone->zone_code))
            ->first();
        if (! $batch) {
            if (in_array($layer['batch_number'], ['EXISTING', 'UNATTRIBUTED'], true)) {
                $this->resolveZoneWarehouse($zone, (int) $counter->warehouse_id);
                return null;
            }
            throw ValidationException::withMessages(['items' => 'An allocated FEFO batch could not be verified. No sale was posted.']);
        }
        $this->resolveBatchWarehouse($batch, $counter);
        return $batch;
    }

    protected function resolveBatchWarehouse(FreezingBatch $batch, Counter $counter): int
    {
        $freezer = Freezer::query()->whereKey($batch->freezer_id)->where('is_active', true)->first();
        if (! $freezer) {
            throw ValidationException::withMessages(['items' => 'An allocated FEFO batch is not attached to an active freezer.']);
        }
        if ($freezer->warehouse_id !== null) {
            if ((int) $freezer->warehouse_id !== (int) $counter->warehouse_id) {
                throw ValidationException::withMessages(['items' => 'An allocated FEFO batch belongs to another warehouse.']);
            }
            return (int) $freezer->warehouse_id;
        }
        $recordedWarehouse = StockMovement::query()
            ->where('reference_type', FreezingBatch::class)
            ->where('reference_id', $batch->id)
            ->where('type', 'freeze_ready_in')
            ->where('warehouse_id', $counter->warehouse_id)
            ->exists();
        if (! $recordedWarehouse) {
            throw ValidationException::withMessages(['items' => 'An allocated FEFO batch has no verified warehouse receipt.']);
        }
        return (int) $counter->warehouse_id;
    }

    protected function nextInvoiceNumber(): string
    {
        return $this->nextNumber('INV-POS');
    }

    protected function nextReturnNumber(): string
    {
        return $this->nextNumber('RET-POS');
    }

    protected function nextNumber(string $prefix): string
    {
        return $prefix.'-'.now()->format('Ymd').'-'.Str::upper((string) Str::ulid());
    }
}
