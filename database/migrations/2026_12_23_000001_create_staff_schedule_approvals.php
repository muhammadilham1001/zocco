<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_schedule_submissions')) {
            Schema::create('staff_schedule_submissions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('outlet_id', 255);
                $table->foreign('outlet_id')->references('id')->on('outlets')->restrictOnDelete();
                $table->foreignUuid('division_id')->constrained()->restrictOnDelete();
                $table->unsignedTinyInteger('period_month');
                $table->unsignedSmallInteger('period_year');
                $table->string('status', 24)->default('pending')->index('schedule_submissions_status_idx');
                $table->foreignUuid('submitted_by')->constrained('users')->restrictOnDelete();
                $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->index(['outlet_id', 'period_year', 'period_month'], 'schedule_submissions_outlet_period_idx');
            });
        }

        if (! Schema::hasIndex('staff_schedule_submissions', 'schedule_submissions_status_idx')) {
            Schema::table('staff_schedule_submissions', function (Blueprint $table) {
                $table->index('status', 'schedule_submissions_status_idx');
            });
        }
        if (! Schema::hasIndex('staff_schedule_submissions', 'schedule_submissions_outlet_period_idx')) {
            Schema::table('staff_schedule_submissions', function (Blueprint $table) {
                $table->index(['outlet_id', 'period_year', 'period_month'], 'schedule_submissions_outlet_period_idx');
            });
        }

        if (! Schema::hasColumn('staff_schedules', 'approval_status')) {
            Schema::table('staff_schedules', function (Blueprint $table) {
                $table->string('approval_status', 24)->default('approved');
            });
        }
        if (! Schema::hasIndex('staff_schedules', 'staff_schedules_approval_status_index')) {
            Schema::table('staff_schedules', function (Blueprint $table) {
                $table->index('approval_status', 'staff_schedules_approval_status_index');
            });
        }
        if (! Schema::hasColumn('staff_schedules', 'submission_id')) {
            Schema::table('staff_schedules', function (Blueprint $table) {
                $table->uuid('submission_id')->nullable();
            });
        }
        $scheduleForeignKeys = collect(Schema::getForeignKeys('staff_schedules'));
        if (! $scheduleForeignKeys->contains('name', 'staff_schedules_submission_id_foreign')) {
            Schema::table('staff_schedules', function (Blueprint $table) {
                $table->foreign('submission_id', 'staff_schedules_submission_id_foreign')
                    ->references('id')
                    ->on('staff_schedule_submissions')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasTable('staff_schedule_submission_items')) {
            Schema::create('staff_schedule_submission_items', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('submission_id')->constrained('staff_schedule_submissions')->cascadeOnDelete();
                $table->foreignUuid('schedule_id')->nullable()->constrained('staff_schedules')->nullOnDelete();
                $table->foreignUuid('employee_id')->constrained()->restrictOnDelete();
                $table->date('work_date');
                $table->string('shift_code', 24);
                $table->unsignedTinyInteger('cashier_count')->nullable();
                $table->boolean('warehouse_duty')->default(false);
                $table->string('notes')->nullable();
                $table->timestamps();
                $table->index(['submission_id', 'work_date'], 'schedule_submission_items_period_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_schedule_submission_items');
        if (Schema::hasColumn('staff_schedules', 'submission_id')) {
            Schema::table('staff_schedules', function (Blueprint $table) {
                $table->dropForeign('staff_schedules_submission_id_foreign');
                $table->dropColumn('submission_id');
            });
        }
        if (Schema::hasColumn('staff_schedules', 'approval_status')) {
            Schema::table('staff_schedules', function (Blueprint $table) {
                $table->dropIndex('staff_schedules_approval_status_index');
                $table->dropColumn('approval_status');
            });
        }
        Schema::dropIfExists('staff_schedule_submissions');
    }
};
