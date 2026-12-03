<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class Phase6CartFieldSalesSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedPermissions();
        // Cart masters are never auto-seeded into live data. Tests register carts via API.
    }

    protected function seedPermissions(): void
    {
        $perms = [
            ['name' => 'View carts', 'slug' => 'cart.view', 'module' => 'cart-field-sales'],
            ['name' => 'Register cart VID', 'slug' => 'cart.register', 'module' => 'cart-field-sales'],
            ['name' => 'Allocate frozen stock to cart', 'slug' => 'cart.allocate', 'module' => 'cart-field-sales'],
            ['name' => 'Open cart shift', 'slug' => 'cart.shift', 'module' => 'cart-field-sales'],
            ['name' => 'Record cart field sale', 'slug' => 'cart.sale', 'module' => 'cart-field-sales'],
            ['name' => 'Override cart selling price', 'slug' => 'cart.sale.price_override', 'module' => 'cart-field-sales'],
            ['name' => 'Return cart stock to warehouse', 'slug' => 'cart.return', 'module' => 'cart-field-sales'],
            ['name' => 'Record cart loss', 'slug' => 'cart.loss', 'module' => 'cart-field-sales'],
            ['name' => 'Settle cart shift', 'slug' => 'cart.settle', 'module' => 'cart-field-sales'],
            ['name' => 'Correct settled cart collection (financial only)', 'slug' => 'cart.settle.correct', 'module' => 'cart-field-sales'],
            ['name' => 'Transfer cart stock', 'slug' => 'cart.transfer', 'module' => 'cart-field-sales'],
        ];

        foreach ($perms as $perm) {
            Permission::query()->updateOrCreate(['slug' => $perm['slug']], $perm);
        }

        $owner = Role::query()->where('slug', 'business-owner')->first();
        $owner?->permissions()->syncWithoutDetaching(Permission::query()->pluck('id'));

        $manager = Role::query()->where('slug', 'operations-manager')->first();
        $manager?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.cart-field-sales.view',
                'cart.view', 'cart.register', 'cart.allocate', 'cart.shift', 'cart.sale',
                'cart.return', 'cart.loss', 'cart.settle', 'cart.settle.correct', 'cart.transfer',
            ])->pluck('id')
        );

        $storekeeper = Role::query()->where('slug', 'storekeeper')->first();
        $storekeeper?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.cart-field-sales.view',
                'cart.view', 'cart.allocate', 'cart.return',
            ])->pluck('id')
        );

        $sales = Role::query()->where('slug', 'sales')->first();
        $sales?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.cart-field-sales.view',
                'cart.view', 'cart.shift', 'cart.sale', 'cart.loss',
            ])->pluck('id')
        );

        $accounts = Role::query()->where('slug', 'accounts-officer')->first();
        $accounts?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.cart-field-sales.view',
                'cart.view', 'cart.settle',
            ])->pluck('id')
        );
    }
}
