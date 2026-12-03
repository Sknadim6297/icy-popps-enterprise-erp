<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\GrnReceipt;
use App\Models\LiquidStockBatch;
use App\Models\PurchaseOrder;
use App\Models\SupplierClaim;
use App\Models\Warehouse;
use App\Services\Inventory\GrnService;
use App\Services\Inventory\LiquidStockService;
use App\Services\Procurement\PackagingConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class GrnController extends Controller
{
    public function __construct(
        protected GrnService $grns,
        protected LiquidStockService $liquid,
        protected PackagingConverter $converter
    ) {}

    public function modulePayload(Request $request): JsonResponse
    {
        $this->authorize('viewAny', GrnReceipt::class);

        $receivableStatuses = [
            PurchaseOrderStatus::Approved->value,
            PurchaseOrderStatus::SentToSupplier->value,
            PurchaseOrderStatus::Confirmed->value,
            PurchaseOrderStatus::PartiallyReceived->value,
        ];

        $pos = PurchaseOrder::query()
            ->with(['supplier', 'warehouse', 'items'])
            ->whereIn('status', $receivableStatuses)
            ->latest()
            ->limit(100)
            ->get()
            ->filter(fn (PurchaseOrder $po) => $request->user()->canAccessWarehouse((int) $po->warehouse_id))
            ->map(function (PurchaseOrder $po) {
                $item = $po->items->first(fn ($i) => (int) $i->received_pieces < (int) $i->total_pieces)
                    ?? $po->items->first();
                $ordered = (int) ($item?->total_pieces ?? $po->total_pieces);
                $received = (int) ($item?->received_pieces ?? 0);
                $remaining = max(0, $ordered - $received);
                $ppp = (int) ($item?->pieces_per_packet_snapshot ?? 36);
                $ppb = (int) ($item?->packets_per_box_snapshot ?? 12);

                return [
                    'id' => $po->id,
                    'po_number' => $po->po_number,
                    'supplier' => $po->supplier?->name,
                    'supplier_id' => $po->supplier_id,
                    'warehouse' => $po->warehouse?->name,
                    'warehouse_id' => $po->warehouse_id,
                    'product_name' => $item?->product_name,
                    'flavour' => $item?->flavor_name,
                    'size' => $item?->size_name,
                    'sku' => $item?->sku,
                    'orderedPcs' => $ordered,
                    'receivedPcs' => $received,
                    'remainingPcs' => $remaining,
                    'rate' => $item ? (float) $item->unit_rate : 0,
                    'line_total' => $item ? (float) $item->line_total : 0,
                    'status' => $po->status->value,
                    'status_label' => $po->status->label(),
                    'pieces_per_packet' => $ppp,
                    'packets_per_box' => $ppb,
                    'is_family_pack' => $item ? stripos((string) $item->flavor_name, 'FAMILY PACK') !== false : false,
                ];
            })
            ->values()
            ->filter(fn ($row) => $row['remainingPcs'] > 0)
            ->values();

        $batchModels = LiquidStockBatch::query()
            ->with(['warehouse', 'product'])
            ->where(function ($q) {
                $q->where('available_pcs', '>', 0)->orWhere('held_pcs', '>', 0);
            })
            ->latest()
            ->limit(200)
            ->get()
            ->filter(fn (LiquidStockBatch $b) => $request->user()->canAccessWarehouse((int) $b->warehouse_id))
            ->values();

        // Product-scoped available totals for reorder alerts (not per GRN layer).
        $productAvailable = [];
        foreach ($batchModels as $batch) {
            if ($batch->status === 'available') {
                $pid = (int) $batch->product_id;
                $productAvailable[$pid] = ($productAvailable[$pid] ?? 0) + (int) $batch->available_pcs;
            }
        }

        $layers = $batchModels
            ->map(fn (LiquidStockBatch $b) => $this->presentBatch($b, $productAvailable, asLayer: true))
            ->values();

        $batches = $this->consolidateBatches($batchModels, $productAvailable);

        $lowStockCount = 0;
        $seenProducts = [];
        foreach ($batchModels as $batch) {
            $pid = (int) $batch->product_id;
            if (isset($seenProducts[$pid])) {
                continue;
            }
            $seenProducts[$pid] = true;
            $reorder = (int) ($batch->product?->reorder_level ?? 0);
            $avail = (int) ($productAvailable[$pid] ?? 0);
            if ($reorder > 0 && $avail > 0 && $avail < $reorder) {
                $lowStockCount++;
            }
        }

        $drafts = GrnReceipt::query()
            ->with(['purchaseOrder', 'warehouse'])
            ->where('status', 'draft')
            ->latest()
            ->limit(50)
            ->get()
            ->filter(fn (GrnReceipt $g) => $request->user()->canAccessWarehouse((int) $g->warehouse_id))
            ->map(fn (GrnReceipt $g) => [
                'id' => $g->id,
                'grn_number' => $g->grn_number,
                'po_number' => $g->purchaseOrder?->po_number,
                'received_pcs' => $g->received_pcs,
                'damaged_pcs' => $g->damaged_pcs,
                'stocked_pcs' => $g->stocked_pcs,
                'excess_pcs' => $g->excess_pcs,
            ])
            ->values();

        $warehouses = Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        $pendingFamilyExcess = GrnReceipt::query()
            ->where('status', 'posted')
            ->where('is_family_pack', true)
            ->whereColumn('excess_approved_pcs', '<', 'excess_pcs')
            ->latest()
            ->limit(50)
            ->get()
            ->filter(fn (GrnReceipt $g) => $request->user()->canAccessWarehouse((int) $g->warehouse_id))
            ->map(fn (GrnReceipt $g) => [
                'id' => $g->id,
                'grn_number' => $g->grn_number,
                'flavor_name' => $g->flavor_name,
                'size_name' => $g->size_name,
                'pending_excess' => (int) $g->excess_pcs - (int) $g->excess_approved_pcs,
            ])
            ->values();

        return response()->json([
            'purchase_orders' => $pos,
            // Consolidated display rows (same product/batch/expiry/warehouse/status).
            'liquid_batches' => $batches,
            // Underlying cost layers preserved for Transfer/Adjust allocation.
            'liquid_layers' => $layers,
            'low_stock_count' => $lowStockCount,
            'draft_grns' => $drafts,
            'pending_family_excess' => $pendingFamilyExcess,
            'warehouses' => $warehouses,
            'claims' => SupplierClaim::query()->with('supplier')->latest()->limit(50)->get()->map(fn (SupplierClaim $c) => [
                'id' => $c->claim_number,
                'supplier' => $c->supplier?->name,
                'item' => $c->item_label,
                'pcs' => $c->pcs,
                'amount' => (float) $c->amount,
            ]),
            'permissions' => [
                'create' => $request->user()->can('create', GrnReceipt::class),
                'post' => $request->user()->can('post', GrnReceipt::class),
                'approve_excess' => $request->user()->hasPermission('grn.approve-excess'),
                'transfer' => $request->user()->can('transfer', GrnReceipt::class),
                'adjust' => $request->user()->can('adjust', GrnReceipt::class),
            ],
            'inventory_note' => 'Draft GRN does not increase stock. Posting adds accepted (non-excess) pcs only. Excess requires separate approval. Damaged never enters sellable stock. A/P posting deferred to Accounts.',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', GrnReceipt::class);
        $data = $this->validateGrn($request);

        $po = PurchaseOrder::query()->findOrFail($data['purchase_order_id']);
        if (! $request->user()->canAccessWarehouse((int) $po->warehouse_id)) {
            abort(403, 'Warehouse access denied.');
        }

        if ($request->boolean('post')) {
            $this->authorize('post', GrnReceipt::class);
            $grn = $this->grns->createAndPost($data, $request->user());
        } else {
            $grn = $this->grns->createDraft($data, $request->user());
        }

        return response()->json(['data' => $grn], 201);
    }

    public function post(Request $request, GrnReceipt $grn): JsonResponse
    {
        $this->authorize('post', $grn);
        $grn = $this->grns->post($grn, $request->user());

        return response()->json(['data' => $grn]);
    }

    public function approveExcess(Request $request, GrnReceipt $grn): JsonResponse
    {
        $this->authorize('approveExcess', $grn);
        $pcs = $request->filled('pcs') ? $request->integer('pcs') : null;
        $grn = $this->grns->approveExcess($grn, $request->user(), $pcs);

        return response()->json(['data' => $grn]);
    }

    public function transferOrAdjust(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:TRANSFER,ADJUST'],
            'batch_id' => ['required', 'exists:liquid_stock_batches,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'warehouse_to_id' => ['nullable', 'exists:warehouses,id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        if ($data['type'] === 'TRANSFER') {
            $this->authorize('transfer', GrnReceipt::class);
        } else {
            $this->authorize('adjust', GrnReceipt::class);
        }

        $batch = LiquidStockBatch::query()->findOrFail($data['batch_id']);
        if (! $request->user()->canAccessWarehouse((int) $batch->warehouse_id)) {
            abort(403, 'Warehouse access denied.');
        }

        $result = $this->liquid->transferOrAdjust($data, $request->user());

        return response()->json(['data' => $result]);
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ordered_pcs' => ['required', 'integer', 'min:0'],
            'remaining_pcs' => ['nullable', 'integer', 'min:0'],
            'received_pcs' => ['required', 'integer', 'min:0'],
            'damaged_pcs' => ['required', 'integer', 'min:0'],
            'pieces_per_packet' => ['nullable', 'integer', 'min:1'],
            'packets_per_box' => ['nullable', 'integer', 'min:1'],
        ]);

        $remaining = (int) ($data['remaining_pcs'] ?? $data['ordered_pcs']);
        $received = (int) $data['received_pcs'];
        $damaged = (int) $data['damaged_pcs'];
        $accepted = max(0, $received - $damaged);
        $stocked = min($accepted, $remaining);
        $excess = max(0, $accepted - $remaining);
        // Variance vs Remaining (matches Module 3 UI label), not original ordered qty.
        $variance = $received - $remaining;
        $ppp = (int) ($data['pieces_per_packet'] ?? 36);
        $ppb = (int) ($data['packets_per_box'] ?? 12);
        $breakdown = $this->converter->breakdown($stocked, $ppp, $ppb);

        return response()->json([
            'variance' => $variance,
            'variance_text' => $variance < 0 ? "{$variance} pcs (Shortage)" : ($variance > 0 ? "+{$variance} pcs (Excess)" : '0 pcs (Exact)'),
            'accepted_pcs' => $accepted,
            'stocked_pcs' => $stocked,
            'excess_pcs' => $excess,
            'remaining_pcs' => $remaining,
            'ordered_pcs' => (int) $data['ordered_pcs'],
            'breakdown' => $breakdown,
        ]);
    }

    protected function validateGrn(Request $request): array
    {
        return $request->validate([
            'purchase_order_id' => ['required', 'exists:purchase_orders,id'],
            'received_pcs' => ['required', 'integer', 'min:1'],
            'damaged_pcs' => ['required', 'integer', 'min:0'],
            'batch_number' => ['required', 'string', 'max:80'],
            'expiry_date' => ['required', 'date'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'remarks' => ['nullable', 'string'],
            'post' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * Display consolidation only — does not merge/delete DB rows.
     *
     * @param  Collection<int, LiquidStockBatch>  $batches
     * @param  array<int, int>  $productAvailable
     * @return Collection<int, array<string, mixed>>
     */
    protected function consolidateBatches(Collection $batches, array $productAvailable): Collection
    {
        return $batches
            ->groupBy(function (LiquidStockBatch $b) {
                return implode('|', [
                    (string) $b->product_id,
                    (string) $b->batch_code,
                    (string) optional($b->expiry_date)->format('Y-m-d'),
                    (string) $b->warehouse_id,
                    (string) $b->status,
                ]);
            })
            ->map(function (Collection $group) use ($productAvailable) {
                /** @var LiquidStockBatch $first */
                $first = $group->first();
                $pcs = (int) $group->sum(fn (LiquidStockBatch $b) => (int) $b->available_pcs);
                $held = (int) $group->sum(fn (LiquidStockBatch $b) => (int) $b->held_pcs);
                $valuation = 0.0;
                foreach ($group as $b) {
                    $valuation += (float) bcmul(
                        (string) max(0, (int) $b->available_pcs),
                        number_format((float) $b->cost_per_piece, 4, '.', ''),
                        2
                    );
                }
                $rate = $pcs > 0
                    ? round($valuation / $pcs, 4)
                    : (float) $first->cost_per_piece;
                $ppp = (int) $first->pieces_per_packet_snapshot;
                $ppb = (int) $first->packets_per_box_snapshot;
                $breakdown = $this->converter->breakdown(max($pcs, 0), $ppp, $ppb);
                [$alert, $badge] = $this->batchAlerts($first, $pcs, $held, $productAvailable);

                return [
                    'id' => $first->id,
                    'product_id' => $first->product_id,
                    'layer_ids' => $group->pluck('id')->values()->all(),
                    'layer_count' => $group->count(),
                    'consolidated' => $group->count() > 1,
                    'flavour' => $first->flavor_name,
                    'size' => $first->size_name,
                    'batch' => $first->batch_code,
                    'expiry' => optional($first->expiry_date)->format('Y-m-d'),
                    'location' => $first->warehouse?->name,
                    'warehouse_id' => $first->warehouse_id,
                    'pcs' => $pcs,
                    'held_pcs' => $held,
                    'rate' => $rate,
                    'valuation' => round($valuation, 2),
                    'pktsText' => $breakdown['pkts_text'],
                    'boxesText' => $breakdown['boxes_text'],
                    'alert' => $alert,
                    'badge' => $badge,
                    'status' => $first->status,
                    'grn_receipt_id' => $first->grn_receipt_id,
                    'is_family_pack' => $first->is_family_pack,
                    'reorder_level' => (int) ($first->product?->reorder_level ?? 0),
                ];
            })
            ->values();
    }

    /**
     * @param  array<int, int>  $productAvailable
     * @return array{0: string, 1: string}
     */
    protected function batchAlerts(LiquidStockBatch $b, int $pcs, int $held, array $productAvailable): array
    {
        if ($b->status === 'held_excess' && $held > 0) {
            return ['Excess Pending', 'badge-amber'];
        }
        if ($b->is_family_pack) {
            return ['UN-FREEZE (Mod4)', 'badge-sky'];
        }

        $reorder = (int) ($b->product?->reorder_level ?? 0);
        $productAvail = (int) ($productAvailable[(int) $b->product_id] ?? $pcs);
        if ($reorder > 0 && $productAvail > 0 && $productAvail < $reorder) {
            return ['Low Stock', 'badge-rose'];
        }

        return ['OK', 'badge-emerald'];
    }

    /**
     * @param  array<int, int>  $productAvailable
     * @return array<string, mixed>
     */
    protected function presentBatch(LiquidStockBatch $b, array $productAvailable = [], bool $asLayer = false): array
    {
        $pcs = (int) $b->available_pcs;
        $held = (int) $b->held_pcs;
        $breakdown = $this->converter->breakdown(
            max($pcs, 0),
            (int) $b->pieces_per_packet_snapshot,
            (int) $b->packets_per_box_snapshot
        );
        [$alert, $badge] = $this->batchAlerts($b, $pcs, $held, $productAvailable);

        return [
            'id' => $b->id,
            'product_id' => $b->product_id,
            'layer_ids' => [$b->id],
            'layer_count' => 1,
            'consolidated' => false,
            'flavour' => $b->flavor_name,
            'size' => $b->size_name,
            'batch' => $b->batch_code,
            'expiry' => optional($b->expiry_date)->format('Y-m-d'),
            'location' => $b->warehouse?->name,
            'warehouse_id' => $b->warehouse_id,
            'pcs' => $pcs,
            'held_pcs' => $held,
            'rate' => (float) $b->cost_per_piece,
            'valuation' => (float) bcmul((string) $pcs, number_format((float) $b->cost_per_piece, 4, '.', ''), 2),
            'pktsText' => $breakdown['pkts_text'],
            'boxesText' => $breakdown['boxes_text'],
            // Layers used for transfer keep neutral OK unless excess/family; low-stock is product-scoped on display rows.
            'alert' => $asLayer && $alert === 'Low Stock' ? 'OK' : $alert,
            'badge' => $asLayer && $alert === 'Low Stock' ? 'badge-emerald' : $badge,
            'status' => $b->status,
            'grn_receipt_id' => $b->grn_receipt_id,
            'is_family_pack' => $b->is_family_pack,
            'reorder_level' => (int) ($b->product?->reorder_level ?? 0),
        ];
    }
}
