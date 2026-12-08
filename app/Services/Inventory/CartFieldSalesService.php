<?php

namespace App\Services\Inventory;

use App\Enums\FreezingBatchStatus;
use App\Models\Cart;
use App\Models\CartSale;
use App\Models\CartShift;
use App\Models\CartShiftPhysicalCount;
use App\Models\CartShiftSettlementCorrection;
use App\Models\CartStockLayer;
use App\Models\CartStockOperation;
use App\Models\Freezer;
use App\Models\FreezingBatch;
use App\Models\FrozenDispatch;
use App\Models\FrozenZoneStock;
use App\Models\LiquidStockBatch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuditLogger;
use App\Services\Accounting\AccountingPostingService;
use App\Services\Procurement\PackagingConverter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartFieldSalesService
{
    public function __construct(
        protected FrozenWarehouseService $frozenWarehouse,
        protected PackagingConverter $converter,
        protected AuditLogger $audit,
        protected AccountingPostingService $accounting
    ) {}

    public function payload(?int $cartId = null): array
    {
        $carts = Cart::query()->orderBy('vid')->get();
        $active = $cartId
            ? $carts->firstWhere('id', $cartId)
            : $carts->first();

        $layers = $active
            ? CartStockLayer::query()->where('cart_id', $active->id)->where('qty_pcs', '>', 0)->orderBy('expiry_date')->orderBy('id')->get()
            : collect();

        $openShift = $active
            ? CartShift::query()->where('cart_id', $active->id)->where('status', 'open')->latest('id')->first()
            : null;

        $frozenSources = FrozenZoneStock::query()->orderBy('zone_code')->get()
            ->map(fn (FrozenZoneStock $z) => $this->frozenWarehouse->serializeZone($z))
            ->values()->all();

        $zoneLive = FrozenZoneStock::query()->get()->sum(fn (FrozenZoneStock $z) => $z->livePcs());
        $liquid = (int) LiquidStockBatch::query()->where('status', 'available')->where('available_pcs', '>', 0)->where('is_family_pack', false)->sum('available_pcs');
        $running = (int) FreezingBatch::query()->where('status', '!=', FreezingBatchStatus::Ready->value)->count();

        // Include zero layers for valuation display when cart still has history but 0 available.
        $allLayers = $active
            ? CartStockLayer::query()->where('cart_id', $active->id)->orderBy('expiry_date')->orderBy('id')->get()
            : collect();
        $displayLayers = $layers->isNotEmpty() ? $layers : $allLayers->where('qty_pcs', '>', 0)->values();

        $skuRows = $this->buildSkuRows($active, $openShift, $displayLayers->isNotEmpty() ? $displayLayers : $allLayers);
        $kpis = $this->buildKpis($openShift, $skuRows, $displayLayers->isNotEmpty() ? $displayLayers : $allLayers);

        $historyQuery = CartShift::query()->with('cart')->where('status', 'settled')->orderByDesc('settled_at')->orderByDesc('id');
        $shiftHistory = $historyQuery->limit(50)->get();

        return [
            'carts' => $carts->map(fn (Cart $c) => [
                'id' => $c->id,
                'vid' => $c->vid,
                'name' => $c->name,
                'operator_name' => $c->operator_name,
                'route_zone' => $c->route_zone,
                'capacity_pcs' => (int) $c->capacity_pcs,
                'is_active' => (bool) $c->is_active,
                'live_pcs' => $c->livePcs(),
                'open_shift' => CartShift::query()->where('cart_id', $c->id)->where('status', 'open')->exists(),
            ])->values()->all(),
            'active_cart' => $active ? [
                'id' => $active->id,
                'vid' => $active->vid,
                'name' => $active->name,
                'operator_name' => $active->operator_name,
                'route_zone' => $active->route_zone,
            ] : null,
            'layers' => $allLayers->map(fn (CartStockLayer $l) => [
                'id' => $l->id,
                'product_id' => $l->product_id,
                'zone' => $l->zone_code,
                'flavour' => $l->flavor_name,
                'size' => $l->size_name,
                'qty_pcs' => (int) $l->qty_pcs,
                'unit_cost' => (float) $l->unit_cost,
                'mrp' => (float) $l->mrp,
                'selling_price' => (float) $l->selling_price,
                'expiry' => optional($l->expiry_date)->format('Y-m-d'),
                'freezing_batch_number' => $l->freezing_batch_number,
                'source_batch_code' => $l->source_batch_code,
                'valuation' => round($l->qty_pcs * (float) $l->unit_cost, 2),
            ])->values()->all(),
            'closing_preview' => $this->closingPreviewLines($active),
            'open_shift' => $openShift ? $this->serializeShiftSummary($openShift) : null,
            'shift_history' => $shiftHistory->map(fn (CartShift $s) => $this->serializeShiftSummary($s, true))->values()->all(),
            'sku_rows' => $skuRows,
            'kpis' => $kpis,
            'frozen_sources' => $frozenSources,
            'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name'])->map(fn ($w) => [
                'id' => $w->id,
                'name' => $w->name,
            ])->values()->all(),
            'header' => [
                'cart_count' => $carts->count(),
                'liquid_pcs' => $liquid,
                'frozen_pcs' => (int) $zoneLive,
                'running_batches' => $running,
                'frozen_boxes' => intdiv((int) $zoneLive, FreezingService::PCS_PER_BOX),
            ],
            'note' => 'Settlement records cart cash/UPI reconciliation only. GL journals deferred to Module 9. Payroll deductions deferred to Module 13 and require separate authorization.',
        ];
    }

    public function shiftDetail(int $shiftId): array
    {
        $shift = CartShift::query()->with(['cart', 'physicalCounts'])->findOrFail($shiftId);
        $sales = CartSale::query()->where('cart_shift_id', $shift->id)->orderBy('id')->get();
        $ops = CartStockOperation::query()->where('cart_shift_id', $shift->id)->orderBy('id')->get();
        // Allocations before open still belong to opening stock history for this cart/day.
        $preAlloc = CartStockOperation::query()
            ->where('cart_id', $shift->cart_id)
            ->where('operation_type', 'ALLOCATE')
            ->when($shift->opened_at, fn ($q) => $q->where('created_at', '<=', $shift->opened_at))
            ->orderBy('id')
            ->get();

        return [
            'shift' => $this->serializeShiftSummary($shift, true),
            'sales' => $sales->map(fn (CartSale $s) => [
                'sale_number' => $s->sale_number,
                'qty_pcs' => (int) $s->qty_pcs,
                'unit_price' => (float) $s->unit_price,
                'sale_amount' => (float) $s->sale_amount,
                'payment_mode' => $s->payment_mode,
                'cogs_amount' => (float) $s->cogs_amount,
                'flavour' => $s->flavor_name,
                'size' => $s->size_name,
                'created_at' => optional($s->created_at)->toDateTimeString(),
            ])->values()->all(),
            'operations' => $ops->concat($preAlloc)->unique('id')->values()->map(fn (CartStockOperation $o) => [
                'operation_number' => $o->operation_number,
                'operation_type' => $o->operation_type,
                'flavor_name' => $o->flavor_name,
                'size_name' => $o->size_name,
                'zone_code' => $o->zone_code,
                'qty_pcs' => (int) $o->qty_pcs,
                'unit_cost' => (float) $o->unit_cost,
                'total_cost' => (float) $o->total_cost,
                'notes' => $o->notes,
                'created_at' => optional($o->created_at)->toDateTimeString(),
            ])->all(),
            'physical_counts' => $shift->physicalCounts->map(fn (CartShiftPhysicalCount $p) => [
                'flavor_name' => $p->flavor_name,
                'size_name' => $p->size_name,
                'zone_code' => $p->zone_code,
                'batch_number' => $p->batch_number,
                'expiry' => optional($p->expiry_date)->format('Y-m-d'),
                'system_pcs' => (int) $p->system_pcs,
                'physical_pcs' => (int) $p->physical_pcs,
                'variance_pcs' => (int) $p->variance_pcs,
                'unit_cost' => (float) $p->unit_cost,
                'variance_value' => (float) $p->variance_value,
                'reason' => $p->reason,
                'approved' => (bool) $p->approved,
            ])->values()->all(),
            'settlement_corrections' => CartShiftSettlementCorrection::query()
                ->where('cart_shift_id', $shift->id)
                ->orderBy('id')
                ->get()
                ->map(function (CartShiftSettlementCorrection $c) use ($shift) {
                    $baseline = $this->historicalBaselineForCorrection($shift, $c);

                    return [
                    'correction_number' => $c->correction_number,
                    'original_cash_brought' => $baseline['cash_brought'],
                    'original_bank_credited' => $baseline['bank_credited'],
                    'original_cash_variance' => $baseline['cash_variance'],
                    'original_upi_variance' => $baseline['upi_variance'],
                    'original_total_variance' => $baseline['total_variance'],
                    'corrected_cash_brought' => (float) $c->corrected_cash_brought,
                    'corrected_bank_credited' => (float) $c->corrected_bank_credited,
                    'corrected_cash_variance' => (float) $c->corrected_cash_variance,
                    'corrected_upi_variance' => (float) $c->corrected_upi_variance,
                    'corrected_total_variance' => (float) $c->corrected_total_variance,
                    'reason' => $c->reason,
                    'corrected_by' => User::query()->whereKey($c->corrected_by)->value('name'),
                    'corrected_at' => optional($c->corrected_at)->toDateTimeString(),
                    'notes' => $c->notes,
                    ];
                })->values()->all(),
            'read_only' => $shift->status === 'settled',
        ];
    }

    public function updateCart(Cart $cart, array $data, User $user): Cart
    {
        $vid = strtoupper(trim((string) ($data['vid'] ?? '')));
        if ($vid === '') {
            throw ValidationException::withMessages(['vid' => 'VID is required.']);
        }
        if (Cart::query()->where('vid', $vid)->whereKeyNot($cart->id)->exists()) {
            throw ValidationException::withMessages(['vid' => 'VID already exists.']);
        }

        $capacity = max(1, (int) ($data['capacity_pcs'] ?? $cart->capacity_pcs));
        $currentStock = (int) CartStockLayer::query()->where('cart_id', $cart->id)->sum('qty_pcs');
        if ($capacity < $currentStock) {
            throw ValidationException::withMessages(['capacity_pcs' => 'Capacity cannot be below current cart stock.']);
        }

        $cart->fill([
            'vid' => $vid,
            'name' => trim((string) $data['name']),
            'warehouse_id' => (int) $data['warehouse_id'],
            'route_zone' => $data['route_zone'] ?? null,
            'capacity_pcs' => $capacity,
            'operator_name' => trim((string) ($data['operator_name'] ?? '')),
            'contact_phone' => $data['contact_phone'] ?? null,
        ]);
        $cart->save();
        $this->audit->log('cart.update', "Updated cart {$cart->vid}", $cart, 'cart-field-sales');

        return $cart->fresh();
    }

    public function deactivateCart(Cart $cart, User $user): Cart
    {
        $openShift = CartShift::query()->where('cart_id', $cart->id)->where('status', 'open')->exists();
        $available = (int) CartStockLayer::query()->where('cart_id', $cart->id)->where('qty_pcs', '>', 0)->sum('qty_pcs');
        if ($openShift) {
            throw ValidationException::withMessages(['cart_id' => 'Cart with an active shift cannot be deactivated.']);
        }
        if ($available > 0) {
            throw ValidationException::withMessages(['cart_id' => 'Cart with available stock cannot be deactivated.']);
        }

        $cart->is_active = false;
        $cart->status = 'inactive';
        $cart->save();
        $this->audit->log('cart.deactivate', "Deactivated cart {$cart->vid}", $cart, 'cart-field-sales');

        return $cart->fresh();
    }

    public function registerCart(array $data, User $user): Cart
    {
        $vid = strtoupper(trim((string) ($data['vid'] ?? '')));
        if ($vid === '') {
            throw ValidationException::withMessages(['vid' => 'VID is required.']);
        }
        if (Cart::query()->where('vid', $vid)->exists()) {
            throw ValidationException::withMessages(['vid' => 'VID already exists.']);
        }

        $cart = Cart::query()->create([
            'vid' => $vid,
            'name' => trim((string) $data['name']),
            'cart_type' => $data['cart_type'] ?? 'FIELD',
            'warehouse_id' => (int) $data['warehouse_id'],
            'route_zone' => $data['route_zone'] ?? null,
            'operating_location' => $data['operating_location'] ?? null,
            'capacity_pcs' => max(1, (int) ($data['capacity_pcs'] ?? 432)),
            'operator_name' => trim((string) ($data['operator_name'] ?? '')),
            'contact_phone' => $data['contact_phone'] ?? null,
            'registered_on' => now()->toDateString(),
            'status' => 'active',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $this->audit->log('cart.register', "Registered cart {$cart->vid}", $cart, 'cart-field-sales');

        return $cart;
    }

    public function allocateFromWarehouse(array $data, User $user): CartStockOperation
    {
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }
        $qty = (int) ($data['qty_pcs'] ?? 0);
        if ($qty < 1) {
            throw ValidationException::withMessages(['qty_pcs' => 'Quantity must be at least 1.']);
        }

        try {
            return DB::transaction(function () use ($data, $user, $key, $qty) {
                $existing = CartStockOperation::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertOpPayloadMatch($existing, 'ALLOCATE', $data, $qty);

                    return $existing;
                }

                $cart = Cart::query()->whereKey($data['cart_id'])->lockForUpdate()->firstOrFail();
                if (! $cart->is_active || $cart->status === 'inactive') {
                    throw ValidationException::withMessages(['cart_id' => 'Cart is inactive.']);
                }
                if (trim((string) ($cart->operator_name ?? '')) === '') {
                    throw ValidationException::withMessages(['cart_id' => 'Cart requires an assigned operator before allocation.']);
                }

                $zone = FrozenZoneStock::query()->whereKey($data['frozen_zone_stock_id'])->lockForUpdate()->firstOrFail();
                $allocation = $this->frozenWarehouse->allocateFromRemainingLayers($zone, $qty, false);
                if ($allocation['qty'] < $qty) {
                    throw ValidationException::withMessages([
                        'qty_pcs' => 'Expired or insufficient non-expired frozen stock cannot be allocated to cart.',
                    ]);
                }

                $live = $zone->livePcs();
                if ($qty > $live) {
                    throw ValidationException::withMessages(['qty_pcs' => "Insufficient warehouse stock. Available: {$live}."]);
                }

                $zone->net_dispatch_pcs = (int) $zone->net_dispatch_pcs + $qty;
                $zone->save();
                $this->frozenWarehouse->syncZoneWeightedCost($zone);

                $product = Product::query()->find($zone->product_id);
                $selling = (float) ($product?->selling_price ?: $zone->mrp);

                foreach ($allocation['lines'] as $line) {
                    $batch = FreezingBatch::query()->where('batch_number', $line['batch_number'])->first();
                    CartStockLayer::query()->create([
                        'cart_id' => $cart->id,
                        'product_id' => $zone->product_id,
                        'frozen_zone_stock_id' => $zone->id,
                        'freezing_batch_id' => $batch?->id,
                        'zone_code' => $zone->zone_code,
                        'flavor_name' => $zone->flavor_name,
                        'size_name' => $zone->size_name,
                        'qty_pcs' => $line['qty'],
                        'unit_cost' => $line['unit_cost'],
                        'mrp' => $zone->mrp,
                        'selling_price' => $selling,
                        'expiry_date' => $line['expiry'],
                        'source_batch_code' => $batch?->source_batch_code,
                        'freezing_batch_number' => $line['batch_number'],
                        'pieces_per_packet_snapshot' => $zone->pieces_per_packet_snapshot,
                        'packets_per_box_snapshot' => $zone->packets_per_box_snapshot,
                    ]);
                }

                $dispatch = FrozenDispatch::query()->create([
                    'dispatch_number' => $this->frozenWarehouse->nextDispatchNumber('CRT'),
                    'action_type' => 'CART',
                    'frozen_zone_stock_id' => $zone->id,
                    'zone_code' => $zone->zone_code,
                    'product_id' => $zone->product_id,
                    'flavor_name' => $zone->flavor_name,
                    'size_name' => $zone->size_name,
                    'qty_pcs' => $qty,
                    'unit_cost' => $allocation['unit_cost'],
                    'mrp' => $zone->mrp,
                    'franchise_id' => null,
                    'cart_id' => $cart->id,
                    'created_by' => $user->id,
                    'idempotency_key' => 'fd-'.$key,
                    'notes' => "Allocated to cart {$cart->vid} | {$allocation['note']}",
                ]);

                $this->recordMovement('frozen_cart_out', $zone->product_id, $zone->zone_code, -$qty, $allocation['unit_cost'], $dispatch, $user, $dispatch->notes);

                $op = CartStockOperation::query()->create([
                    'operation_number' => $this->nextOpNumber('ALC'),
                    'operation_type' => 'ALLOCATE',
                    'cart_id' => $cart->id,
                    'cart_shift_id' => CartShift::query()->where('cart_id', $cart->id)->where('status', 'open')->value('id'),
                    'frozen_zone_stock_id' => $zone->id,
                    'product_id' => $zone->product_id,
                    'zone_code' => $zone->zone_code,
                    'flavor_name' => $zone->flavor_name,
                    'size_name' => $zone->size_name,
                    'qty_pcs' => $qty,
                    'unit_cost' => $allocation['unit_cost'],
                    'total_cost' => $allocation['total_cost'],
                    'created_by' => $user->id,
                    'idempotency_key' => $key,
                    'notes' => $data['notes'] ?? $allocation['note'],
                ]);

                if ($op->cart_shift_id) {
                    CartShift::query()->whereKey($op->cart_shift_id)->increment('allocated_pcs', $qty);
                }

                $this->audit->log('cart.allocate', "Allocated {$qty} pcs to {$cart->vid} from {$zone->zone_code}", $op, 'cart-field-sales');

                return $op;
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = CartStockOperation::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                $this->assertOpPayloadMatch($existing, 'ALLOCATE', $data, $qty);

                return $existing;
            }
            throw $e;
        }
    }

    public function openShift(array $data, User $user): CartShift
    {
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }

        try {
            return DB::transaction(function () use ($data, $user, $key) {
                $existing = CartShift::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    return $existing;
                }

                $cart = Cart::query()->whereKey($data['cart_id'])->lockForUpdate()->firstOrFail();
                if (CartShift::query()->where('cart_id', $cart->id)->where('status', 'open')->exists()) {
                    throw ValidationException::withMessages(['cart_id' => 'Cart already has an open shift.']);
                }

                $opening = (int) CartStockLayer::query()->where('cart_id', $cart->id)->sum('qty_pcs');
                $shift = CartShift::query()->create([
                    'shift_number' => $this->nextShiftNumber(),
                    'cart_id' => $cart->id,
                    'shift_date' => $data['shift_date'] ?? now()->toDateString(),
                    'shift_type' => $data['shift_type'] ?? 'MORNING',
                    'operator_name' => trim((string) ($data['operator_name'] ?? $cart->operator_name)),
                    'route_zone' => $data['route_zone'] ?? $cart->route_zone,
                    'dispatch_time' => $data['dispatch_time'] ?? null,
                    'opening_cash' => (float) ($data['opening_cash'] ?? 0),
                    'opening_stock_pcs' => $opening,
                    'status' => 'open',
                    'opened_by' => $user->id,
                    'opened_at' => now(),
                    'idempotency_key' => $key,
                ]);

                $this->audit->log('cart.shift.open', "Opened shift {$shift->shift_number} for {$cart->vid} with {$opening} pcs", $shift, 'cart-field-sales');

                return $shift;
            });
        } catch (UniqueConstraintViolationException $e) {
            return CartShift::query()->where('idempotency_key', $key)->firstOrFail();
        }
    }

    public function recordSale(array $data, User $user): CartSale
    {
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }
        $qty = (int) ($data['qty_pcs'] ?? 0);
        if ($qty < 1) {
            throw ValidationException::withMessages(['qty_pcs' => 'Quantity must be at least 1.']);
        }

        try {
            return DB::transaction(function () use ($data, $user, $key, $qty) {
                $existing = CartSale::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertSalePayloadMatch($existing, $data, $qty);

                    return $existing;
                }

                $cart = Cart::query()->whereKey($data['cart_id'])->lockForUpdate()->firstOrFail();
                $shift = CartShift::query()->where('cart_id', $cart->id)->where('status', 'open')->lockForUpdate()->first();
                if (! $shift) {
                    throw ValidationException::withMessages(['cart_id' => 'Open an operating shift before recording sales.']);
                }

                $layer = CartStockLayer::query()->whereKey($data['cart_stock_layer_id'])->lockForUpdate()->firstOrFail();
                if ((int) $layer->cart_id !== (int) $cart->id) {
                    throw ValidationException::withMessages(['cart_stock_layer_id' => 'Layer does not belong to cart.']);
                }
                if ($layer->isExpired()) {
                    throw ValidationException::withMessages(['cart_stock_layer_id' => 'Expired cart stock cannot be sold.']);
                }
                if ($qty > (int) $layer->qty_pcs) {
                    throw ValidationException::withMessages(['qty_pcs' => 'Insufficient cart stock.']);
                }

                $authorized = (float) ($layer->selling_price ?: Product::query()->whereKey($layer->product_id)->value('selling_price') ?: $layer->mrp);
                $price = array_key_exists('unit_price', $data) && $data['unit_price'] !== null
                    ? (float) $data['unit_price']
                    : $authorized;
                if ($price <= 0) {
                    throw ValidationException::withMessages(['unit_price' => 'Selling price must be positive.']);
                }
                if (abs($price - $authorized) > 0.0001 && ! $user->hasPermission('cart.sale.price_override')) {
                    throw ValidationException::withMessages([
                        'unit_price' => "Unauthorized selling-price change. Approved price is ₹".number_format($authorized, 2, '.', '').'.',
                    ]);
                }
                $mode = strtoupper((string) ($data['payment_mode'] ?? 'CASH'));
                if (! in_array($mode, ['CASH', 'UPI', 'OTHER'], true)) {
                    throw ValidationException::withMessages(['payment_mode' => 'Invalid payment mode.']);
                }

                $layer->qty_pcs = (int) $layer->qty_pcs - $qty;
                $layer->save();

                $amount = round($qty * $price, 2);
                $cogs = round($qty * (float) $layer->unit_cost, 2);

                $sale = CartSale::query()->create([
                    'sale_number' => $this->nextSaleNumber(),
                    'cart_id' => $cart->id,
                    'cart_shift_id' => $shift->id,
                    'cart_stock_layer_id' => $layer->id,
                    'product_id' => $layer->product_id,
                    'flavor_name' => $layer->flavor_name,
                    'size_name' => $layer->size_name,
                    'qty_pcs' => $qty,
                    'unit_price' => $price,
                    'sale_amount' => $amount,
                    'payment_mode' => $mode,
                    'unit_cost' => $layer->unit_cost,
                    'cogs_amount' => $cogs,
                    'created_by' => $user->id,
                    'idempotency_key' => $key,
                ]);

                $shift->sold_pcs = (int) $shift->sold_pcs + $qty;
                $shift->sale_amount = round((float) $shift->sale_amount + $amount, 2);
                $shift->cogs_amount = round((float) $shift->cogs_amount + $cogs, 2);
                if ($mode === 'CASH') {
                    $shift->cash_sale_amount = round((float) $shift->cash_sale_amount + $amount, 2);
                } elseif ($mode === 'UPI') {
                    $shift->upi_sale_amount = round((float) $shift->upi_sale_amount + $amount, 2);
                }
                $shift->save();

                $this->recordCartMovement('cart_sale', $layer->product_id, -$qty, (float) $layer->unit_cost, $sale, $user, "Sale {$sale->sale_number} {$mode}");
                $cashAccount = match ($mode) { 'CASH' => '1010', 'UPI' => '1030', default => throw ValidationException::withMessages(['payment_mode' => 'The OTHER payment mode requires an approved accounting mapping.']) };
                $journalLines = [
                    ['account_code' => $cashAccount, 'debit' => (string) $sale->sale_amount, 'credit' => '0'],
                    ['account_code' => '4010', 'debit' => '0', 'credit' => (string) $sale->sale_amount],
                ];
                if ((string) $sale->cogs_amount !== '0.00') {
                    $journalLines[] = ['account_code' => '5010', 'debit' => (string) $sale->cogs_amount, 'credit' => '0'];
                    $journalLines[] = ['account_code' => '1200', 'debit' => '0', 'credit' => (string) $sale->cogs_amount];
                }
                $this->accounting->post([
                    'entry_date' => $sale->created_at->toDateString(), 'source_type' => CartSale::class, 'source_id' => $sale->id,
                    'source_key' => 'cart-sale:'.$sale->id, 'narration' => 'Cart '.$sale->sale_number,
                    'lines' => $journalLines,
                ], $user);
                $this->audit->log('cart.sale', "Sold {$qty} pcs from {$cart->vid} ({$mode})", $sale, 'cart-field-sales');

                return $sale;
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = CartSale::query()->where('idempotency_key', $key)->firstOrFail();
            $this->assertSalePayloadMatch($existing, $data, $qty);

            return $existing;
        }
    }

    public function returnToWarehouse(array $data, User $user): CartStockOperation
    {
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }
        if (empty($data['quality_ok'])) {
            throw ValidationException::withMessages(['quality_ok' => 'Only quality-approved stock may return to frozen warehouse.']);
        }
        $qty = (int) ($data['qty_pcs'] ?? 0);
        if ($qty < 1) {
            throw ValidationException::withMessages(['qty_pcs' => 'Quantity must be at least 1.']);
        }

        try {
            return DB::transaction(function () use ($data, $user, $key, $qty) {
                $existing = CartStockOperation::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertOpPayloadMatch($existing, 'RETURN', $data, $qty);

                    return $existing;
                }

                $cart = Cart::query()->whereKey($data['cart_id'])->lockForUpdate()->firstOrFail();
                $layer = CartStockLayer::query()->whereKey($data['cart_stock_layer_id'])->lockForUpdate()->firstOrFail();
                if ((int) $layer->cart_id !== (int) $cart->id || $qty > (int) $layer->qty_pcs) {
                    throw ValidationException::withMessages(['qty_pcs' => 'Insufficient cart layer stock.']);
                }
                if ($layer->isExpired()) {
                    throw ValidationException::withMessages(['cart_stock_layer_id' => 'Expired stock cannot return as available frozen inventory.']);
                }

                $zone = FrozenZoneStock::query()->whereKey($layer->frozen_zone_stock_id)->lockForUpdate()->firstOrFail();
                $freezer = Freezer::query()->where('code', $zone->zone_code)->first();
                if ($freezer) {
                    $svc = app(FreezingService::class);
                    $remaining = $svc->remainingCapacity($freezer);
                    if ($qty > $remaining) {
                        throw ValidationException::withMessages(['qty_pcs' => "Destination freezer capacity exceeded. Available: {$remaining}."]);
                    }
                }

                $layer->qty_pcs = (int) $layer->qty_pcs - $qty;
                $layer->save();

                $zone->net_dispatch_pcs = max(0, (int) $zone->net_dispatch_pcs - $qty);
                $zone->save();
                $this->frozenWarehouse->syncZoneWeightedCost($zone);

                $op = CartStockOperation::query()->create([
                    'operation_number' => $this->nextOpNumber('RET'),
                    'operation_type' => 'RETURN',
                    'cart_id' => $cart->id,
                    'cart_shift_id' => CartShift::query()->where('cart_id', $cart->id)->where('status', 'open')->value('id'),
                    'frozen_zone_stock_id' => $zone->id,
                    'cart_stock_layer_id' => $layer->id,
                    'product_id' => $layer->product_id,
                    'zone_code' => $zone->zone_code,
                    'flavor_name' => $layer->flavor_name,
                    'size_name' => $layer->size_name,
                    'qty_pcs' => $qty,
                    'unit_cost' => $layer->unit_cost,
                    'total_cost' => round($qty * (float) $layer->unit_cost, 2),
                    'created_by' => $user->id,
                    'idempotency_key' => $key,
                    'notes' => 'Quality-approved return to warehouse',
                ]);

                if ($op->cart_shift_id) {
                    CartShift::query()->whereKey($op->cart_shift_id)->increment('returned_pcs', $qty);
                }

                $this->recordMovement('cart_return_to_frozen', $layer->product_id, $zone->zone_code, $qty, (float) $layer->unit_cost, $op, $user, $op->notes);
                $this->audit->log('cart.return', "Returned {$qty} pcs from {$cart->vid} to {$zone->zone_code}", $op, 'cart-field-sales');

                return $op;
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = CartStockOperation::query()->where('idempotency_key', $key)->firstOrFail();
            $this->assertOpPayloadMatch($existing, 'RETURN', $data, $qty);

            return $existing;
        }
    }

    public function writeoffLoss(array $data, User $user): CartStockOperation
    {
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }
        $type = strtoupper((string) ($data['operation_type'] ?? 'MELT'));
        if (! in_array($type, ['MELT', 'DAMAGE', 'MISSING'], true)) {
            throw ValidationException::withMessages(['operation_type' => 'Invalid loss type.']);
        }
        $qty = (int) ($data['qty_pcs'] ?? 0);
        if ($qty < 1) {
            throw ValidationException::withMessages(['qty_pcs' => 'Quantity must be at least 1.']);
        }

        try {
            return DB::transaction(function () use ($data, $user, $key, $type, $qty) {
                $existing = CartStockOperation::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertOpPayloadMatch($existing, $type, $data, $qty);

                    return $existing;
                }

                $cart = Cart::query()->whereKey($data['cart_id'])->lockForUpdate()->firstOrFail();
                $layer = CartStockLayer::query()->whereKey($data['cart_stock_layer_id'])->lockForUpdate()->firstOrFail();
                if ((int) $layer->cart_id !== (int) $cart->id || $qty > (int) $layer->qty_pcs) {
                    throw ValidationException::withMessages(['qty_pcs' => 'Insufficient cart layer stock.']);
                }

                $rate = $this->accounting->recognizedStockLayerCost($layer->freezing_batch_id);
                $value = $this->accounting->amountForUnits($rate, $qty);
                if (bccomp($rate, (string) $layer->unit_cost, 4) !== 0 || $value === '0.00') {
                    throw ValidationException::withMessages(['qty_pcs' => 'Cart write-off requires a matching, positive allocated stock value.']);
                }
                $layer->qty_pcs = (int) $layer->qty_pcs - $qty;
                $layer->save();

                $op = CartStockOperation::query()->create([
                    'operation_number' => $this->nextOpNumber(substr($type, 0, 3)),
                    'operation_type' => $type,
                    'cart_id' => $cart->id,
                    'cart_shift_id' => CartShift::query()->where('cart_id', $cart->id)->where('status', 'open')->value('id'),
                    'cart_stock_layer_id' => $layer->id,
                    'product_id' => $layer->product_id,
                    'zone_code' => $layer->zone_code,
                    'flavor_name' => $layer->flavor_name,
                    'size_name' => $layer->size_name,
                    'qty_pcs' => $qty,
                    'unit_cost' => $layer->unit_cost,
                    'total_cost' => $value,
                    'created_by' => $user->id,
                    'idempotency_key' => $key,
                    'notes' => $data['notes'] ?? $type,
                ]);

                if ($op->cart_shift_id) {
                    $shift = CartShift::query()->whereKey($op->cart_shift_id)->lockForUpdate()->first();
                    if ($shift) {
                        if ($type === 'MISSING') {
                            $shift->missing_pcs = (int) $shift->missing_pcs + $qty;
                        } elseif ($type === 'DAMAGE') {
                            $shift->damage_pcs = (int) $shift->damage_pcs + $qty;
                        } else {
                            $shift->melt_pcs = (int) $shift->melt_pcs + $qty;
                        }
                        $shift->loss_value = bcadd((string) ($shift->loss_value ?? '0'), $value, 2);
                        $shift->save();
                    }
                }

                $this->recordCartMovement('cart_'.strtolower($type), $layer->product_id, -$qty, (float) $layer->unit_cost, $op, $user, (string) $op->notes, $value);
                $this->accounting->post([
                    'entry_date' => $op->created_at->toDateString(), 'source_type' => CartStockOperation::class, 'source_id' => $op->id,
                    'source_key' => 'cart-loss:'.$op->id, 'narration' => 'Cart write-off '.$op->operation_number,
                    'lines' => [
                        ['account_code' => '5020', 'debit' => $value, 'credit' => '0'],
                        ['account_code' => '1200', 'debit' => '0', 'credit' => $value],
                    ],
                ], $user);
                $this->audit->log('cart.loss', "{$type} {$qty} pcs on {$cart->vid}", $op, 'cart-field-sales');

                return $op;
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = CartStockOperation::query()->where('idempotency_key', $key)->firstOrFail();
            $this->assertOpPayloadMatch($existing, strtoupper((string) ($data['operation_type'] ?? 'MELT')), $data, $qty);

            return $existing;
        }
    }

    public function settleShift(array $data, User $user): CartShift
    {
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }

        $cashBrought = $this->requireExplicitCollectionAmount($data, 'cash_brought', 'Cash brought back');
        $bank = $this->requireExplicitCollectionAmount($data, 'bank_credited', 'Bank / UPI credited');

        if (! filter_var($data['physical_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages([
                'physical_confirmed' => 'Confirm physical closing stock before settlement.',
            ]);
        }
        if (! filter_var($data['confirm_final_summary'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages([
                'confirm_final_summary' => 'Confirm the final settlement summary before posting.',
            ]);
        }

        $zeroCash = abs($cashBrought) < 0.00001;
        $zeroBank = abs($bank) < 0.00001;
        if ($zeroCash || $zeroBank) {
            if (! filter_var($data['zero_collection_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw ValidationException::withMessages([
                    'zero_collection_confirmed' => 'Explicit zero collection requires confirmation (blank is not zero).',
                ]);
            }
            $zeroReason = trim((string) ($data['zero_collection_reason'] ?? ''));
            if ($zeroReason === '') {
                throw ValidationException::withMessages([
                    'zero_collection_reason' => 'Reason is required when intentionally entering zero collection.',
                ]);
            }
        }

        try {
            return DB::transaction(function () use ($data, $user, $key, $cashBrought, $bank, $zeroCash, $zeroBank) {
                $existing = CartShift::query()->where('settle_idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    return $existing;
                }

                $shift = CartShift::query()->whereKey($data['cart_shift_id'])->lockForUpdate()->firstOrFail();
                if ($shift->status === 'settled') {
                    throw ValidationException::withMessages(['cart_shift_id' => 'Shift already settled. Closed shifts are read-only.']);
                }

                $cart = Cart::query()->whereKey($shift->cart_id)->lockForUpdate()->firstOrFail();
                $layers = CartStockLayer::query()->where('cart_id', $cart->id)->where('qty_pcs', '>', 0)->lockForUpdate()->get();
                $closing = (int) $layers->sum('qty_pcs');
                $expected = (int) $shift->opening_stock_pcs + (int) $shift->allocated_pcs
                    - (int) $shift->sold_pcs - (int) $shift->returned_pcs
                    - (int) $shift->melt_pcs - (int) ($shift->damage_pcs ?? 0) - (int) $shift->missing_pcs;

                $actualCash = round($cashBrought - (float) $shift->opening_cash, 2);
                $cashVariance = round($actualCash - (float) $shift->cash_sale_amount, 2);
                $upiVariance = round($bank - (float) $shift->upi_sale_amount, 2);
                $totalVariance = round($cashVariance + $upiVariance, 2);

                $hasVariance = abs($cashVariance) >= 0.01 || abs($upiVariance) >= 0.01;
                if ($hasVariance) {
                    $varianceReason = trim((string) ($data['variance_reason'] ?? ''));
                    if ($varianceReason === '') {
                        throw ValidationException::withMessages([
                            'variance_reason' => 'Shortage or excess requires an explicit variance reason before settlement.',
                        ]);
                    }
                }

                $physicalLines = is_array($data['physical_lines'] ?? null) ? $data['physical_lines'] : [];
                // Empty lines after physical_confirmed means "accept system closing" (no stock movement).
                $physicalTotal = $this->applyPhysicalCounts($shift, $layers, $physicalLines, $user, $expected, $closing);

                $shift->cash_brought = $cashBrought;
                $shift->bank_credited = $bank;
                $shift->collection_entered = true;
                $shift->closing_stock_pcs = (int) CartStockLayer::query()->where('cart_id', $cart->id)->sum('qty_pcs');
                $shift->physical_closing_pcs = $physicalTotal;
                $shift->cash_variance = $cashVariance;
                $shift->upi_variance = $upiVariance;
                $shift->total_variance = $totalVariance;
                $shift->status = 'settled';
                $shift->settled_by = $user->id;
                $shift->settled_at = now();
                $shift->settle_idempotency_key = $key;

                $extra = [];
                if ($zeroCash || $zeroBank) {
                    $extra[] = 'zero_collection_reason='.trim((string) ($data['zero_collection_reason'] ?? ''));
                }
                if ($hasVariance) {
                    $extra[] = 'variance_reason='.trim((string) ($data['variance_reason'] ?? ''));
                }
                $shift->remarks = trim(($shift->remarks ? $shift->remarks.' | ' : '')
                    ."expected_closing={$expected}; physical={$physicalTotal}; expected_cash={$shift->cash_sale_amount}; expected_upi={$shift->upi_sale_amount}; actual_cash={$actualCash}; actual_upi={$bank}; cash_var={$cashVariance}; upi_var={$upiVariance}; total_var={$totalVariance}"
                    .($extra !== [] ? '; '.implode('; ', $extra) : '')
                    .'; GL deferred Mod9; payroll not auto-posted');
                $shift->save();

                $this->audit->log(
                    'cart.shift.settle',
                    "Settled {$shift->shift_number}: sales ₹{$shift->sale_amount}, cash brought ₹{$cashBrought}, UPI ₹{$bank}, cash var ₹{$cashVariance}, UPI var ₹{$upiVariance}, closing {$shift->closing_stock_pcs} pcs (expected {$expected}). GL deferred.",
                    $shift,
                    'cart-field-sales'
                );

                return $shift->fresh();
            });
        } catch (UniqueConstraintViolationException $e) {
            return CartShift::query()->where('settle_idempotency_key', $key)->firstOrFail();
        }
    }

    /**
     * Financial-only authorized correction. Preserves original settlement via correction audit rows.
     * Does not reopen the shift, duplicate stock movements, or alter sales/returns/losses/inventory.
     */
    public function correctSettlement(array $data, User $user): CartShiftSettlementCorrection
    {
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }

        $correctedCash = $this->requireExplicitCollectionAmount($data, 'corrected_cash_brought', 'Corrected cash brought');
        $correctedBank = $this->requireExplicitCollectionAmount($data, 'corrected_bank_credited', 'Corrected bank/UPI');
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Correction reason is required.']);
        }

        $zeroCash = abs($correctedCash) < 0.00001;
        $zeroBank = abs($correctedBank) < 0.00001;
        if (($zeroCash || $zeroBank) && ! filter_var($data['zero_collection_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages([
                'zero_collection_confirmed' => 'Explicit zero collection on correction requires confirmation.',
            ]);
        }

        try {
            return DB::transaction(function () use ($data, $user, $key, $correctedCash, $correctedBank, $reason) {
                $existing = CartShiftSettlementCorrection::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    return $existing;
                }

                $shift = CartShift::query()->whereKey($data['cart_shift_id'])->lockForUpdate()->firstOrFail();
                if ($shift->status !== 'settled') {
                    throw ValidationException::withMessages(['cart_shift_id' => 'Only settled shifts can receive financial corrections.']);
                }

                $firstCorrection = CartShiftSettlementCorrection::query()
                    ->where('cart_shift_id', $shift->id)
                    ->orderBy('id')
                    ->first();

                if ($firstCorrection) {
                    $baseline = $this->historicalBaselineForCorrection($shift, $firstCorrection);
                    $originalCash = $baseline['cash_brought'];
                    $originalBank = $baseline['bank_credited'];
                    $originalCashVar = $baseline['cash_variance'];
                    $originalUpiVar = $baseline['upi_variance'];
                    $originalTotalVar = $baseline['total_variance'];
                } else {
                    $originalCash = (float) $shift->cash_brought;
                    $originalBank = (float) $shift->bank_credited;
                    $originalCashVar = round($originalCash - (float) $shift->opening_cash - (float) $shift->cash_sale_amount, 2);
                    $originalUpiVar = round($originalBank - (float) $shift->upi_sale_amount, 2);
                    $originalTotalVar = round($originalCashVar + $originalUpiVar, 2);
                }

                $effectiveCash = (float) $shift->cash_brought;
                $effectiveBank = (float) $shift->bank_credited;
                if (abs($effectiveCash - $correctedCash) < 0.00001 && abs($effectiveBank - $correctedBank) < 0.00001) {
                    throw ValidationException::withMessages([
                        'corrected_cash_brought' => 'Corrected amounts match the current settlement — no financial change to post.',
                    ]);
                }

                $actualCash = round($correctedCash - (float) $shift->opening_cash, 2);
                $cashVariance = round($actualCash - (float) $shift->cash_sale_amount, 2);
                $upiVariance = round($correctedBank - (float) $shift->upi_sale_amount, 2);
                $totalVariance = round($cashVariance + $upiVariance, 2);

                $correction = CartShiftSettlementCorrection::query()->create([
                    'cart_shift_id' => $shift->id,
                    'correction_number' => $this->nextCorrectionNumber(),
                    'original_cash_brought' => $originalCash,
                    'original_bank_credited' => $originalBank,
                    'original_cash_variance' => $originalCashVar,
                    'original_upi_variance' => $originalUpiVar,
                    'original_total_variance' => $originalTotalVar,
                    'corrected_cash_brought' => $correctedCash,
                    'corrected_bank_credited' => $correctedBank,
                    'corrected_cash_variance' => $cashVariance,
                    'corrected_upi_variance' => $upiVariance,
                    'corrected_total_variance' => $totalVariance,
                    'reason' => $reason,
                    'corrected_by' => $user->id,
                    'corrected_at' => now(),
                    'idempotency_key' => $key,
                    'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
                ]);

                // Update current settlement amounts only — inventory/sales/ops untouched.
                $shift->cash_brought = $correctedCash;
                $shift->bank_credited = $correctedBank;
                $shift->cash_variance = $cashVariance;
                $shift->upi_variance = $upiVariance;
                $shift->total_variance = $totalVariance;
                $shift->collection_entered = true;
                $shift->remarks = trim(($shift->remarks ? $shift->remarks.' | ' : '')
                    ."CORRECTION {$correction->correction_number} by user#{$user->id}: cash {$originalCash}→{$correctedCash}, UPI {$originalBank}→{$correctedBank}; reason={$reason}; inventory unchanged; GL/payroll deferred");
                $shift->save();

                $this->audit->log(
                    'cart.shift.settle.correct',
                    "Settlement correction {$correction->correction_number} on {$shift->shift_number}: cash {$originalCash}→{$correctedCash}, UPI {$originalBank}→{$correctedBank}; cash var {$cashVariance}, UPI var {$upiVariance}. Inventory unchanged.",
                    $shift,
                    'cart-field-sales'
                );

                return $correction->fresh();
            });
        } catch (UniqueConstraintViolationException $e) {
            return CartShiftSettlementCorrection::query()->where('idempotency_key', $key)->firstOrFail();
        }
    }

    /**
     * Blank / missing / null rejected. Explicit numeric zero is allowed only when caller also confirms.
     */
    protected function requireExplicitCollectionAmount(array $data, string $field, string $label): float
    {
        if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
            throw ValidationException::withMessages([
                $field => "{$label} must be entered explicitly. Blank is not treated as zero.",
            ]);
        }
        if (! is_numeric($data[$field])) {
            throw ValidationException::withMessages([$field => "{$label} must be a number."]);
        }
        $value = round((float) $data[$field], 2);
        if ($value < 0) {
            throw ValidationException::withMessages([$field => "{$label} cannot be negative."]);
        }

        return $value;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, CartStockLayer>  $layers
     * @param  array<int, array<string, mixed>>  $physicalLines
     */
    protected function applyPhysicalCounts(CartShift $shift, $layers, array $physicalLines, User $user, int $expected, int $systemClosing): int
    {
        if ($physicalLines === []) {
            // Default: accept system closing with zero variance lines (no stock movement).
            foreach ($layers as $layer) {
                CartShiftPhysicalCount::query()->create([
                    'cart_shift_id' => $shift->id,
                    'product_id' => $layer->product_id,
                    'cart_stock_layer_id' => $layer->id,
                    'flavor_name' => $layer->flavor_name,
                    'size_name' => $layer->size_name,
                    'zone_code' => $layer->zone_code,
                    'batch_number' => $layer->freezing_batch_number,
                    'expiry_date' => $layer->expiry_date,
                    'system_pcs' => (int) $layer->qty_pcs,
                    'physical_pcs' => (int) $layer->qty_pcs,
                    'variance_pcs' => 0,
                    'unit_cost' => $layer->unit_cost,
                    'variance_value' => 0,
                    'reason' => 'Matched system closing',
                    'approved' => true,
                ]);
            }

            return $systemClosing;
        }

        $byLayer = [];
        foreach ($physicalLines as $line) {
            $layerId = (int) ($line['cart_stock_layer_id'] ?? 0);
            if ($layerId < 1) {
                continue;
            }
            $byLayer[$layerId] = $line;
        }

        $physicalTotal = 0;
        $shortfall = 0;

        foreach ($layers as $layer) {
            $line = $byLayer[$layer->id] ?? null;
            $system = (int) $layer->qty_pcs;
            $physical = $line !== null ? max(0, (int) ($line['physical_pcs'] ?? $system)) : $system;
            $variance = $physical - $system;
            $reason = trim((string) ($line['reason'] ?? ''));
            $approved = ! empty($line['approved']);

            if ($variance > 0) {
                // Unexplained positive variance must not create inventory.
                if ($reason === '') {
                    throw ValidationException::withMessages([
                        'physical_lines' => "Positive stock variance on {$layer->flavor_name} requires a reason and must not create inventory.",
                    ]);
                }
                // Keep system qty; record variance only.
                $physical = $system;
                $variance = 0;
                CartShiftPhysicalCount::query()->create([
                    'cart_shift_id' => $shift->id,
                    'product_id' => $layer->product_id,
                    'cart_stock_layer_id' => $layer->id,
                    'flavor_name' => $layer->flavor_name,
                    'size_name' => $layer->size_name,
                    'zone_code' => $layer->zone_code,
                    'batch_number' => $layer->freezing_batch_number,
                    'expiry_date' => $layer->expiry_date,
                    'system_pcs' => $system,
                    'physical_pcs' => $system,
                    'variance_pcs' => (int) (($line['physical_pcs'] ?? $system) - $system),
                    'unit_cost' => $layer->unit_cost,
                    'variance_value' => round(((int) ($line['physical_pcs'] ?? $system) - $system) * (float) $layer->unit_cost, 2),
                    'reason' => 'Unexplained surplus noted (no inventory created): '.$reason,
                    'approved' => $approved,
                ]);
                $physicalTotal += $system;

                continue;
            }

            if ($variance < 0) {
                $missingQty = abs($variance);
                if ($reason === '') {
                    throw ValidationException::withMessages([
                        'physical_lines' => "Negative physical variance on {$layer->flavor_name} requires a missing-stock reason.",
                    ]);
                }
                // Authorized missing-stock workflow once (do not double-count prior missing).
                $this->writeoffLoss([
                    'cart_id' => $shift->cart_id,
                    'cart_stock_layer_id' => $layer->id,
                    'qty_pcs' => $missingQty,
                    'operation_type' => 'MISSING',
                    'notes' => 'Physical closing shortage: '.$reason,
                    'idempotency_key' => 'phys-miss-'.$shift->id.'-'.$layer->id.'-'.$missingQty,
                ], $user);
                $shortfall += $missingQty;
                $layer->refresh();
            }

            CartShiftPhysicalCount::query()->create([
                'cart_shift_id' => $shift->id,
                'product_id' => $layer->product_id,
                'cart_stock_layer_id' => $layer->id,
                'flavor_name' => $layer->flavor_name,
                'size_name' => $layer->size_name,
                'zone_code' => $layer->zone_code,
                'batch_number' => $layer->freezing_batch_number,
                'expiry_date' => $layer->expiry_date,
                'system_pcs' => $system,
                'physical_pcs' => $physical,
                'variance_pcs' => $physical - $system,
                'unit_cost' => $layer->unit_cost,
                'variance_value' => round(($physical - $system) * (float) $layer->unit_cost, 2),
                'reason' => $reason !== '' ? $reason : 'Matched system closing',
                'approved' => $approved || $variance === 0,
            ]);
            $physicalTotal += $physical;
        }

        return $physicalTotal;
    }

    public function transferBetweenCarts(array $data, User $user): CartStockOperation
    {
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        if ($key === '') {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key is required.']);
        }
        $qty = (int) ($data['qty_pcs'] ?? 0);
        if ($qty < 1) {
            throw ValidationException::withMessages(['qty_pcs' => 'Quantity must be at least 1.']);
        }
        if ((int) $data['cart_id'] === (int) $data['destination_cart_id']) {
            throw ValidationException::withMessages(['destination_cart_id' => 'Cannot transfer to the same cart.']);
        }

        try {
            return DB::transaction(function () use ($data, $user, $key, $qty) {
                $existing = CartStockOperation::query()->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertOpPayloadMatch($existing, 'TRANSFER', $data, $qty);

                    return $existing;
                }

                $src = Cart::query()->whereKey($data['cart_id'])->lockForUpdate()->firstOrFail();
                $dst = Cart::query()->whereKey($data['destination_cart_id'])->lockForUpdate()->firstOrFail();
                if (! $src->is_active) {
                    throw ValidationException::withMessages(['cart_id' => 'Source cart inactive.']);
                }
                if (! $dst->is_active) {
                    throw ValidationException::withMessages(['destination_cart_id' => 'Destination cart inactive.']);
                }
                $destinationStock = (int) CartStockLayer::query()->where('cart_id', $dst->id)->sum('qty_pcs');
                if ($destinationStock + $qty > (int) $dst->capacity_pcs) {
                    throw ValidationException::withMessages(['qty_pcs' => 'Transfer exceeds destination cart capacity.']);
                }
                $layer = CartStockLayer::query()->whereKey($data['cart_stock_layer_id'])->lockForUpdate()->firstOrFail();
                if ((int) $layer->cart_id !== (int) $src->id || $qty > (int) $layer->qty_pcs) {
                    throw ValidationException::withMessages(['qty_pcs' => 'Insufficient source cart stock.']);
                }

                $layer->qty_pcs = (int) $layer->qty_pcs - $qty;
                $layer->save();

                CartStockLayer::query()->create([
                    ...$layer->only([
                        'product_id', 'frozen_zone_stock_id', 'freezing_batch_id', 'zone_code', 'flavor_name', 'size_name',
                        'unit_cost', 'mrp', 'selling_price', 'expiry_date', 'source_batch_code', 'freezing_batch_number',
                        'pieces_per_packet_snapshot', 'packets_per_box_snapshot',
                    ]),
                    'cart_id' => $dst->id,
                    'qty_pcs' => $qty,
                ]);

                $op = CartStockOperation::query()->create([
                    'operation_number' => $this->nextOpNumber('XFR'),
                    'operation_type' => 'TRANSFER',
                    'cart_id' => $src->id,
                    'destination_cart_id' => $dst->id,
                    'cart_stock_layer_id' => $layer->id,
                    'product_id' => $layer->product_id,
                    'zone_code' => $layer->zone_code,
                    'flavor_name' => $layer->flavor_name,
                    'size_name' => $layer->size_name,
                    'qty_pcs' => $qty,
                    'unit_cost' => $layer->unit_cost,
                    'total_cost' => round($qty * (float) $layer->unit_cost, 2),
                    'created_by' => $user->id,
                    'idempotency_key' => $key,
                    'notes' => "Transfer {$src->vid} → {$dst->vid}",
                ]);

                $this->audit->log('cart.transfer', $op->notes, $op, 'cart-field-sales');

                return $op;
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = CartStockOperation::query()->where('idempotency_key', $key)->firstOrFail();
            $this->assertOpPayloadMatch($existing, 'TRANSFER', $data, $qty);

            return $existing;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function assertOpPayloadMatch(CartStockOperation $existing, string $type, array $data, int $qty): void
    {
        $mismatches = [];
        if ($existing->operation_type !== $type) {
            $mismatches[] = 'operation_type';
        }
        if ((int) $existing->cart_id !== (int) ($data['cart_id'] ?? 0)) {
            $mismatches[] = 'cart_id';
        }
        if ((int) $existing->qty_pcs !== $qty) {
            $mismatches[] = 'qty_pcs';
        }
        if (isset($data['frozen_zone_stock_id']) && (int) $existing->frozen_zone_stock_id !== (int) $data['frozen_zone_stock_id']) {
            $mismatches[] = 'frozen_zone_stock_id';
        }
        if (isset($data['cart_stock_layer_id']) && (int) $existing->cart_stock_layer_id !== (int) $data['cart_stock_layer_id']) {
            $mismatches[] = 'cart_stock_layer_id';
        }
        if (isset($data['destination_cart_id']) && (int) $existing->destination_cart_id !== (int) $data['destination_cart_id']) {
            $mismatches[] = 'destination_cart_id';
        }
        if ($mismatches !== []) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key already used with a different payload ('.implode(', ', $mismatches).').',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function assertSalePayloadMatch(CartSale $existing, array $data, int $qty): void
    {
        $mismatches = [];
        if ((int) $existing->cart_id !== (int) ($data['cart_id'] ?? 0)) {
            $mismatches[] = 'cart_id';
        }
        if ((int) $existing->cart_stock_layer_id !== (int) ($data['cart_stock_layer_id'] ?? 0)) {
            $mismatches[] = 'cart_stock_layer_id';
        }
        if ((int) $existing->qty_pcs !== $qty) {
            $mismatches[] = 'qty_pcs';
        }
        if (isset($data['payment_mode']) && strtoupper((string) $existing->payment_mode) !== strtoupper((string) $data['payment_mode'])) {
            $mismatches[] = 'payment_mode';
        }
        if (isset($data['unit_price']) && abs((float) $existing->unit_price - (float) $data['unit_price']) > 0.0001) {
            $mismatches[] = 'unit_price';
        }
        if ($mismatches !== []) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key already used with a different payload ('.implode(', ', $mismatches).').',
            ]);
        }
    }

    protected function buildSkuRows(?Cart $cart, ?CartShift $shift, $layers): array
    {
        if (! $cart) {
            return [];
        }

        $grouped = [];
        $blank = fn ($zone, $flavour, $size, $price) => [
            'zone' => $zone,
            'flavour' => $flavour,
            'size' => $size,
            'selling_price' => (float) $price,
            'unit_cost' => 0.0,
            'stock_out' => 0,
            'returned' => 0,
            'melt' => 0,
            'damage' => 0,
            'missing' => 0,
            'sold' => 0,
            'dispatch_value' => 0,
            'sale_amount' => 0,
            'available' => 0,
            'valuation' => 0,
            'batches' => [],
        ];

        foreach ($layers as $l) {
            $key = $l->zone_code.'|'.$l->product_id;
            if (! isset($grouped[$key])) {
                $grouped[$key] = $blank($l->zone_code, $l->flavor_name, $l->size_name, $l->selling_price);
                $grouped[$key]['unit_cost'] = (float) $l->unit_cost;
            }
            $grouped[$key]['available'] += (int) $l->qty_pcs;
            $grouped[$key]['valuation'] += round($l->qty_pcs * (float) $l->unit_cost, 2);
            if ($l->freezing_batch_number) {
                $grouped[$key]['batches'][] = [
                    'batch' => $l->freezing_batch_number,
                    'expiry' => optional($l->expiry_date)->format('Y-m-d'),
                    'qty_pcs' => (int) $l->qty_pcs,
                    'unit_cost' => (float) $l->unit_cost,
                ];
            }
        }

        if ($shift) {
            $duringAlloc = CartStockOperation::query()->where('cart_id', $cart->id)->where('operation_type', 'ALLOCATE')
                ->when($shift->opened_at, fn ($q) => $q->where('created_at', '>=', $shift->opened_at))->get();
            $duringQty = (int) $duringAlloc->sum('qty_pcs');
            $duringCost = (float) $duringAlloc->sum('total_cost');
            // Opening carry-forward is cart stock already on VID — not a new warehouse dispatch.
            $stockOutTotal = (int) $shift->opening_stock_pcs + $duringQty;

            foreach (CartStockOperation::query()->where('cart_shift_id', $shift->id)->get() as $op) {
                $key = ($op->zone_code ?: '').'|'.$op->product_id;
                if (! isset($grouped[$key])) {
                    $grouped[$key] = $blank($op->zone_code, $op->flavor_name, $op->size_name, 0);
                    $grouped[$key]['unit_cost'] = (float) $op->unit_cost;
                }
                match ($op->operation_type) {
                    'RETURN' => $grouped[$key]['returned'] += (int) $op->qty_pcs,
                    'MELT' => $grouped[$key]['melt'] += (int) $op->qty_pcs,
                    'DAMAGE' => $grouped[$key]['damage'] += (int) $op->qty_pcs,
                    'MISSING' => $grouped[$key]['missing'] += (int) $op->qty_pcs,
                    default => null,
                };
            }
            foreach (CartSale::query()->where('cart_shift_id', $shift->id)->get() as $sale) {
                $layer = CartStockLayer::query()->find($sale->cart_stock_layer_id);
                $key = ($layer?->zone_code ?: '').'|'.$sale->product_id;
                if (! isset($grouped[$key])) {
                    $grouped[$key] = $blank($layer?->zone_code, $sale->flavor_name, $sale->size_name, $sale->unit_price);
                }
                $grouped[$key]['sold'] += (int) $sale->qty_pcs;
                $grouped[$key]['sale_amount'] += (float) $sale->sale_amount;
            }

            $keys = array_keys($grouped);
            if (count($keys) === 1) {
                $k = $keys[0];
                $grouped[$k]['stock_out'] = $stockOutTotal;
                $openCost = max(0.0, $stockOutTotal - $duringQty) * (float) ($grouped[$k]['unit_cost'] ?: 0);
                $grouped[$k]['dispatch_value'] = round($openCost + $duringCost, 2);
            } else {
                foreach ($grouped as &$row) {
                    $row['stock_out'] = $row['available'] + $row['sold'] + $row['returned'] + $row['melt'] + $row['damage'] + $row['missing'];
                    $row['dispatch_value'] = round($row['stock_out'] * (float) ($row['unit_cost'] ?: 0), 2);
                }
                unset($row);
            }
        } else {
            foreach ($grouped as &$row) {
                $row['stock_out'] = $row['available'];
                $row['dispatch_value'] = round($row['available'] * (float) ($row['unit_cost'] ?: 0), 2);
            }
            unset($row);
        }

        return array_values($grouped);
    }

    protected function buildKpis(?CartShift $shift, array $skuRows, $layers): array
    {
        $totOut = array_sum(array_column($skuRows, 'stock_out'));
        $totRet = array_sum(array_column($skuRows, 'returned'));
        $totSold = array_sum(array_column($skuRows, 'sold'));
        $totMelt = array_sum(array_column($skuRows, 'melt'));
        $totMissing = array_sum(array_column($skuRows, 'missing'));
        $totDisp = array_sum(array_column($skuRows, 'dispatch_value'));
        $totSale = $shift ? (float) $shift->sale_amount : array_sum(array_column($skuRows, 'sale_amount'));
        $cashSales = $shift ? (float) $shift->cash_sale_amount : 0;
        $upiSales = $shift ? (float) $shift->upi_sale_amount : 0;
        $openingCash = $shift ? (float) $shift->opening_cash : 0;
        $collectionEntered = $shift ? (bool) $shift->collection_entered || $shift->status === 'settled' : false;
        $cashBrought = $collectionEntered && $shift ? (float) $shift->cash_brought : null;
        $bank = $collectionEntered && $shift ? (float) $shift->bank_credited : null;
        $actualCash = ($collectionEntered && $shift) ? round((float) $shift->cash_brought - $openingCash, 2) : null;
        $cashVariance = ($collectionEntered && $shift) ? round((float) $actualCash - $cashSales, 2) : null;
        $upiVariance = ($collectionEntered && $shift) ? round((float) $shift->bank_credited - $upiSales, 2) : null;
        $totalVariance = ($cashVariance !== null && $upiVariance !== null) ? round($cashVariance + $upiVariance, 2) : null;
        $cartVal = round($layers->sum(fn (CartStockLayer $l) => $l->qty_pcs * (float) $l->unit_cost), 2);
        $available = (int) $layers->sum('qty_pcs');

        $status = 'none';
        if ($shift && $shift->status === 'settled') {
            $status = 'settled';
        } elseif ($shift && $collectionEntered) {
            $status = 'preview';
        } elseif ($shift) {
            $status = 'pending';
        }

        return [
            'units_text' => "{$totOut} → {$totSold}",
            'return_text' => "Unsold Returned: {$totRet} pcs · Melt: {$totMelt} · Missing: {$totMissing}",
            'available_text' => "Available cart stock: {$available} pcs",
            'sale_amount' => $totSale,
            'cash_sale_amount' => $cashSales,
            'upi_sale_amount' => $upiSales,
            'dispatch_value' => $totDisp,
            'opening_cash' => $openingCash,
            'cash_brought' => $cashBrought,
            'bank_credited' => $bank,
            'actual_cash' => $actualCash,
            'total_collected' => ($actualCash !== null && $bank !== null) ? round($actualCash + $bank, 2) : null,
            'cash_variance' => $cashVariance,
            'upi_variance' => $upiVariance,
            'total_variance' => $totalVariance,
            'deficit_excess' => $totalVariance,
            'collection_status' => $status,
            'cart_valuation' => $cartVal,
            'cart_live_pcs' => $available,
        ];
    }

    protected function historicalBaselineForCorrection(CartShift $shift, ?CartShiftSettlementCorrection $correction = null): array
    {
        $first = $correction
            ? CartShiftSettlementCorrection::query()->where('cart_shift_id', $shift->id)->orderBy('id')->first()
            : null;

        if (! $first) {
            $originalCash = (float) $shift->cash_brought;
            $originalBank = (float) $shift->bank_credited;
        } else {
            $originalCash = (float) $first->original_cash_brought;
            $originalBank = (float) $first->original_bank_credited;
        }

        $originalCashVar = round($originalCash - (float) $shift->opening_cash - (float) $shift->cash_sale_amount, 2);
        $originalUpiVar = round($originalBank - (float) $shift->upi_sale_amount, 2);

        return [
            'cash_brought' => $originalCash,
            'bank_credited' => $originalBank,
            'cash_variance' => $originalCashVar,
            'upi_variance' => $originalUpiVar,
            'total_variance' => round($originalCashVar + $originalUpiVar, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeShiftSummary(CartShift $shift, bool $withSettler = false): array
    {
        $shift->loadMissing('cart');
        $collectionEntered = (bool) $shift->collection_entered || $shift->status === 'settled';
        $actualCash = $collectionEntered ? round((float) $shift->cash_brought - (float) $shift->opening_cash, 2) : null;
        $cashVar = $collectionEntered ? (float) $shift->cash_variance : null;
        $upiVar = $collectionEntered ? (float) $shift->upi_variance : null;
        $totVar = $collectionEntered ? (float) $shift->total_variance : null;
        $firstCorrection = CartShiftSettlementCorrection::query()
            ->where('cart_shift_id', $shift->id)
            ->orderBy('id')
            ->first();
        $originalBaseline = $this->historicalBaselineForCorrection($shift, $firstCorrection);
        if ($collectionEntered && $shift->status === 'settled' && $upiVar == 0.0 && $totVar == 0.0 && abs((float) $shift->cash_variance) > 0) {
            // Recompute display from saved collection vs sales for older rows that only stored cash_variance.
            $cashVar = round((float) $actualCash - (float) $shift->cash_sale_amount, 2);
            $upiVar = round((float) $shift->bank_credited - (float) $shift->upi_sale_amount, 2);
            $totVar = round($cashVar + $upiVar, 2);
        }

        $data = [
            'id' => $shift->id,
            'shift_number' => $shift->shift_number,
            'cart_id' => $shift->cart_id,
            'vid' => $shift->cart?->vid,
            'shift_date' => optional($shift->shift_date)->format('Y-m-d'),
            'shift_type' => $shift->shift_type,
            'operator_name' => $shift->operator_name,
            'route_zone' => $shift->route_zone,
            'dispatch_time' => $shift->dispatch_time,
            'opening_cash' => (float) $shift->opening_cash,
            'cash_brought' => $collectionEntered ? (float) $shift->cash_brought : null,
            'bank_credited' => $collectionEntered ? (float) $shift->bank_credited : null,
            'actual_sales_cash' => $actualCash,
            'collection_entered' => $collectionEntered,
            'opening_stock_pcs' => (int) $shift->opening_stock_pcs,
            'allocated_pcs' => (int) $shift->allocated_pcs,
            'sold_pcs' => (int) $shift->sold_pcs,
            'returned_pcs' => (int) $shift->returned_pcs,
            'melt_pcs' => (int) $shift->melt_pcs,
            'damage_pcs' => (int) ($shift->damage_pcs ?? 0),
            'missing_pcs' => (int) $shift->missing_pcs,
            'closing_stock_pcs' => (int) $shift->closing_stock_pcs,
            'physical_closing_pcs' => $shift->physical_closing_pcs !== null ? (int) $shift->physical_closing_pcs : null,
            'sale_amount' => (float) $shift->sale_amount,
            'cash_sale_amount' => (float) $shift->cash_sale_amount,
            'upi_sale_amount' => (float) $shift->upi_sale_amount,
            'cogs_amount' => (float) $shift->cogs_amount,
            'loss_value' => (float) $shift->loss_value,
            'cash_variance' => $cashVar,
            'upi_variance' => $upiVar,
            'total_variance' => $totVar,
            'original_cash_brought' => $firstCorrection ? $originalBaseline['cash_brought'] : null,
            'original_bank_credited' => $firstCorrection ? $originalBaseline['bank_credited'] : null,
            'original_cash_variance' => $firstCorrection ? $originalBaseline['cash_variance'] : null,
            'original_upi_variance' => $firstCorrection ? $originalBaseline['upi_variance'] : null,
            'original_total_variance' => $firstCorrection ? $originalBaseline['total_variance'] : null,
            'status' => $shift->status,
            'opened_at' => optional($shift->opened_at)->toDateTimeString(),
            'settled_at' => optional($shift->settled_at)->toDateTimeString(),
            'remarks' => $shift->remarks,
        ];
        if ($withSettler) {
            $data['settled_by'] = $shift->settled_by
                ? User::query()->whereKey($shift->settled_by)->value('name')
                : null;
            $data['opened_by'] = $shift->opened_by
                ? User::query()->whereKey($shift->opened_by)->value('name')
                : null;
        }

        return $data;
    }

    protected function closingPreviewLines(?Cart $cart): array
    {
        if (! $cart) {
            return [];
        }

        return CartStockLayer::query()->where('cart_id', $cart->id)->where('qty_pcs', '>', 0)
            ->orderBy('expiry_date')->orderBy('id')->get()
            ->map(fn (CartStockLayer $l) => [
                'cart_stock_layer_id' => $l->id,
                'product_id' => $l->product_id,
                'flavour' => $l->flavor_name,
                'size' => $l->size_name,
                'zone' => $l->zone_code,
                'batch' => $l->freezing_batch_number,
                'expiry' => optional($l->expiry_date)->format('Y-m-d'),
                'system_pcs' => (int) $l->qty_pcs,
                'unit_cost' => (float) $l->unit_cost,
                'valuation' => round($l->qty_pcs * (float) $l->unit_cost, 2),
            ])->values()->all();
    }

    protected function recordMovement(string $type, int $productId, string $zoneCode, int $qtyPcs, float $unitCost, $ref, User $user, string $notes): void
    {
        $warehouseId = Freezer::query()->where('code', $zoneCode)->value('warehouse_id')
            ?? Warehouse::query()->value('id')
            ?? 1;

        StockMovement::query()->create([
            'movement_number' => $this->frozenWarehouse->nextMovementNumber(),
            'type' => $type,
            'liquid_stock_batch_id' => null,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'qty_pcs' => $qtyPcs,
            'unit_cost' => $unitCost,
            'total_cost' => $this->converter->lineAmount(abs($qtyPcs), number_format($unitCost, 4, '.', '')),
            'reference_type' => $ref::class,
            'reference_id' => $ref->id,
            'created_by' => $user->id,
            'notes' => $notes,
        ]);
    }

    protected function recordCartMovement(string $type, int $productId, int $qtyPcs, float $unitCost, $ref, User $user, string $notes, ?string $totalCost = null): void
    {
        StockMovement::query()->create([
            'movement_number' => $this->frozenWarehouse->nextMovementNumber(),
            'type' => $type,
            'liquid_stock_batch_id' => null,
            'product_id' => $productId,
            'warehouse_id' => Warehouse::query()->value('id') ?? 1,
            'qty_pcs' => $qtyPcs,
            'unit_cost' => $unitCost,
            'total_cost' => $totalCost ?? $this->converter->lineAmount(abs($qtyPcs), number_format($unitCost, 4, '.', '')),
            'reference_type' => $ref::class,
            'reference_id' => $ref->id,
            'created_by' => $user->id,
            'notes' => $notes,
        ]);
    }

    protected function nextOpNumber(string $prefix): string
    {
        $full = 'CO-'.$prefix.'-'.now()->format('Ymd').'-';
        $last = CartStockOperation::query()->where('operation_number', 'like', $full.'%')->orderByDesc('operation_number')->value('operation_number');
        $seq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $full.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    protected function nextShiftNumber(): string
    {
        $full = 'SH-'.now()->format('Ymd').'-';
        $last = CartShift::query()->where('shift_number', 'like', $full.'%')->orderByDesc('shift_number')->value('shift_number');
        $seq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $full.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    protected function nextSaleNumber(): string
    {
        $full = 'CS-'.now()->format('Ymd').'-';
        $last = CartSale::query()->where('sale_number', 'like', $full.'%')->orderByDesc('sale_number')->value('sale_number');
        $seq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $full.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    protected function nextCorrectionNumber(): string
    {
        $full = 'CSC-'.now()->format('Ymd').'-';
        $last = CartShiftSettlementCorrection::query()->where('correction_number', 'like', $full.'%')->orderByDesc('correction_number')->value('correction_number');
        $seq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $full.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
