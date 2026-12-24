<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Outlet;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        $zocco = Outlet::where('code', 'HERITAGE')->first();
        $madbaker = Outlet::where('code', 'MAD_BAKER')->first();

        $catCoffee = $zocco
            ? Category::where('outlet_id', $zocco->id)->where('name', 'Coffee')->first()
            : null;
        $catPastry = $zocco
            ? Category::where('outlet_id', $zocco->id)->where('name', 'Pastry')->first()
            : null;

        // Safety check
        if (! $zocco || ! $madbaker || ! $catCoffee || ! $catPastry) {
            echo "Error: Pastikan OutletSeeder dan CategorySeeder sudah dijalankan lebih dulu.\n";

            return;
        }

        // ==========================================================
        // --- DATA MENU UNTUK ZOCCO HERITAGE ---
        // ==========================================================
        Menu::updateOrCreate(
            ['outlet_id' => $zocco->id, 'name' => 'Espresso Hot'],
            [
                'category_id' => $catCoffee->id,
                'image_url' => 'uploads/menu/espresso.jpg',
                'description' => 'Single shot espresso dari Gayo Wine Bean.',
                'price' => 25000,
                'is_available' => 1,
            ],
        );

        Menu::updateOrCreate(
            ['outlet_id' => $zocco->id, 'name' => 'Cheese Croissant'],
            [
                'category_id' => $catPastry->id,
                'image_url' => 'uploads/menu/cheese_croissant.jpg',
                'description' => 'Croissant renyah dengan isian keju cheddar.',
                'price' => 32000,
                'is_available' => 1,
            ],
        );

        // ==========================================================
        // --- DATA MENU UNTUK MADBAKER ---
        // ==========================================================
        Menu::updateOrCreate(
            ['outlet_id' => $madbaker->id, 'name' => 'Madbaker Signature Blend'],
            [
                'category_id' => $catCoffee->id,
                'image_url' => 'uploads/menu/signature_coffee.jpg',
                'description' => 'Kopi signature Madbaker.',
                'price' => 40000,
                'is_available' => 1,
            ],
        );
    }
}
