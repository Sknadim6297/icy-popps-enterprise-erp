<?php

namespace App\Services\Inventory;

use App\Models\Franchise;
use App\Models\FranchiseSale;
use App\Models\FranchiseSaleLayer;
use App\Models\FranchiseSettlement;
use App\Models\FranchiseStockEvent;
use App\Models\FranchiseStockLayer;
use App\Models\FreezingBatch;
use App\Models\FrozenDispatch;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\Accounting\AccountingPostingService;

class FranchisePartnerService
{
    public function __construct(protected AccountingPostingService $accounting) {}
    public function payload(array $filters = []): array
    {
        $franchises = Franchise::query()->withSum('sales as turnover_total', 'turnover')->withSum('sales as company_share_total', 'company_share')
            ->withSum('settlements as settled_total', 'amount')->orderBy('code')->get();
        $selected = $filters['franchise_id'] ?? null;
        $inventory = FranchiseStockLayer::query()->with('product')->where('available_pcs', '>', 0)
            ->when($selected, fn ($q) => $q->where('franchise_id', $selected))->orderBy('expiry_date')->get();
        $sales = FranchiseSale::query()->with('franchise')->when($selected, fn ($q) => $q->where('franchise_id', $selected))
            ->latest('reported_on')->latest('id')->limit(50)->get();
        $events = FranchiseStockEvent::query()->with('franchise')->when($selected, fn ($q) => $q->where('franchise_id', $selected))
            ->latest()->limit(50)->get();
        $settlements = FranchiseSettlement::query()->with('franchise')->when($selected, fn ($q) => $q->where('franchise_id', $selected))
            ->latest('settled_on')->latest('id')->limit(50)->get();

        return [
            'franchises' => $franchises->map(fn (Franchise $f) => $this->franchise($f))->values(),
            'inventory' => $inventory->map(fn (FranchiseStockLayer $l) => [
                'id' => $l->id, 'franchise_id' => $l->franchise_id, 'franchise' => $l->franchise?->name,
                'product' => $l->product?->name, 'zone' => $l->zone_code, 'batch_number' => $l->batch_number,
                'expiry_date' => optional($l->expiry_date)->format('Y-m-d'), 'unit_cost' => (float) $l->unit_cost,
                'available_pcs' => $l->available_pcs,
            ])->values(),
            'sales' => $sales->map(fn (FranchiseSale $s) => [
                'id' => $s->id, 'franchise' => $s->franchise?->name, 'reported_on' => $s->reported_on?->format('Y-m-d'),
                'sold_pcs' => $s->sold_pcs, 'unit_sell_price' => (float) $s->unit_sell_price, 'turnover' => (float) $s->turnover,
                'company_share' => (float) $s->company_share, 'partner_share' => (float) $s->partner_share, 'model' => $s->revenue_model,
            ])->values(),
            'events' => $events->map(fn (FranchiseStockEvent $e) => [
                'id' => $e->id, 'franchise' => $e->franchise?->name, 'type' => $e->event_type, 'qty_pcs' => $e->qty_pcs,
                'unit_cost' => (float) $e->unit_cost, 'reason' => $e->reason, 'created_at' => $e->created_at?->toDateTimeString(),
            ])->values(),
            'settlements' => $settlements->map(fn (FranchiseSettlement $s) => [
                'id' => $s->id, 'franchise' => $s->franchise?->name, 'amount' => (float) $s->amount,
                'payment_method' => $s->payment_method, 'payment_reference' => $s->payment_reference,
                'settled_on' => $s->settled_on?->format('Y-m-d'),
            ])->values(),
        ];
    }

    public function store(array $data, User $user): Franchise
    {
        return DB::transaction(function () use ($data, $user) {
            $code = strtoupper(trim($data['code'] ?: 'FRN-'.Str::upper(Str::random(8))));
            return Franchise::query()->create([...$data, 'code' => $code, 'stock_pcs' => 0, 'turnover' => 0, 'receivable' => 0]);
        });
    }

    public function update(Franchise $franchise, array $data): Franchise
    {
        return DB::transaction(function () use ($franchise, $data) {
            $locked = Franchise::query()->whereKey($franchise->id)->lockForUpdate()->firstOrFail();
            $locked->fill(array_filter($data, fn ($value) => $value !== null) + ['code' => $data['code'] ?? $locked->code])->save();
            return $locked->fresh();
        });
    }

