<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The staff HR profile, split 1:1 from `users` (dictionary §5b) so the auth
 * identity stays lean. Holds employment attributes for internal/teaching staff;
 * ecomm/external users have no staff profile.
 *
 * PII note: `aadhar_no` / `pan_no` are sensitive (Open-Q7) — carried for parity
 * but flagged for encryption-at-rest + retention review before any exposure.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations')->nullOnDelete();
            $table->string('staff_type', 30)->nullable()->comment('Teaching | Non-Teaching');
            $table->string('qualification', 100)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('residence_phone', 20)->nullable();
            $table->string('father_phone', 20)->nullable();
            $table->string('aadhar_no', 20)->nullable()->comment('PII — encrypt-at-rest pending Open-Q7');
            $table->string('pan_no', 20)->nullable()->comment('PII — encrypt-at-rest pending Open-Q7');
            $table->date('date_of_birth')->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->string('caste', 30)->nullable();
            $table->string('sub_caste', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_profiles');
    }
};
