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

        $owner = Role::query()->where('slug', 'business-owner')->first();
        if ($owner) {
            $owner->permissions()->sync(Permission::query()->pluck('id'));
        }
    }
}
