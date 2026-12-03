<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Auth + permissions only. Demo catalog (products/suppliers/freezers/franchises)
        // is NOT seeded into the live database. Tests still call Phase2–5 seeders under APP_ENV=testing.
        $this->call([
            RolePermissionSeeder::class,
            AdminUserSeeder::class,
            Phase2ProcurementSeeder::class,
            Phase3InventorySeeder::class,
            Phase4FreezerSeeder::class,
            Phase5FrozenWarehouseSeeder::class,
            Phase6CartFieldSalesSeeder::class,
        ]);
    }
}
