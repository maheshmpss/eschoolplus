<?php

declare(strict_types=1);

namespace App\Support\Etl\Console;

use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Builds a small but representative legacy fixture in a SEPARATE, throwaway
 * schema (default `eschoolplus_legacy_fixture`) via the writable
 * `legacy_fixture` connection (dev/test only — the app's own `legacy`
 * connection stays read-only and points at the real legacy dump).
 *
 * SAFETY (FU-1): this command issues DROP TABLE, so it refuses to run unless its
 * target schema name ends in `_fixture`. That hard-stop makes it impossible to
 * drop tables in the authoritative legacy database, which it must never touch.
 *
 * The fixture deliberately reproduces the dirt the Blueprint found — a varchar
 * tenancy key, plaintext passwords, per-year duplicate students, a latin1
 * column, a dated backup table, a PK-less table, and unparseable string dates —
 * so the data-quality profiler has real issues to surface.
 */
final class InstallLegacySampleCommand extends Command
{
    protected $signature = 'etl:install-legacy-sample {--connection=legacy_fixture}';

    protected $description = 'Install the representative (dirty) legacy sample database into a throwaway *_fixture schema for ETL profiling demos/tests';

    public function handle(): int
    {
        $connection = (string) $this->option('connection');

        $schema = (string) Config::get("database.connections.{$connection}.database");

        // Hard stop: never let the fixture installer (which DROPs tables) run
        // against anything but a dedicated throwaway schema. This is the FU-1
        // guard that protects the real legacy dump.
        if (! str_ends_with($schema, '_fixture')) {
            $this->error(
                "Refusing to run: connection '{$connection}' targets schema '{$schema}', ".
                "whose name does not end in '_fixture'. The fixture installer issues DROP TABLE ".
                'and must only ever touch a throwaway *_fixture schema.'
            );

            return self::FAILURE;
        }

        if (! $this->ensureSchemaExists($connection, $schema)) {
            return self::FAILURE;
        }

        $db = DB::connection($connection);

        $this->buildSchoolMaster($db);
        $this->buildUsers($db);
        $this->buildStudentMaster($db);
        $this->buildBackupTable($db);
        $this->buildOutstandingData($db);
        $this->buildUsersActivity($db);

        $this->info('Legacy sample installed into '.$db->getDatabaseName().'.');

        return self::SUCCESS;
    }

    /**
     * Make sure the throwaway fixture schema exists, creating it if the seed
     * user is privileged enough. If the schema is already present we proceed; if
     * it is missing and cannot be created, we stop with the exact remediation a
     * DBA needs (the seed user often holds rights only on pre-created schemas).
     */
    private function ensureSchemaExists(string $connection, string $schema): bool
    {
        $serverConnection = $connection.'__server';

        // A copy of the connection config with no database selected, so we can
        // issue CREATE DATABASE / check existence at the server level.
        Config::set(
            "database.connections.{$serverConnection}",
            ['database' => null] + (array) Config::get("database.connections.{$connection}")
        );

        try {
            $server = DB::connection($serverConnection);

            $exists = $server->selectOne(
                'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
                [$schema]
            ) !== null;

            if (! $exists) {
                $server->statement(
                    "CREATE DATABASE IF NOT EXISTS `{$schema}` ".
                    'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
                );
                $this->info("Created throwaway fixture schema `{$schema}`.");
            }

            return true;
        } catch (\Throwable $e) {
            $this->error(
                "Fixture schema `{$schema}` is missing and could not be created: {$e->getMessage()}\n".
                "Ask a DBA to provision it once (the seed user lacks CREATE DATABASE):\n".
                "  CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n".
                "  GRANT ALL PRIVILEGES ON `{$schema}`.* TO '<seed_user>'@'<host>';"
            );

            return false;
        } finally {
            DB::purge($serverConnection);
            Config::offsetUnset("database.connections.{$serverConnection}");
        }
    }

