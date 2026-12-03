<?php

namespace App\Policies;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;

class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('purchase-order.view')
            || $user->hasPermission('module.supplier-purchase.view');
    }

    public function view(User $user, PurchaseOrder $po): bool
    {
        return $this->viewAny($user) && $user->canAccessWarehouse((int) $po->warehouse_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('purchase-order.create');
    }

    public function update(User $user, PurchaseOrder $po): bool
    {
        return $user->hasPermission('purchase-order.edit')
            && $po->status === PurchaseOrderStatus::Draft
            && $user->canAccessWarehouse((int) $po->warehouse_id);
    }

    public function approve(User $user, PurchaseOrder $po): bool
    {
        return $user->hasPermission('purchase-order.approve')
            && $user->canAccessWarehouse((int) $po->warehouse_id);
    }

    public function reject(User $user, PurchaseOrder $po): bool
    {
        return $this->approve($user, $po);
    }

    public function cancel(User $user, PurchaseOrder $po): bool
    {
        return $user->hasPermission('purchase-order.cancel')
            && $user->canAccessWarehouse((int) $po->warehouse_id);
    }

    public function export(User $user): bool
    {
        return $user->hasPermission('purchase-order.export');
    }
}
