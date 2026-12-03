<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\AuditLog;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

$store = User::query()->where('email', 'store@icypopps.local')->firstOrFail();
$po = PurchaseOrder::query()->where('status', 'pending_approval')->latest('id')->first();

if (! $po) {
    $owner = User::query()->where('email', 'owner@icypopps.local')->firstOrFail();
    $svc = app(App\Services\Procurement\PurchaseOrderService::class);
    $po = $svc->createDraft([
        'supplier_id' => App\Models\Supplier::query()->firstOrFail()->id,
        'warehouse_id' => App\Models\Warehouse::query()->firstOrFail()->id,
        'items' => [[
            'product_id' => App\Models\Product::query()->firstOrFail()->id,
            'quantity' => 10,
            'order_unit' => 'pcs',
            'unit_rate' => 5.5,
        ]],
    ], $owner);
    $po = $svc->submitForApproval($po, $owner);
}

echo 'storekeeper_can_approve='.($store->can('approve', $po) ? 'yes' : 'no').PHP_EOL;
echo 'pending_po='.$po->po_number.PHP_EOL;
echo 'stock_movements_table='.(Schema::hasTable('stock_movements') ? 'yes' : 'no').PHP_EOL;
echo 'liquid_stock_batches_table='.(Schema::hasTable('liquid_stock_batches') ? 'yes' : 'no').PHP_EOL;
echo 'approved_count='.PurchaseOrder::query()->where('status', 'approved')->count().PHP_EOL;
echo 'audit_logs='.AuditLog::query()->count().PHP_EOL;
