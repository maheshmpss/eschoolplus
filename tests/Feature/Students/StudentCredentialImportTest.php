<?php

declare(strict_types=1);

use App\Domain\Identity\Etl\StudentCredentialImporter;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentCredential;
use App\Support\Etl\Models\QuarantineRecord;
use App\Support\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function makeCredentialFixture(): void
{
    $schema = Schema::connection('legacy_fixture');
    $schema->dropIfExists('username_password_student');
    $schema->create('username_password_student', function (Blueprint $t) {
        $t->integer('id');
        $t->string('student_id')->nullable();
        $t->string('login_name')->nullable();
        $t->string('password')->nullable();
        $t->string('parent_password')->nullable();
        $t->string('txtYear')->nullable();
        $t->integer('password_change_flag')->nullable();
    });
}

beforeEach(function () {
    makeCredentialFixture();
    $this->schoolA = School::factory()->create(['legacy_school_code' => 1]);
    $this->schoolB = School::factory()->create(['legacy_school_code' => 2]);
    app(TenantContext::class)->spanAllTenants();

    // One unambiguous student (legacy id 100); a cross-school pair sharing id 300.
    $this->solo = Student::factory()->create(['school_id' => $this->schoolA->id, 'gr_number' => '1001', 'legacy_student_id' => 100]);
    Student::factory()->create(['school_id' => $this->schoolA->id, 'gr_number' => '3001', 'legacy_student_id' => 300]);
    Student::factory()->create(['school_id' => $this->schoolB->id, 'gr_number' => '3002', 'legacy_student_id' => 300]);

    DB::connection('legacy_fixture')->table('username_password_student')->insert([
        ['id' => 1, 'student_id' => '100', 'login_name' => 'stu100', 'password' => 'secret1', 'parent_password' => 'pcode1', 'txtYear' => '201819', 'password_change_flag' => 1],
        ['id' => 2, 'student_id' => '300', 'login_name' => 'stu300', 'password' => 'secret3', 'parent_password' => '', 'txtYear' => '', 'password_change_flag' => 1],   // ambiguous
        ['id' => 3, 'student_id' => '999', 'login_name' => 'stu999', 'password' => 'secret9', 'parent_password' => '', 'txtYear' => '', 'password_change_flag' => 1],   // no student
        ['id' => 4, 'student_id' => '', 'login_name' => 'blank', 'password' => '', 'parent_password' => '', 'txtYear' => '', 'password_change_flag' => 1],              // no student
    ]);
});

afterEach(function () {
    Schema::connection('legacy_fixture')->dropIfExists('username_password_student');
});

it('hashes the credential, forces reset, and never stores plaintext', function () {
    app(StudentCredentialImporter::class)->import('legacy_fixture', dryRun: false);

    $cred = StudentCredential::query()->where('student_id', $this->solo->id)->first();

    expect($cred)->not->toBeNull()
        ->and($cred->username)->toBe('stu100')
        ->and($cred->must_reset)->toBeTrue()
        ->and(Hash::check('secret1', $cred->password))->toBeTrue()       // hashed correctly
        ->and($cred->password)->not->toBe('secret1')                     // never plaintext
        ->and(Hash::check('pcode1', $cred->parent_password))->toBeTrue();
});

it('quarantines credentials with no student and cross-school-ambiguous ids (deny-direction)', function () {
    app(StudentCredentialImporter::class)->import('legacy_fixture', dryRun: false);

    $reasons = QuarantineRecord::query()
        ->where('run_key', StudentCredentialImporter::RUN_KEY)
        ->get()->groupBy('reason_code')->map->count();

    expect($reasons['credential_ambiguous_student'] ?? 0)->toBe(1)   // id 300 → 2 students
        ->and($reasons['credential_no_student'] ?? 0)->toBe(2);      // id 999 + blank
});

it('never writes plaintext into the quarantine payload', function () {
    app(StudentCredentialImporter::class)->import('legacy_fixture', dryRun: false);

    $payloads = QuarantineRecord::query()->where('run_key', StudentCredentialImporter::RUN_KEY)->pluck('payload');
    foreach ($payloads as $payload) {
        expect($payload)->not->toHaveKey('password')
            ->and($payload)->not->toHaveKey('parent_password');
    }
});

it('reconciles every credential row: loaded + quarantined = total', function () {
    $report = app(StudentCredentialImporter::class)->import('legacy_fixture', dryRun: false);

    expect($report['source_rows'])->toBe(4)
        ->and($report['loaded'])->toBe(1)
        ->and($report['quarantined'])->toBe(3)
        ->and($report['reconciles'])->toBeTrue();
});

it('dry-run writes nothing but reconciles', function () {
    $report = app(StudentCredentialImporter::class)->import('legacy_fixture', dryRun: true);

    expect($report['reconciles'])->toBeTrue()
        ->and(StudentCredential::query()->count())->toBe(0)
        ->and(QuarantineRecord::query()->where('run_key', StudentCredentialImporter::RUN_KEY)->count())->toBe(0);
});

it('is idempotent — a second load changes no counts', function () {
    app(StudentCredentialImporter::class)->import('legacy_fixture', dryRun: false);
    $first = StudentCredential::query()->count();
    app(StudentCredentialImporter::class)->import('legacy_fixture', dryRun: false);

    expect(StudentCredential::query()->count())->toBe($first)->toBe(1);
});
