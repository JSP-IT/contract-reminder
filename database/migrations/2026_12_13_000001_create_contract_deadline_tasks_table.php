<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A contract's deadlines sent as tasks to another app of JSP-IT Business Suite (POST /api/suite/tasks), for example a
 * notice deadline as a one-off checklist in Business Checklists: one row per deadline (type and date) and app, with
 * the task's id, title and address there and its status as that app last told it (GET /api/suite/tasks?ids=).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_deadline_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->string('deadline_type', 20);
            $table->date('deadline_on');
            // The other app's id (e.g. business-checklists) and its name as it gave it.
            $table->string('app', 40);
            $table->string('app_name', 100);
            $table->string('task_id', 80);
            $table->string('task_title', 200);
            $table->string('task_url', 500)->nullable();
            // open, done or cancelled; null until the app has told it.
            $table->string('task_status', 20)->nullable();
            $table->timestamp('task_done_at')->nullable();
            // When the app was last asked; each task is asked at most once a minute.
            $table->timestamp('status_checked_at')->nullable();
            // A done task has finished the deadline here (a review date is then cleared), once.
            $table->boolean('done_applied')->default(false);
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
            $table->unique(['contract_id', 'deadline_type', 'deadline_on', 'app'], 'contract_deadline_tasks_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_deadline_tasks');
    }
};
