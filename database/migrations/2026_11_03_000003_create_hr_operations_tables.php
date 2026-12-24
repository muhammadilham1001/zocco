<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->string('shift_code', 24);
            $table->boolean('warehouse_duty')->default(false);
            $table->string('notes')->nullable();
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'shift_code']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->string('request_type', 24)->default('off');
            $table->date('requested_date');
            $table->text('reason');
            $table->foreignUuid('replacement_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_exceptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->string('exception_type', 24);
            $table->string('evidence_path')->nullable();
            $table->text('reason');
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'work_date']);
        });

        Schema::create('maintenance_forms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('outlet_id', 255);
            $table->foreign('outlet_id')->references('id')->on('outlets')->restrictOnDelete();
            $table->foreignUuid('division_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('period_year');
            $table->string('item_name');
            $table->string('pic');
            $table->date('reported_at');
            $table->text('details');
            $table->string('progress', 24)->default('pending');
            $table->string('approval_status', 24)->default('pending')->index();
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('briefing_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('outlet_id', 255);
            $table->foreign('outlet_id')->references('id')->on('outlets')->restrictOnDelete();
            $table->foreignUuid('division_id')->constrained()->restrictOnDelete();
            $table->date('period_date');
            $table->text('point_brief');
            $table->text('leader_progress')->nullable();
            $table->string('approval_status', 24)->default('pending')->index();
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('spv_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->string('sulfat_hours', 32)->nullable();
            $table->string('heritage_hours', 32)->nullable();
            $table->string('mad_baker_hours', 32)->nullable();
            $table->string('elpico_hours', 32)->nullable();
            $table->text('daily_activity')->nullable();
            $table->boolean('is_off')->default(false);
            $table->foreignUuid('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'work_date']);
        });

        Schema::create('attendance_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('original_name');
            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedInteger('rows_total')->default(0);
            $table->foreignUuid('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('attendance_import_id')->nullable()->constrained('attendance_imports')->nullOnDelete();
            $table->date('work_date');
            $table->json('punches');
            $table->unsignedTinyInteger('finger_count')->default(0);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->decimal('work_hours', 5, 2, true)->default(0);
            $table->string('absence_status', 24)->default('present');
            $table->string('exception_type', 24)->nullable();
            $table->boolean('exception_confirmed')->default(false);
            $table->string('exception_evidence_path')->nullable();
            $table->foreignUuid('exception_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('makeup_minutes')->default(0);
            $table->unsignedBigInteger('penalty_amount')->default(0);
            $table->string('warning_suggestion', 8)->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'absence_status']);
        });

        Schema::create('warning_letters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->text('reason');
            $table->date('issued_at');
            $table->date('expires_at');
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedSmallInteger('work_days')->default(0);
            $table->unsignedBigInteger('daily_salary')->default(0);
            $table->unsignedSmallInteger('overtime_shifts')->default(0);
            $table->unsignedBigInteger('overtime_shift_rate')->default(0);
            $table->decimal('overtime_hours', 6, 2, true)->default(0);
            $table->unsignedBigInteger('bonus')->default(0);
            $table->unsignedSmallInteger('finger_violations')->default(0);
            $table->unsignedBigInteger('finger_deduction')->default(0);
            $table->unsignedSmallInteger('late_count')->default(0);
            $table->unsignedBigInteger('late_deduction')->default(0);
            $table->unsignedBigInteger('material_deduction')->default(0);
            $table->unsignedBigInteger('cash_advance')->default(0);
            $table->unsignedBigInteger('warning_deduction')->default(0);
            $table->unsignedTinyInteger('kpi_score')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('gross_total')->default(0);
            $table->unsignedBigInteger('deduction_total')->default(0);
            $table->unsignedBigInteger('net_total')->default(0);
            $table->string('status', 24)->default('draft')->index();
            $table->foreignUuid('generated_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'period_month', 'period_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payrolls');
        Schema::dropIfExists('warning_letters');
        Schema::dropIfExists('attendance_logs');
        Schema::dropIfExists('attendance_imports');
        Schema::dropIfExists('attendance_exceptions');
        Schema::dropIfExists('spv_schedules');
        Schema::dropIfExists('briefing_points');
        Schema::dropIfExists('maintenance_forms');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('staff_schedules');
    }
};
