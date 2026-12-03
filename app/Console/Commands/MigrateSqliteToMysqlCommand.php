<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

/**
 * One-shot SQLite → MySQL data transfer for ICY POPPS ERP.
 * Preserves primary keys. Skips ephemeral runtime tables.
 */
class MigrateSqliteToMysqlCommand extends Command
{
    protected $signature = 'erp:migrate-sqlite-to-mysql
        {--sqlite= : Absolute path to source SQLite file}
        {--fresh-mysql : Drop all MySQL tables before migrate (empty target only)}
        {--dry-run : Count only; do not write}';

    protected $description = 'Migrate legitimate SQLite records into the configured MySQL database';

    /** @var list<string> */
    protected array $skipTables = [
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
        'migrations',
    ];

    /** FK-safe insert order for known tables. Unknown tables append alphabetically. */
    protected array $preferredOrder = [
        'companies',
        'branches',
        'warehouses',
        'roles',
        'permissions',
        'permission_role',
        'users',
        'role_user',
        'branch_user',
        'warehouse_user',
        'packaging_units',
        'product_categories',
        'flavors',
        'sizes',
        'products',
        'suppliers',
        'supplier_products',
        'supplier_price_histories',
        'purchase_orders',
        'purchase_order_items',
        'purchase_order_status_histories',
        'grn_receipts',
        'liquid_stock_batches',
        'stock_movements',
        'supplier_claims',
        'freezers',
        'freezer_logs',
        'freezing_batches',
        'frozen_zone_stock',
        'franchises',
        'frozen_dispatches',
        'audit_logs',
    ];

    public function handle(): int
    {
        if (config('database.default') !== 'mysql') {
            $this->error('Default DB_CONNECTION must be mysql before running this command.');

            return self::FAILURE;
        }

        $sqlitePath = $this->option('sqlite') ?: database_path('database.sqlite');
        if (! is_file($sqlitePath)) {
            $this->error("SQLite file not found: {$sqlitePath}");

            return self::FAILURE;
        }

        $mysqlName = (string) config('database.connections.mysql.database');
        $this->info("Source SQLite: {$sqlitePath}");
        $this->info("Target MySQL database: {$mysqlName}");

        // Safety: refuse if MySQL already has business rows and --fresh-mysql was not given.
        $existingUsers = 0;
        try {
            if (DB::getSchemaBuilder()->hasTable('users')) {
                $existingUsers = (int) DB::table('users')->count();
            }
        } catch (Throwable) {
            $existingUsers = 0;
        }

        if ($existingUsers > 0 && ! $this->option('fresh-mysql')) {
            $this->error("Target MySQL already has {$existingUsers} user(s). Re-run with --fresh-mysql only after backup/approval.");

            return self::FAILURE;
        }

        if ($this->option('fresh-mysql')) {
            $this->warn('Dropping all tables on MySQL target…');
            if (! $this->option('dry-run')) {
                Artisan::call('db:wipe', ['--force' => true, '--database' => 'mysql']);
                $this->line(Artisan::output());
            }
        }

        if (! $this->option('dry-run')) {
            $this->info('Running migrations on MySQL…');
            Artisan::call('migrate', ['--force' => true, '--database' => 'mysql']);
            $this->line(trim(Artisan::output()));
        }

        $sqlite = new PDO('sqlite:'.$sqlitePath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $tables = $sqlite->query(
            "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
        )->fetchAll(PDO::FETCH_COLUMN);

        $tables = array_values(array_filter($tables, fn ($t) => ! in_array($t, $this->skipTables, true)));
        $ordered = $this->orderTables($tables);

        $report = [];
        DB::connection('mysql')->statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($ordered as $table) {
                if (! DB::getSchemaBuilder()->hasTable($table)) {
                    $this->warn("Skip missing MySQL table: {$table}");
                    continue;
                }

                $rows = $sqlite->query("SELECT * FROM \"{$table}\"")->fetchAll();
                $srcCount = count($rows);
                $dstBefore = (int) DB::table($table)->count();

                if ($this->option('dry-run')) {
                    $report[] = [$table, $srcCount, $dstBefore, 'dry-run'];
                    continue;
                }

                if ($srcCount === 0) {
                    $report[] = [$table, 0, (int) DB::table($table)->count(), 'empty'];
                    continue;
                }

                DB::table($table)->delete();

                foreach (array_chunk($rows, 200) as $chunk) {
                    $normalized = array_map(fn (array $row) => $this->normalizeRow($table, $row), $chunk);
                    DB::table($table)->insert($normalized);
                }

                $dstAfter = (int) DB::table($table)->count();
                $ok = $dstAfter === $srcCount ? 'ok' : 'MISMATCH';
                $report[] = [$table, $srcCount, $dstAfter, $ok];
                $this->line(sprintf('%-32s sqlite=%-5d mysql=%-5d %s', $table, $srcCount, $dstAfter, $ok));
            }
        } finally {
            DB::connection('mysql')->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->newLine();
        $this->table(['table', 'sqlite', 'mysql', 'status'], $report);

        $bad = collect($report)->contains(fn ($r) => $r[3] === 'MISMATCH');
        if ($bad) {
            $this->error('Record count mismatches detected.');

            return self::FAILURE;
        }

        if (! $this->option('dry-run')) {
            $this->resetAutoIncrements($ordered);
        }

        $this->info('SQLite → MySQL transfer complete.');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $tables
     */
    protected function resetAutoIncrements(array $tables): void
    {
        foreach ($tables as $table) {
            if (! DB::getSchemaBuilder()->hasTable($table) || ! DB::getSchemaBuilder()->hasColumn($table, 'id')) {
                continue;
            }
            $max = (int) DB::table($table)->max('id');
            $next = max(1, $max + 1);
            DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = {$next}");
        }
        $this->info('AUTO_INCREMENT counters realigned to MAX(id)+1.');
    }

    /**
     * @param  list<string>  $tables
     * @return list<string>
     */
    protected function orderTables(array $tables): array
    {
        $ordered = [];
        foreach ($this->preferredOrder as $t) {
            if (in_array($t, $tables, true)) {
                $ordered[] = $t;
            }
        }
        $rest = array_values(array_diff($tables, $ordered));
        sort($rest);

        return array_merge($ordered, $rest);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function normalizeRow(string $table, array $row): array
    {
        foreach ($row as $key => $value) {
            if ($value === '') {
                // Keep empty strings for string cols; nulls stay null.
                continue;
            }
            // SQLite stores booleans as 0/1 integers — MySQL accepts that.
        }

        return $row;
    }
}
