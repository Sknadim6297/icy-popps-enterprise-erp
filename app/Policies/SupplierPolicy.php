<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('supplier.view')
            || $user->hasPermission('module.supplier-purchase.view');
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('supplier.create');
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->hasPermission('supplier.edit');
    }

    public function viewBank(User $user): bool
    {
        return $user->hasPermission('supplier.view-bank')
            || $user->hasRole('accounts-officer')
            || $user->hasRole('business-owner');
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $user->hasPermission('supplier.edit') && ! $supplier->purchaseOrders()->exists();
    }
}
