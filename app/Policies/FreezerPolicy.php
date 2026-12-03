<?php

namespace App\Policies;

use App\Models\Freezer;
use App\Models\FreezingBatch;
use App\Models\User;

class FreezerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('freezer.view')
            || $user->hasPermission('module.freezer-freezing.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('freezer.create');
    }

    public function logTemp(User $user, Freezer|string|null $freezer = null): bool
    {
        return $user->hasPermission('freezer.log-temp');
    }

    public function startBatch(User $user): bool
    {
        return $user->hasPermission('freezing.start');
    }

    public function completeBatch(User $user, FreezingBatch|string|null $batch = null): bool
    {
        return $user->hasPermission('freezing.complete');
    }

    public function routeUnfreeze(User $user): bool
    {
        return $user->hasPermission('freezing.unfreeze-route');
    }
}
