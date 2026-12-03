<?php

namespace Database\Seeders;

use App\Models\Franchise;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class Phase5FrozenWarehouseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedPermissions();
        if ($this->shouldSeedDemoCatalog()) {
            $this->seedFranchises();
        }
    }

    protected function shouldSeedDemoCatalog(): bool
    {
        if (filter_var(env('SEED_DEMO_CATALOG', false), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        return app()->environment('testing');
    }

    protected function seedPermissions(): void
    {
        $perms = [
            ['name' => 'View frozen warehouse', 'slug' => 'frozen.view', 'module' => 'frozen-warehouse'],
            ['name' => 'Issue frozen stock to franchise', 'slug' => 'frozen.dispatch.franchise', 'module' => 'frozen-warehouse'],
            ['name' => 'Write off melt / expiry', 'slug' => 'frozen.writeoff.melt', 'module' => 'frozen-warehouse'],
            ['name' => 'Reconcile physical frozen count', 'slug' => 'frozen.reconcile', 'module' => 'frozen-warehouse'],
        ];

        foreach ($perms as $perm) {
            Permission::query()->updateOrCreate(['slug' => $perm['slug']], $perm);
        }

        $owner = Role::query()->where('slug', 'business-owner')->first();
        $owner?->permissions()->syncWithoutDetaching(Permission::query()->pluck('id'));

        $manager = Role::query()->where('slug', 'operations-manager')->first();
        $manager?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.frozen-warehouse.view',
                'frozen.view', 'frozen.dispatch.franchise', 'frozen.writeoff.melt', 'frozen.reconcile',
            ])->pluck('id')
        );

        $storekeeper = Role::query()->where('slug', 'storekeeper')->first();
        $storekeeper?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.frozen-warehouse.view',
                'frozen.view',
                'frozen.writeoff.melt',
            ])->pluck('id')
        );
    }

    protected function seedFranchises(): void
    {
        $defs = [
            [
                'code' => 'FRN-01',
                'name' => 'Midnapore Town Chill Hub',
                'partner' => 'Sourav Maity',
                'kyc' => 'Verified (GST: 19AAHFM2210K1Z2)',
                'valid_till' => '2028-03-31',
                'revenue_model' => 'PCT_TURNOVER',
                'rate_val' => 20,
                'hybrid_base' => 0,
            ],
            [
                'code' => 'FRN-02',
                'name' => 'Howrah Station Ice Corner',
                'partner' => 'Ananya Dey',
                'kyc' => 'Verified (GST: 19BBHFD8819P1Z9)',
                'valid_till' => '2027-11-30',
                'revenue_model' => 'PER_PIECE',
                'rate_val' => 2.5,
                'hybrid_base' => 0,
            ],
            [
                'code' => 'FRN-03',
                'name' => 'Barasat Highway Partner',
                'partner' => 'Debashis Kar',
                'kyc' => 'Verified (PAN + FSSAI)',
                'valid_till' => '2028-06-30',
                'revenue_model' => 'CUSTOM_HYBRID',
                'rate_val' => 10,
                'hybrid_base' => 4000,
            ],
        ];

        foreach ($defs as $def) {
            Franchise::query()->updateOrCreate(
                ['code' => $def['code']],
                [
                    ...$def,
                    'stock_pcs' => 0,
                    'turnover' => 0,
                    'receivable' => 0,
                    'is_active' => true,
                ]
            );
        }
    }
}
