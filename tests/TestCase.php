<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Only these MySQL database names may run RefreshDatabase / migrate:fresh. */
    protected array $allowedMysqlTestDatabases = [
        'icy_popps_erp_test',
    ];

    /**
     * Fail closed: never allow destructive test lifecycle against the live app DB.
     */
    protected function beforeRefreshingDatabase()
    {
        if (config('database.default') !== 'mysql') {
            return;
        }

        $database = (string) config('database.connections.mysql.database');
        if ($database === '' || ! in_array($database, $this->allowedMysqlTestDatabases, true)) {
            throw new \RuntimeException(
                "Refusing destructive test lifecycle against MySQL database [{$database}]. ".
                'Allowed: '.implode(', ', $this->allowedMysqlTestDatabases).'. '.
                'Use phpunit.mysql.xml + restricted user (icy_erp_test) against icy_popps_erp_test only.'
            );
        }

        // Extra identity check via the live connection once bootstrapped.
        try {
            $actual = \Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db');
            $actualName = (string) ($actual->db ?? '');
            if ($actualName !== '' && $actualName !== $database) {
                throw new \RuntimeException(
                    "Connected database [{$actualName}] does not match configured [{$database}]."
                );
            }
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Connection may not be open yet; config allowlist above still applies.
        }
    }
}
