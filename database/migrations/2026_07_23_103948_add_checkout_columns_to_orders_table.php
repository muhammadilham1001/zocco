<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Kolom alamat tujuan & ongkir
            $table->unsignedBigInteger('destination_city_id')->nullable()->after('shipping_postal_code');
            $table->string('destination_city_name')->nullable()->after('destination_city_id');
            $table->string('courier')->nullable()->after('shipping_area_name');
            $table->string('courier_service')->nullable()->after('courier');

            // Flag auto payment & Midtrans
            $table->boolean('is_auto_payment')->default(false)->after('payment_method');
            $table->string('snap_token')->nullable()->after('payment_proof');
            $table->string('payment_type')->nullable()->after('snap_token');
            $table->string('transaction_id')->nullable()->after('payment_type');
            $table->string('va_bank')->nullable()->after('transaction_id');
            $table->string('va_number')->nullable()->after('va_bank');
            $table->string('qr_code_url')->nullable()->after('va_number');
            $table->timestamp('payment_expired_at')->nullable()->after('qr_code_url');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'destination_city_id',
                'destination_city_name',
                'courier',
                'courier_service',
                'is_auto_payment',
                'snap_token',
                'payment_type',
                'transaction_id',
                'va_bank',
                'va_number',
                'qr_code_url',
                'payment_expired_at',
            ]);
        });
    }
};

