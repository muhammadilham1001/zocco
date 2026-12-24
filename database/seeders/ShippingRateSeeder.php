<?php

namespace Database\Seeders;

use App\Models\ShippingRate;
use Illuminate\Database\Seeder;

class ShippingRateSeeder extends Seeder
{
    public function run(): void
    {
        ShippingRate::insert([
            [
                'area_name' => 'Ambil di Outlet (Gratis Ongkir)',
                'courier' => 'Self Pickup',
                'cost' => 0,
                'estimated_days' => 'Hari yang sama',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'area_name' => 'Kota Malang',
                'courier' => 'JNE / J&T',
                'cost' => 10000,
                'estimated_days' => '1-2 hari',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'area_name' => 'Jawa Timur (Luar Kota Malang)',
                'courier' => 'JNE / J&T',
                'cost' => 20000,
                'estimated_days' => '2-3 hari',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'area_name' => 'Pulau Jawa (Luar Jawa Timur)',
                'courier' => 'JNE / J&T',
                'cost' => 25000,
                'estimated_days' => '3-5 hari',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'area_name' => 'Luar Pulau Jawa',
                'courier' => 'JNE / J&T',
                'cost' => 40000,
                'estimated_days' => '5-7 hari',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