    public function deactivate(Franchise $franchise): void
    {
        DB::transaction(function () use ($franchise) {
            $locked = Franchise::query()->whereKey($franchise->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->stock_pcs > 0) throw ValidationException::withMessages(['franchise' => 'Return or account for all franchise stock before deactivation.']);
            $locked->is_active = false;
            $locked->save();
        });
    }

    public function sale(array $data, User $user): FranchiseSale
    {
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($data, $user, $hash) {
                $existing = FranchiseSale::query()->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
                if ($existing) {
                    if (! hash_equals($existing->payload_hash, $hash)) throw ValidationException::withMessages(['idempotency_key' => 'This key was used with a different sale.']);
                    return $existing;
                }
                $franchise = Franchise::query()->whereKey($data['franchise_id'])->lockForUpdate()->firstOrFail();
                $this->assertActive($franchise);
                $qty = (int) $data['sold_pcs'];
                $layers = $this->consumeLayers($franchise, $qty);
                $turnover = round($qty * (float) $data['unit_sell_price'], 2);
                $company = $this->share($data['revenue_model'] ?? $franchise->revenue_model, (float) ($data['rate_val'] ?? $franchise->rate_val), (float) ($data['hybrid_base'] ?? $franchise->hybrid_base), $qty, $turnover);
                $sale = FranchiseSale::query()->create([
                    'franchise_id' => $franchise->id, 'reported_on' => $data['reported_on'], 'sold_pcs' => $qty,
                    'unit_sell_price' => $data['unit_sell_price'], 'turnover' => $turnover,
                    'revenue_model' => $data['revenue_model'] ?? $franchise->revenue_model, 'rate_val' => $data['rate_val'] ?? $franchise->rate_val,
                    'hybrid_base' => $data['hybrid_base'] ?? $franchise->hybrid_base, 'company_share' => $company,
                    'partner_share' => round(max(0, $turnover - $company), 2), 'idempotency_key' => $data['idempotency_key'],
                    'payload_hash' => $hash, 'notes' => $data['notes'] ?? null, 'reported_by' => $user->id,
                ]);
                foreach ($layers as $entry) {
                    $layer = $entry['layer'];
                    FranchiseSaleLayer::query()->create([
                        'franchise_sale_id' => $sale->id, 'franchise_stock_layer_id' => $layer->id,
                        'batch_number' => $layer->batch_number, 'expiry_date' => $layer->expiry_date,
                        'unit_cost' => $layer->unit_cost, 'qty_pcs' => $entry['qty'],
                        'total_cost' => round($entry['qty'] * (float) $layer->unit_cost, 2),
                    ]);
                }
                $franchise->turnover = round((float) $franchise->turnover + $turnover, 2);
                $franchise->receivable = round((float) $franchise->receivable + $company, 2);
                $franchise->stock_pcs = max(0, (int) $franchise->stock_pcs - $qty);
                $franchise->save();
                return $sale->fresh('franchise');
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = FranchiseSale::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing && hash_equals($existing->payload_hash, $hash)) return $existing;
            throw $e;
        }
    }

    public function stockEvent(array $data, User $user): FranchiseStockEvent
    {
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($data, $user, $hash) {
            $existing = FranchiseStockEvent::query()->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
            if ($existing) return $existing;
            $franchise = Franchise::query()->whereKey($data['franchise_id'])->lockForUpdate()->firstOrFail();
            $this->assertActive($franchise);
            $layer = FranchiseStockLayer::query()->whereKey($data['franchise_stock_layer_id'])->where('franchise_id', $franchise->id)->lockForUpdate()->firstOrFail();
            $qty = (int) $data['qty_pcs'];
            if ($qty > (int) $layer->available_pcs) throw ValidationException::withMessages(['qty_pcs' => 'Quantity exceeds the selected franchise stock layer.']);
            $layer->available_pcs -= $qty;
            $layer->save();
            $event = FranchiseStockEvent::query()->create([
                'franchise_id' => $franchise->id, 'franchise_stock_layer_id' => $layer->id, 'event_type' => $data['event_type'],
                'qty_pcs' => $qty, 'unit_cost' => $layer->unit_cost, 'total_cost' => round($qty * (float) $layer->unit_cost, 2),
                'idempotency_key' => $data['idempotency_key'], 'reason' => trim($data['reason']), 'processed_by' => $user->id,
            ]);
            if ($data['event_type'] === 'RETURN') $this->returnToWarehouse($franchise, $layer, $qty, $user);
            $franchise->stock_pcs = max(0, (int) $franchise->stock_pcs - $qty);
            $franchise->save();
            return $event->fresh('franchise');
            });
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            throw ValidationException::withMessages(['franchise_stock_layer_id' => 'Franchise stock ownership could not be verified. No stock was changed.']);
        }
    }

    public function settle(array $data, User $user): FranchiseSettlement
    {
        $amount = $this->accounting->amountForUnits($data['amount'], 1);
        try {
            return DB::transaction(function () use ($data, $user, $amount) {
                $franchise = Franchise::query()->whereKey($data['franchise_id'])->lockForUpdate()->firstOrFail();
                $existing = FranchiseSettlement::query()->where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) return $this->replaySettlement($existing, $data, $amount);

                $remaining = bcsub((string) $franchise->receivable, $amount, 2);
                if (bccomp($remaining, '0', 2) < 0) {
                    throw ValidationException::withMessages(['amount' => 'Settlement exceeds outstanding partner balance.']);
                }
                $settlement = FranchiseSettlement::query()->create([...$data, 'amount' => $amount, 'processed_by' => $user->id]);
                $this->accounting->postFranchiseSettlement($settlement, $user);
                $franchise->receivable = $remaining;
                $franchise->save();
                return $settlement->fresh('franchise');
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = FranchiseSettlement::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if (! $existing) throw $exception;
            return $this->replaySettlement($existing, $data, $amount);
        }
    }

    private function replaySettlement(FranchiseSettlement $settlement, array $data, string $amount): FranchiseSettlement
    {
        if ((int) $settlement->franchise_id !== (int) $data['franchise_id']
            || (string) $settlement->amount !== $amount
            || $settlement->payment_method !== $data['payment_method']
            || $settlement->settled_on->toDateString() !== \Illuminate\Support\Carbon::parse($data['settled_on'])->toDateString()
            || $settlement->payment_reference !== ($data['payment_reference'] ?? null)
            || $settlement->notes !== ($data['notes'] ?? null)) {
            throw ValidationException::withMessages(['idempotency_key' => 'This key was used with a different settlement.']);
        }
        return $settlement;
    }

    protected function consumeLayers(Franchise $franchise, int $qty): array
    {
        $remaining = $qty;
        $layers = FranchiseStockLayer::query()->where('franchise_id', $franchise->id)->where('available_pcs', '>', 0)->where(function ($q) { $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', now()->toDateString()); })->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date')->orderBy('id')->lockForUpdate()->get();
        $used = [];
        foreach ($layers as $layer) {
            if ($remaining <= 0) break;
            $take = min($remaining, (int) $layer->available_pcs);
            $layer->available_pcs -= $take;
            $layer->save();
            $used[] = ['layer' => $layer, 'qty' => $take];
            $remaining -= $take;
        }
        if ($remaining > 0) throw ValidationException::withMessages(['sold_pcs' => 'Insufficient non-expired franchise stock.']);
        return $used;
    }

    protected function returnToWarehouse(Franchise $franchise, FranchiseStockLayer $layer, int $qty, User $user): void
    {
        $zone = \App\Models\FrozenZoneStock::query()->where('product_id', $layer->product_id)->where('zone_code', $layer->zone_code)->lockForUpdate()->firstOrFail();
        $source = FrozenDispatch::query()->whereKey($layer->frozen_dispatch_id)->lockForUpdate()->firstOrFail();
        if ((int) $source->franchise_id !== (int) $franchise->id || (int) $source->product_id !== (int) $layer->product_id || $source->zone_code !== $layer->zone_code) {
            throw ValidationException::withMessages(['franchise_stock_layer_id' => 'The original franchise stock allocation could not be verified. No stock was changed.']);
        }
        $batch = $layer->freezing_batch_id
            ? FreezingBatch::query()->whereKey($layer->freezing_batch_id)->where('product_id', $layer->product_id)->whereHas('freezer', fn ($q) => $q->where('code', $layer->zone_code))->first()
            : null;
        if ($layer->freezing_batch_id && ! $batch) {
            throw ValidationException::withMessages(['franchise_stock_layer_id' => 'The original FEFO batch could not be verified. No stock was changed.']);
        }
        if (! $batch && ! in_array($layer->batch_number, ['EXISTING', 'UNATTRIBUTED'], true)) {
            throw ValidationException::withMessages(['franchise_stock_layer_id' => 'The original stock batch could not be verified. No stock was changed.']);
        }
        $warehouseId = app(FrozenWarehouseService::class)->resolveZoneWarehouse($zone, $batch);
        $dispatch = FrozenDispatch::query()->create([
            'dispatch_number' => app(FrozenWarehouseService::class)->nextDispatchNumber('FRNRET'), 'action_type' => 'FRANCHISE_RETURN',
            'frozen_zone_stock_id' => $zone->id, 'zone_code' => $zone->zone_code, 'product_id' => $layer->product_id,
            'flavor_name' => $zone->flavor_name, 'size_name' => $zone->size_name, 'qty_pcs' => $qty, 'unit_cost' => $layer->unit_cost,
            'mrp' => $zone->mrp, 'franchise_id' => $franchise->id, 'freezing_batch_id' => $layer->freezing_batch_id,
            'batch_number' => $layer->batch_number, 'source_batch_code' => $layer->source_batch_code, 'expiry_date' => $layer->expiry_date,
            'created_by' => $user->id, 'idempotency_key' => 'frnret-'.Str::ulid(), 'notes' => 'Franchise unsold return: '.trim($franchise->code),
        ]);
        $zone->net_dispatch_pcs = max(0, (int) $zone->net_dispatch_pcs - $qty);
        $zone->save();
        StockMovement::query()->create([
            'movement_number' => app(FrozenWarehouseService::class)->nextMovementNumber(), 'type' => 'frozen_franchise_return',
            'product_id' => $zone->product_id, 'warehouse_id' => $warehouseId, 'qty_pcs' => $qty, 'unit_cost' => $layer->unit_cost,
            'total_cost' => round($qty * (float) $layer->unit_cost, 2), 'reference_type' => FrozenDispatch::class,
            'reference_id' => $dispatch->id, 'created_by' => $user->id, 'notes' => $dispatch->notes,
        ]);
    }

    protected function share(string $model, float $rate, float $base, int $qty, float $turnover): float
    {
        return round(match ($model) {
            'PER_PIECE' => $qty * $rate,
            'FIXED_FEE' => $rate,
            'CUSTOM_HYBRID' => $base + ($turnover * $rate / 100),
            default => $turnover * $rate / 100,
        }, 2);
    }

    protected function assertActive(Franchise $franchise): void
    {
        if (! $franchise->is_active) throw ValidationException::withMessages(['franchise_id' => 'Franchise is inactive.']);
        if ($franchise->valid_till && $franchise->valid_till->lt(now()->startOfDay())) throw ValidationException::withMessages(['franchise_id' => 'Franchise agreement has expired.']);
    }

    protected function franchise(Franchise $f): array
    {
        $turnover = (float) ($f->turnover_total ?? $f->turnover);
        $share = (float) ($f->company_share_total ?? $f->receivable);
        $settled = (float) ($f->settled_total ?? 0);
        return ['id' => $f->id, 'code' => $f->code, 'name' => $f->name, 'partner' => $f->partner, 'kyc' => $f->kyc,
            'contact_email' => $f->contact_email, 'contact_phone' => $f->contact_phone, 'address' => $f->address,
            'agreement_number' => $f->agreement_number, 'agreement_start' => optional($f->agreement_start)->format('Y-m-d'), 'valid_till' => optional($f->valid_till)->format('Y-m-d'),
            'payment_terms' => $f->payment_terms, 'revenue_model' => $f->revenue_model, 'rate_val' => (float) $f->rate_val, 'hybrid_base' => (float) $f->hybrid_base,
            'stock_pcs' => (int) $f->stock_pcs, 'turnover' => $turnover, 'company_share' => $share, 'settled' => $settled,
            'receivable' => (float) $f->receivable, 'is_active' => (bool) $f->is_active];
    }
}
