<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->unique();
            $table->uuid('user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            // Data penerima & alamat pengiriman
            $table->string('recipient_name');
            $table->string('recipient_phone');
            $table->text('shipping_address');
            $table->string('shipping_city');
            $table->string('shipping_province');
            $table->string('shipping_postal_code')->nullable();

            // Ongkos kirim
            $table->foreignId('shipping_rate_id')->nullable()->constrained('shipping_rates')->nullOnDelete();
            $table->string('shipping_area_name')->nullable(); // snapshot nama area saat order dibuat
            $table->decimal('shipping_cost', 12, 2)->default(0);

            // Total
            $table->decimal('subtotal', 12, 2);
            $table->decimal('total', 12, 2);

            // Pembayaran (transfer manual)
            $table->string('payment_method')->default('manual_transfer');
            $table->string('bank_destination_name')->nullable();   // Bank tujuan, contoh: BCA
            $table->string('bank_destination_number')->nullable(); // No rekening tujuan
            $table->string('bank_destination_holder')->nullable(); // Atas nama
            $table->string('payment_proof')->nullable();           // Path file bukti transfer
            $table->timestamp('paid_at')->nullable();

            // Status pesanan
            $table->enum('status', [
                'pending_payment',
                'waiting_confirmation',
                'paid',
                'processing',
                'shipped',
                'completed',
                'cancelled',
            ])->default('pending_payment');

            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
