<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_dashboard_shows_attendance_for_assigned_outlets_only(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        [$assignedOutlet, $otherOutlet, $division] = $this->createWorkplaces();
        $this->assignSupervisorOutlet($supervisor, $assignedOutlet);

        $assignedEmployee = $this->createEmployee($assignedOutlet, $division, 'Assigned Crew');
        $otherEmployee = $this->createEmployee($otherOutlet, $division, 'Other Crew');
        $this->createAttendanceLog($assignedEmployee, 'present', 0, now()->toDateString());
        $this->createAttendanceLog($assignedEmployee, 'present', 12, now()->subDay()->toDateString());
        $this->createAttendanceLog($assignedEmployee, 'forgot_finger', 0, now()->subDays(2)->toDateString());
        $this->createAttendanceLog($otherEmployee, 'present', 0, now()->toDateString());

        $response = $this->actingAs($supervisor)->get(route('supervisor.dashboard'));

        $response->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('data-theme-icon="sun"', false)
            ->assertSee('operations-theme.css')
            ->assertSee('Tepat waktu')
            ->assertSee('Finger tidak lengkap')
            ->assertSee('Staf yang sama sekali tidak muncul di file fingerprint tidak otomatis dihitung sebagai absen.')
            ->assertSee('data: [1,1,1]', false)
            ->assertDontSee('Other Crew');
    }

    public function test_supervisor_can_filter_dashboard_attendance_by_month(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        [$outlet, , $division] = $this->createWorkplaces();
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = $this->createEmployee($outlet, $division, 'Monthly Filter Crew');
        $this->createAttendanceLog($employee, 'present', 0, '2026-10-04');
        $this->createAttendanceLog($employee, 'present', 12, '2026-10-05');
        $this->createAttendanceLog($employee, 'forgot_finger', 0, '2026-10-06');
        $this->createAttendanceLog($employee, 'present', 0, '2026-09-30');

        $this->actingAs($supervisor)
            ->get(route('supervisor.dashboard', ['dashboard_month' => '2026-10']))
            ->assertOk()
            ->assertSee('dashboard_month')
            ->assertSee('value="2026-10"', false)
            ->assertSee('Ringkasan Presensi · Oktober 2026')
            ->assertSee('data: [1,1,1]', false)
            ->assertDontSee('data: [2,1,1]', false);
    }

    public function test_supervisor_dashboard_shows_monthly_reservations_for_assigned_outlets_only(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        [$assignedOutlet, $otherOutlet] = $this->createWorkplaces();
        $this->assignSupervisorOutlet($supervisor, $assignedOutlet);
        $customer = User::factory()->create();

        foreach ([
            [$assignedOutlet, '2026-03-05'],
            [$assignedOutlet, '2026-03-18'],
            [$otherOutlet, '2026-03-12'],
            [$assignedOutlet, '2025-03-12'],
        ] as [$outlet, $date]) {
            DB::table('reservations')->insert([
                'user_id' => $customer->id,
                'outlet_id' => $outlet->id,
                'customer_name' => 'Reservation Customer',
                'phone_number' => '08123456789',
                'reservation_date' => $date,
                'reservation_time' => '18:00:00',
                'guests' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($supervisor)
            ->get(route('supervisor.dashboard', ['dashboard_month' => '2026-03']))
            ->assertOk()
            ->assertSee('Grafik Reservasi Bulanan')
            ->assertSee('Jumlah reservasi pada outlet yang ditugaskan kepada Anda · 2026')
            ->assertSee('data: [0,0,2,0,0,0,0,0,0,0,0,0]', false);
    }

    public function test_manager_dashboard_charts_paid_bean_sales_and_excludes_unpaid_orders(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $buyer = User::factory()->create();
        $paidOrder = $this->createOrder($buyer, 'paid', now());
        $unpaidOrder = $this->createOrder($buyer, 'pending_payment', null);

        $this->createOrderItem($paidOrder, 'bean', 'Arabica Gayo', 3, 240_000);
        $this->createOrderItem($paidOrder, 'merch', 'Kaos Zocco', 1, 100_000);
        $this->createOrderItem($unpaidOrder, 'bean', 'Robusta Toraja', 2, 160_000);

        $response = $this->actingAs($manager)->get(route('manager.dashboard'));

        $response->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('Penjualan Beans')
            ->assertSee('Omzet beans per bulan')
            ->assertSee('Arabica Gayo')
            ->assertSee('[0,0,0,0,0,240000]', false)
            ->assertSee('[3]', false)
            ->assertDontSee('Robusta Toraja');
    }

    public function test_manager_dashboard_shows_attendance_spv_activity_and_outlet_shift_data(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'name' => 'Manager Zocco']);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR, 'name' => 'SPV Ayu']);
        [$outlet, $otherOutlet, $division] = $this->createWorkplaces();
        $this->createAttendanceLog(
            $this->createEmployee($outlet, $division, 'Outlet One Crew'),
            'present',
            0,
            now()->toDateString(),
        );
        $this->createAttendanceLog(
            $this->createEmployee($otherOutlet, $division, 'Outlet Two Crew'),
            'forgot_finger',
            0,
            now()->toDateString(),
        );
        $scheduleId = (string) Str::uuid();
        DB::table('spv_schedules')->insert([
            'id' => $scheduleId,
            'user_id' => $supervisor->id,
            'work_date' => now()->toDateString(),
            'daily_activity' => 'Cek operasional seluruh outlet',
            'updated_by' => $manager->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('spv_schedule_shifts')->insert([
            'id' => (string) Str::uuid(),
            'schedule_id' => $scheduleId,
            'outlet_id' => $outlet->id,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_off' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->get(route('manager.dashboard'))
            ->assertOk()
            ->assertSee('Tren presensi semua outlet')
            ->assertSee('Kelengkapan daily activity SPV')
            ->assertSee('Rekap presensi per outlet')
            ->assertSee('SPV Ayu')
            ->assertSee('Cek operasional seluruh outlet')
            ->assertSee($outlet->name)
            ->assertSee('100%');
    }

    public function test_manager_attendance_module_filters_across_all_outlets_and_shows_outlet_names(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        [$outlet, $otherOutlet, $division] = $this->createWorkplaces();
        $this->createAttendanceLog(
            $this->createEmployee($outlet, $division, 'Filtered Outlet Crew'),
            'present',
            0,
            now()->toDateString(),
        );
        $this->createAttendanceLog(
            $this->createEmployee($otherOutlet, $division, 'Other Outlet Crew'),
            'present',
            0,
            now()->toDateString(),
        );

        $this->actingAs($manager)
            ->get(route('hr.operations.index', [
                'module' => 'attendance',
                'month' => now()->month,
                'year' => now()->year,
            ]))
            ->assertOk()
            ->assertSee('Semua outlet')
            ->assertSee($outlet->name)
            ->assertSee($otherOutlet->name)
            ->assertSee('Filtered Outlet Crew')
            ->assertSee('Other Outlet Crew');

        $this->get(route('hr.operations.index', [
            'module' => 'attendance',
            'month' => now()->month,
            'year' => now()->year,
            'attendance_outlet_id' => $outlet->id,
        ]))
            ->assertOk()
            ->assertSee('Filtered Outlet Crew')
            ->assertDontSee('Other Outlet Crew');
    }

    private function createWorkplaces(): array
    {
        $assignedOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Assigned Outlet',
            'code' => 'ASSIGNED',
        ]);
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Outlet',
            'code' => 'OTHER',
        ]);
        $division = Division::create([
            'code' => 'TEST',
            'name' => 'Test Division',
        ]);

        return [$assignedOutlet, $otherOutlet, $division];
    }

    private function assignSupervisorOutlet(User $supervisor, Outlet $outlet): void
    {
        DB::table('spv_outlet_assignments')->insert([
            'user_id' => $supervisor->id,
            'outlet_id' => $outlet->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createEmployee(Outlet $outlet, Division $division, string $name): Employee
    {
        return Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => $name,
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
        ]);
    }

    private function createAttendanceLog(Employee $employee, string $status, int $lateMinutes, string $workDate): void
    {
        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => $workDate,
            'punches' => json_encode(['08:00:00']),
            'late_minutes' => $lateMinutes,
            'absence_status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createOrder(User $buyer, string $status, mixed $paidAt): int
    {
        return DB::table('orders')->insertGetId([
            'order_number' => 'TEST-'.Str::random(10),
            'public_id' => (string) Str::uuid(),
            'user_id' => $buyer->id,
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '08123456789',
            'shipping_address' => 'Test address',
            'shipping_city' => 'Jakarta',
            'shipping_province' => 'DKI Jakarta',
            'shipping_postal_code' => '10000',
            'subtotal' => 240_000,
            'total' => 240_000,
            'payment_method' => 'manual_transfer',
            'status' => $status,
            'paid_at' => $paidAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createOrderItem(int $orderId, string $type, string $name, int $quantity, int $subtotal): void
    {
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_type' => $type,
            'product_id' => 1,
            'product_name' => $name,
            'price' => $subtotal / $quantity,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
