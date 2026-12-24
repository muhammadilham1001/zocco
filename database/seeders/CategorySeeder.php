<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Outlet;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $zocco = Outlet::where('code', 'HERITAGE')->first();
        $madbaker = Outlet::where('code', 'MAD_BAKER')->first();

        // 2. Cek apakah outlet ditemukan untuk menghindari error "null"
        if ($zocco) {
            Category::updateOrCreate(
                ['outlet_id' => $zocco->id, 'name' => 'Coffee'],
            );
            Category::updateOrCreate(
                ['outlet_id' => $zocco->id, 'name' => 'Pastry'],
            );
        }

        if ($madbaker) {
            Category::updateOrCreate(
                ['outlet_id' => $madbaker->id, 'name' => 'Manual Brew'],
            );
            Category::updateOrCreate(
                ['outlet_id' => $madbaker->id, 'name' => 'Dessert'],
            );
        }
    }
}
