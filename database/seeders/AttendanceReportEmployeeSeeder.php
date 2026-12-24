<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Seeder;

class AttendanceReportEmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $staff = [
            '1' => ['name' => 'fahmy putra', 'position' => 'manager'],
            '2' => ['name' => 'aufa', 'position' => 'spv'],
            '3' => ['name' => 'wahyu'],
            '4' => ['name' => 'aan'],
            '5' => ['name' => 'elang'],
            '6' => ['name' => 'daniel'],
            '10' => ['name' => 'rizky'],
            '11' => ['name' => 'yusuf'],
            '12' => ['name' => 'fikri'],
            '13' => ['name' => 'clau', 'position' => 'purchasing'],
            '14' => ['name' => 'akhdan'],
            '16' => ['name' => 'dwi'],
            '17' => ['name' => 'ifan'],
            '20' => ['name' => 'umar'],
            '22' => ['name' => 'fira'],
            '30' => ['name' => 'ataya'],
            '31' => ['name' => 'ajeng'],
            '33' => ['name' => 'insan'],
        ];

        foreach ($staff as $reportNumber => $details) {
            $employee = Employee::query()
                ->whereRaw('LOWER(full_name) = ?', [$details['name']])
                ->first();

            if ($employee) {
                if (isset($details['position'])) {
                    $employee->update(['position' => $details['position']]);
                }

                continue;
            }

            Employee::query()->create([
                'employee_number' => $reportNumber,
                'full_name' => $details['name'],
                'position' => $details['position'] ?? null,
                'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
                'daily_base_salary' => 0,
            ]);
        }
    }
}
