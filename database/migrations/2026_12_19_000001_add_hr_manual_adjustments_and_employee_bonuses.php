<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'default_bonus')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->unsignedBigInteger('default_bonus')->default(0);
            });
        }

        if (! Schema::hasColumn('payrolls', 'bonus_manual')) {
            Schema::table('payrolls', function (Blueprint $table) {
                $table->boolean('bonus_manual')->default(false);
            });
        }
        DB::table('payrolls')->where('bonus', '>', 0)->update(['bonus_manual' => true]);

        if (! Schema::hasColumn('attendance_logs', 'manual_adjusted_at')) {
            Schema::table('attendance_logs', function (Blueprint $table) {
                $table->timestamp('manual_adjusted_at')->nullable();
            });
        }
        if (! Schema::hasColumn('attendance_logs', 'manual_adjusted_by')) {
            Schema::table('attendance_logs', function (Blueprint $table) {
                $table->foreignUuid('manual_adjusted_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('attendance_logs', 'manual_adjustment_reason')) {
            Schema::table('attendance_logs', function (Blueprint $table) {
                $table->text('manual_adjustment_reason')->nullable();
            });
        }

        if (! Schema::hasTable('employee_bonus_periods')) {
            Schema::create('employee_bonus_periods', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
                $table->unsignedTinyInteger('period_month');
                $table->unsignedSmallInteger('period_year');
                $table->unsignedBigInteger('amount');
                $table->foreignUuid('updated_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasIndex('employee_bonus_periods', 'employee_bonus_period_unique')) {
            Schema::table('employee_bonus_periods', function (Blueprint $table) {
                $table->unique(['employee_id', 'period_month', 'period_year'], 'employee_bonus_period_unique');
            });
        }

        if (! Schema::hasTable('attendance_log_adjustments')) {
            Schema::create('attendance_log_adjustments', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('attendance_log_id')->constrained('attendance_logs')->cascadeOnDelete();
                $table->foreignUuid('changed_by')->constrained('users')->restrictOnDelete();
                $table->text('reason');
                $table->json('before_values');
                $table->json('after_values');
                $table->timestamps();
                $table->index(['attendance_log_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_log_adjustments');
        Schema::dropIfExists('employee_bonus_periods');

        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manual_adjusted_by');
            $table->dropColumn(['manual_adjusted_at', 'manual_adjustment_reason']);
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn('bonus_manual');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('default_bonus');
        });
    }
};
