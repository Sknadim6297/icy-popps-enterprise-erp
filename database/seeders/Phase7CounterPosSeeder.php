<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class Phase7CounterPosSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['name' => 'View Counter POS', 'slug' => 'pos.view', 'module' => 'counter-pos'],
            ['name' => 'Manage counters', 'slug' => 'pos.counter.manage', 'module' => 'counter-pos'],
            ['name' => 'Record Counter POS sales', 'slug' => 'pos.sale', 'module' => 'counter-pos'],
            ['name' => 'Close POS shifts', 'slug' => 'pos.shift.close', 'module' => 'counter-pos'],
            ['name' => 'Approve POS discounts over threshold', 'slug' => 'pos.discount.approve', 'module' => 'counter-pos'],
            ['name' => 'Process POS returns', 'slug' => 'pos.return', 'module' => 'counter-pos'],
        ];

        foreach ($permissions as $permission) {
            Permission::query()->updateOrCreate(['slug' => $permission['slug']], $permission);
        }

        $all = Permission::query()->whereIn('slug', array_column($permissions, 'slug'))->pluck('id');
        Role::query()->where('slug', 'business-owner')->first()?->permissions()->syncWithoutDetaching($all);
        Role::query()->where('slug', 'operations-manager')->first()?->permissions()->syncWithoutDetaching($all);

        Role::query()->where('slug', 'sales')->first()?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', ['pos.view', 'pos.sale', 'pos.shift.close'])->pluck('id')
        );

        Role::query()->where('slug', 'accounts-officer')->first()?->permissions()->syncWithoutDetaching(
            Permission::query()->where('slug', 'pos.view')->pluck('id')
        );
    }
}