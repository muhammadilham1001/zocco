<?php

namespace Database\Seeders;

use App\Models\Division;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'ilahamh3@gmail.com'],
            [
                'name' => 'Administrator Zocco',
                'password' => Hash::make('admin123'),
                'role' => User::ROLE_ADMIN,
            ],
        );

        User::query()->firstOrCreate(
            ['email' => 'ilhmvfx@gmail.com'],
            [
                'name' => 'ilham',
                'password' => Hash::make('12345678'),
                'role' => User::ROLE_USER,
            ],
        );

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        foreach ([
            [
                'name' => 'Demo Leader Zocco',
                'email' => 'leader@zocco.test',
                'password' => 'leader123',
                'role' => User::ROLE_LEADER,
            ],
            [
                'name' => 'inge',
                'email' => 'spv@zocco.test',
                'password' => 'spv123',
                'role' => User::ROLE_SUPERVISOR,
            ],
            [
                'name' => 'aufa',
                'email' => 'spv2@zocco.test',
                'password' => 'spv123',
                'role' => User::ROLE_SUPERVISOR,
            ],
            [
                'name' => 'Manager Zocco',
                'email' => 'manager@zocco.test',
                'password' => 'manager123',
                'role' => User::ROLE_MANAGER,
            ],
        ] as $account) {
            User::query()->firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => Hash::make($account['password']),
                    'role' => $account['role'],
                ],
            );
        }

        foreach ([
            'spv@zocco.test' => ['ELPICO', 'MAD_BAKER'],
            'spv2@zocco.test' => ['SULFAT', 'HERITAGE'],
        ] as $email => $outletCodes) {
            $supervisor = User::query()->where('email', $email)->where('role', User::ROLE_SUPERVISOR)->first();
            if (! $supervisor || DB::table('spv_outlet_assignments')->where('user_id', $supervisor->id)->exists()) {
                continue;
            }

            foreach (Outlet::query()->whereIn('code', $outletCodes)->pluck('id') as $outletId) {
                DB::table('spv_outlet_assignments')->insert([
                    'user_id' => $supervisor->id,
                    'outlet_id' => $outletId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $leader = User::query()->where('email', 'leader@zocco.test')->first();
        $outlet = Outlet::query()->where('code', 'SULFAT')->first();
        $division = Division::query()->where('code', 'BAR')->first();
        if ($leader && $outlet && $division) {
            Employee::query()->firstOrCreate(
                ['user_id' => $leader->id],
                [
                    'outlet_id' => $outlet->id,
                    'division_id' => $division->id,
                    'employee_number' => 'LEADER-DEMO',
                    'full_name' => $leader->name,
                    'position' => 'Leader Divisi Barista',
                    'employment_status' => Employee::STATUS_CONTRACT,
                    'hired_at' => now()->subYear()->toDateString(),
                    'daily_base_salary' => 0,
                ],
            );
        }
    }
}
