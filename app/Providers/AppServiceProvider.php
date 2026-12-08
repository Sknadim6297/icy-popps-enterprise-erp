<?php

namespace App\Providers;

use App\Models\Cart;
use App\Models\Counter;
use App\Models\Freezer;
use App\Models\FrozenZoneStock;
use App\Models\Franchise;
use App\Models\GrnReceipt;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Policies\CartPolicy;
use App\Policies\CounterPolicy;
use App\Policies\FreezerPolicy;
use App\Policies\FrozenZoneStockPolicy;
use App\Policies\FranchisePolicy;
use App\Policies\GrnReceiptPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Policies\SupplierPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(GrnReceipt::class, GrnReceiptPolicy::class);
        Gate::policy(Freezer::class, FreezerPolicy::class);
        Gate::policy(FrozenZoneStock::class, FrozenZoneStockPolicy::class);
        Gate::policy(Franchise::class, FranchisePolicy::class);
        Gate::policy(Cart::class, CartPolicy::class);
        Gate::policy(Counter::class, CounterPolicy::class);
    }
}
