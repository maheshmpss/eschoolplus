<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student documents (birth/caste/leaving certificates, photo, aadhaar, etc.),
 * normalised out of the god table's bl*Certf flags + file-path columns and the
 * legacy `student_master_documents` table (~2.7k rows) — Slice 2. One-to-many.
 * Stores a storage path; binary files migrate to the storage disk separately.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();

            $table->enum('document_type', [
                'birth_certificate', 'caste_certificate', 'leaving_certificate',
                'aadhaar', 'progress_card', 'photo', 'admission_form', 'other',
            ]);
            $table->string('file_path', 500)->nullable();
            $table->string('caption', 200)->nullable();
            $table->date('issued_on')->nullable();
            $table->boolean('is_verified')->default(false);

            $table->unsignedBigInteger('legacy_document_id')->nullable();

            $table->timestamps();

            $table->index(['school_id', 'student_id', 'document_type'], 'documents_student_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_documents');
    }
};
