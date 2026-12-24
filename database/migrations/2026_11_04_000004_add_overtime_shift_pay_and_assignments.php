<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_schedules', function (Blueprint $table) {
            $table->string('overtime_shift_code', 24)->nullable();
            $table->foreignUuid('overtime_replacement_employee_id')->nullable()->constrained('employees')->nullOnDelete();
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->unsignedBigInteger('overtime_shift_pay')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn('overtime_shift_pay');
        });

        Schema::table('staff_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('overtime_replacement_employee_id');
            $table->dropColumn('overtime_shift_code');
        });
    }
};
