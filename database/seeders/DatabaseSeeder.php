<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            User::query()->firstOrCreate(
                ['email' => 'test@example.com'],
                [
                    'name' => 'Test User',
                    'password' => 'password',
                ],
            );

            $this->call([
                OutletSeeder::class,
                DivisionSeeder::class,
                CategorySeeder::class,
                MenuSeeder::class,
                ProductSeeder::class,
                UserSeeder::class,
                AttendanceReportEmployeeSeeder::class,
            ]);
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
}
