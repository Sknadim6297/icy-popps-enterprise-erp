<?php

namespace App\Policies;

use App\Models\Franchise;
use App\Models\User;

class FranchisePolicy
{
    public function viewAny(User $user): bool { return $user->hasPermission('franchise.view'); }
    public function manage(User $user): bool { return $user->hasPermission('franchise.manage'); }
    public function transact(User $user): bool { return $user->hasPermission('franchise.transact'); }
    public function settle(User $user): bool { return $user->hasPermission('franchise.settle'); }
}
