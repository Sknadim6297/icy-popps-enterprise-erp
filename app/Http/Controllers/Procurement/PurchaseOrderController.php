<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierClaim;
use App\Models\Warehouse;
use App\Services\Procurement\PackagingConverter;
use App\Services\Procurement\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseOrderController extends Controller
{
    public function __construct(
        protected PurchaseOrderService $orders,
        protected PackagingConverter $converter
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $q = PurchaseOrder::query()->with(['supplier', 'warehouse', 'items', 'creator']);

        if ($status = $request->string('status')->toString()) {
            $q->where('status', $status);
        }
        if ($request->filled('supplier_id')) {
            $q->where('supplier_id', $request->integer('supplier_id'));
        }
        if ($search = $request->string('q')->toString()) {
            $q->where('po_number', 'like', "%{$search}%");
        }

        $user = $request->user();
        if (! $user->hasRole('business-owner') && ! $user->hasRole('operations-manager')) {
            if ($user->warehouses()->exists() || $user->branches()->exists()) {
                $ids = $user->warehouses()->pluck('warehouses.id');
                $branchWh = Warehouse::query()
                    ->whereIn('branch_id', $user->branches()->pluck('branches.id'))
                    ->pluck('id');
                $q->whereIn('warehouse_id', $ids->merge($branchWh)->unique());
            }
        }

        return response()->json($q->latest()->paginate(30));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', PurchaseOrder::class);
        $data = $this->validatePayload($request);

        if (! $request->user()->canAccessWarehouse((int) $data['warehouse_id'])) {
            abort(403, 'Warehouse access denied.');
        }

        $po = $this->orders->createDraft($data, $request->user());

        if ($request->boolean('submit')) {
            $po = $this->orders->submitForApproval($po, $request->user());
        }

        return response()->json(['data' => $po], 201);
    }

    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('view', $purchaseOrder);
        $purchaseOrder->load(['items', 'supplier', 'warehouse', 'statusHistories.changer', 'creator', 'approver']);

        return response()->json(['data' => $purchaseOrder]);
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('update', $purchaseOrder);
        $data = $this->validatePayload($request, false);
        $po = $this->orders->updateDraft($purchaseOrder, $data, $request->user());

        return response()->json(['data' => $po]);
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('update', $purchaseOrder);
        $po = $this->orders->submitForApproval($purchaseOrder, $request->user());

        return response()->json(['data' => $po]);
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('approve', $purchaseOrder);
        $po = $this->orders->approve($purchaseOrder, $request->user());

        return response()->json(['data' => $po]);
    }

    public function reject(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('reject', $purchaseOrder);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $po = $this->orders->reject($purchaseOrder, $request->user(), $data['reason']);

        return response()->json(['data' => $po]);
    }

    public function send(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('approve', $purchaseOrder);
        $po = $this->orders->sendToSupplier($purchaseOrder, $request->user());

        return response()->json(['data' => $po]);
    }

    public function confirm(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('approve', $purchaseOrder);
        $po = $this->orders->confirm($purchaseOrder, $request->user());

        return response()->json(['data' => $po]);
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('cancel', $purchaseOrder);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $po = $this->orders->cancel($purchaseOrder, $request->user(), $data['reason']);

        return response()->json(['data' => $po]);
    }

    public function previewConversion(Request $request): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'unit' => ['required', 'in:pcs,packets,boxes'],
            'pieces_per_packet' => ['required', 'integer', 'min:1'],
            'packets_per_box' => ['required', 'integer', 'min:1'],
            'unit_rate' => ['nullable', 'numeric', 'min:0'],
            'qty_boxes' => ['nullable', 'integer', 'min:0'],
            'qty_packets' => ['nullable', 'integer', 'min:0'],
            'qty_pieces' => ['nullable', 'integer', 'min:0'],
        ]);

        if (($data['qty_boxes'] ?? 0) || ($data['qty_packets'] ?? 0) || ($data['qty_pieces'] ?? 0)) {
            $total = $this->converter->mixToPieces(
                (int) ($data['qty_boxes'] ?? 0),
                (int) ($data['qty_packets'] ?? 0),
                (int) ($data['qty_pieces'] ?? 0),
                (int) $data['pieces_per_packet'],
                (int) $data['packets_per_box']
            );
        } else {
            $total = $this->converter->toPieces(
                (int) $data['quantity'],
                $data['unit'],
                (int) $data['pieces_per_packet'],
                (int) $data['packets_per_box']
            );
        }

        $breakdown = $this->converter->breakdown(
            $total,
            (int) $data['pieces_per_packet'],
            (int) $data['packets_per_box']
        );

        $amount = null;
        if (isset($data['unit_rate'])) {
            $amount = $this->converter->lineAmount($total, number_format((float) $data['unit_rate'], 4, '.', ''));
        }

        return response()->json([
            'total_pieces' => $total,
            'breakdown' => $breakdown,
            'line_amount' => $amount,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', PurchaseOrder::class);

        $filename = 'purchase-orders-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['PO Number', 'Date', 'Supplier', 'Warehouse', 'Pieces', 'Total', 'Status']);
            PurchaseOrder::query()->with(['supplier', 'warehouse'])->orderByDesc('id')->chunk(100, function ($rows) use ($out) {
                foreach ($rows as $po) {
                    fputcsv($out, [
                        $po->po_number,
                        optional($po->order_date)->format('Y-m-d'),
                        $po->supplier?->name,
                        $po->warehouse?->name,
                        $po->total_pieces,
                        $po->total_amount,
                        $po->status->label(),
                    ]);
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function modulePayload(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $orders = PurchaseOrder::query()
            ->with(['supplier', 'warehouse', 'items'])
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (PurchaseOrder $po) => $this->presentPo($po));

        $suppliers = Supplier::query()->where('is_active', true)->orderBy('name')->get()->map(function (Supplier $s) {
            $payable = (float) $s->opening_balance; // A/P from GRN not yet implemented

            return [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'onTime' => $s->on_time_percent !== null ? number_format((float) $s->on_time_percent, 0).'%' : '—',
                'payable' => $payable,
            ];
        });

        $claims = SupplierClaim::query()
            ->with('supplier')
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (SupplierClaim $c) => [
                'id' => $c->claim_number,
                'supplier' => $c->supplier?->name,
                'item' => $c->item_label,
                'pcs' => $c->pcs,
                'amount' => (float) $c->amount,
            ]);

        return response()->json([
            'purchase_orders' => $orders,
            'suppliers' => $suppliers,
            'claims' => $claims,
            'permissions' => [
                'create' => $request->user()->can('create', PurchaseOrder::class),
                'approve' => $request->user()->hasPermission('purchase-order.approve'),
                'cancel' => $request->user()->hasPermission('purchase-order.cancel'),
                'export' => $request->user()->can('export', PurchaseOrder::class),
                'supplier_create' => $request->user()->can('create', Supplier::class),
                'product_manage' => $request->user()->hasPermission('product.manage'),
                'view_bank' => $request->user()->can('viewBank', Supplier::class),
            ],
            'inventory_note' => 'PO create/approve never increases inventory. Stock updates only after GRN.',
        ]);
    }

    protected function presentPo(PurchaseOrder $po): array
    {
        $first = $po->items->first();
        $breakdown = $first
            ? $this->converter->breakdown(
                (int) $po->total_pieces,
                (int) $first->pieces_per_packet_snapshot,
                (int) $first->packets_per_box_snapshot
            )
            : $this->converter->breakdown((int) $po->total_pieces);

        return [
            'id' => $po->id,
            'po_number' => $po->po_number,
            'supplier' => $po->supplier?->name,
            'supplier_id' => $po->supplier_id,
            'warehouse' => $po->warehouse?->name,
            'warehouse_id' => $po->warehouse_id,
            'flavour' => $first?->flavor_name,
            'size' => $first?->size_name,
            'orderedPcs' => (int) $po->total_pieces,
            'rate' => $first ? (float) $first->unit_rate : 0,
            'amount' => (float) $po->total_amount,
            'status' => $po->status->value,
            'status_label' => $po->status->label(),
            'badge' => $po->status->badgeClass(),
            'pktsText' => $breakdown['pkts_text'],
            'boxesText' => $breakdown['boxes_text'],
            'items_count' => $po->items->count(),
            'is_editable' => $po->status->isEditable(),
        ];
    }

    protected function validatePayload(Request $request, bool $creating = true): array
    {
        return $request->validate([
            'supplier_id' => [$creating ? 'required' : 'sometimes', 'exists:suppliers,id'],
            'warehouse_id' => [$creating ? 'required' : 'sometimes', 'exists:warehouses,id'],
            'order_date' => ['nullable', 'date'],
            'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'payment_terms' => ['nullable', 'string', 'max:160'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'transport_charges' => ['nullable', 'numeric', 'min:0'],
            'other_charges' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'submit' => ['sometimes', 'boolean'],
            'items' => [$creating ? 'required' : 'sometimes', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1'],
            'items.*.order_unit' => ['nullable', 'in:pcs,packets,boxes'],
            'items.*.qty_boxes' => ['nullable', 'integer', 'min:0'],
            'items.*.qty_packets' => ['nullable', 'integer', 'min:0'],
            'items.*.qty_pieces' => ['nullable', 'integer', 'min:0'],
            'items.*.unit_rate' => ['required', 'numeric', 'gt:0'],
            'items.*.line_discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.pieces_per_packet' => ['nullable', 'integer', 'min:1'],
            'items.*.packets_per_box' => ['nullable', 'integer', 'min:1'],
            'items.*.client_total_pieces' => ['nullable', 'integer', 'min:1'],
        ]);
    }
}
