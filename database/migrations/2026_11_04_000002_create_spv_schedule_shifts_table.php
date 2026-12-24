<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const OUTLET_FIELDS = [
        'SULFAT' => 'sulfat_hours',
        'HERITAGE' => 'heritage_hours',
        'MAD_BAKER' => 'mad_baker_hours',
        'ELPICO' => 'elpico_hours',
    ];

    public function up(): void
    {
        Schema::create('spv_schedule_shifts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('schedule_id')->constrained('spv_schedules')->cascadeOnDelete();
            $table->string('outlet_id', 255);
            $table->foreign('outlet_id')->references('id')->on('outlets')->restrictOnDelete();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_off')->default(false);
            $table->timestamps();
            $table->unique(['schedule_id', 'outlet_id']);
        });

        $outletIds = DB::table('outlets')->pluck('id', 'code');
        foreach (DB::table('spv_schedules')->get() as $schedule) {
            foreach (self::OUTLET_FIELDS as $code => $field) {
                $hours = $schedule->{$field};
                $outletId = $outletIds->get($code);
                if (! $hours || ! $outletId) {
                    continue;
                }

                $isOff = strtoupper(trim($hours)) === 'OFF';
                preg_match('/^(\d{1,2})[.:](\d{2})\s*-\s*(\d{1,2})[.:](\d{2})$/', $hours, $matches);

                DB::table('spv_schedule_shifts')->insert([
                    'id' => (string) Str::uuid(),
                    'schedule_id' => $schedule->id,
                    'outlet_id' => $outletId,
                    'start_time' => ! $isOff && $matches ? sprintf('%02d:%02d:00', $matches[1], $matches[2]) : null,
                    'end_time' => ! $isOff && $matches ? sprintf('%02d:%02d:00', $matches[3], $matches[4]) : null,
                    'is_off' => $isOff,
                    'created_at' => $schedule->created_at ?? now(),
                    'updated_at' => $schedule->updated_at ?? now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('spv_schedule_shifts');
    }
};
