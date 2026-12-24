<?php

namespace Database\Seeders;

use App\Models\Outlet;
use Illuminate\Database\Seeder;

class OutletSeeder extends Seeder
{
    public function run(): void
    {
        $outlets = [
            [
                'code' => 'SULFAT',
                'name' => 'Zocco Coffee Roastery',
                'aliases' => ['Zocco Sulfat'],
                'city' => 'Jl. Sulfat No.10, Purwantoro, Kec. Blimbing, Kota Malang.',
                'email' => 'sulfat@zocco.com',
            ],
            [
                'code' => 'HERITAGE',
                'name' => 'Zocco Heritage',
                'aliases' => [],
                'city' => 'Jl. Jaksa Agung Suprapto No. 34, Klojen, Kota Malang.',
                'email' => 'heritage@zocco.com',
            ],
            [
                'code' => 'MAD_BAKER',
                'name' => 'Mad Baker',
                'aliases' => ['Madbaker'],
                'city' => 'Jl. Perumahan Bukit Cemara Tidar, Karangbesuki, Kecamatan Sukun, Kota Malang.',
                'email' => 'madbaker@zocco.com',
            ],
            [
                'code' => 'ELPICO',
                'name' => 'Elpico',
                'aliases' => ['Zocco Elpico'],
                'city' => 'Jl. Villa Puncak Tidar, Lowokwaru, Kota Malang.',
                'email' => 'elpico@zocco.com',
            ],
        ];

        foreach ($outlets as $attributes) {
            $outlet = Outlet::query()->where('code', $attributes['code'])->first()
                ?? Outlet::query()->where('name', $attributes['name'])->first()
                ?? Outlet::query()->whereIn('name', $attributes['aliases'])->first();

            if (! $outlet) {
                $outlet = new Outlet([
                    'city' => $attributes['city'],
                    'email' => $attributes['email'],
                ]);
            }

            $outlet->code = $attributes['code'];
            $outlet->name = $attributes['name'];
            $outlet->save();
        }
    }
}
