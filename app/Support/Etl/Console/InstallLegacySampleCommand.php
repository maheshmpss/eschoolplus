<?php

declare(strict_types=1);

namespace App\Support\Etl\Console;

use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Builds a small but representative legacy fixture in the `eschoolplus_legacy`
 * database via the writable `legacy_seed` connection (dev/test only — the app's
 * own `legacy` connection stays read-only).
 *
 * The fixture deliberately reproduces the dirt the Blueprint found — a varchar
 * tenancy key, plaintext passwords, per-year duplicate students, a latin1
 * column, a dated backup table, a PK-less table, and unparseable string dates —
 * so the data-quality profiler has real issues to surface.
 */
final class InstallLegacySampleCommand extends Command
{
    protected $signature = 'etl:install-legacy-sample {--connection=legacy_seed}';

    protected $description = 'Install the representative (dirty) legacy sample database for ETL profiling demos/tests';

    public function handle(): int
    {
        $db = DB::connection($this->option('connection'));

        $this->buildSchoolMaster($db);
        $this->buildUsers($db);
        $this->buildStudentMaster($db);
        $this->buildBackupTable($db);
        $this->buildOutstandingData($db);
        $this->buildUsersActivity($db);

        $this->info('Legacy sample installed into '.$db->getDatabaseName().'.');

        return self::SUCCESS;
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
