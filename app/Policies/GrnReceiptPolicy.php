<?php

namespace App\Policies;

use App\Models\GrnReceipt;
use App\Models\User;

class GrnReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('grn.view')
            || $user->hasPermission('module.grn-liquid-stock.view');
    }

    public function view(User $user, GrnReceipt $grn): bool
    {
        return $this->viewAny($user) && $user->canAccessWarehouse((int) $grn->warehouse_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('grn.create')
            || $user->hasPermission('grn.post');
    }

    public function post(User $user, GrnReceipt|string|null $grn = null): bool
    {
        if (! $user->hasPermission('grn.post')) {
            return false;
        }
        if ($grn instanceof GrnReceipt && ! $user->canAccessWarehouse((int) $grn->warehouse_id)) {
            return false;
        }

        return true;
    }

    public function approveExcess(User $user, GrnReceipt $grn): bool
    {
        return $user->hasPermission('grn.approve-excess')
            && $user->canAccessWarehouse((int) $grn->warehouse_id);
    }

    public function transfer(User $user, GrnReceipt|string|null $grn = null): bool
    {
        return $user->hasPermission('liquid.transfer');
    }

    public function adjust(User $user, GrnReceipt|string|null $grn = null): bool
    {
        return $user->hasPermission('liquid.adjust');
    }
}