    private function buildSchoolMaster(ConnectionInterface $db): void
    {
        $db->statement('DROP TABLE IF EXISTS school_master');
        $db->statement(
            'CREATE TABLE school_master (
                school_master_id INT AUTO_INCREMENT PRIMARY KEY,
                numSchoolCode INT NOT NULL,
                txtSchoolName VARCHAR(300),
                txtYear VARCHAR(100)
            ) ENGINE=InnoDB DEFAULT CHARSET=latin1'
        );
        $db->table('school_master')->insert([
            ['numSchoolCode' => 101, 'txtSchoolName' => 'Gurukul International School', 'txtYear' => '201819'],
            ['numSchoolCode' => 102, 'txtSchoolName' => 'St. Marys High School', 'txtYear' => '201819'],
        ]);
    }

    private function buildUsers(ConnectionInterface $db): void
    {
        $db->statement('DROP TABLE IF EXISTS users');
        $db->statement(
            'CREATE TABLE users (
                user_id INT AUTO_INCREMENT PRIMARY KEY,
                fullname VARCHAR(100),
                email VARCHAR(60),
                password VARCHAR(100),
                password_text VARCHAR(100),
                numSchoolCode VARCHAR(100),
                account_status INT
            ) ENGINE=InnoDB DEFAULT CHARSET=latin1'
        );
        $db->table('users')->insert([
            // numSchoolCode 101/102 resolve; 999 is an orphan (no such school).
            ['fullname' => 'Asha Rao', 'email' => 'asha@example.com', 'password' => '$2y$10$abc', 'password_text' => 'secret1', 'numSchoolCode' => '101', 'account_status' => 1],
            ['fullname' => 'Vikram Sen', 'email' => 'vikram@example.com', 'password' => '$2y$10$def', 'password_text' => 'secret2', 'numSchoolCode' => '102', 'account_status' => 1],
            ['fullname' => 'Orphan User', 'email' => 'orphan@example.com', 'password' => '$2y$10$ghi', 'password_text' => 'secret3', 'numSchoolCode' => '999', 'account_status' => 1],
        ]);
    }

    private function buildStudentMaster(ConnectionInterface $db): void
    {
        $db->statement('DROP TABLE IF EXISTS student_master');
        $db->statement(
            'CREATE TABLE student_master (
                student_master_id INT AUTO_INCREMENT PRIMARY KEY,
                grno VARCHAR(50),
                txtStudentName VARCHAR(200) CHARACTER SET latin1,
                txtYear VARCHAR(7),
                numSchoolCode INT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $db->table('student_master')->insert([
            // grno 1001 duplicated across two years (D-3 per-year duplication).
            ['grno' => '1001', 'txtStudentName' => 'Ravi Kumar', 'txtYear' => '201819', 'numSchoolCode' => 101],
            ['grno' => '1001', 'txtStudentName' => 'Ravi Kumar', 'txtYear' => '201920', 'numSchoolCode' => 101],
            ['grno' => '1002', 'txtStudentName' => 'Sunita Devi', 'txtYear' => '201819', 'numSchoolCode' => 101],
        ]);
    }

    private function buildBackupTable(ConnectionInterface $db): void
    {
        $db->statement('DROP TABLE IF EXISTS student_master_30_06_2023');
        $db->statement(
            'CREATE TABLE student_master_30_06_2023 (
                id INT AUTO_INCREMENT PRIMARY KEY,
                grno VARCHAR(50)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $db->table('student_master_30_06_2023')->insert([['grno' => '1001']]);
    }

    private function buildOutstandingData(ConnectionInterface $db): void
    {
        $db->statement('DROP TABLE IF EXISTS outstanding_data');
        // Intentionally PK-less (the legacy outstanding_data is too).
        $db->statement(
            'CREATE TABLE outstanding_data (
                grno VARCHAR(50),
                amount DECIMAL(10,2)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $db->table('outstanding_data')->insert([
            ['grno' => '1001', 'amount' => 1500.00],
            ['grno' => '1002', 'amount' => 0.00],
        ]);
    }

    private function buildUsersActivity(ConnectionInterface $db): void
    {
        $db->statement('DROP TABLE IF EXISTS users_activity');
        $db->statement(
            'CREATE TABLE users_activity (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT,
                created_at VARCHAR(200)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $db->table('users_activity')->insert([
            ['user_id' => 1, 'created_at' => '2021-06-01 10:00:00'],
            ['user_id' => 1, 'created_at' => '01-06-2021'],
            // Unparseable string dates (F6).
            ['user_id' => 2, 'created_at' => 'not a date'],
            ['user_id' => 2, 'created_at' => '2021-13-45'],
        ]);
    }
}
