<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('staff_schedule_submissions', 'period_type')) {
            Schema::table('staff_schedule_submissions', function (Blueprint $table) {
                $table->string('period_type', 16)->default('monthly');
            });
        }

        if (! Schema::hasColumn('staff_schedule_submissions', 'period_start')) {
            Schema::table('staff_schedule_submissions', function (Blueprint $table) {
                $table->date('period_start')->nullable();
            });
        }

        if (! Schema::hasColumn('staff_schedule_submissions', 'period_end')) {
            Schema::table('staff_schedule_submissions', function (Blueprint $table) {
                $table->date('period_end')->nullable();
            });
        }

        DB::table('staff_schedule_submissions')
            ->whereNull('period_start')
            ->orderBy('id')
            ->chunkById(100, function ($submissions) {
                foreach ($submissions as $submission) {
                    $monthStart = Carbon::create((int) $submission->period_year, (int) $submission->period_month, 1);
                    DB::table('staff_schedule_submissions')
                        ->where('id', $submission->id)
                        ->update([
                            'period_start' => $monthStart->toDateString(),
                            'period_end' => $monthStart->copy()->endOfMonth()->toDateString(),
                        ]);
                }
            }, 'id');

        if (! Schema::hasIndex('staff_schedule_submissions', 'schedule_submissions_range_idx')) {
            Schema::table('staff_schedule_submissions', function (Blueprint $table) {
                $table->index(['period_start', 'period_end'], 'schedule_submissions_range_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('staff_schedule_submissions', 'schedule_submissions_range_idx')) {
            Schema::table('staff_schedule_submissions', function (Blueprint $table) {
                $table->dropIndex('schedule_submissions_range_idx');
            });
        }

        foreach (['period_end', 'period_start', 'period_type'] as $column) {
            if (Schema::hasColumn('staff_schedule_submissions', $column)) {
                Schema::table('staff_schedule_submissions', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
