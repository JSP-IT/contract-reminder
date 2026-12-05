<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('reference', 100)->nullable();
            $table->foreignId('partner_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('active')->index();
            $table->string('renewal_type', 20);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->unsignedSmallInteger('renewal_period_months')->nullable();
            $table->unsignedSmallInteger('notice_period')->nullable();
            $table->string('notice_unit', 10)->nullable();
            $table->date('notice_given_on')->nullable();
            $table->date('review_date')->nullable();
            // Days before a deadline on which reminders are sent, e.g. "90,30,7". Null uses the default from settings.
            $table->string('reminder_days', 100)->nullable();
            $table->string('notify_emails', 500)->nullable();
            $table->decimal('value_amount', 14, 2)->nullable();
            $table->string('value_currency', 3)->nullable();
            $table->string('value_period', 20)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_confidential')->default(false);
            // Calculated by the deadline calculator on save and every day, for sorting and filtering.
            $table->date('current_term_end')->nullable();
            $table->date('notice_deadline')->nullable();
            $table->date('next_deadline_on')->nullable()->index();
            $table->string('next_deadline_type', 20)->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contract_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->string('label', 150);
            // A web address or a location in another system, e.g. a file share path. Files are never uploaded.
            $table->string('location', 1000);
            $table->timestamps();
        });

        Schema::create('reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recipient', 255);
            $table->string('deadline_type', 20);
            $table->date('deadline_on');
            $table->unsignedSmallInteger('offset_days');
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(1);
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            // One reminder per contract, deadline, reminder day and recipient: prevents duplicate delivery even when
            // two scheduler runs overlap.
            $table->unique(['contract_id', 'deadline_type', 'deadline_on', 'offset_days', 'recipient'], 'reminder_deliveries_once');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('organization_name', 200)->nullable();
            $table->string('default_reminder_days', 100)->default('90,30,14,7,1');
            $table->boolean('email_reminders_enabled')->default(true);
            // Updated by every run of the reminder command, so that a scheduler that is not running can be noticed.
            $table->timestamp('last_reminder_run_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('reminder_deliveries');
        Schema::dropIfExists('contract_documents');
        Schema::dropIfExists('contracts');
    }
};
