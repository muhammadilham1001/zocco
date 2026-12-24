<?php

namespace Database\Seeders;

use App\Models\Division;
use Illuminate\Database\Seeder;

class DivisionSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['code' => 'BAR', 'name' => 'Barista'],
            ['code' => 'BAKERY', 'name' => 'Bakery'],
            ['code' => 'CS', 'name' => 'Server / Kasir'],
            ['code' => 'KITCHEN', 'name' => 'Kitchen'],
        ] as $division) {
            Division::updateOrCreate(
                ['code' => $division['code']],
                ['name' => $division['name'], 'is_active' => true],
            );
        }
    }
}
