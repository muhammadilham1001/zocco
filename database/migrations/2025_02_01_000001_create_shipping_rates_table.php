<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_rates', function (Blueprint $table) {
            $table->id();
            $table->string('area_name');            // Contoh: "Kota Malang", "Jawa Timur (Luar Kota)"
            $table->string('courier')->nullable();   // Contoh: JNE, J&T, Ambil di Outlet
            $table->decimal('cost', 12, 2);
            $table->string('estimated_days')->nullable(); // Contoh: "1-2 hari"
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_rates');
    }
};
