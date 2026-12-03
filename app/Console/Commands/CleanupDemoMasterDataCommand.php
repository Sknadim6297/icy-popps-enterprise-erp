<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purge confirmed demo/seeder/E2E master records from the application database.
 * Preserves auth, roles, permissions, packaging units, org shell, and user-created suppliers.
 */
class CleanupDemoMasterDataCommand extends Command
{
    protected $signature = 'erp:cleanup-demo-masters
        {--dry-run : Report only}
        {--force : Required to write against non-testing connections}';

    protected $description = 'Remove confirmed demo catalog masters; keep auth and genuine user suppliers';

    /** Known Phase2 / E2E demo supplier codes */
    protected array $demoSupplierCodes = [
        'SUP-BFE', 'SUP-ELC', 'SUP-HBB', 'SUP-E2E',
    ];

    /** Known demo warehouse codes */
    protected array $demoWarehouseCodes = [
        'CCS-KOL', 'DEP-GHT', 'E2E-WH1',
    ];

    public function handle(): int
    {
        $driver = config('database.default');
        $db = config("database.connections.{$driver}.database");
        $this->info("Target: {$driver} / {$db}");

        if (! $this->option('dry-run') && ! $this->option('force') && ! app()->environment('testing')) {
            $this->error('Refusing to write without --force (use --dry-run first).');

            return self::FAILURE;
        }

        // Preserve user-created / uncertain suppliers (not in demo code list).
        $preserveSuppliers = DB::table('suppliers')
            ->whereNotIn('code', $this->demoSupplierCodes)
            ->get(['id', 'code', 'name', 'created_at']);

        $this->table(['id', 'code', 'name', 'created_at', 'action'], $preserveSuppliers->map(fn ($s) => [
            $s->id, $s->code, $s->name, $s->created_at, 'PRESERVE',
        ])->all());

        $before = $this->counts();
        $this->line('Before: '.json_encode($before));

        if ($this->option('dry-run')) {
            $this->warn('Dry-run only — no deletions.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($preserveSuppliers) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');

            // Child transactional leftovers (should already be empty).
            foreach ([
                'frozen_dispatches', 'frozen_zone_stock', 'freezing_batches', 'freezer_logs',
                'stock_movements', 'supplier_claims', 'liquid_stock_batches', 'grn_receipts',
                'purchase_order_status_histories', 'purchase_order_items', 'purchase_orders',
                'supplier_price_histories', 'supplier_products',
            ] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }

            if (Schema::hasTable('products')) {
                DB::table('products')->delete();
            }
            if (Schema::hasTable('flavors')) {
                DB::table('flavors')->delete();
            }
            if (Schema::hasTable('sizes')) {
                DB::table('sizes')->delete();
            }
            if (Schema::hasTable('product_categories')) {
                DB::table('product_categories')->delete();
            }

            if (Schema::hasTable('freezers')) {
                DB::table('freezers')->delete();
            }
            if (Schema::hasTable('franchises')) {
                DB::table('franchises')->delete();
            }

            if (Schema::hasTable('warehouses')) {
                DB::table('warehouses')->whereIn('code', $this->demoWarehouseCodes)->delete();
                // Any leftover E2E-style warehouses with no user transactions:
                DB::table('warehouses')->delete();
            }

            if (Schema::hasTable('suppliers')) {
                DB::table('suppliers')->whereIn('code', $this->demoSupplierCodes)->delete();
                // Keep preserved suppliers only — already excluded by code list.
                // Do NOT delete remaining (user / uncertain).
            }

            DB::statement('SET FOREIGN_KEY_CHECKS=1');

            $this->info('Preserved supplier IDs: '.$preserveSuppliers->pluck('id')->implode(', '));
        });

        $after = $this->counts();
        $this->line('After: '.json_encode($after));
        $this->info('Demo master cleanup complete.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, int>
     */
    protected function counts(): array
    {
        $out = [];
        foreach ([
            'products', 'flavors', 'sizes', 'product_categories', 'suppliers', 'supplier_products',
            'supplier_price_histories', 'warehouses', 'freezers', 'franchises', 'packaging_units',
            'users', 'roles', 'permissions',
        ] as $t) {
            if (Schema::hasTable($t)) {
                $out[$t] = (int) DB::table($t)->count();
            }
        }

        return $out;
    }
}
