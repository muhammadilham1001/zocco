<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('staff_schedules')
            ->whereIn('shift_code', ['1K', '1K_PIKET'])
            ->update(['shift_code' => '1', 'warehouse_duty' => false]);

        DB::table('staff_schedules')
            ->where('shift_code', '2K')
            ->update(['shift_code' => '2']);

        DB::table('staff_schedules')
            ->whereIn('overtime_shift_code', ['1K', '1K_PIKET'])
            ->update(['overtime_shift_code' => '1']);

        DB::table('staff_schedules')
            ->where('overtime_shift_code', '2K')
            ->update(['overtime_shift_code' => '2']);
    }

    public function down(): void
    {
        // Legacy shift labels cannot be restored without changing valid shift 1/2 assignments.
    }
};
