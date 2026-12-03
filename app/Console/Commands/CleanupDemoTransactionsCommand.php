<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Safe cleanup of disposable development / browser-test transactional rows.
 * Never touches users, roles, permissions, org masters, products, freezers, or franchise outlet masters.
 */
class CleanupDemoTransactionsCommand extends Command
{
    protected $signature = 'erp:cleanup-demo-transactions {--execute : Actually delete (default is dry-run)}';

    protected $description = 'Dry-run or execute cleanup of Module 2–5 transactional demo/test records';

    public function handle(): int
    {
        $execute = (bool) $this->option('execute');
        $driver = DB::getDriverName();

        $plan = [
            'frozen_dispatches' => DB::table('frozen_dispatches')->count(),
            'frozen_zone_stock' => DB::table('frozen_zone_stock')->count(),
            'freezing_batches' => DB::table('freezing_batches')->count(),
            'freezer_logs' => Schema::hasTable('freezer_logs') ? DB::table('freezer_logs')->count() : 0,
            'stock_movements' => DB::table('stock_movements')->count(),
            'liquid_stock_batches' => DB::table('liquid_stock_batches')->count(),
            'supplier_claims' => DB::table('supplier_claims')->count(),
            'grn_receipts' => DB::table('grn_receipts')->count(),
            'purchase_order_items' => Schema::hasTable('purchase_order_items') ? DB::table('purchase_order_items')->count() : 0,
            'purchase_orders' => DB::table('purchase_orders')->count(),
            'audit_logs' => Schema::hasTable('audit_logs') ? DB::table('audit_logs')->count() : 0,
        ];

        $franchiseReset = DB::table('franchises')->where(function ($q) {
            $q->where('stock_pcs', '>', 0)
                ->orWhere('turnover', '>', 0)
                ->orWhere('receivable', '>', 0);
        })->count();

        $this->info($execute ? 'EXECUTE mode' : 'DRY-RUN mode (no deletes)');
        $rows = [];
        foreach ($plan as $table => $count) {
            $rows[] = [$table, $count];
        }
        $rows[] = ['franchises reset stock/turnover/receivable', $franchiseReset];
        $this->table(['Table / action', 'Rows'], $rows);

        $this->line('PRESERVED: users, roles, permissions, companies, branches, warehouses,');
        $this->line('flavors, sizes, products, packaging, suppliers, supplier_products, freezers, franchise outlet rows.');

        if (! $execute) {
            $this->warn('Re-run with --execute to apply after reviewing the dry-run report.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($driver, $plan) {
            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = OFF');
            }

            foreach (array_keys($plan) as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                DB::table($table)->delete();
            }

            DB::table('franchises')->update([
                'stock_pcs' => 0,
                'turnover' => 0,
                'receivable' => 0,
            ]);

            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON');
            }
        });

        $this->info('Transactional demo/test rows cleared. Master configuration preserved.');

        return self::SUCCESS;
    }
}
