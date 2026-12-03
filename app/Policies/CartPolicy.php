<?php

namespace App\Policies;

use App\Models\Cart;
use App\Models\User;

class CartPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('cart.view')
            || $user->hasPermission('module.cart-field-sales.view');
    }

    public function register(User $user): bool
    {
        return $user->hasPermission('cart.register');
    }

    public function allocate(User $user): bool
    {
        return $user->hasPermission('cart.allocate');
    }

    public function openShift(User $user): bool
    {
        return $user->hasPermission('cart.shift');
    }

    public function sale(User $user): bool
    {
        return $user->hasPermission('cart.sale');
    }

    public function overrideSalePrice(User $user): bool
    {
        return $user->hasPermission('cart.sale.price_override');
    }

    public function returnStock(User $user): bool
    {
        return $user->hasPermission('cart.return');
    }

    public function loss(User $user): bool
    {
        return $user->hasPermission('cart.loss');
    }

    public function settle(User $user): bool
    {
        return $user->hasPermission('cart.settle');
    }

    public function correctSettlement(User $user): bool
    {
        return $user->hasPermission('cart.settle.correct');
    }

    public function transfer(User $user): bool
    {
        return $user->hasPermission('cart.transfer');
    }
}
