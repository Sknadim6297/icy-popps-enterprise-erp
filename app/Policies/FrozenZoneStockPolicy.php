<?php

namespace App\Policies;

use App\Models\FrozenZoneStock;
use App\Models\User;

class FrozenZoneStockPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('frozen.view')
            || $user->hasPermission('module.frozen-warehouse.view');
    }

    public function dispatchFranchise(User $user): bool
    {
        return $user->hasPermission('frozen.dispatch.franchise');
    }

    public function writeoffMelt(User $user): bool
    {
        return $user->hasPermission('frozen.writeoff.melt');
    }

    public function reconcile(User $user): bool
    {
        return $user->hasPermission('frozen.reconcile');
    }
}
