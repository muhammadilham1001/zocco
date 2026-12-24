<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spv_outlet_assignments', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('outlet_id', 255);
            $table->foreign('outlet_id')->references('id')->on('outlets')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['user_id', 'outlet_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spv_outlet_assignments');
    }
};
