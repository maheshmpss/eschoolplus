<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per notification send, across every channel (mail/sms/fcm/database).
 * Records delivery status so the dispatcher captures outcomes (invariant: every
 * send is queued with delivery-status capture). The `database` channel doubles
 * as the in-app inbox — its rows are what a user sees in their notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_dispatches', function (Blueprint $table): void {
            $table->id();

            $table->string('channel', 16)->comment('mail | sms | fcm | database');
            $table->string('recipient')->comment('email / phone / device token / user id');

            $table->string('template', 100)->nullable();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->json('data')->nullable();

            $table->string('status', 16)->default('queued')->comment('queued | sent | failed | read');
            $table->string('provider_message_id')->nullable();
            $table->text('error')->nullable();

            // Optional link to the addressee model (e.g. a User) for the inbox.
            $table->nullableMorphs('notifiable');

            $table->foreignId('school_id')->nullable()->constrained('schools')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();

            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['channel', 'status']);
            $table->index(['recipient']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_dispatches');
    }
};
