<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_keyholder_tolerances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('outlet_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->time('manual_punch_time')->nullable();
            $table->foreignUuid('configured_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['outlet_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_keyholder_tolerances');
    }
};
