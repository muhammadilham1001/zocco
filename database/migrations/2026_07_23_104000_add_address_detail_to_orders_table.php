<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_district')->nullable()->after('shipping_city');
            $table->string('shipping_subdistrict')->nullable()->after('shipping_district');
            $table->string('shipping_village')->nullable()->after('shipping_subdistrict');
            $table->unsignedBigInteger('destination_district_id')->nullable()->after('destination_city_name');
            $table->unsignedBigInteger('destination_subdistrict_id')->nullable()->after('destination_district_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'shipping_district',
                'shipping_subdistrict',
                'shipping_village',
                'destination_district_id',
                'destination_subdistrict_id',
            ]);
        });
    }
};

