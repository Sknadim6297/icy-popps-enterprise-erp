<?php

namespace Database\Seeders;

use App\Models\Freezer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Warehouse;
use App\Services\Inventory\FreezingService;
use Illuminate\Database\Seeder;

class Phase4FreezerSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedPermissions();
        if ($this->shouldSeedDemoCatalog()) {
            $this->seedFreezers();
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
            ['name' => 'View freezers', 'slug' => 'freezer.view', 'module' => 'freezer-freezing'],
            ['name' => 'Register freezers', 'slug' => 'freezer.create', 'module' => 'freezer-freezing'],
            ['name' => 'Log freezer temperature', 'slug' => 'freezer.log-temp', 'module' => 'freezer-freezing'],
            ['name' => 'Start freezing batch', 'slug' => 'freezing.start', 'module' => 'freezer-freezing'],
            ['name' => 'Complete freezing batch', 'slug' => 'freezing.complete', 'module' => 'freezer-freezing'],
            ['name' => 'Route Family Pack to UN-FREEZE', 'slug' => 'freezing.unfreeze-route', 'module' => 'freezer-freezing'],
        ];

        foreach ($perms as $perm) {
            Permission::query()->updateOrCreate(['slug' => $perm['slug']], $perm);
        }

        $owner = Role::query()->where('slug', 'business-owner')->first();
        $owner?->permissions()->syncWithoutDetaching(Permission::query()->pluck('id'));

        $manager = Role::query()->where('slug', 'operations-manager')->first();
        $manager?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.freezer-freezing.view',
                'freezer.view', 'freezer.create', 'freezer.log-temp',
                'freezing.start', 'freezing.complete', 'freezing.unfreeze-route',
            ])->pluck('id')
        );

        $storekeeper = Role::query()->where('slug', 'storekeeper')->first();
        $storekeeper?->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('slug', [
                'module.freezer-freezing.view',
                'freezer.view', 'freezer.log-temp',
                'freezing.start',
            ])->pluck('id')
        );
    }

    protected function seedFreezers(): void
    {
        $wh = Warehouse::query()->orderBy('id')->first();

        $defs = [
            [
                'code' => 'DEEP FREEZE 1',
                'dedicated_sku_zone' => '40 ML Single Popsicles (10 Flavours)',
                'location' => 'Central Cold Storage (Kolkata)',
                'capacity_boxes' => 20,
                'temp_c' => -22,
                'maintenance_note' => 'Healthy • Next Service Jan 15',
                'is_ambient' => false,
            ],
            [
                'code' => 'DEEP FREEZE 2',
                'dedicated_sku_zone' => '80 ML Single Popsicles (10 Flavours)',
                'location' => 'Central Cold Storage (Kolkata)',
                'capacity_boxes' => 15,
                'temp_c' => -20,
                'maintenance_note' => 'Healthy • Serviced Nov 20',
                'is_ambient' => false,
            ],
            [
                'code' => 'UN-FREEZE',
                'dedicated_sku_zone' => '70 ML Family Pack (11 Pcs Pack — Ambient)',
                'location' => 'Kolkata Dry & Dispatch Bay',
                'capacity_boxes' => 10,
                'temp_c' => 24,
                'maintenance_note' => 'Dry Rack • Verified',
                'is_ambient' => true,
            ],
        ];

        foreach ($defs as $def) {
            Freezer::query()->updateOrCreate(
                ['code' => $def['code']],
                [
                    'dedicated_sku_zone' => $def['dedicated_sku_zone'],
                    'location' => $def['location'],
                    'warehouse_id' => $wh?->id,
                    'capacity_boxes' => $def['capacity_boxes'],
                    'capacity_pcs' => $def['capacity_boxes'] * FreezingService::PCS_PER_BOX,
                    'temp_c' => $def['temp_c'],
                    'maintenance_note' => $def['maintenance_note'],
                    'is_ambient' => $def['is_ambient'],
                    'is_active' => true,
                ]
            );
        }
    }
}
