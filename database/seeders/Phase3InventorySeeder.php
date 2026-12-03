<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class Phase3InventorySeeder extends Seeder
{
    public function run(): void
    {
        $perms = [
            ['name' => 'View GRN & Liquid', 'slug' => 'grn.view', 'module' => 'grn-liquid-stock'],
            ['name' => 'Create GRN', 'slug' => 'grn.create', 'module' => 'grn-liquid-stock'],
            ['name' => 'Post GRN to stock', 'slug' => 'grn.post', 'module' => 'grn-liquid-stock'],
            ['name' => 'Approve GRN excess', 'slug' => 'grn.approve-excess', 'module' => 'grn-liquid-stock'],
            ['name' => 'Transfer liquid stock', 'slug' => 'liquid.transfer', 'module' => 'grn-liquid-stock'],
            ['name' => 'Adjust liquid stock', 'slug' => 'liquid.adjust', 'module' => 'grn-liquid-stock'],
        ];

        foreach ($perms as $perm) {
            Permission::query()->updateOrCreate(['slug' => $perm['slug']], $perm);
        }

        $owner = Role::query()->where('slug', 'business-owner')->first();
        $owner?->permissions()->syncWithoutDetaching(Permission::query()->pluck('id'));

        $manager = Role::query()->where('slug', 'operations-manager')->first();
        $manager?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.grn-liquid-stock.view',
                'grn.view', 'grn.create', 'grn.post', 'grn.approve-excess',
                'liquid.transfer', 'liquid.adjust',
            ])->pluck('id')
        );

        $storekeeper = Role::query()->where('slug', 'storekeeper')->first();
        $storekeeper?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.grn-liquid-stock.view',
                'grn.view', 'grn.create',
                'liquid.transfer',
            ])->pluck('id')
        );
    }
}
