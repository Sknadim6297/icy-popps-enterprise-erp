<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            ['name' => 'Business Owner', 'slug' => 'business-owner', 'description' => 'Full access across all modules'],
            ['name' => 'Operations Manager', 'slug' => 'operations-manager', 'description' => 'Operations and inventory oversight'],
            ['name' => 'Accounts Officer', 'slug' => 'accounts-officer', 'description' => 'Finance and expense modules'],
            ['name' => 'Storekeeper', 'slug' => 'storekeeper', 'description' => 'GRN, freezer, and warehouse'],
            ['name' => 'Field / POS Sales', 'slug' => 'sales', 'description' => 'Cart and counter sales'],
            ['name' => 'HR Executive', 'slug' => 'hr-executive', 'description' => 'HR, recruitment, and payroll views'],
        ];

        foreach ($roles as $role) {
            Role::query()->updateOrCreate(['slug' => $role['slug']], $role);
        }

        $modules = [
            'admin-business', 'supplier-purchase', 'grn-liquid-stock', 'freezer-freezing',
            'frozen-warehouse', 'cart-field-sales', 'counter-pos', 'franchise-partners',
            'accounts', 'expense-cost', 'hr-employees', 'recruitment-leads',
            'salary-incentives', 'sales-targets-kpi', 'reports-bi', 'audit-security',
        ];

        foreach ($modules as $module) {
            Permission::query()->updateOrCreate(
                ['slug' => "module.{$module}.view"],
                [
                    'name' => 'View '.str_replace('-', ' ', $module),
                    'module' => $module,
                    'description' => "Phase 1 view permission for {$module}",
                ]
            );
        }

        foreach ([
            ['franchise.view', 'View franchise partners'],
            ['franchise.manage', 'Manage franchise partners and agreements'],
            ['franchise.transact', 'Post franchise sales and stock events'],
            ['franchise.settle', 'Record franchise settlements'],
        ] as [$slug, $name]) {
            Permission::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'module' => 'franchise-partners', 'description' => $name]);
        }

        foreach ([
            ['accounting.view', 'View accounting records'],
            ['accounting.post', 'Post accounting journals'],
            ['accounting.reverse', 'Reverse posted accounting journals'],
        ] as [$slug, $name]) {
            Permission::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'module' => 'accounts', 'description' => $name]);
        }

        $owner = Role::query()->where('slug', 'business-owner')->first();
        if ($owner) {
            $owner->permissions()->sync(Permission::query()->pluck('id'));
        }
        $accounts = Role::query()->where('slug', 'accounts-officer')->first();
        if ($accounts) {
            $accounts->permissions()->sync(Permission::query()->whereIn('slug', ['module.accounts.view', 'accounting.view', 'accounting.post', 'accounting.reverse'])->pluck('id'));
        }
    }
}
