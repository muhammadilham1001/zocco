<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->onDelete('cascade');
            $table->string('product_type');   // 'bean' | 'merch'
            $table->unsignedBigInteger('product_id');
            $table->string('product_name');   // snapshot nama produk saat order dibuat
            $table->string('product_image')->nullable();
            $table->decimal('price', 12, 2);  // snapshot harga satuan saat order dibuat
            $table->unsignedInteger('quantity');
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
