<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Accounting\AccountingController;
use App\Http\Controllers\Accounting\ExpenseController;
use App\Http\Controllers\Erp\ModuleController;
use App\Http\Controllers\Inventory\FreezerController;
use App\Http\Controllers\Inventory\CartFieldSalesController;
use App\Http\Controllers\Inventory\CounterPosController;
use App\Http\Controllers\Inventory\FrozenWarehouseController;
use App\Http\Controllers\Inventory\FranchisePartnerController;
use App\Http\Controllers\Inventory\GrnController;
use App\Http\Controllers\Master\MasterDataController;
use App\Http\Controllers\Procurement\PurchaseOrderController;
use App\Http\Controllers\Procurement\SupplierController;
use App\Http\Controllers\Procurement\SupplierProductController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/', [ModuleController::class, 'dashboard'])->name('erp.dashboard');
    Route::get('/dashboard/operating-counts', [ModuleController::class, 'operatingCounts'])->name('erp.operating-counts');
    Route::get('/modules/{slug}', [ModuleController::class, 'show'])
        ->where('slug', '[a-z0-9\-]+')
        ->name('erp.module');

    Route::prefix('procurement')->name('procurement.')->group(function () {
        Route::get('/module-payload', [PurchaseOrderController::class, 'modulePayload'])->name('module-payload');
        Route::post('/preview-conversion', [PurchaseOrderController::class, 'previewConversion'])->name('preview-conversion');

        Route::get('/purchase-orders/export', [PurchaseOrderController::class, 'export'])->name('purchase-orders.export');
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        Route::put('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
        Route::post('/purchase-orders/{purchaseOrder}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
        Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
        Route::post('/purchase-orders/{purchaseOrder}/reject', [PurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
        Route::post('/purchase-orders/{purchaseOrder}/send', [PurchaseOrderController::class, 'send'])->name('purchase-orders.send');
        Route::post('/purchase-orders/{purchaseOrder}/confirm', [PurchaseOrderController::class, 'confirm'])->name('purchase-orders.confirm');
        Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');

        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

        Route::get('/supplier-products', [SupplierProductController::class, 'index'])->name('supplier-products.index');
        Route::post('/supplier-products', [SupplierProductController::class, 'store'])->name('supplier-products.store');
        Route::put('/supplier-products/{supplierProduct}', [SupplierProductController::class, 'update'])->name('supplier-products.update');
    });

    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/module-payload', [GrnController::class, 'modulePayload'])->name('module-payload');
        Route::post('/grn/preview', [GrnController::class, 'preview'])->name('grn.preview');
        Route::post('/grns', [GrnController::class, 'store'])->name('grns.store');
        Route::post('/grns/{grn}/post', [GrnController::class, 'post'])->name('grns.post');
        Route::post('/grns/{grn}/approve-excess', [GrnController::class, 'approveExcess'])->name('grns.approve-excess');
        Route::post('/liquid/transfer-or-adjust', [GrnController::class, 'transferOrAdjust'])->name('liquid.transfer-or-adjust');

        Route::get('/freezer-payload', [FreezerController::class, 'modulePayload'])->name('freezer-payload');
        Route::post('/freezers', [FreezerController::class, 'storeFreezer'])->name('freezers.store');
        Route::post('/freezers/{freezer}/log-temp', [FreezerController::class, 'logTemp'])->name('freezers.log-temp');
        Route::post('/freezing-batches', [FreezerController::class, 'startBatch'])->name('freezing-batches.store');
        Route::post('/freezing-batches/{freezingBatch}/advance', [FreezerController::class, 'advance'])->name('freezing-batches.advance');
        Route::post('/freezing-batches/{freezingBatch}/complete', [FreezerController::class, 'complete'])->name('freezing-batches.complete');
        Route::post('/unfreeze/route', [FreezerController::class, 'routeUnfreeze'])->name('unfreeze.route');

        Route::get('/frozen-payload', [FrozenWarehouseController::class, 'modulePayload'])->name('frozen-payload');
        Route::post('/frozen/dispatch', [FrozenWarehouseController::class, 'dispatch'])->name('frozen.dispatch');
        Route::post('/frozen/reconcile', [FrozenWarehouseController::class, 'reconcile'])->name('frozen.reconcile');

        Route::get('/franchises/payload', [FranchisePartnerController::class, 'payload'])->name('franchises.payload');
        Route::post('/franchises', [FranchisePartnerController::class, 'store'])->name('franchises.store');
        Route::put('/franchises/{franchise}', [FranchisePartnerController::class, 'update'])->name('franchises.update');
        Route::delete('/franchises/{franchise}', [FranchisePartnerController::class, 'deactivate'])->name('franchises.deactivate');
        Route::post('/franchises/sales', [FranchisePartnerController::class, 'sale'])->name('franchises.sales.store');
        Route::post('/franchises/stock-events', [FranchisePartnerController::class, 'stockEvent'])->name('franchises.stock-events.store');
        Route::post('/franchises/settlements', [FranchisePartnerController::class, 'settle'])->name('franchises.settlements.store');

        Route::get('/cart-payload', [CartFieldSalesController::class, 'modulePayload'])->name('cart-payload');
        Route::get('/carts/shifts/{shift}', [CartFieldSalesController::class, 'shiftDetail'])->name('carts.shifts.show');
        Route::post('/carts', [CartFieldSalesController::class, 'store'])->name('carts.store');
        Route::put('/carts/{cart}', [CartFieldSalesController::class, 'update'])->name('carts.update');
        Route::delete('/carts/{cart}', [CartFieldSalesController::class, 'deactivate'])->name('carts.deactivate');
        Route::post('/carts/allocate', [CartFieldSalesController::class, 'allocate'])->name('carts.allocate');
        Route::post('/carts/shifts/open', [CartFieldSalesController::class, 'openShift'])->name('carts.shifts.open');
        Route::post('/carts/sales', [CartFieldSalesController::class, 'sale'])->name('carts.sales');
        Route::post('/carts/return', [CartFieldSalesController::class, 'returnStock'])->name('carts.return');
        Route::post('/carts/loss', [CartFieldSalesController::class, 'loss'])->name('carts.loss');
        Route::post('/carts/shifts/settle', [CartFieldSalesController::class, 'settle'])->name('carts.shifts.settle');
        Route::post('/carts/shifts/correct-settlement', [CartFieldSalesController::class, 'correctSettlement'])->name('carts.shifts.correct');
        Route::post('/carts/transfer', [CartFieldSalesController::class, 'transfer'])->name('carts.transfer');

        Route::get('/pos/payload', [CounterPosController::class, 'payload'])->name('pos.payload');
        Route::post('/pos/counters', [CounterPosController::class, 'storeCounter'])->name('pos.counters.store');
        Route::put('/pos/counters/{counter}', [CounterPosController::class, 'updateCounter'])->name('pos.counters.update');
        Route::delete('/pos/counters/{counter}', [CounterPosController::class, 'deactivateCounter'])->name('pos.counters.deactivate');
        Route::post('/pos/counters/{counter}/activate', [CounterPosController::class, 'activateCounter'])->name('pos.counters.activate');
        Route::post('/pos/shifts/open', [CounterPosController::class, 'openShift'])->name('pos.shifts.open');
        Route::post('/pos/shifts/close', [CounterPosController::class, 'closeShift'])->name('pos.shifts.close');
        Route::post('/pos/checkout', [CounterPosController::class, 'checkout'])->name('pos.checkout');
        Route::post('/pos/sales/{sale}/discount-approval', [CounterPosController::class, 'approveDiscount'])->name('pos.sales.discount-approval');
        Route::get('/pos/sales/{sale}', [CounterPosController::class, 'showSale'])->name('pos.sales.show');
        Route::post('/pos/sales/{sale}/returns', [CounterPosController::class, 'returnSale'])->name('pos.sales.returns');
        Route::get('/pos/invoices/{sale}/print', [CounterPosController::class, 'printInvoice'])->name('pos.invoices.print');
    });

    Route::prefix('accounting')->name('accounting.')->group(function () {
        Route::get('/payload', [AccountingController::class, 'payload'])->name('payload');
        Route::get('/profit-and-loss', [AccountingController::class, 'profitAndLoss'])->name('profit-and-loss');
        Route::post('/journals', [AccountingController::class, 'post'])->name('journals.post');
        Route::get('/journals/{journal}/reverse', [AccountingController::class, 'reversePage'])->name('journals.reverse.page');
        Route::post('/journals/{journal}/reverse', [AccountingController::class, 'reverse'])->name('journals.reverse');
    });

    Route::prefix('expenses')->name('expenses.')->group(function () {
        Route::get('/payload', [ExpenseController::class, 'payload'])->name('payload');
        Route::post('/', [ExpenseController::class, 'post'])->name('post');
        Route::post('/{expense}/reverse', [ExpenseController::class, 'reverse'])->name('reverse');
    });

    Route::prefix('master')->name('master.')->group(function () {
        Route::get('/bootstrap', [MasterDataController::class, 'bootstrap'])->name('bootstrap');
        Route::post('/flavors', [MasterDataController::class, 'storeFlavor'])->name('flavors.store');
        Route::put('/flavors/{flavor}', [MasterDataController::class, 'updateFlavor'])->name('flavors.update');
        Route::delete('/flavors/{flavor}', [MasterDataController::class, 'destroyFlavor'])->name('flavors.destroy');
        Route::post('/sizes', [MasterDataController::class, 'storeSize'])->name('sizes.store');
        Route::put('/sizes/{size}', [MasterDataController::class, 'updateSize'])->name('sizes.update');
        Route::delete('/sizes/{size}', [MasterDataController::class, 'destroySize'])->name('sizes.destroy');
        Route::post('/categories', [MasterDataController::class, 'storeCategory'])->name('categories.store');
        Route::put('/categories/{category}', [MasterDataController::class, 'updateCategory'])->name('categories.update');
        Route::delete('/categories/{category}', [MasterDataController::class, 'destroyCategory'])->name('categories.destroy');
        Route::post('/warehouses', [MasterDataController::class, 'storeWarehouse'])->name('warehouses.store');
        Route::put('/warehouses/{warehouse}', [MasterDataController::class, 'updateWarehouse'])->name('warehouses.update');
        Route::delete('/warehouses/{warehouse}', [MasterDataController::class, 'destroyWarehouse'])->name('warehouses.destroy');
        Route::get('/products', [MasterDataController::class, 'indexProducts'])->name('products.index');
        Route::post('/products', [MasterDataController::class, 'storeProduct'])->name('products.store');
        Route::put('/products/{product}', [MasterDataController::class, 'updateProduct'])->name('products.update');
        Route::delete('/products/{product}', [MasterDataController::class, 'destroyProduct'])->name('products.destroy');
    });
});
