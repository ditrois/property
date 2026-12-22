<?php

namespace App\Support;

use Illuminate\Database\Connection;

class SqliteReadiness
{
    /** Official WAL-reset fix, including the two maintained backport branches. */
    public static function hasWalResetFix(string $version): bool
    {
        return version_compare($version, '3.51.3', '>=')
            || (version_compare($version, '3.50.7', '>=') && version_compare($version, '3.51.0', '<'))
            || (version_compare($version, '3.44.6', '>=') && version_compare($version, '3.45.0', '<'));
    }

    /** No data repair, checkpoint, schema migration, or external requests. */
    public function inspect(Connection $connection, bool $integrity = false): array
    {
        if ($connection->getDriverName() !== 'sqlite') {
            return ['sqlite_connection' => false];
        }

        $version = $connection->scalar('select sqlite_version()');
        $path = realpath($connection->getDatabaseName());
        $public = realpath(public_path());
        $checks = [
            'php_8_4_or_newer' => PHP_VERSION_ID >= 80400,
            'sqlite_wal_reset_fix' => self::hasWalResetFix($version),
            'persistent_file' => $path !== false && is_file($path),
            'outside_public_directory' => $path !== false && $public !== false
                && ! str_starts_with($path, $public.DIRECTORY_SEPARATOR),
            'no_world_file_access' => $path !== false && (fileperms($path) & 0007) === 0,
            'wal' => strtolower((string) $connection->scalar('PRAGMA journal_mode')) === 'wal',
            'foreign_keys' => (int) $connection->scalar('PRAGMA foreign_keys') === 1,
            'busy_timeout_at_least_5000ms' => (int) $connection->scalar('PRAGMA busy_timeout') >= 5000,
            'synchronous_full_or_extra' => in_array((int) $connection->scalar('PRAGMA synchronous'), [2, 3], true),
            'immediate_transactions' => strtoupper((string) $connection->getConfig('transaction_mode')) === 'IMMEDIATE',
        ];

        if ($integrity) {
            $checks['integrity_check'] = array_map(fn ($row) => $row->integrity_check,
                $connection->select('PRAGMA integrity_check')) === ['ok'];
            $checks['foreign_key_check'] = $connection->select('PRAGMA foreign_key_check') === [];
        }

        return $checks;
    }
}
