<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'maintenance_forms',
        'briefing_points',
        'attendance_exceptions',
        'staff_schedule_submissions',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            if (! Schema::hasColumn($tableName, 'decision_note')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->text('decision_note')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            if (Schema::hasColumn($tableName, 'decision_note')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('decision_note');
                });
            }
        }
    }
};
