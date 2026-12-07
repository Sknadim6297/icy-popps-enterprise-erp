<?php

namespace App\Policies;

use App\Models\Counter;
use App\Models\User;

class CounterPolicy
{
    public function viewAny(User $user): bool { return $user->hasPermission('pos.view'); }
    public function manage(User $user): bool { return $user->hasPermission('pos.counter.manage'); }
    public function sell(User $user): bool { return $user->hasPermission('pos.sale'); }
    public function closeShift(User $user): bool { return $user->hasPermission('pos.shift.close'); }
    public function approveDiscount(User $user): bool { return $user->hasPermission('pos.discount.approve'); }
    public function returnSale(User $user): bool { return $user->hasPermission('pos.return'); }
}