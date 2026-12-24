<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\User;
use Database\Seeders\AttendanceReportEmployeeSeeder;
use Database\Seeders\DivisionSeeder;
use Database\Seeders\OutletSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\TestCase;

class HrOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_link_an_employee_record_to_a_staff_login(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staffUser = User::factory()->create(['role' => User::ROLE_USER]);

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'employees']), [
            'full_name' => 'Test Staff',
            'user_id' => $staffUser->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employment_status' => Employee::STATUS_TRAINING,
            'daily_base_salary' => 80_000,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'user_id' => $staffUser->id,
            'full_name' => 'Test Staff',
            'outlet_id' => $outlet->id,
        ]);
    }

    public function test_bakery_is_available_as_a_staff_division(): void
    {
        $this->seed(DivisionSeeder::class);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Bakery');

        $this->assertDatabaseHas('divisions', [
            'code' => 'BAKERY',
            'name' => 'Bakery',
            'is_active' => true,
        ]);
    }

    public function test_making_an_employee_a_leader_creates_login_and_resigning_disables_it(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Akun login Leader')
            ->assertSee('account_email')
            ->assertSee('account_password');

        $this->post(route('hr.operations.store', ['module' => 'employees']), [
            'full_name' => 'New Leader',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
            'account_email' => 'new-leader@example.test',
            'account_password' => 'safe-password-123',
        ])->assertSessionHasNoErrors();

        $employee = Employee::where('full_name', 'New Leader')->firstOrFail();
        $leader = User::where('email', 'new-leader@example.test')->firstOrFail();
        $this->assertSame($leader->id, $employee->user_id);
        $this->assertSame(User::ROLE_LEADER, $leader->role);
        $this->assertTrue($leader->is_active);
        $this->assertTrue(password_verify('safe-password-123', $leader->password));

        $this->actingAs($admin)->post(route('hr.operations.action', [
            'module' => 'employees',
            'id' => $employee->id,
        ]), [
            'action' => 'update',
            'full_name' => $employee->full_name,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'position' => 'leader',
            'employment_status' => Employee::STATUS_RESIGNED,
            'daily_base_salary' => 80_000,
            'user_id' => $leader->id,
            'account_email' => $leader->email,
            'account_password' => '',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'employment_status' => Employee::STATUS_RESIGNED,
            'user_id' => $leader->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $leader->id,
            'role' => User::ROLE_USER,
            'is_active' => false,
        ]);

        $this->post(route('logout'));
        $this->post(route('login'), [
            'email' => $leader->email,
            'password' => 'safe-password-123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($leader->fresh())
            ->get(route('leader.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_issuing_sp3_for_a_leader_also_disables_the_linked_login(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        $employee = Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'SP3 Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'theft',
            'reason' => 'SP3 diuji',
            'issued_at' => '2026-11-04',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('warning_letters', [
            'employee_id' => $employee->id,
            'level' => 3,
            'reason_type' => 'theft',
            'status' => 'issued',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'employment_status' => Employee::STATUS_RESIGNED,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $leader->id,
            'role' => User::ROLE_USER,
            'is_active' => false,
        ]);
    }

    public function test_employee_position_is_selected_from_supported_dropdown_options(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Pilih jabatan')
            ->assertSee('value="leader">Leader', false)
            ->assertSee('value="crew">Crew', false)
            ->assertSee('value="roastery">Roastery', false);

        $this->post(route('hr.operations.store', ['module' => 'employees']), [
            'full_name' => 'Roastery Staff',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'position' => 'roastery',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Data staf berhasil ditambahkan.');

        $this->assertDatabaseHas('employees', [
            'full_name' => 'Roastery Staff',
            'position' => 'roastery',
        ]);

        $this->post(route('hr.operations.store', ['module' => 'employees']), [
            'full_name' => 'Unsupported Position Staff',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'position' => 'cashier',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ])->assertSessionHasErrors('position');
    }

    public function test_admin_can_filter_staff_by_search_outlet_division_position_and_status(): void
    {
        [$firstOutlet, $firstDivision] = $this->createWorkplace();
        $secondOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Second Outlet',
            'code' => 'SECOND',
        ]);
        $secondDivision = Division::create([
            'code' => 'SECOND',
            'name' => 'Second Division',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Employee::create([
            'outlet_id' => $firstOutlet->id,
            'division_id' => $firstDivision->id,
            'employee_number' => '100',
            'fingerprint_id' => 'FP-100',
            'full_name' => 'Crew One',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        Employee::create([
            'outlet_id' => $secondOutlet->id,
            'division_id' => $secondDivision->id,
            'employee_number' => '200',
            'fingerprint_id' => 'FP-200',
            'full_name' => 'Leader Two',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_TRAINING,
            'daily_base_salary' => 80_000,
        ]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Menampilkan 2 dari 2 staf')
            ->assertSee('Semua jabatan')
            ->assertSee('data-employee-filters', false)
            ->assertSee('Filter diperbarui otomatis')
            ->assertDontSee('Filter staf');

        $this->get(route('hr.operations.index', [
            'module' => 'employees',
            'employee_search' => 'FP-200',
            'employee_filter_outlet' => $secondOutlet->id,
            'employee_filter_division' => $secondDivision->id,
            'employee_filter_position' => 'leader',
            'employee_filter_status' => Employee::STATUS_TRAINING,
        ]))
            ->assertOk()
            ->assertSee('Leader Two')
            ->assertDontSee('Crew One')
            ->assertSee('Menampilkan 1 dari 2 staf')
            ->assertSee('value="leader" selected', false)
            ->assertSee('value="'.$secondOutlet->id.'" selected', false);
    }

    public function test_supervisor_employee_filters_cannot_show_staff_from_unassigned_outlets(): void
    {
        [$assignedOutlet, $division] = $this->createWorkplace();
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Unassigned Filter Outlet',
            'code' => 'UNASSIGNED-FILTER',
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $assignedOutlet);
        Employee::create([
            'outlet_id' => $assignedOutlet->id,
            'division_id' => $division->id,
            'full_name' => 'Visible Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        Employee::create([
            'outlet_id' => $otherOutlet->id,
            'division_id' => $division->id,
            'full_name' => 'Hidden Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', [
                'module' => 'employees',
                'employee_filter_outlet' => $otherOutlet->id,
            ]))
            ->assertOk()
            ->assertDontSee('Hidden Staff')
            ->assertSee('Menampilkan 0 dari 1 staf')
            ->assertDontSee($otherOutlet->name);
    }

    public function test_supervisor_sees_only_assigned_crew_and_leaders_not_management_profiles(): void
    {
        [$assignedOutlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR, 'name' => 'Aufa SPV']);
        $this->assignSupervisorOutlet($supervisor, $assignedOutlet);
        foreach ([
            ['name' => 'Aufa Profile', 'position' => 'spv', 'user_id' => $supervisor->id],
            ['name' => 'Fahmy Manager Profile', 'position' => 'manager'],
            ['name' => 'Clau Purchasing Profile', 'position' => 'purchasing'],
            ['name' => 'Visible Crew', 'position' => 'crew'],
            ['name' => 'Visible Leader', 'position' => 'leader'],
            ['name' => 'Unassigned Crew Candidate', 'position' => null],
            ['name' => 'Legacy Leader Title', 'position' => 'Leader Divisi Barista'],
        ] as $profile) {
            Employee::create([
                'user_id' => $profile['user_id'] ?? null,
                'outlet_id' => $assignedOutlet->id,
                'division_id' => $division->id,
                'full_name' => $profile['name'],
                'position' => $profile['position'],
                'employment_status' => Employee::STATUS_CONTRACT,
                'daily_base_salary' => 80_000,
            ]);
        }

        $managementProfiles = Employee::query()
            ->whereIn('full_name', ['Aufa Profile', 'Fahmy Manager Profile', 'Clau Purchasing Profile'])
            ->get();

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Visible Crew')
            ->assertSee('Visible Leader')
            ->assertSee('Unassigned Crew Candidate')
            ->assertSee('Legacy Leader Title')
            ->assertDontSee('Aufa Profile')
            ->assertDontSee('Fahmy Manager Profile')
            ->assertDontSee('Clau Purchasing Profile')
            ->assertSee('Menampilkan 4 dari 4 staf')
            ->assertDontSee('<option value="manager">Manager</option>', false)
            ->assertDontSee('<option value="purchasing">Purchasing</option>', false)
            ->assertDontSee('<option value="spv">SPV</option>', false);

        foreach ($managementProfiles as $profile) {
            $this->post(route('hr.operations.action', ['module' => 'employees', 'id' => $profile->id]), [
                'action' => 'update',
                'full_name' => $profile->full_name,
            ])->assertNotFound();
        }

        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $this->actingAs($manager)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Aufa Profile')
            ->assertSee('Fahmy Manager Profile')
            ->assertSee('Clau Purchasing Profile')
            ->assertSee('Unassigned Crew Candidate');

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Aufa Profile')
            ->assertSee('Fahmy Manager Profile')
            ->assertSee('Clau Purchasing Profile')
            ->assertSee('Unassigned Crew Candidate');
    }

    public function test_admin_uses_the_same_sidebar_for_dashboard_and_hr_modules(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Daftar Menu')
            ->assertSee('Data Staf')
            ->assertSee('Pengaturan Outlet SPV')
            ->assertSee('aria-current="page"', false)
            ->assertSee('lg:h-screen lg:overflow-hidden', false)
            ->assertSee('lg:min-h-0 lg:overflow-y-auto', false);
    }

    public function test_supervisor_can_manage_staff_only_in_assigned_outlets(): void
    {
        [$assignedOutlet, $division] = $this->createWorkplace();
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Unassigned Outlet',
            'code' => 'UNASSIGNED',
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        DB::table('spv_outlet_assignments')->insert([
            'user_id' => $supervisor->id,
            'outlet_id' => $assignedOutlet->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $assignedStaff = Employee::create([
            'outlet_id' => $assignedOutlet->id,
            'division_id' => $division->id,
            'full_name' => 'Assigned Outlet Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $otherStaff = Employee::create([
            'outlet_id' => $otherOutlet->id,
            'division_id' => $division->id,
            'full_name' => 'Other Outlet Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        $employeesUrl = route('hr.operations.index', ['module' => 'employees']);
        $this->actingAs($supervisor)
            ->get($employeesUrl)
            ->assertOk()
            ->assertSee('Assigned Outlet Staff')
            ->assertDontSee('Other Outlet Staff')
            ->assertSee('Kelola Tim & Anggota Outlet');

        $this->post(route('hr.operations.store', ['module' => 'employees']), [
            'full_name' => 'New Assigned Staff',
            'outlet_id' => $assignedOutlet->id,
            'division_id' => $division->id,
            'position' => 'crew',
            'employment_status' => Employee::STATUS_TRAINING,
            'daily_base_salary' => 60_000,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', [
            'full_name' => 'New Assigned Staff',
            'outlet_id' => $assignedOutlet->id,
            'division_id' => $division->id,
        ]);

        $this->post(route('hr.operations.store', ['module' => 'employees']), [
            'full_name' => 'Unauthorized Outlet Staff',
            'outlet_id' => $otherOutlet->id,
            'division_id' => $division->id,
            'position' => 'crew',
            'employment_status' => Employee::STATUS_TRAINING,
            'daily_base_salary' => 60_000,
        ])->assertSessionHasErrors('outlet_id');
        $this->assertDatabaseMissing('employees', ['full_name' => 'Unauthorized Outlet Staff']);

        $this->post(route('hr.operations.action', [
            'module' => 'employees',
            'id' => $assignedStaff->id,
        ]), [
            'action' => 'update',
            'full_name' => 'Assigned Outlet Staff',
            'position' => 'crew',
            'outlet_id' => $otherOutlet->id,
            'division_id' => $division->id,
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ])->assertSessionHasErrors('outlet_id');
        $this->assertDatabaseHas('employees', [
            'id' => $assignedStaff->id,
            'outlet_id' => $assignedOutlet->id,
        ]);

        $this->post(route('hr.operations.action', [
            'module' => 'employees',
            'id' => $assignedStaff->id,
        ]), [
            'action' => 'update',
            'full_name' => 'Assigned Outlet Staff',
            'position' => 'manager',
            'outlet_id' => $assignedOutlet->id,
            'division_id' => $division->id,
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ])->assertSessionHasErrors('position');

        $this->post(route('hr.operations.action', [
            'module' => 'employees',
            'id' => $otherStaff->id,
        ]), [
            'action' => 'update',
        ])->assertNotFound();
    }

    public function test_leader_can_manage_only_own_division_and_cannot_set_staff_positions(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $otherDivision = Division::create([
            'code' => 'OTHER',
            'name' => 'Other Division',
        ]);
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Outlet',
            'code' => 'OTHER',
        ]);
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Division Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $ownDivisionStaff = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Own Division Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);
        Employee::create([
            'outlet_id' => $otherOutlet->id,
            'division_id' => $otherDivision->id,
            'full_name' => 'Other Division Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);

        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Own Division Staff')
            ->assertDontSee('Other Division Staff')
            ->assertSee($division->name)
            ->assertSee('Crew (ditetapkan otomatis)')
            ->assertDontSee('name="position"', false)
            ->assertDontSee('Semua jabatan');

        $this->post(route('hr.operations.store', ['module' => 'employees']), [
            'full_name' => 'New Division Crew',
            'position' => 'manager',
            'outlet_id' => $otherOutlet->id,
            'division_id' => $otherDivision->id,
            'employment_status' => Employee::STATUS_TRAINING,
            'daily_base_salary' => 60_000,
        ])->assertSessionHasErrors(['position', 'outlet_id', 'division_id']);
        $this->assertDatabaseMissing('employees', ['full_name' => 'New Division Crew']);

        $this->post(route('hr.operations.store', ['module' => 'employees']), [
            'full_name' => 'New Division Crew',
            'employment_status' => Employee::STATUS_TRAINING,
            'daily_base_salary' => 60_000,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', [
            'full_name' => 'New Division Crew',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'position' => 'crew',
        ]);

        $this->post(route('hr.operations.action', [
            'module' => 'employees',
            'id' => $ownDivisionStaff->id,
        ]), [
            'action' => 'update',
            'full_name' => 'Own Division Staff Updated',
            'position' => 'manager',
            'outlet_id' => $otherOutlet->id,
            'division_id' => $otherDivision->id,
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ])->assertSessionHasErrors('position');

        $this->post(route('hr.operations.action', [
            'module' => 'employees',
            'id' => $ownDivisionStaff->id,
        ]), [
            'action' => 'update',
            'full_name' => 'Own Division Staff Updated',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', [
            'id' => $ownDivisionStaff->id,
            'full_name' => 'Own Division Staff Updated',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'position' => 'crew',
        ]);
    }

    public function test_admin_schedule_page_handles_employees_without_a_division(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Employee::create([
            'full_name' => 'Unassigned Schedule Staff',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'schedules', 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Unassigned Schedule Staff')
            ->assertSee('Divisi belum ditentukan');
    }

    public function test_leader_schedule_appears_automatically_in_attendance_for_the_same_staff_and_date(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Schedule Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Scheduled Crew',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'punches' => json_encode(['06:30:00', '14:30:00']),
            'finger_count' => 2,
            'late_minutes' => 0,
            'work_hours' => 8,
            'absence_status' => 'present',
            'exception_confirmed' => false,
            'makeup_minutes' => 0,
            'penalty_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($leader)->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'schedule_option' => '2|2',
            'warehouse_duty' => 1,
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('hr.operations.index', [
                'module' => 'schedules',
                'month' => 9,
                'year' => 2026,
                'week' => 2,
            ]));

        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'shift_code' => '2',
            'cashier_count' => 2,
            'warehouse_duty' => true,
            'approval_status' => 'draft',
        ]);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-11',
            'shift_code' => '2',
            'cashier_count' => null,
            'created_by' => $leader->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs($leader)->post(route('hr.operations.store', ['module' => 'schedules']), [
            'schedule_action' => 'submit-month',
            'month' => 9,
            'year' => 2026,
        ])->assertSessionHasNoErrors();
        $submission = DB::table('staff_schedule_submissions')->first();
        self::assertNotNull($submission);
        self::assertSame('pending', $submission->status);

        $this->actingAs($leader)->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'schedule_option' => '1',
        ])->assertSessionHasErrors('operation');
        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'approval_status' => 'pending',
        ]);

        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Unassigned Schedule Outlet',
            'code' => 'UNASSIGNED',
        ]);
        $unassignedSupervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($unassignedSupervisor, $otherOutlet);
        $this->actingAs($unassignedSupervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $submission->id]), [
                'type' => 'staff_schedule_submissions',
                'action' => 'approve',
            ])->assertForbidden();
        $this->assertDatabaseHas('staff_schedule_submissions', [
            'id' => $submission->id,
            'status' => 'pending',
        ]);

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'approvals', 'approval_status' => 'pending']))
            ->assertOk()
            ->assertSee('Pengajuan jadwal shift bulanan')
            ->assertSee('Tampilan jadwal per staf')
            ->assertSee('NAMA / DIVISI')
            ->assertSee('01/09')
            ->assertSee('30/09')
            ->assertSee('Scheduled Crew')
            ->assertSee('ACC jadwal');

        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $submission->id]), [
                'type' => 'staff_schedule_submissions',
                'action' => 'approve',
            ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'approval_status' => 'approved',
        ]);
        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'schedules', 'month' => 9, 'year' => 2026, 'week' => 2]))
            ->assertOk()
            ->assertViewHas('weekCount', 5)
            ->assertSee('Shift 1K')
            ->assertSee('Atur shift langsung dari sel pada matriks.')
            ->assertDontSee('Pilih shift dan kasir')
            ->assertSee('value="2|2" selected', false)
            ->assertSee('value="2" selected', false)
            ->assertSee('Piket')
            ->assertSee('name="week"', false)
            ->assertSee('07/09')
            ->assertSee('13/09')
            ->assertDontSee('>Pilih</button>', false)
            ->assertDontSee('>Tampilkan</button>', false)
            ->assertSee('type="hidden" name="week" value="2"', false);
        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'schedules', 'month' => 9, 'year' => 2026, 'week' => 6]))
            ->assertOk()
            ->assertViewHas('weekCount', 5)
            ->assertViewHas('week', 5)
            ->assertSee('value="5" selected', false)
            ->assertSee('28/09/2026')
            ->assertSee('04/10/2026');
        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'attendance', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Scheduled Crew')
            ->assertSee('Rencana dari jadwal Leader: Shift 2')
            ->assertSee('Hasil fingerprint: Shift 1')
            ->assertSee('Hasil fingerprint berbeda dari rencana Leader.');

        $this->actingAs($leader)->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'schedule_option' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'shift_code' => '1',
            'approval_status' => 'draft',
            'submission_id' => null,
        ]);
        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'attendance', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertDontSee('Rencana dari jadwal Leader: Shift 1')
            ->assertDontSee('Rencana dari jadwal Leader: Shift 2');

        $this->actingAs($leader)->post(route('hr.operations.store', ['module' => 'schedules']), [
            'schedule_action' => 'submit-month',
            'month' => 9,
            'year' => 2026,
        ])->assertSessionHasNoErrors();
        $secondSubmission = DB::table('staff_schedule_submissions')->where('status', 'pending')->first();
        $this->actingAs($supervisor)
            ->from(route('hr.operations.index', ['module' => 'approvals']))
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $secondSubmission->id]), [
                'type' => 'staff_schedule_submissions',
                'action' => 'reject',
            ])->assertSessionHasErrors('decision_note');
        $this->assertDatabaseHas('staff_schedule_submissions', [
            'id' => $secondSubmission->id,
            'status' => 'pending',
        ]);
        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $secondSubmission->id]), [
                'type' => 'staff_schedule_submissions',
                'action' => 'reject',
                'decision_note' => 'Periksa kembali pembagian shift akhir pekan.',
            ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('staff_schedule_submissions', [
            'id' => $secondSubmission->id,
            'status' => 'rejected',
            'decision_note' => 'Periksa kembali pembagian shift akhir pekan.',
        ]);
        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'approval_status' => 'rejected',
        ]);
        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'schedules', 'month' => 9, 'year' => 2026, 'week' => 2]))
            ->assertOk()
            ->assertSee('Periksa kembali pembagian shift akhir pekan.');
    }

    public function test_leader_can_submit_a_weekly_schedule_across_month_boundary_for_supervisor_approval(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Weekly Schedule Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Weekly Schedule Crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);

        foreach ([
            ['2026-09-28', '1'],
            ['2026-09-30', '2'],
            ['2026-10-04', 'OFF'],
        ] as [$workDate, $shiftCode]) {
            DB::table('staff_schedules')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => $workDate,
                'shift_code' => $shiftCode,
                'approval_status' => 'draft',
                'created_by' => $leader->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'schedules', 'month' => 9, 'year' => 2026, 'week' => 5]))
            ->assertOk()
            ->assertSee('Ajukan minggu ini ke SPV')
            ->assertDontSee('Ajukan jadwal bulan ini ke SPV');
        $this->actingAs($leader)
            ->from(route('hr.operations.index', ['module' => 'schedules', 'month' => 9, 'year' => 2026, 'week' => 5]))
            ->post(route('hr.operations.store', ['module' => 'schedules']), [
                'schedule_action' => 'submit-week',
                'week_start' => '2026-09-28',
                'week_end' => '2026-10-03',
            ])->assertSessionHasErrors('operation');
        $this->actingAs($leader)
            ->post(route('hr.operations.store', ['module' => 'schedules']), [
                'schedule_action' => 'submit-week',
                'week_start' => '2026-09-28',
                'week_end' => '2026-10-04',
            ])->assertSessionHasNoErrors();

        $septemberSubmission = DB::table('staff_schedule_submissions')
            ->where('outlet_id', $outlet->id)
            ->where('division_id', $division->id)
            ->where('period_year', 2026)
            ->where('period_month', 9)
            ->first();
        $octoberSubmission = DB::table('staff_schedule_submissions')
            ->where('outlet_id', $outlet->id)
            ->where('division_id', $division->id)
            ->where('period_year', 2026)
            ->where('period_month', 10)
            ->first();
        self::assertNotNull($septemberSubmission);
        self::assertNotNull($octoberSubmission);
        $this->assertDatabaseHas('staff_schedule_submissions', [
            'id' => $septemberSubmission->id,
            'period_type' => 'monthly',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'pending',
        ]);
        $this->assertSame(1, DB::table('staff_schedule_submissions')
            ->where('outlet_id', $outlet->id)
            ->where('division_id', $division->id)
            ->where('period_year', 2026)
            ->where('period_month', 9)
            ->count());
        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-10-04',
            'approval_status' => 'pending',
        ]);
        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'approvals']))
            ->assertOk()
            ->assertSee('Bulanan · September 2026')
            ->assertSee('Bulanan · Oktober 2026')
            ->assertSee('01/09')
            ->assertSee('30/09')
            ->assertSee('28/09')
            ->assertSee('04/10')
            ->assertSee('OFF');
        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $septemberSubmission->id]), [
                'type' => 'staff_schedule_submissions',
                'action' => 'approve',
            ])->assertSessionHasNoErrors();

        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-23',
            'shift_code' => '1',
            'approval_status' => 'draft',
            'created_by' => $leader->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs($leader)
            ->post(route('hr.operations.store', ['module' => 'schedules']), [
                'schedule_action' => 'submit-week',
                'week_start' => '2026-09-21',
                'week_end' => '2026-09-27',
            ])->assertSessionHasNoErrors();
        $updatedSeptemberSubmission = DB::table('staff_schedule_submissions')
            ->where('outlet_id', $outlet->id)
            ->where('division_id', $division->id)
            ->where('period_year', 2026)
            ->where('period_month', 9)
            ->first();
        self::assertSame($septemberSubmission->id, $updatedSeptemberSubmission->id);
        self::assertSame('pending', $updatedSeptemberSubmission->status);
        $this->assertSame(3, DB::table('staff_schedule_submission_items')
            ->where('submission_id', $septemberSubmission->id)
            ->count());
        $this->assertSame(1, DB::table('staff_schedule_submissions')
            ->where('outlet_id', $outlet->id)
            ->where('division_id', $division->id)
            ->where('period_year', 2026)
            ->where('period_month', 9)
            ->count());
        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $septemberSubmission->id]), [
                'type' => 'staff_schedule_submissions',
                'action' => 'approve',
            ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-23',
            'approval_status' => 'approved',
        ]);
        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-10-04',
            'approval_status' => 'pending',
        ]);
    }

    public function test_leader_can_export_scoped_monthly_schedules_to_excel_and_print_pdf(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        $leaderEmployee = Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Export Schedule Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Export Schedule Crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);
        $otherDivision = Division::create([
            'name' => 'Other Division',
            'code' => 'OTHER',
            'is_active' => true,
        ]);
        $otherEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $otherDivision->id,
            'full_name' => 'Out of Scope Crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);
        $replacementEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Export Replaced Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);
        $resignedEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Resigned Schedule Staff',
            'employment_status' => Employee::STATUS_RESIGNED,
            'daily_base_salary' => 60_000,
        ]);
        foreach ([
            [$employee, '2026-09-10', '1', 1],
            [$employee, '2026-09-11', 'CUTI', null],
            [$otherEmployee, '2026-09-10', '2', 2],
            [$resignedEmployee, '2026-09-10', '1', 1],
        ] as [$scheduledEmployee, $date, $shift, $cashierCount]) {
            DB::table('staff_schedules')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $scheduledEmployee->id,
                'work_date' => $date,
                'shift_code' => $shift,
                'cashier_count' => $cashierCount,
                'warehouse_duty' => false,
                'created_by' => $leader->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-12',
            'shift_code' => 'OFF',
            'cashier_count' => null,
            'warehouse_duty' => false,
            'overtime_shift_code' => '2',
            'overtime_replacement_employee_id' => $replacementEmployee->id,
            'created_by' => $leader->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'schedules', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Ekspor Excel')
            ->assertSee('Cetak / Simpan PDF')
            ->assertSee('CUTI')
            ->assertSee('Total jadwal')
            ->assertSee('Zocco Coffee Roastery · Operasional');

        $response = $this->get(route('hr.operations.schedules.export', ['month' => 9, 'year' => 2026]));
        $response->assertDownload('jadwal-shift-2026-09.xlsx');
        $temporaryPath = tempnam(sys_get_temp_dir(), 'zocco-schedule-export-');

        try {
            file_put_contents($temporaryPath, $response->streamedContent());
            $workbook = IOFactory::load($temporaryPath);
            $sheet = $workbook->getActiveSheet();
            $rows = $sheet->toArray();
            $crewRow = array_search('Export Schedule Crew', array_column($rows, 0), true);
            $freezePane = $sheet->getFreezePane();
            $titleFill = $sheet->getStyle('A1')->getFill()->getStartColor()->getRGB();
            $headerFill = $sheet->getStyle('A5')->getFill()->getStartColor()->getRGB();
            $employeeColumnWidth = $sheet->getColumnDimension('A')->getWidth();
            $orientation = $sheet->getPageSetup()->getOrientation();

            self::assertSame('JADWAL SHIFT KARYAWAN', $rows[0][0]);
            self::assertSame('NAMA / DIVISI', $rows[4][0]);
            self::assertSame('SEL'."\n".'01/09', $rows[4][1]);
            self::assertSame('RAB'."\n".'30/09', $rows[4][30]);
            self::assertNotFalse($crewRow);
            self::assertStringContainsString('Shift 1', $rows[$crewRow][10]);
            self::assertSame('CUTI', $rows[$crewRow][11]);
            self::assertStringContainsString('Menggantikan: Export Replaced Staff', $rows[$crewRow][12]);
            self::assertNotContains('Out of Scope Crew', array_column($rows, 0));
            self::assertNotContains('Resigned Schedule Staff', array_column($rows, 0));
            self::assertSame('B6', $freezePane);
            self::assertSame('0F172A', $titleFill);
            self::assertSame('0F172A', $headerFill);
            self::assertSame('DBEAFE', $sheet->getStyle('K'.($crewRow + 1))->getFill()->getStartColor()->getRGB());
            self::assertSame(29.0, $employeeColumnWidth);
            self::assertSame(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE, $orientation);
            self::assertSame('Jadwal Bulanan', $sheet->getTitle());
            self::assertCount(1, $workbook->getAllSheets());
            $workbook->disconnectWorksheets();
        } finally {
            unlink($temporaryPath);
        }
    }

    public function test_supervisor_can_export_all_attendance_for_a_selected_outlet_to_excel(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Test Outlet',
            'code' => 'OTHER',
        ]);
        $otherDivision = Division::create([
            'name' => 'Other Test Division',
            'code' => 'OTHER',
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $selectedStaff = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Selected Outlet Staff',
            'employee_number' => 'STAFF-001',
            'fingerprint_id' => 'FP-001',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $secondSelectedStaff = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Another Outlet Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $offOnlyStaff = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Off Scheduled Staff',
            'employee_number' => 'STAFF-OFF-1',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $outsideStaff = Employee::create([
            'outlet_id' => $otherOutlet->id,
            'division_id' => $otherDivision->id,
            'full_name' => 'Outside Outlet Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        foreach ([
            [$selectedStaff, '2026-09-10', ['06:30:00', '14:30:00'], 'present', 0],
            [$selectedStaff, '2026-09-12', ['06:42:00', '14:30:00'], 'present', 12],
            [$secondSelectedStaff, '2026-09-11', ['14:00:00'], 'forgot_finger', 12],
            [$outsideStaff, '2026-09-11', ['06:30:00', '14:30:00'], 'present', 0],
        ] as [$employee, $date, $punches, $status, $lateMinutes]) {
            DB::table('attendance_logs')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => $date,
                'punches' => json_encode($punches),
                'finger_count' => count($punches),
                'late_minutes' => $lateMinutes,
                'work_hours' => count($punches) > 1 ? 8 : 4,
                'absence_status' => $status,
                'exception_confirmed' => false,
                'makeup_minutes' => 0,
                'penalty_amount' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        foreach ([
            [$selectedStaff, '2026-09-09'],
            [$offOnlyStaff, '2026-09-13'],
        ] as [$employee, $date]) {
            DB::table('staff_schedules')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => $date,
                'shift_code' => 'OFF',
                'created_by' => $supervisor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', [
                'module' => 'attendance',
                'month' => 9,
                'year' => 2026,
                'import_outlet_id' => $outlet->id,
            ]))
            ->assertOk()
            ->assertSee('Ekspor semua presensi (Excel)')
            ->assertSee($outlet->name)
            ->assertSee('href="'.e(route('hr.operations.attendance.export', [
                'month' => 9,
                'year' => 2026,
                'outlet_id' => $outlet->id,
                'date_from' => '',
                'date_to' => '',
            ])).'"', false);

        $response = $this->get(route('hr.operations.attendance.export', [
            'month' => 9,
            'year' => 2026,
            'outlet_id' => $outlet->id,
            'attendance_search' => 'Selected Outlet Staff',
            'attendance_status' => 'present',
        ]));
        $response->assertDownload('rekap-presensi-'.Str::slug($outlet->name).'-2026-09.xlsx');
        $temporaryPath = tempnam(sys_get_temp_dir(), 'zocco-attendance-export-');

        try {
            file_put_contents($temporaryPath, $response->streamedContent());
            $workbook = IOFactory::load($temporaryPath);
            $sheet = $workbook->getActiveSheet();
            $rows = $sheet->toArray();
            $incompleteFill = $sheet->getStyle('M5')->getFill()->getStartColor()->getRGB();
            $offFill = $sheet->getStyle('O6')->getFill()->getStartColor()->getRGB();
            $lateFill = $sheet->getStyle('N7')->getFill()->getStartColor()->getRGB();
            $scheduledOffFill = $sheet->getStyle('K7')->getFill()->getStartColor()->getRGB();

            self::assertSame('REKAP PRESENSI KARYAWAN', $rows[0][0]);
            self::assertSame('OUTLET: '.$outlet->name, $rows[1][0]);
            self::assertSame('SEPTEMBER 2026', $rows[1][2]);
            self::assertSame('ID / FP', $rows[2][0]);
            self::assertSame('SEL'."\n".'01/09', $rows[2][2]);
            self::assertSame('RAB'."\n".'30/09', $rows[2][31]);
            self::assertSame("STAFF-001\nFP-001", $rows[6][0]);
            self::assertSame('Selected Outlet Staff', $rows[6][1]);
            self::assertSame("06:30:00\n14:30:00", $rows[6][11]);
            self::assertSame("06:42:00\n14:30:00", $rows[6][13]);
            self::assertSame('OFF', $rows[6][10]);
            self::assertSame('Another Outlet Staff', $rows[4][1]);
            self::assertSame('14:00:00', $rows[4][12]);
            self::assertSame('Off Scheduled Staff', $rows[5][1]);
            self::assertSame('OFF', $rows[5][14]);
            self::assertSame('FEE2E2', $incompleteFill);
            self::assertSame('FEE2E2', $offFill);
            self::assertSame('FEF3C7', $lateFill);
            self::assertSame('FEE2E2', $scheduledOffFill);
            self::assertNotContains('Outside Outlet Staff', array_column($rows, 1));
            self::assertCount(3, array_intersect(['Selected Outlet Staff', 'Another Outlet Staff', 'Off Scheduled Staff'], array_column($rows, 1)));
            self::assertSame('Presensi Bulanan', $sheet->getTitle());
            self::assertCount(1, $workbook->getAllSheets());
            $workbook->disconnectWorksheets();
        } finally {
            unlink($temporaryPath);
        }

        $this->actingAs($supervisor)
            ->get(route('hr.operations.attendance.export', [
                'month' => 9,
                'year' => 2026,
                'outlet_id' => $otherOutlet->id,
            ]))
            ->assertSessionHasErrors('outlet_id');
    }

    public function test_manager_sidebar_includes_team_management_and_manager_can_manage_staff(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $this->actingAs($manager)
            ->get(route('manager.dashboard'))
            ->assertOk()
            ->assertSee('Kelola Tim & Anggota Outlet');

        $this->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Tambah anggota staf')
            ->assertSee($outlet->name)
            ->assertDontSee('Hapus staf');

        $this->post(route('hr.operations.store', ['module' => 'employees']), [
            'full_name' => 'Manager Managed Staff',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'full_name' => 'Manager Managed Staff',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
        ]);
    }

    public function test_manager_can_view_read_only_staff_shifts_without_resigned_employees(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Cross Outlet Shift Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
        ]);
        $resignedEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Resigned Shift Staff',
            'employment_status' => Employee::STATUS_RESIGNED,
            'resigned_at' => now()->subDay()->toDateString(),
        ]);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => now()->toDateString(),
            'shift_code' => '1',
            'created_by' => $manager->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $resignedEmployee->id,
            'work_date' => now()->toDateString(),
            'shift_code' => '2',
            'created_by' => $manager->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->get(route('hr.operations.index', [
                'module' => 'staff-shifts',
                'month' => now()->month,
                'year' => now()->year,
            ]))
            ->assertOk()
            ->assertSee('Jadwal Shift Staf Semua Outlet')
            ->assertSee('Ringkasan shift per outlet')
            ->assertSee('Cross Outlet Shift Staff')
            ->assertDontSee('Resigned Shift Staff')
            ->assertSee($outlet->name)
            ->assertSee('Total jadwal');

        $this->post(route('hr.operations.store', ['module' => 'staff-shifts']), [
            'employee_id' => $employee->id,
            'work_date' => now()->toDateString(),
            'shift_code' => '2',
        ])->assertNotFound();

        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'shift_code' => '1',
        ]);
    }

    public function test_cashier_count_markers_are_available_but_not_accepted_as_shift_codes(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Shift Code Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'schedules']))
            ->assertOk()
            ->assertSee('Shift 1K')
            ->assertSee('Shift 2K')
            ->assertDontSee('Shift 1 · 2K')
            ->assertDontSee('Shift 2 · 1K')
            ->assertSee('name="schedule_option"', false)
            ->assertDontSee('name="cashier_count"')
            ->assertDontSee('1K_PIKET');

        $this->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $employee->id,
            'work_date' => '2026-11-05',
            'shift_code' => '1K',
        ])->assertSessionHasErrors('shift_code');

        $this->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $employee->id,
            'work_date' => '2026-11-06',
            'schedule_option' => '1|2',
        ])->assertSessionHasErrors('schedule_option');

        $this->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $employee->id,
            'work_date' => '2026-11-07',
            'shift_code' => '2',
            'cashier_count' => 1,
        ])->assertSessionHasErrors('cashier_count');

        $this->assertDatabaseMissing('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-11-05',
        ]);
    }

    public function test_resigned_employee_is_hidden_from_schedule_and_cannot_be_scheduled_after_resignation(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Schedule Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $resigned = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Resigned Schedule Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_RESIGNED,
            'resigned_at' => '2026-11-05',
            'daily_base_salary' => 60_000,
        ]);

        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'schedules', 'month' => 11, 'year' => 2026, 'week' => 2]))
            ->assertOk()
            ->assertViewHas('weekCount', 6)
            ->assertDontSee('Resigned Schedule Staff')
            ->assertDontSee('RESIGN')
            ->assertDontSee('Jadwal Resigned Schedule Staff 2026-11-05');

        $this->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $resigned->id,
            'work_date' => '2026-11-05',
            'shift_code' => '1',
        ])->assertSessionHasErrors('operation');
        $this->assertDatabaseMissing('staff_schedules', [
            'employee_id' => $resigned->id,
            'work_date' => '2026-11-05',
        ]);
    }

    public function test_admin_can_delete_employee_without_history_but_cannot_delete_employee_with_attendance(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employeeWithoutHistory = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Safe To Delete',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $employeeWithHistory = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Keep History',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employeeWithHistory->id,
            'work_date' => '2026-09-10',
            'punches' => json_encode(['07:00', '15:00'], JSON_THROW_ON_ERROR),
            'finger_count' => 2,
            'late_minutes' => 0,
            'work_hours' => 8,
            'absence_status' => 'present',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Hapus staf');

        $this->actingAs($admin)->post(route('hr.operations.action', [
            'module' => 'employees',
            'id' => $employeeWithoutHistory->id,
        ]), [
            'action' => 'delete',
        ])->assertSessionHas('success', 'Data staf berhasil dihapus.');
        $this->assertDatabaseMissing('employees', ['id' => $employeeWithoutHistory->id]);

        $this->post(route('hr.operations.action', [
            'module' => 'employees',
            'id' => $employeeWithHistory->id,
        ]), [
            'action' => 'delete',
        ])->assertSessionHasErrors('operation');
        $this->assertDatabaseHas('employees', ['id' => $employeeWithHistory->id]);
        $this->assertDatabaseHas('attendance_logs', ['employee_id' => $employeeWithHistory->id]);
    }

    public function test_attendance_report_seeder_creates_unassigned_staff_idempotently(): void
    {
        $seeder = new AttendanceReportEmployeeSeeder;
        $seeder->run();
        $seeder->run();

        $this->assertDatabaseCount('employees', 18);
        $this->assertDatabaseHas('employees', [
            'employee_number' => '1',
            'full_name' => 'fahmy putra',
            'outlet_id' => null,
            'division_id' => null,
            'position' => 'manager',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);
        $this->assertDatabaseHas('employees', [
            'employee_number' => '2',
            'full_name' => 'aufa',
            'position' => 'spv',
        ]);
        $this->assertDatabaseHas('employees', [
            'employee_number' => '13',
            'full_name' => 'clau',
            'position' => 'purchasing',
        ]);
        $this->assertDatabaseHas('employees', [
            'employee_number' => '33',
            'full_name' => 'insan',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
        ]);
    }

    public function test_attendance_report_seeder_updates_management_titles_without_overwriting_staff_assignment(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $fahmy = Employee::create([
            'employee_number' => '1',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Fahmy Putra',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 125_000,
        ]);

        (new AttendanceReportEmployeeSeeder)->run();

        $this->assertDatabaseHas('employees', [
            'id' => $fahmy->id,
            'full_name' => 'Fahmy Putra',
            'position' => 'manager',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 125_000,
        ]);
    }

    public function test_admin_can_assign_an_imported_employee_before_payroll(): void
    {
        $this->seed(AttendanceReportEmployeeSeeder::class);
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::where('employee_number', '1')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertOk()
            ->assertSee('Belum ditentukan');
        $this->get(route('hr.operations.index', ['module' => 'employees']))
            ->assertSee('Gaji pokok harian (Rp)');

        $this->actingAs($admin)->post(route('hr.operations.action', [
            'module' => 'employees',
            'id' => $employee->id,
        ]), [
            'action' => 'update',
            'full_name' => 'fahmy putra',
            'employee_number' => '1',
            'fingerprint_id' => '',
            'position' => '',
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 120_000,
            'bank_name' => '',
            'bank_account_number' => '',
            'bank_account_holder' => '',
            'user_id' => '',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 120_000,
        ]);
    }

    public function test_seeded_report_employee_can_be_imported_without_entering_unverified_payroll(): void
    {
        $this->seed(AttendanceReportEmployeeSeeder::class);
        [$outlet] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::where('employee_number', '22')->firstOrFail();
        $employee->update(['employee_number' => '00022']);
        $previewPath = $this->createMonthlyLogWorkbook('fira', 22);

        try {
            $previewUpload = new UploadedFile($previewPath, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->postJson(route('hr.operations.attendance.preview'), [
                'file' => $previewUpload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertOk()
                ->assertJsonFragment([
                    'id' => $employee->id,
                    'employee_number' => '00022',
                    'outlet_id' => null,
                ]);
        } finally {
            unlink($previewPath);
        }

        $path = $this->createMonthlyLogWorkbook('fira', 22);

        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $response = $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors()
                ->assertRedirect(route('hr.operations.index', [
                    'module' => 'attendance',
                    'month' => 9,
                    'year' => 2026,
                    'import_outlet_id' => $outlet->id,
                ]));
        } finally {
            unlink($path);
        }

        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'finger_count' => 2,
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'outlet_id' => $outlet->id,
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 9,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('payrolls', ['employee_id' => $employee->id]);
    }

    public function test_supervisor_can_filter_attendance_by_date_staff_and_lateness(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $lateEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Late Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $otherEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'On-time Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        foreach ([
            [$lateEmployee, '2026-09-02', 25],
            [$otherEmployee, '2026-09-03', 0],
        ] as [$employee, $date, $lateMinutes]) {
            DB::table('attendance_logs')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => $date,
                'punches' => json_encode(['09:00', '18:00'], JSON_THROW_ON_ERROR),
                'finger_count' => 2,
                'late_minutes' => $lateMinutes,
                'work_hours' => 8,
                'absence_status' => 'present',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', [
                'module' => 'attendance',
                'month' => 9,
                'year' => 2026,
                'date_from' => '2026-09-02',
                'date_to' => '2026-09-02',
                'attendance_status' => 'late',
                'attendance_search' => 'Late',
            ]))
            ->assertOk()
            ->assertSee('Late Staff')
            ->assertSee('2026-09-02')
            ->assertSee('value="Late"', false)
            ->assertSee('name="attendance_search"', false)
            ->assertSee('Punch masuk / pulang')
            ->assertSee('Jam kerja')
            ->assertDontSee('min-w-[1200px]', false)
            ->assertDontSee('name="attendance_employee_id"', false)
            ->assertDontSee('2026-09-03');
    }

    public function test_attendance_filter_accepts_unselected_staff_and_status_options(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', [
                'module' => 'attendance',
                'month' => 9,
                'year' => 2026,
                'date_from' => '',
                'date_to' => '',
                'attendance_status' => '',
            ]))
            ->assertOk()
            ->assertDontSee('The attendance employee id field must be a valid UUID.')
            ->assertDontSee('The selected attendance status is invalid.');
    }

    public function test_spv_and_manager_can_only_manage_their_own_schedules(): void
    {
        [$outlet] = $this->createWorkplace();
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'name' => 'Fahmy Manager']);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR, 'name' => 'Ayu SPV']);
        $otherSupervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR, 'name' => 'Arisa SPV']);
        foreach ([$supervisor, $otherSupervisor] as $assignedSupervisor) {
            DB::table('spv_outlet_assignments')->insert([
                'user_id' => $assignedSupervisor->id,
                'outlet_id' => $outlet->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $managerScheduleId = (string) Str::uuid();
        $otherScheduleId = (string) Str::uuid();
        foreach ([[$manager, $managerScheduleId, '2026-11-04'], [$supervisor, $otherScheduleId, '2026-11-05']] as [$owner, $id, $date]) {
            DB::table('spv_schedules')->insert([
                'id' => $id,
                'user_id' => $owner->id,
                'work_date' => $date,
                'sulfat_hours' => '12.50 - 20.50',
                'updated_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($manager)
            ->get(route('hr.operations.index', ['module' => 'spv-schedule', 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Fahmy Manager')
            ->assertSee('2026-11-04')
            ->assertSee('Ayu SPV')
            ->assertSee('2026-11-05')
            ->assertDontSee('Pilih SPV / Manager');

        $this->actingAs($otherSupervisor)
            ->get(route('hr.operations.index', ['module' => 'spv-schedule', 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Fahmy Manager')
            ->assertSee('2026-11-04')
            ->assertSee('Ayu SPV')
            ->assertSee('2026-11-05')
            ->assertSee('Hanya lihat');

        $this->actingAs($manager)->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
            'user_id' => $supervisor->id,
            'work_date' => '2026-11-06',
            'daily_activity' => 'Cek laporan outlet',
            'shifts' => [[
                'outlet_id' => $outlet->id,
                'is_off' => '0',
                'start_time' => '12:50',
                'end_time' => '20:50',
            ]],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('spv_schedules', [
            'user_id' => $manager->id,
            'work_date' => '2026-11-06',
            'daily_activity' => 'Cek laporan outlet',
        ]);
        $this->assertDatabaseMissing('spv_schedules', [
            'user_id' => $supervisor->id,
            'work_date' => '2026-11-06',
        ]);

        $this->actingAs($otherSupervisor)->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
            'user_id' => $manager->id,
            'work_date' => '2026-11-09',
            'daily_activity' => 'Second SPV own schedule',
            'shifts' => [[
                'outlet_id' => $outlet->id,
                'is_off' => '0',
                'start_time' => '12:50',
                'end_time' => '20:50',
            ]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('spv_schedules', [
            'user_id' => $otherSupervisor->id,
            'work_date' => '2026-11-09',
            'daily_activity' => 'Second SPV own schedule',
        ]);

        $this->actingAs($manager)->post(route('hr.operations.action', [
            'module' => 'spv-schedule',
            'id' => $managerScheduleId,
        ]), [
            'action' => 'update',
            'work_date' => '2026-11-07',
            'daily_activity' => 'Updated own schedule',
            'shifts' => [[
                'outlet_id' => $outlet->id,
                'is_off' => '0',
                'start_time' => '13:00',
                'end_time' => '21:00',
            ]],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('spv_schedule_shifts', [
            'schedule_id' => $managerScheduleId,
            'outlet_id' => $outlet->id,
            'start_time' => '13:00',
            'end_time' => '21:00',
        ]);

        $this->actingAs($manager)->post(route('hr.operations.action', [
            'module' => 'spv-schedule',
            'id' => $otherScheduleId,
        ]), ['action' => 'delete'])->assertNotFound();
        $this->assertDatabaseHas('spv_schedules', ['id' => $otherScheduleId, 'user_id' => $supervisor->id]);

        $this->actingAs($manager)->post(route('hr.operations.action', [
            'module' => 'spv-schedule',
            'id' => $managerScheduleId,
        ]), ['action' => 'delete'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('spv_schedules', ['id' => $managerScheduleId]);
    }

    public function test_off_spv_schedule_is_highlighted_in_red(): void
    {
        [$outlet] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $this->assignSupervisorOutlet($supervisor, $outlet);

        $this->actingAs($manager)
            ->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
                'work_date' => '2026-11-24',
                'daily_activity' => 'Buka outlet',
                'shifts' => [[
                    'outlet_id' => $outlet->id,
                    'is_off' => '0',
                    'start_time' => '12:00',
                    'end_time' => '20:00',
                ]],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($supervisor)
            ->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
                'work_date' => '2026-11-24',
                'daily_activity' => 'Hari libur',
                'shifts' => [[
                    'outlet_id' => $outlet->id,
                    'is_off' => '1',
                    'start_time' => '',
                    'end_time' => '',
                ]],
            ])
            ->assertSessionHasNoErrors();

        $this->get(route('hr.operations.index', [
            'module' => 'spv-schedule',
            'month' => 11,
            'year' => 2026,
        ]))
            ->assertOk()
            ->assertSee('Ringkasan jadwal bulanan')
            ->assertSee($manager->name)
            ->assertSee($supervisor->name)
            ->assertSee('Masuk')
            ->assertSee('bg-red-50 text-red-800', false)
            ->assertSee('bg-red-100 px-2 py-0.5 font-semibold text-red-800', false)
            ->assertSee('OFF');
    }

    public function test_supervisor_can_export_shared_schedule_with_saved_outlet_hours(): void
    {
        [$outlet] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR, 'name' => 'Export SPV']);
        $otherSupervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR, 'name' => 'Hidden SPV']);
        foreach ([$supervisor, $otherSupervisor] as $assignedSupervisor) {
            $this->assignSupervisorOutlet($assignedSupervisor, $outlet);
        }

        foreach ([[$supervisor, '12:45', '20:55', 'Cek jadwal outlet'], [$otherSupervisor, '10:00', '18:00', 'Tidak boleh ikut ekspor']] as [$owner, $start, $end, $activity]) {
            $this->actingAs($owner)->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
                'work_date' => '2026-11-16',
                'daily_activity' => $activity,
                'shifts' => [[
                    'outlet_id' => $outlet->id,
                    'is_off' => '0',
                    'start_time' => $start,
                    'end_time' => $end,
                ]],
            ])->assertSessionHasNoErrors();
        }

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'spv-schedule', 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Ekspor jadwal Excel');

        $response = $this->get(route('hr.operations.spv-schedules.export', ['month' => 11, 'year' => 2026]));
        $response->assertDownload('jadwal-spv-manager-2026-11.xlsx');
        $temporaryPath = tempnam(sys_get_temp_dir(), 'zocco-spv-schedule-export-');

        try {
            file_put_contents($temporaryPath, $response->streamedContent());
            $workbook = IOFactory::load($temporaryPath);
            $sheet = $workbook->getActiveSheet();
            $rows = $sheet->toArray();
            $freezePane = $sheet->getFreezePane();
            $filterRange = $sheet->getAutoFilter()->getRange();
            $workbook->disconnectWorksheets();

            self::assertSame('JADWAL SHIFT SPV / MANAGER', $rows[0][0]);
            self::assertSame('Jam mulai', $rows[4][4]);
            self::assertSame('12:45', $rows[5][4]);
            self::assertSame('20:55', $rows[5][5]);
            self::assertSame('Export SPV', $rows[5][2]);
            self::assertSame('Cek jadwal outlet', $rows[5][8]);
            self::assertSame('A6', $freezePane);
            self::assertSame('A5:J7', $filterRange);
            self::assertStringContainsString('Hidden SPV', serialize($rows));
            self::assertStringContainsString('Tidak boleh ikut ekspor', serialize($rows));
        } finally {
            @unlink($temporaryPath);
        }
    }

    public function test_admin_can_create_a_schedule_for_a_manager_or_supervisor(): void
    {
        [$outlet] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'spv-schedule']))
            ->assertOk()
            ->assertSee('x-model="selectedUser"', false)
            ->assertSee('Pilih SPV / Manager');

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
            'user_id' => $manager->id,
            'work_date' => '2026-11-08',
            'daily_activity' => 'Admin managed schedule',
            'shifts' => [[
                'outlet_id' => $outlet->id,
                'is_off' => '0',
                'start_time' => '12:50',
                'end_time' => '20:50',
            ]],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('spv_schedules', [
            'user_id' => $manager->id,
            'work_date' => '2026-11-08',
            'updated_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('spv_schedule_shifts', [
            'schedule_id' => DB::table('spv_schedules')->where('user_id', $manager->id)->value('id'),
            'outlet_id' => $outlet->id,
        ]);
    }

    public function test_spv_schedule_migration_moves_legacy_outlet_hours_into_linked_shifts(): void
    {
        $this->seed(OutletSeeder::class);
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $sulfat = Outlet::where('code', 'SULFAT')->firstOrFail();
        $heritage = Outlet::where('code', 'HERITAGE')->firstOrFail();
        $scheduleId = (string) Str::uuid();
        DB::table('spv_schedules')->insert([
            'id' => $scheduleId,
            'user_id' => $manager->id,
            'work_date' => '2026-11-10',
            'sulfat_hours' => '12.50 - 20.50',
            'heritage_hours' => 'OFF',
            'updated_by' => $manager->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::drop('spv_schedule_shifts');
        $migration = require database_path('migrations/2026_11_04_000002_create_spv_schedule_shifts_table.php');
        $migration->up();

        $this->assertDatabaseHas('spv_schedule_shifts', [
            'schedule_id' => $scheduleId,
            'outlet_id' => $sulfat->id,
            'start_time' => '12:50:00',
            'end_time' => '20:50:00',
        ]);
        $this->assertDatabaseHas('spv_schedule_shifts', [
            'schedule_id' => $scheduleId,
            'outlet_id' => $heritage->id,
            'start_time' => null,
            'end_time' => null,
            'is_off' => true,
        ]);
    }

    public function test_demo_supervisors_are_seeded_with_their_default_outlet_groups(): void
    {
        $this->seed([OutletSeeder::class, DivisionSeeder::class, UserSeeder::class]);

        $this->assertDatabaseHas('users', ['email' => 'spv@zocco.test', 'role' => User::ROLE_SUPERVISOR]);
        $this->assertDatabaseHas('users', ['email' => 'spv2@zocco.test', 'role' => User::ROLE_SUPERVISOR]);
        $this->assertEqualsCanonicalizing(
            ['ELPICO', 'MAD_BAKER'],
            DB::table('spv_outlet_assignments')
                ->join('users', 'users.id', '=', 'spv_outlet_assignments.user_id')
                ->join('outlets', 'outlets.id', '=', 'spv_outlet_assignments.outlet_id')
                ->where('users.email', 'spv@zocco.test')->pluck('outlets.code')->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['SULFAT', 'HERITAGE'],
            DB::table('spv_outlet_assignments')
                ->join('users', 'users.id', '=', 'spv_outlet_assignments.user_id')
                ->join('outlets', 'outlets.id', '=', 'spv_outlet_assignments.outlet_id')
                ->where('users.email', 'spv2@zocco.test')->pluck('outlets.code')->all(),
        );
    }

    public function test_admin_can_change_supervisor_outlets_and_the_schedule_is_scoped_to_them(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $outlets = collect([
            'SULFAT' => 'Zocco Sulfat',
            'HERITAGE' => 'Zocco Heritage',
            'MAD_BAKER' => 'Mad Baker',
            'ELPICO' => 'Elpico',
        ])->mapWithKeys(fn ($name, $code) => [$code => Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'code' => $code,
        ])]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'spv-assignments']))
            ->assertOk()
            ->assertSee('Kelola Akun SPV & Outlet')
            ->assertSee('Tambah akun SPV')
            ->assertSee($supervisor->email);

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'spv-assignments']), [
            'user_id' => $supervisor->id,
            'outlet_ids' => [$outlets['MAD_BAKER']->id, $outlets['ELPICO']->id],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('spv_outlet_assignments', [
            'user_id' => $supervisor->id,
            'outlet_id' => $outlets['MAD_BAKER']->id,
        ]);
        $this->assertDatabaseHas('spv_outlet_assignments', [
            'user_id' => $supervisor->id,
            'outlet_id' => $outlets['ELPICO']->id,
        ]);
        $this->assertDatabaseMissing('spv_outlet_assignments', [
            'user_id' => $supervisor->id,
            'outlet_id' => $outlets['SULFAT']->id,
        ]);

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'spv-schedule']))
            ->assertOk()
            ->assertSee('Mad Baker')
            ->assertSee('Elpico')
            ->assertSee('type="time"', false)
            ->assertSee('Jam mulai')
            ->assertSee('Jam selesai')
            ->assertSee('+ Tambah outlet')
            ->assertSee('OFF');

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
            'work_date' => '2026-11-12',
            'shifts' => [
                [
                    'outlet_id' => $outlets['MAD_BAKER']->id,
                    'is_off' => '0',
                    'start_time' => '13:00',
                    'end_time' => '21:00',
                ],
                [
                    'outlet_id' => $outlets['ELPICO']->id,
                    'is_off' => '0',
                    'start_time' => '17:00',
                    'end_time' => '22:00',
                ],
            ],
            'daily_activity' => 'Cek outlet SPV',
        ])->assertSessionHasNoErrors();

        $scheduleId = DB::table('spv_schedules')->where('user_id', $supervisor->id)->where('work_date', '2026-11-12')->value('id');
        $this->assertDatabaseHas('spv_schedule_shifts', [
            'schedule_id' => $scheduleId,
            'outlet_id' => $outlets['MAD_BAKER']->id,
            'start_time' => '13:00',
            'end_time' => '21:00',
        ]);
        $this->assertDatabaseHas('spv_schedule_shifts', [
            'schedule_id' => $scheduleId,
            'outlet_id' => $outlets['ELPICO']->id,
            'start_time' => '17:00',
            'end_time' => '22:00',
        ]);

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'spv-assignments']), [
            'user_id' => $supervisor->id,
            'outlet_ids' => [$outlets['MAD_BAKER']->id],
        ])->assertSessionHasNoErrors();

        $this->actingAs($supervisor)->post(route('hr.operations.action', [
            'module' => 'spv-schedule',
            'id' => $scheduleId,
        ]), [
            'action' => 'update',
            'work_date' => '2026-11-12',
            'shifts' => [[
                'outlet_id' => $outlets['MAD_BAKER']->id,
                'is_off' => '0',
                'start_time' => '14:00',
                'end_time' => '22:00',
            ]],
            'daily_activity' => 'Update kegiatan',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('spv_schedule_shifts', [
            'schedule_id' => $scheduleId,
            'outlet_id' => $outlets['MAD_BAKER']->id,
            'start_time' => '14:00',
            'end_time' => '22:00',
        ]);
        $this->assertDatabaseHas('spv_schedule_shifts', [
            'schedule_id' => $scheduleId,
            'outlet_id' => $outlets['ELPICO']->id,
            'start_time' => '17:00',
            'end_time' => '22:00',
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
            'work_date' => '2026-11-13',
            'shifts' => [[
                'outlet_id' => $outlets['SULFAT']->id,
                'is_off' => '0',
                'start_time' => '12:50',
                'end_time' => '20:50',
            ]],
        ])->assertSessionHasErrors('shifts.0.outlet_id');

        $this->assertDatabaseMissing('spv_schedules', [
            'user_id' => $supervisor->id,
            'work_date' => '2026-11-13',
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
            'work_date' => '2026-11-14',
            'shifts' => [[
                'outlet_id' => $outlets['MAD_BAKER']->id,
                'is_off' => '1',
            ]],
            'daily_activity' => 'Libur seluruh outlet tugas',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('spv_schedules', [
            'user_id' => $supervisor->id,
            'work_date' => '2026-11-14',
            'mad_baker_hours' => 'OFF',
            'is_off' => true,
        ]);
        $this->assertDatabaseHas('spv_schedule_shifts', [
            'schedule_id' => DB::table('spv_schedules')->where('user_id', $supervisor->id)->where('work_date', '2026-11-14')->value('id'),
            'outlet_id' => $outlets['MAD_BAKER']->id,
            'is_off' => true,
            'start_time' => null,
            'end_time' => null,
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'spv-schedule']), [
            'work_date' => '2026-11-15',
            'shifts' => [[
                'outlet_id' => $outlets['MAD_BAKER']->id,
                'is_off' => '0',
                'start_time' => '19:00',
                'end_time' => '11:00',
            ]],
        ])->assertSessionHasErrors('shifts.0.end_time');

        $this->assertDatabaseMissing('spv_schedules', [
            'user_id' => $supervisor->id,
            'work_date' => '2026-11-15',
        ]);
    }

    public function test_manager_can_create_update_deactivate_and_reactivate_supervisor_accounts(): void
    {
        [$firstOutlet] = $this->createWorkplace();
        $secondOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Second Test Outlet',
            'code' => 'SECOND',
        ]);
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $this->actingAs($manager)
            ->get(route('hr.operations.index', ['module' => 'spv-assignments']))
            ->assertOk()
            ->assertSee('Tambah akun SPV');

        $this->post(route('hr.operations.store', ['module' => 'spv-assignments']), [
            'account_action' => 'create',
            'name' => 'New SPV Account',
            'email' => 'new.spv@example.test',
            'password' => 'secure-pass-123',
            'password_confirmation' => 'secure-pass-123',
            'outlet_ids' => [$firstOutlet->id],
        ])->assertSessionHasNoErrors();

        $supervisor = User::where('email', 'new.spv@example.test')->firstOrFail();
        $this->get(route('hr.operations.index', ['module' => 'spv-assignments']))
            ->assertOk()
            ->assertSee('Nonaktifkan akun SPV')
            ->assertSee('New SPV Account');
        $this->assertSame(User::ROLE_SUPERVISOR, $supervisor->role);
        $this->assertTrue($supervisor->is_active);
        $this->assertNotSame('secure-pass-123', $supervisor->password);
        $this->assertDatabaseHas('spv_outlet_assignments', [
            'user_id' => $supervisor->id,
            'outlet_id' => $firstOutlet->id,
        ]);

        $this->post(route('hr.operations.store', ['module' => 'spv-assignments']), [
            'account_action' => 'update',
            'user_id' => $supervisor->id,
            'name' => 'Updated SPV Name',
            'email' => 'updated.spv@example.test',
            'password' => 'another-pass-123',
            'password_confirmation' => 'another-pass-123',
            'outlet_ids' => [$secondOutlet->id],
        ])->assertSessionHasNoErrors();
        $this->get(route('hr.operations.index', ['module' => 'spv-assignments']))
            ->assertOk()
            ->assertSee('Updated SPV Name');
        $this->assertDatabaseHas('users', [
            'id' => $supervisor->id,
            'name' => 'Updated SPV Name',
            'email' => 'updated.spv@example.test',
        ]);
        $this->assertDatabaseMissing('spv_outlet_assignments', [
            'user_id' => $supervisor->id,
            'outlet_id' => $firstOutlet->id,
        ]);
        $this->assertDatabaseHas('spv_outlet_assignments', [
            'user_id' => $supervisor->id,
            'outlet_id' => $secondOutlet->id,
        ]);

        $this->post(route('hr.operations.action', [
            'module' => 'spv-assignments',
            'id' => $supervisor->id,
        ]), [
            'action' => 'deactivate-user',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $supervisor->id, 'is_active' => false]);
        $this->assertDatabaseHas('spv_outlet_assignments', [
            'user_id' => $supervisor->id,
            'outlet_id' => $secondOutlet->id,
        ]);

        $this->post(route('hr.operations.action', [
            'module' => 'spv-assignments',
            'id' => $supervisor->id,
        ]), [
            'action' => 'activate-user',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $supervisor->id, 'is_active' => true]);
    }

    public function test_non_managers_cannot_manage_supervisor_accounts(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'spv-assignments']))
            ->assertForbidden();
    }

    public function test_linked_staff_can_open_the_leave_request_module(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $staffUser = User::factory()->create(['role' => User::ROLE_USER]);
        Employee::create([
            'user_id' => $staffUser->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Test Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        $this->actingAs($staffUser)
            ->get(route('hr.operations.index', ['module' => 'leave']))
            ->assertOk()
            ->assertSee('Ajukan izin / libur');
    }

    public function test_resigned_staff_are_hidden_and_rejected_as_leave_replacements(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Replacement Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
        ]);
        Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Available Replacement',
            'employment_status' => Employee::STATUS_CONTRACT,
        ]);
        $resignedReplacement = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Resigned Replacement',
            'employment_status' => Employee::STATUS_RESIGNED,
        ]);

        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'leave']))
            ->assertOk()
            ->assertSee('Available Replacement')
            ->assertDontSee('Resigned Replacement');

        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(8, 0));
        $this->post(route('hr.operations.store', ['module' => 'leave']), [
            'request_type' => 'off',
            'requested_date' => '2026-11-24',
            'replacement_employee_id' => $resignedReplacement->id,
            'reason' => 'Pengajuan hari libur',
        ])->assertSessionHasErrors('replacement_employee_id');

        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_attendance_exception_explains_missing_schedule_and_allows_request_before_same_day_shift(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $staffUser = User::factory()->create(['role' => User::ROLE_USER]);
        $employee = Employee::create([
            'user_id' => $staffUser->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Exception Request Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $this->travelTo(now()->setDate(2026, 11, 4)->setTime(6, 0));
        Storage::fake('public');

        $this->actingAs($staffUser)->from(route('hr.operations.index', ['module' => 'leave']))
            ->post(route('hr.operations.store', ['module' => 'leave']), [
                'request_type' => 'attendance_exception',
                'work_date' => '2026-11-05',
                'exception_type' => 'disaster',
                'reason' => 'Keperluan darurat',
                'evidence' => UploadedFile::fake()->image('disaster.jpg'),
            ])
            ->assertRedirect(route('hr.operations.index', ['module' => 'leave']))
            ->assertSessionHasErrors([
                'work_date' => 'Jadwal shift kerja untuk tanggal tersebut belum tersedia. Minta Leader mengatur jadwal terlebih dahulu.',
            ]);
        $this->assertDatabaseCount('attendance_exceptions', 0);

        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-11-04',
            'shift_code' => '1',
            'created_by' => $staffUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post(route('hr.operations.store', ['module' => 'leave']), [
            'request_type' => 'attendance_exception',
            'work_date' => '2026-11-04',
            'exception_type' => 'disaster',
            'reason' => 'Kondisi darurat sebelum shift',
            'evidence' => UploadedFile::fake()->image('disaster.jpg'),
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance_exceptions', [
            'employee_id' => $employee->id,
            'work_date' => '2026-11-04',
            'status' => 'pending',
        ]);
    }

    public function test_leader_can_request_attendance_exception_for_active_staff_only_in_their_division(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $otherDivision = Division::create([
            'code' => 'OTHER',
            'name' => 'Other Division',
        ]);
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Exception Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
        ]);
        $staff = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Division Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
        ]);
        $resignedStaff = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Resigned Staff',
            'employment_status' => Employee::STATUS_RESIGNED,
        ]);
        $otherDivisionStaff = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $otherDivision->id,
            'full_name' => 'Other Division Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
        ]);
        $this->travelTo(now()->setDate(2026, 11, 4)->setTime(6, 0));
        Storage::fake('public');

        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'leave']))
            ->assertOk()
            ->assertSee('Nama karyawan')
            ->assertSee('Division Staff')
            ->assertDontSee('Resigned Staff')
            ->assertDontSee('Other Division Staff');

        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $staff->id,
            'work_date' => '2026-11-04',
            'shift_code' => '1',
            'created_by' => $leader->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'request_type' => 'attendance_exception',
            'employee_id' => $staff->id,
            'work_date' => '2026-11-04',
            'exception_type' => 'other',
            'exception_type_detail' => 'Keperluan keluarga',
            'reason' => 'Kondisi darurat sebelum shift',
            'evidence' => UploadedFile::fake()->createWithContent(
                'disaster.heic',
                pack('N', 20).'ftypheic'.pack('N', 0).'heic',
            ),
        ];
        $this->post(route('hr.operations.store', ['module' => 'leave']), $payload)
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendance_exceptions', [
            'employee_id' => $staff->id,
            'work_date' => '2026-11-04',
            'exception_type' => 'other',
            'exception_type_detail' => 'Keperluan keluarga',
            'status' => 'pending',
        ]);

        $this->post(route('hr.operations.store', ['module' => 'leave']), [
            ...$payload,
            'exception_type_detail' => '',
            'evidence' => UploadedFile::fake()->image('disaster.jpg'),
        ])->assertSessionHasErrors('exception_type_detail');
        $this->post(route('hr.operations.store', ['module' => 'leave']), [
            ...$payload,
            'employee_id' => $otherDivisionStaff->id,
            'evidence' => UploadedFile::fake()->image('disaster.jpg'),
        ])->assertSessionHasErrors('employee_id');
        $this->post(route('hr.operations.store', ['module' => 'leave']), [
            ...$payload,
            'employee_id' => $resignedStaff->id,
            'evidence' => UploadedFile::fake()->image('disaster.jpg'),
        ])->assertSessionHasErrors('employee_id');
        $this->assertDatabaseCount('attendance_exceptions', 1);
    }

    public function test_supervisor_can_approve_a_leave_request_and_add_an_izin_schedule(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Test Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $requestId = (string) Str::uuid();
        DB::table('leave_requests')->insert([
            'id' => $requestId,
            'employee_id' => $employee->id,
            'request_type' => 'off',
            'requested_date' => '2026-11-09',
            'reason' => 'Kebutuhan keluarga',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.action', [
            'module' => 'approvals',
            'id' => $requestId,
        ]), [
            'type' => 'leave_requests',
            'action' => 'approve',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leave_requests', ['id' => $requestId, 'status' => 'approved']);
        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-11-09',
            'shift_code' => 'IZIN',
        ]);

        $rejectedRequestId = (string) Str::uuid();
        DB::table('leave_requests')->insert([
            'id' => $rejectedRequestId,
            'employee_id' => $employee->id,
            'request_type' => 'off',
            'requested_date' => '2026-11-10',
            'reason' => 'Kebutuhan keluarga',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs($supervisor)
            ->from(route('hr.operations.index', ['module' => 'approvals']))
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $rejectedRequestId]), [
                'type' => 'leave_requests',
                'action' => 'reject',
            ])->assertSessionHasErrors('decision_note');
        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $rejectedRequestId]), [
                'type' => 'leave_requests',
                'action' => 'reject',
                'decision_note' => 'Jadwal pengganti belum tersedia.',
            ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leave_requests', [
            'id' => $rejectedRequestId,
            'status' => 'rejected',
            'decision_note' => 'Jadwal pengganti belum tersedia.',
        ]);
        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'approvals']))
            ->assertOk()
            ->assertSee('Alasan penolakan:')
            ->assertSee('Jadwal pengganti belum tersedia.');
    }

    public function test_leader_cannot_approve_a_leave_request_from_the_leave_page(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Test Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Test Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $requestId = (string) Str::uuid();
        $requestedDate = now()->toDateString();
        DB::table('leave_requests')->insert([
            'id' => $requestId,
            'employee_id' => $employee->id,
            'request_type' => 'off',
            'requested_date' => $requestedDate,
            'reason' => 'Kebutuhan keluarga',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'leave']))
            ->assertOk()
            ->assertSee('data-leave-form-switcher', false)
            ->assertSee('data-leave-form-tab="leave"', false)
            ->assertSee('data-leave-form-panel="exception"', false)
            ->assertDontSee(route('hr.operations.action', ['module' => 'leave', 'id' => $requestId]), false);

        $this->post(route('hr.operations.action', [
            'module' => 'leave',
            'id' => $requestId,
        ]), [
            'action' => 'approve',
        ])->assertForbidden();

        $this->assertDatabaseHas('leave_requests', ['id' => $requestId, 'status' => 'pending']);
        $this->assertDatabaseMissing('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => $requestedDate,
        ]);
    }

    public function test_only_supervisors_can_approve_leave_requests_from_approvals(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Test Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $requestId = (string) Str::uuid();
        $requestedDate = now()->toDateString();
        DB::table('leave_requests')->insert([
            'id' => $requestId,
            'employee_id' => $employee->id,
            'request_type' => 'off',
            'requested_date' => $requestedDate,
            'reason' => 'Kebutuhan keluarga',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([User::ROLE_MANAGER, User::ROLE_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->post(route('hr.operations.action', [
                'module' => 'approvals',
                'id' => $requestId,
            ]), [
                'type' => 'leave_requests',
                'action' => 'approve',
            ])->assertForbidden();
        }

        $this->assertDatabaseHas('leave_requests', ['id' => $requestId, 'status' => 'pending']);
        $this->assertDatabaseMissing('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => $requestedDate,
        ]);
    }

    public function test_additional_off_request_is_blocked_after_four_monthly_off_days(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $staffUser = User::factory()->create(['role' => User::ROLE_USER]);
        $employee = Employee::create([
            'user_id' => $staffUser->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'OFF Quota Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        foreach (['2026-11-05', '2026-11-06', '2026-11-09', '2026-11-10'] as $date) {
            DB::table('staff_schedules')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => $date,
                'shift_code' => 'OFF',
                'created_by' => $staffUser->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->travelTo(now()->setDate(2026, 11, 4)->setTime(8, 0));
        $this->actingAs($staffUser)->from(route('hr.operations.index', ['module' => 'leave']))
            ->post(route('hr.operations.store', ['module' => 'leave']), [
                'request_type' => 'off',
                'requested_date' => '2026-11-11',
                'reason' => 'Permohonan tambahan OFF',
            ])
            ->assertRedirect(route('hr.operations.index', ['module' => 'leave']))
            ->assertSessionHasErrors(['requested_date' => 'Jatah empat hari OFF bulanan sudah habis.']);

        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_contract_leave_is_separate_from_monthly_off_and_requires_same_division_replacement(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Contract Leave Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'contract_starts_at' => '2026-11-01',
            'contract_ends_at' => '2027-04-30',
            'daily_base_salary' => 80_000,
        ]);
        $replacement = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Contract Leave Replacement',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'] as $date) {
            DB::table('staff_schedules')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => $date,
                'shift_code' => 'OFF',
                'created_by' => $admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $requestId = (string) Str::uuid();
        DB::table('leave_requests')->insert([
            'id' => $requestId,
            'employee_id' => $employee->id,
            'request_type' => 'contract_leave',
            'requested_date' => '2026-12-10',
            'reason' => 'Cuti kontrak',
            'replacement_employee_id' => $replacement->id,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.action', [
            'module' => 'approvals',
            'id' => $requestId,
        ]), [
            'type' => 'leave_requests',
            'action' => 'approve',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leave_requests', ['id' => $requestId, 'status' => 'approved']);
        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-12-10',
            'shift_code' => 'CUTI',
        ]);
    }

    public function test_payroll_must_be_approved_before_it_can_be_marked_paid(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Test Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $payrollId = (string) Str::uuid();
        DB::table('payrolls')->insert([
            'id' => $payrollId,
            'employee_id' => $employee->id,
            'period_month' => 11,
            'period_year' => 2026,
            'generated_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actionUrl = route('hr.operations.action', ['module' => 'payroll', 'id' => $payrollId]);
        $this->actingAs($supervisor)->post($actionUrl, ['action' => 'mark-paid'])->assertSessionHasErrors('operation');
        $this->assertDatabaseHas('payrolls', ['id' => $payrollId, 'status' => 'draft']);

        $this->post($actionUrl, ['action' => 'approve']);
        $this->assertDatabaseHas('payrolls', ['id' => $payrollId, 'status' => 'approved']);

        $this->post($actionUrl, ['action' => 'mark-paid']);
        $this->assertDatabaseHas('payrolls', ['id' => $payrollId, 'status' => 'paid']);
    }

    public function test_payroll_is_created_automatically_for_selected_period_and_uses_the_25th_cutoff(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Automatic Payroll Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        foreach (['2026-09-10', '2026-09-26'] as $date) {
            DB::table('attendance_logs')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => $date,
                'punches' => json_encode(['07:00', '15:00']),
                'finger_count' => 2,
                'late_minutes' => 0,
                'work_hours' => 8,
                'absence_status' => 'present',
                'exception_confirmed' => false,
                'makeup_minutes' => 0,
                'penalty_amount' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $payrollUrl = route('hr.operations.index', [
            'module' => 'payroll',
            'month' => 9,
            'year' => 2026,
        ]);
        $this->actingAs($supervisor)->get($payrollUrl)
            ->assertOk()
            ->assertSee('AUTOMATIC PAYROLL STAFF')
            ->assertSee('SUBTOTAL GAJI + LEMBUR')
            ->assertSee('TOTAL GAJI DITERIMA')
            ->assertSee('RINGKASAN PAYROLL');

        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'period_month' => 9,
            'period_year' => 2026,
            'work_days' => 27,
            'kpi_max_score' => 30,
            'gross_total' => 2_160_000,
            'status' => 'draft',
        ]);

        $this->get($payrollUrl)->assertOk();
        $this->assertSame(1, DB::table('payrolls')
            ->where('employee_id', $employee->id)
            ->where('period_month', 9)
            ->where('period_year', 2026)
            ->count());
    }

    public function test_training_payroll_is_not_held_for_fewer_than_26_attendance_days(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Training Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_TRAINING,
            'daily_base_salary' => 80_000,
        ]);
        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'punches' => json_encode(['07:00', '15:00']),
            'finger_count' => 2,
            'late_minutes' => 0,
            'work_hours' => 8,
            'absence_status' => 'present',
            'exception_confirmed' => false,
            'makeup_minutes' => 0,
            'penalty_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertDontSee('Payroll ditahan sampai syarat kehadiran training terpenuhi.');

        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'period_month' => 9,
            'period_year' => 2026,
            'status' => 'draft',
        ]);
    }

    public function test_payroll_page_explains_when_attendance_staff_are_not_yet_assigned(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'full_name' => 'Unassigned Attendance Staff',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);
        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-10',
            'punches' => json_encode(['07:00', '15:00']),
            'finger_count' => 2,
            'late_minutes' => 0,
            'work_hours' => 8,
            'absence_status' => 'present',
            'exception_confirmed' => false,
            'makeup_minutes' => 0,
            'penalty_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertSee('staf dengan presensi yang belum dialokasikan');

        $this->assertDatabaseMissing('payrolls', [
            'employee_id' => $employee->id,
            'period_month' => 9,
            'period_year' => 2026,
        ]);
    }

    public function test_payroll_filters_and_collapsed_slips_reflect_only_matching_records(): void
    {
        [$firstOutlet, $division] = $this->createWorkplace();
        $secondOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Second Test Outlet',
            'code' => 'TEST-2',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $paidEmployee = Employee::create([
            'outlet_id' => $firstOutlet->id,
            'division_id' => $division->id,
            'employee_number' => 'EMP-PAID',
            'fingerprint_id' => 'FP-PAID',
            'full_name' => 'Paid Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $draftEmployee = Employee::create([
            'outlet_id' => $secondOutlet->id,
            'division_id' => $division->id,
            'employee_number' => 'EMP-DRAFT',
            'fingerprint_id' => 'FP-DRAFT',
            'full_name' => 'Draft Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 90_000,
        ]);
        $inactiveEmployee = Employee::create([
            'outlet_id' => $secondOutlet->id,
            'division_id' => $division->id,
            'full_name' => 'No Attendance Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 90_000,
        ]);
        foreach ([$paidEmployee, $draftEmployee] as $employee) {
            DB::table('attendance_logs')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => '2026-09-10',
                'punches' => json_encode(['07:00', '15:00']),
                'finger_count' => 2,
                'late_minutes' => 0,
                'work_hours' => 8,
                'absence_status' => 'present',
                'exception_confirmed' => false,
                'makeup_minutes' => 0,
                'penalty_amount' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $url = route('hr.operations.index', ['module' => 'payroll', 'month' => 9, 'year' => 2026]);
        $this->actingAs($admin)->get($url)->assertOk();
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $inactiveEmployee->id,
            'period_month' => 9,
            'period_year' => 2026,
            'work_days' => 27,
            'gross_total' => 2_430_000,
        ]);
        DB::table('payrolls')->where('employee_id', $paidEmployee->id)->update(['status' => 'paid']);

        $this->get(route('hr.operations.index', [
            'module' => 'payroll',
            'month' => 9,
            'year' => 2026,
            'payroll_status' => 'paid',
            'payroll_search' => 'FP-PAID',
        ]))
            ->assertOk()
            ->assertSee('Paid Staff')
            ->assertDontSee('Draft Staff')
            ->assertSee('Menampilkan 1 slip sesuai filter.')
            ->assertSee('Ringkasan untuk 1 slip yang sedang ditampilkan.')
            ->assertSee('<details class="payroll-entry', false)
            ->assertSee('Sudah dibayar')
            ->assertSee('data-auto-submit', false)
            ->assertDontSee('Filter slip')
            ->assertDontSee('Tampilkan</button>', false);

        $this->get(route('hr.operations.index', [
            'module' => 'payroll',
            'month' => 9,
            'year' => 2026,
            'payroll_status' => 'unpaid',
        ]))
            ->assertOk()
            ->assertSee('Draft Staff')
            ->assertSee('No Attendance Staff')
            ->assertDontSee('Paid Staff')
            ->assertSee('Menampilkan 2 slip sesuai filter.');

        $this->get(route('hr.operations.index', [
            'module' => 'payroll',
            'month' => 9,
            'year' => 2026,
            'outlet_id' => $secondOutlet->id,
        ]))
            ->assertOk()
            ->assertSee('Draft Staff')
            ->assertSee('No Attendance Staff')
            ->assertDontSee('Paid Staff')
            ->assertSee('Menampilkan 2 slip sesuai filter.');
    }

    public function test_supervisor_payroll_is_limited_to_assigned_outlets(): void
    {
        [$assignedOutlet, $division] = $this->createWorkplace();
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Test Outlet',
            'code' => 'OTHER',
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $assignedOutlet);
        $assignedEmployee = Employee::create([
            'outlet_id' => $assignedOutlet->id,
            'division_id' => $division->id,
            'full_name' => 'Assigned Outlet Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $otherEmployee = Employee::create([
            'outlet_id' => $otherOutlet->id,
            'division_id' => $division->id,
            'full_name' => 'Other Outlet Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        foreach ([$assignedEmployee, $otherEmployee] as $employee) {
            DB::table('attendance_logs')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => '2026-09-10',
                'punches' => json_encode(['07:00', '15:00']),
                'finger_count' => 2,
                'late_minutes' => 0,
                'work_hours' => 8,
                'absence_status' => 'present',
                'exception_confirmed' => false,
                'makeup_minutes' => 0,
                'penalty_amount' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Assigned Outlet Staff')
            ->assertDontSee('Other Outlet Staff');
        $this->assertDatabaseHas('payrolls', ['employee_id' => $assignedEmployee->id, 'period_month' => 9, 'period_year' => 2026]);
        $this->assertDatabaseMissing('payrolls', ['employee_id' => $otherEmployee->id, 'period_month' => 9, 'period_year' => 2026]);

        $outsidePayrollId = (string) Str::uuid();
        DB::table('payrolls')->insert([
            'id' => $outsidePayrollId,
            'employee_id' => $otherEmployee->id,
            'period_month' => 9,
            'period_year' => 2026,
            'generated_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->post(route('hr.operations.action', ['module' => 'payroll', 'id' => $outsidePayrollId]), [
            'action' => 'approve',
        ])->assertSessionHasErrors('operation');
        $this->assertDatabaseHas('payrolls', ['id' => $outsidePayrollId, 'status' => 'draft']);
    }

    public function test_payroll_is_generated_from_attendance_and_manual_components_survive_resync(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Payroll Attendance Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $employeeWithoutAttendance = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'No Attendance Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);
        foreach ([
            ['2026-11-02', 'present', 5],
            ['2026-11-03', 'present', 15],
            ['2026-11-04', 'present', 0],
            ['2026-11-01', 'forgot_finger', 0],
        ] as [$date, $status, $lateMinutes]) {
            DB::table('attendance_logs')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => $date,
                'punches' => json_encode(['07:00', '15:00']),
                'finger_count' => 2,
                'late_minutes' => $lateMinutes,
                'work_hours' => 8,
                'absence_status' => $status,
                'exception_confirmed' => false,
                'makeup_minutes' => 0,
                'penalty_amount' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 11, 'year' => 2026]))
            ->assertOk();

        $payroll = DB::table('payrolls')->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame(27, (int) $payroll->work_days);
        $this->assertSame(1, (int) $payroll->finger_violations);
        $this->assertSame(0, (int) $payroll->finger_deduction);
        $this->assertSame(2, (int) $payroll->late_count);
        $this->assertSame(20_000, (int) $payroll->late_deduction);
        $this->assertSame(2_160_000, (int) $payroll->gross_total);
        $this->assertSame(20_000, (int) $payroll->deduction_total);
        $this->assertSame(2_140_000, (int) $payroll->net_total);
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employeeWithoutAttendance->id,
            'work_days' => 27,
            'gross_total' => 1_620_000,
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'payroll_id' => $payroll->id,
            'work_days' => 25,
            'daily_salary' => 90_000,
            'bonus' => 20_000,
            'finger_violations' => 2,
            'finger_deduction' => 50_000,
            'late_count' => 3,
            'late_deduction' => 20_000,
            'material_deduction' => 3_000,
            'cash_advance' => 4_000,
            'warning_deduction' => 0,
            'kpi_score' => 30,
            'kpi_max_score' => 30,
            'notes' => 'Bonus telah diverifikasi.',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'work_days' => 25,
            'daily_salary' => 90_000,
            'overtime_shifts' => 0,
            'overtime_shift_rate' => 0,
            'overtime_hours' => 0,
            'overtime_minutes' => 0,
            'bonus' => 20_000,
            'finger_violations' => 2,
            'finger_deduction' => 50_000,
            'late_count' => 3,
            'late_deduction' => 20_000,
            'material_deduction' => 3_000,
            'cash_advance' => 4_000,
            'kpi_score' => null,
            'kpi_max_score' => 30,
            'gross_total' => 2_270_000,
            'deduction_total' => 77_000,
            'net_total' => 2_193_000,
            'notes' => 'Bonus telah diverifikasi.',
        ]);

        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-11-06',
            'punches' => json_encode(['07:00', '15:00']),
            'finger_count' => 2,
            'late_minutes' => 0,
            'work_hours' => 8,
            'absence_status' => 'present',
            'exception_confirmed' => false,
            'makeup_minutes' => 0,
            'penalty_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'work_days' => 25,
            'finger_violations' => 1,
            'finger_deduction' => 0,
            'late_count' => 2,
            'late_deduction' => 20_000,
            'overtime_shifts' => 0,
            'overtime_hours' => 0,
            'overtime_minutes' => 0,
            'bonus' => 20_000,
            'material_deduction' => 3_000,
            'cash_advance' => 4_000,
            'kpi_score' => null,
            'kpi_max_score' => 30,
            'notes' => 'Bonus telah diverifikasi.',
        ]);
        $this->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertSee('PEROLEHAN POINT KPI: — / 30')
            ->assertSee('Cross-check SOP otomatis')
            ->assertSee('Finger tidak lengkap')
            ->assertSee('dihitung 4 jam kerja');
    }

    public function test_supervisor_can_import_a_monthly_xls_log_and_match_employee_by_unique_name(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Ayu Test',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $path = $this->createMonthlyLogWorkbook();

        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors()->assertSessionHas('success');
        } finally {
            unlink($path);
        }

        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'finger_count' => 2,
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'fingerprint_id' => '22',
            'outlet_id' => $outlet->id,
        ]);
        $this->assertDatabaseHas('attendance_imports', [
            'original_name' => 'monthly-log.xls',
            'outlet_id' => $outlet->id,
            'period_month' => 9,
            'period_year' => 2026,
            'rows_total' => 1,
        ]);
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'period_month' => 9,
            'period_year' => 2026,
            'work_days' => 27,
            'daily_salary' => 80_000,
            'gross_total' => 2_160_000,
            'status' => 'draft',
        ]);

        $this->get(route('hr.operations.index', [
            'module' => 'attendance',
            'month' => 9,
            'year' => 2026,
        ]))->assertOk()->assertSee('Ayu Test')->assertSee('01 September 2026');

        $this->get(route('hr.operations.index', ['module' => 'attendance']))
            ->assertOk()
            ->assertSee('Ayu Test')
            ->assertSee('01 September 2026')
            ->assertSee('Tampilkan data');
    }

    public function test_supervisor_can_import_xor_obfuscated_fingerprint_txt_logs(): void
    {
        [$outlet] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'employee_number' => '11',
            'full_name' => 'Zein Test',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $plainText = "No\tMchn\tEnNo\t\tName\t\tMode\tIOMd\tDateTime\t\r\n"
            ."1\t1\t0000000011\t\tZILONG\t\t1\t1\t2026/09/01  06:42:15\t\r\n"
            ."2\t1\t0000000011\t\tZILONG\t\t1\t2\t2026/09/01  14:32:15\t\r\n";
        $binary = $plainText ^ str_repeat("\xD7", strlen($plainText));
        $path = tempnam(sys_get_temp_dir(), 'zocco-fingerprint-log-');
        file_put_contents($path, $binary);

        try {
            $upload = new UploadedFile($path, 'GLogData_1.txt', 'application/octet-stream', null, true);
            $previewUpload = new UploadedFile($path, 'GLogData_1.txt', 'application/octet-stream', null, true);
            $this->actingAs($supervisor)->postJson(route('hr.operations.attendance.preview'), [
                'file' => $previewUpload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertOk()
                ->assertJsonCount(2, 'punches')
                ->assertJsonPath('punches.0.fingerprint_id', '11');

            $this->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors()->assertSessionHas('success');
        } finally {
            unlink($path);
        }

        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'finger_count' => 2,
        ]);
        $this->assertDatabaseHas('attendance_imports', [
            'original_name' => 'GLogData_1.txt',
            'outlet_id' => $outlet->id,
            'period_month' => 9,
            'period_year' => 2026,
            'rows_total' => 1,
        ]);
    }

    public function test_import_creates_profile_for_report_staff_without_existing_profile(): void
    {
        [$outlet] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $path = $this->createMonthlyLogWorkbook();

        try {
            $previewPath = $this->createMonthlyLogWorkbook();
            try {
                $previewUpload = new UploadedFile($previewPath, 'monthly-log-preview.xls', 'application/vnd.ms-excel', null, true);
                $this->actingAs($supervisor)->postJson(route('hr.operations.attendance.preview'), [
                    'file' => $previewUpload,
                    'import_outlet_id' => $outlet->id,
                    'period_month' => 9,
                    'period_year' => 2026,
                ])->assertOk()
                    ->assertJsonFragment([
                        'full_name' => 'Ayu Test',
                        'pending_import' => true,
                        'outlet_id' => $outlet->id,
                    ]);
            } finally {
                unlink($previewPath);
            }
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $response = $this->actingAs($supervisor)
                ->post(route('hr.operations.store', ['module' => 'attendance']), [
                    'file' => $upload,
                    'import_outlet_id' => $outlet->id,
                    'period_month' => 9,
                    'period_year' => 2026,
                ]);
        } finally {
            unlink($path);
        }

        $response->assertSessionHasNoErrors()->assertSessionHas('success');
        $employee = Employee::where('outlet_id', $outlet->id)
            ->where('full_name', 'Ayu Test')
            ->firstOrFail();
        $this->assertSame(Employee::STATUS_PENDING_ASSIGNMENT, $employee->employment_status);
        $this->assertSame(0, $employee->daily_base_salary);
        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
        ]);
        $this->assertDatabaseCount('attendance_imports', 1);
    }

    public function test_attendance_preview_and_import_only_use_staff_from_selected_outlet(): void
    {
        [$assignedOutlet] = $this->createWorkplace();
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Outlet',
            'code' => 'OTHER',
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $assignedOutlet);
        $otherEmployee = Employee::create([
            'outlet_id' => $otherOutlet->id,
            'employee_number' => '22',
            'full_name' => 'Other Outlet Staff',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);
        $selectedEmployee = Employee::create([
            'outlet_id' => $assignedOutlet->id,
            'employee_number' => '23',
            'full_name' => 'Selected Outlet Staff',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'attendance']))
            ->assertOk()
            ->assertSee($assignedOutlet->name)
            ->assertDontSee($otherOutlet->name);

        $previewPath = $this->createMonthlyLogWorkbook('Old Machine Name', 23);
        try {
            $previewUpload = new UploadedFile($previewPath, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->postJson(route('hr.operations.attendance.preview'), [
                'file' => $previewUpload,
                'import_outlet_id' => $assignedOutlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertOk()
                ->assertJsonCount(1, 'employees')
                ->assertJsonPath('employees.0.id', $selectedEmployee->id)
                ->assertJsonPath('employees.0.outlet_id', $assignedOutlet->id)
                ->assertJsonPath('punches.0.fingerprint_id', '23');
        } finally {
            unlink($previewPath);
        }

        $path = $this->createMonthlyLogWorkbook('Other Outlet Staff', 22);
        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $otherOutlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasErrors('import_outlet_id');
        } finally {
            unlink($path);
        }

        $path = $this->createMonthlyLogWorkbook('Other Outlet Staff', 22);
        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $assignedOutlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasErrors('file');
        } finally {
            unlink($path);
        }

        $path = $this->createMonthlyLogWorkbook('Old Machine Name', 23);
        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $assignedOutlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors()->assertSessionHas('success');
        } finally {
            unlink($path);
        }

        $this->assertDatabaseHas('employees', [
            'id' => $otherEmployee->id,
            'outlet_id' => $otherOutlet->id,
        ]);
        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $selectedEmployee->id,
            'work_date' => '2026-09-01',
        ]);
        $this->assertDatabaseMissing('attendance_logs', [
            'employee_id' => $otherEmployee->id,
            'work_date' => '2026-09-01',
        ]);
    }

    public function test_attendance_import_creates_profile_for_unmatched_staff_but_skips_other_outlet_staff(): void
    {
        [$assignedOutlet] = $this->createWorkplace();
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Outlet',
            'code' => 'OTHER',
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $assignedOutlet);
        $employee = Employee::create([
            'outlet_id' => $assignedOutlet->id,
            'employee_number' => '22',
            'full_name' => 'Ayu Test',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);
        $otherEmployee = Employee::create([
            'outlet_id' => $otherOutlet->id,
            'employee_number' => '33',
            'full_name' => 'Other Outlet Staff',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);
        $upload = UploadedFile::fake()->createWithContent(
            'attendance.csv',
            "Employee ID,Date,Time,Name\n22,2026-09-01,06:35,Ayu Test\n99,2026-09-01,06:40,Unknown Staff\n33,2026-09-01,06:45,Other Outlet Staff\n",
        );
        $previewUpload = UploadedFile::fake()->createWithContent(
            'attendance-preview.csv',
            "Employee ID,Date,Time,Name\n99,2026-09-01,06:40,Unknown Staff\n",
        );
        $this->actingAs($supervisor)->postJson(route('hr.operations.attendance.preview'), [
            'file' => $previewUpload,
            'import_outlet_id' => $assignedOutlet->id,
            'period_month' => 9,
            'period_year' => 2026,
        ])->assertOk()
            ->assertJsonFragment([
                'full_name' => 'Unknown Staff',
                'pending_import' => true,
                'outlet_id' => $assignedOutlet->id,
            ]);

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
            'file' => $upload,
            'import_outlet_id' => $assignedOutlet->id,
            'period_month' => 9,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Other Outlet Staff'));

        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'outlet_id' => $assignedOutlet->id,
        ]);
        $this->assertDatabaseCount('attendance_imports', 1);
        $createdEmployee = Employee::where('full_name', 'Unknown Staff')->firstOrFail();
        $this->assertSame($assignedOutlet->id, $createdEmployee->outlet_id);
        $this->assertSame(Employee::STATUS_PENDING_ASSIGNMENT, $createdEmployee->employment_status);
        $this->assertSame(0, $createdEmployee->daily_base_salary);
        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $createdEmployee->id,
            'work_date' => '2026-09-01',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $otherEmployee->id,
            'outlet_id' => $otherOutlet->id,
        ]);
        $this->assertDatabaseMissing('attendance_logs', [
            'employee_id' => $otherEmployee->id,
            'work_date' => '2026-09-01',
        ]);
    }

    public function test_attendance_import_creates_new_profile_when_machine_number_belongs_to_other_outlet(): void
    {
        [$selectedOutlet] = $this->createWorkplace();
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Outlet',
            'code' => 'OTHER',
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $selectedOutlet);
        $otherEmployee = Employee::create([
            'outlet_id' => $otherOutlet->id,
            'employee_number' => '30',
            'fingerprint_id' => '30',
            'full_name' => 'Ataya',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);
        $upload = UploadedFile::fake()->createWithContent(
            'attendance.csv',
            "Employee ID,Date,Time,Name\n30,2026-09-01,06:35,RIZAL\n",
        );

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
            'file' => $upload,
            'import_outlet_id' => $selectedOutlet->id,
            'period_month' => 9,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $newEmployee = Employee::where('outlet_id', $selectedOutlet->id)
            ->where('full_name', 'RIZAL')
            ->firstOrFail();
        $this->assertNull($newEmployee->fingerprint_id);
        $this->assertNull($newEmployee->employee_number);
        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $newEmployee->id,
            'work_date' => '2026-09-01',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $otherEmployee->id,
            'outlet_id' => $otherOutlet->id,
            'full_name' => 'Ataya',
        ]);
    }

    public function test_attendance_import_keeps_logs_when_one_profile_matches_multiple_machine_numbers(): void
    {
        [$outlet] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'employee_number' => '22',
            'full_name' => 'Ayu Test',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);
        $upload = UploadedFile::fake()->createWithContent(
            'attendance.csv',
            "Employee ID,Date,Time,Name\n22,2026-09-01,06:35,Ayu Test\n23,2026-09-01,14:30,Ayu Test\n",
        );

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
            'file' => $upload,
            'import_outlet_id' => $outlet->id,
            'period_month' => 9,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'ID fingerprint tidak diubah'));

        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'finger_count' => 2,
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'outlet_id' => $outlet->id,
            'fingerprint_id' => null,
        ]);
        $this->assertDatabaseCount('attendance_imports', 1);
    }

    public function test_attendance_import_matches_machine_alias_for_fingerprint_id_eleven(): void
    {
        [$outlet] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => null,
            'employee_number' => '22',
            'full_name' => 'ZEIN',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);
        $upload = UploadedFile::fake()->createWithContent(
            'attendance.csv',
            "Employee ID,Date,Time,Name\n11,2026-09-01,06:35,ZILONG\n",
        );

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
            'file' => $upload,
            'import_outlet_id' => $outlet->id,
            'period_month' => 9,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'outlet_id' => $outlet->id,
            'fingerprint_id' => '11',
        ]);
    }

    public function test_attendance_import_does_not_change_staff_with_locked_payroll(): void
    {
        [$assignedOutlet] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $assignedOutlet);
        $employee = Employee::create([
            'outlet_id' => $assignedOutlet->id,
            'employee_number' => '22',
            'full_name' => 'Other Outlet Staff',
            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
            'daily_base_salary' => 0,
        ]);
        DB::table('payrolls')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'period_month' => 9,
            'period_year' => 2026,
            'daily_salary' => 0,
            'status' => 'approved',
            'generated_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $path = $this->createMonthlyLogWorkbook('Other Outlet Staff', 22);

        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $assignedOutlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasErrors('file');
        } finally {
            unlink($path);
        }

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'outlet_id' => $assignedOutlet->id,
        ]);
        $this->assertDatabaseCount('attendance_imports', 0);
    }

    public function test_imported_fingerprint_punches_generate_overtime_and_makeup_time_is_subtracted(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $outlet->update(['code' => 'MAD_BAKER']);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employee_number' => '22',
            'full_name' => 'Ayu Test',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'shift_code' => '1',
            'created_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $path = $this->createMonthlyLogWorkbook('Ayu Test', 22, ['06:30', '15:45']);

        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors()->assertSessionHas('success');
        } finally {
            unlink($path);
        }

        $payroll = DB::table('payrolls')->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame(75, (int) $payroll->overtime_minutes);
        $this->assertSame(1.25, (float) $payroll->overtime_hours);
        $this->assertSame(2_172_500, (int) $payroll->gross_total);
        $this->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertSee('LEMBUR OTOMATIS')
            ->assertSee('75 menit');

        DB::table('attendance_logs')->where('employee_id', $employee->id)->update([
            'makeup_minutes' => 15,
            'exception_confirmed' => true,
        ]);
        $secondEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employee_number' => '23',
            'full_name' => 'Mad Baker Shift 2 Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $secondEmployee->id,
            'work_date' => '2026-09-02',
            'shift_code' => '2',
            'created_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $secondEmployee->id,
            'work_date' => '2026-09-02',
            'punches' => json_encode(['13:00:00', '21:30:00']),
            'finger_count' => 2,
            'late_minutes' => 0,
            'work_hours' => 8,
            'absence_status' => 'present',
            'exception_confirmed' => false,
            'makeup_minutes' => 0,
            'penalty_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 9,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'overtime_minutes' => 60,
            'overtime_hours' => 1,
            'gross_total' => 2_170_000,
        ]);
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $secondEmployee->id,
            'overtime_minutes' => 30,
            'overtime_hours' => 0.5,
            'gross_total' => 2_165_000,
        ]);
    }

    public function test_supervisor_can_set_manual_shift_and_hourly_overtime_and_switch_back_to_automatic(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Manual Overtime Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        $payroll = DB::table('payrolls')->where('employee_id', $employee->id)->firstOrFail();

        $manualInput = [
            'payroll_id' => $payroll->id,
            'overtime_manual' => 1,
            'overtime_shifts' => 2,
            'overtime_shift_rate' => 50_000,
            'overtime_hours' => 1.5,
            'work_days' => 27,
            'daily_salary' => 80_000,
            'bonus' => 0,
            'finger_violations' => 0,
            'finger_deduction' => 0,
            'late_count' => 0,
            'late_deduction' => 0,
            'material_deduction' => 0,
            'cash_advance' => 0,
            'warning_deduction' => 0,
            'notes' => '',
        ];
        $this->post(route('hr.operations.store', ['module' => 'payroll']), $manualInput)
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'overtime_manual' => true,
            'overtime_shifts' => 2,
            'overtime_shift_rate' => 50_000,
            'overtime_shift_pay' => 100_000,
            'overtime_hours' => 1.5,
            'overtime_minutes' => 90,
            'gross_total' => 2_275_000,
        ]);

        $this->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'overtime_manual' => true,
            'overtime_shifts' => 2,
            'overtime_hours' => 1.5,
            'gross_total' => 2_275_000,
        ]);

        $this->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Manual oleh SPV')
            ->assertSee('LEMBUR SHIFT: 2 shift = Rp 100.000 · MANUAL SPV');

        $this->post(route('hr.operations.store', ['module' => 'payroll']), [
            ...$manualInput,
            'overtime_manual' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'overtime_manual' => false,
            'overtime_shifts' => 0,
            'overtime_hours' => 0,
            'gross_total' => 2_160_000,
        ]);
    }

    public function test_imported_punches_that_match_a_different_shift_generate_overtime_from_the_worked_shift(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $outlet->update(['code' => 'MAD_BAKER']);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employee_number' => '22',
            'full_name' => 'Shift Mismatch Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'shift_code' => '2',
            'created_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $path = $this->createMonthlyLogWorkbook('Shift Mismatch Staff', 22, ['06:30', '15:45']);

        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors()->assertSessionHas('success');
        } finally {
            unlink($path);
        }

        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'late_minutes' => 0,
            'warning_suggestion' => null,
        ]);
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'overtime_minutes' => 75,
            'overtime_hours' => 1.25,
        ]);
    }

    public function test_ambiguous_shift_is_read_only_for_leader_and_preserves_existing_exception(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Test Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employee_number' => '22',
            'full_name' => 'Ambiguous Shift Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'shift_code' => '2',
            'created_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $path = $this->createMonthlyLogWorkbook('Ambiguous Shift Staff', 22, ['10:00', '13:00']);

        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors();
        } finally {
            unlink($path);
        }

        $log = DB::table('attendance_logs')->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame(0, (int) $log->late_minutes);
        $this->assertSame('shift_mismatch', $log->exception_type);
        $this->assertNull($log->warning_suggestion);
        DB::table('attendance_logs')->where('id', $log->id)->update([
            'exception_type' => 'approved_leave',
            'exception_confirmed' => true,
            'exception_confirmed_by' => $leader->id,
            'exception_evidence_path' => 'attendance/evidence.png',
            'makeup_minutes' => 15,
        ]);
        $this->actingAs($leader)
            ->get(route('hr.operations.index', ['module' => 'attendance', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Rekap presensi ini hanya dapat dilihat.')
            ->assertSee('Hasil fingerprint belum dapat dipastikan; lembur menunggu konfirmasi SPV.')
            ->assertDontSee('Konfirmasi shift kerja')
            ->assertDontSee('Simpan & hitung ulang');

        $this->post(route('hr.operations.action', ['module' => 'attendance', 'id' => $log->id]), [
            'action' => 'verify-work-shift',
            'verified_shift_code' => '1',
        ])->assertForbidden();

        foreach ([User::ROLE_MANAGER, User::ROLE_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->post(route('hr.operations.action', [
                'module' => 'attendance',
                'id' => $log->id,
            ]), [
                'action' => 'verify-work-shift',
                'verified_shift_code' => '1',
            ])->assertForbidden();
        }

        $this->assertDatabaseHas('attendance_logs', [
            'id' => $log->id,
            'verified_shift_code' => null,
            'exception_type' => 'approved_leave',
            'exception_confirmed' => true,
            'exception_confirmed_by' => $leader->id,
            'exception_evidence_path' => 'attendance/evidence.png',
            'makeup_minutes' => 15,
            'late_minutes' => 0,
            'warning_suggestion' => null,
        ]);
    }

    public function test_aufas_lateness_uses_claus_opening_punch_plus_ten_minutes(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $aufa = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Aufa',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $clau = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Clau Purchasing Profile',
            'position' => 'purchasing',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Test Outlet',
            'code' => 'OTHER',
        ]);
        Employee::create([
            'outlet_id' => $otherOutlet->id,
            'division_id' => $division->id,
            'full_name' => 'Clau Purchasing Profile',
            'position' => 'purchasing',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $logIds = [];
        foreach ([
            '2026-09-01' => ['aufa' => ['06:48:00', '14:30:00'], 'expected_late' => 0],
            '2026-09-02' => ['aufa' => ['06:55:00', '14:30:00'], 'expected_late' => 5],
        ] as $date => $day) {
            $clauLogId = (string) Str::uuid();
            $aufaLogId = (string) Str::uuid();
            foreach ([[$clauLogId, $clau, ['06:40:00', '14:30:00']], [$aufaLogId, $aufa, $day['aufa']]] as [$id, $employee, $punches]) {
                DB::table('attendance_logs')->insert([
                    'id' => $id,
                    'employee_id' => $employee->id,
                    'work_date' => $date,
                    'punches' => json_encode($punches),
                    'finger_count' => 2,
                    'late_minutes' => 0,
                    'work_hours' => 8,
                    'absence_status' => 'present',
                    'exception_confirmed' => false,
                    'makeup_minutes' => 0,
                    'penalty_amount' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $logIds[$date] = [$aufaLogId, $day['expected_late']];
        }

        foreach ($logIds as [$logId, $expectedLate]) {
            $this->actingAs($supervisor)->post(route('hr.operations.action', [
                'module' => 'attendance',
                'id' => $logId,
            ]), [
                'action' => 'verify-work-shift',
                'verified_shift_code' => '1',
            ])->assertSessionHasNoErrors();

            $this->assertDatabaseHas('attendance_logs', [
                'id' => $logId,
                'late_minutes' => $expectedLate,
            ]);
        }
    }

    public function test_supervisor_can_set_keyholder_tolerance_dates_and_manually_correct_clau_time(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $clau = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Clau Keyholder',
            'position' => 'purchasing',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $logs = [];
        foreach ([
            ['name' => 'On Time Boundary', 'punch' => '06:45:00'],
            ['name' => 'After Tolerance Boundary', 'punch' => '06:46:00'],
        ] as $fixture) {
            $employee = Employee::create([
                'outlet_id' => $outlet->id,
                'division_id' => $division->id,
                'full_name' => $fixture['name'],
                'employment_status' => Employee::STATUS_CONTRACT,
                'daily_base_salary' => 80_000,
            ]);
            $logId = (string) Str::uuid();
            DB::table('attendance_logs')->insert([
                'id' => $logId,
                'employee_id' => $employee->id,
                'work_date' => '2026-09-10',
                'verified_shift_code' => '1',
                'punches' => json_encode([$fixture['punch'], '14:30:00']),
                'finger_count' => 2,
                'late_minutes' => 0,
                'work_hours' => 8,
                'absence_status' => 'present',
                'exception_confirmed' => false,
                'makeup_minutes' => 0,
                'penalty_amount' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $logs[] = $logId;
        }

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
            'request_type' => 'keyholder_tolerance',
            'tolerance_action' => 'save',
            'tolerance_outlet_id' => $outlet->id,
            'work_date' => '2026-09-10',
            'manual_punch_time' => '06:43',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance_keyholder_tolerances', [
            'outlet_id' => $outlet->id,
            'work_date' => '2026-09-10',
            'manual_punch_time' => '06:43',
            'configured_by' => $supervisor->id,
        ]);
        $this->assertDatabaseHas('attendance_logs', [
            'id' => $logs[0],
            'late_minutes' => 0,
            'exception_type' => 'keyholder_delay',
            'exception_confirmed' => true,
        ]);
        $this->assertDatabaseHas('attendance_logs', [
            'id' => $logs[1],
            'late_minutes' => 0,
            'exception_type' => 'keyholder_delay',
            'exception_confirmed' => true,
        ]);

        $this->get(route('hr.operations.index', ['module' => 'attendance', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Toleransi juru kunci')
            ->assertSee('Telat dikecualikan · juru kunci')
            ->assertSee('Keterlambatan juru kunci terkonfirmasi; telat staf shift 1 tidak dihitung.')
            ->assertDontSee('Telat 0 menit')
            ->assertSee('06:43');

        $this->post(route('hr.operations.store', ['module' => 'attendance']), [
            'request_type' => 'keyholder_tolerance',
            'tolerance_action' => 'save',
            'tolerance_outlet_id' => $outlet->id,
            'work_date' => '2026-09-10',
            'manual_punch_time' => '06:25',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance_logs', [
            'id' => $logs[0],
            'late_minutes' => 15,
            'exception_type' => null,
            'exception_confirmed' => false,
        ]);
        $this->assertDatabaseHas('attendance_logs', [
            'id' => $logs[1],
            'late_minutes' => 16,
            'exception_type' => null,
            'exception_confirmed' => false,
        ]);
    }

    public function test_aufa_attendance_notice_is_only_visible_to_aufas_account(): void
    {
        [$outlet] = $this->createWorkplace();
        $aufaAccount = User::factory()->create([
            'name' => 'Aufa SPV',
            'role' => User::ROLE_SUPERVISOR,
        ]);
        $this->assignSupervisorOutlet($aufaAccount, $outlet);
        $otherAccount = User::factory()->create([
            'name' => 'Other Supervisor',
            'role' => User::ROLE_SUPERVISOR,
        ]);
        $this->assignSupervisorOutlet($otherAccount, $outlet);

        $this->actingAs($otherAccount)
            ->get(route('hr.operations.index', ['module' => 'attendance']))
            ->assertOk()
            ->assertDontSee('Untuk profil Aufa');

        $this->actingAs($aufaAccount)
            ->get(route('hr.operations.index', ['module' => 'attendance']))
            ->assertOk()
            ->assertSee('waktu juru kunci menjadi acuan per outlet')
            ->assertDontSee('fingerprint pertama Clau');
    }

    public function test_monthly_import_excludes_shift_one_lateness_after_manual_keyholder_confirmation(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employee_number' => '22',
            'full_name' => 'Ayu Test',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        DB::table('attendance_keyholder_tolerances')->insert([
            'id' => (string) Str::uuid(),
            'outlet_id' => $outlet->id,
            'work_date' => '2026-09-01',
            'manual_punch_time' => '06:43',
            'configured_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $path = $this->createMonthlyLogWorkbook('Ayu Test', 22, ['07:05', '15:00'], '1');

        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors();
        } finally {
            unlink($path);
        }

        $logId = DB::table('attendance_logs')
            ->where('employee_id', $employee->id)
            ->where('work_date', '2026-09-01')
            ->value('id');
        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'late_minutes' => 0,
            'exception_type' => 'keyholder_delay',
            'exception_confirmed' => true,
            'warning_suggestion' => null,
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.action', [
            'module' => 'attendance',
            'id' => $logId,
        ]), [
            'action' => 'verify-work-shift',
            'verified_shift_code' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendance_logs', [
            'id' => $logId,
            'late_minutes' => 0,
            'exception_type' => 'keyholder_delay',
            'exception_confirmed' => true,
        ]);
    }

    public function test_monthly_attendance_import_uses_shift_sheet_to_calculate_hourly_overtime(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employee_number' => '22',
            'full_name' => 'Ayu Test',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'shift_code' => '2',
            'created_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $path = $this->createMonthlyLogWorkbook('Ayu Test', 22, ['06:30', '15:30'], '1K_PIKET');

        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors();
        } finally {
            unlink($path);
        }

        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $employee->id,
            'work_date' => '2026-09-01',
            'shift_code' => '1',
            'cashier_count' => 1,
            'warehouse_duty' => true,
        ]);
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'overtime_minutes' => 60,
            'overtime_hours' => 1,
            'gross_total' => 2_170_000,
        ]);

        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-02',
            'shift_code' => '1',
            'created_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-09-02',
            'punches' => json_encode(['14:00:00', '22:00:00']),
            'finger_count' => 2,
            'late_minutes' => 0,
            'work_hours' => 8,
            'absence_status' => 'present',
            'exception_confirmed' => false,
            'makeup_minutes' => 0,
            'penalty_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 9,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'overtime_minutes' => 60,
            'gross_total' => 2_170_000,
        ]);
        $this->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertSee('60 menit')
            ->assertSee('1 hari; lembur dihitung dari shift yang cocok dengan fingerprint')
            ->assertSee('Punch masuk tidak cocok dengan shift');
    }

    public function test_replacement_shift_overtime_uses_the_absent_employees_daily_salary(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $replacement = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Absent Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $covering = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Covering Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 90_000,
        ]);

        foreach ([
            ['2026-09-10', 'OFF'],
            ['2026-09-11', 'OFF'],
            ['2026-09-12', '1'],
        ] as [$date, $coveringShift]) {
            DB::table('staff_schedules')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $covering->id,
                'work_date' => $date,
                'shift_code' => $coveringShift,
                'created_by' => $admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('staff_schedules')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $replacement->id,
                'work_date' => $date,
                'shift_code' => $date === '2026-09-11' ? 'IZIN' : '2',
                'created_by' => $admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($date === '2026-09-11') {
                DB::table('leave_requests')->insert([
                    'id' => (string) Str::uuid(),
                    'employee_id' => $replacement->id,
                    'request_type' => 'off',
                    'requested_date' => $date,
                    'reason' => 'Approved leave with replacement',
                    'replacement_employee_id' => $covering->id,
                    'status' => 'approved',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('attendance_logs')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $covering->id,
                'work_date' => $date,
                'punches' => json_encode(['14:00:00', '22:00:00']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $covering->id,
            'work_date' => '2026-09-10',
            'overtime_shift_code' => '2',
            'overtime_replacement_employee_id' => $replacement->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $covering->id,
            'work_date' => '2026-09-10',
            'overtime_shift_code' => '2',
            'overtime_replacement_employee_id' => $replacement->id,
        ]);

        $this->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 9,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $covering->id,
            'overtime_shifts' => 3,
            'overtime_shift_rate' => 80_000,
            'overtime_shift_pay' => 240_000,
            'overtime_minutes' => 0,
            'gross_total' => 2_670_000,
        ]);

        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $covering->id,
            'work_date' => '2026-09-13',
            'shift_code' => '1',
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $covering->id,
            'work_date' => '2026-09-13',
            'punches' => json_encode(['06:30:00', '15:30:00']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertSee('LEMBUR SHIFT: 3 shift = Rp 240.000')
            ->assertSee('60 menit');
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $covering->id,
            'work_days' => 27,
            'overtime_shifts' => 3,
            'overtime_shift_pay' => 240_000,
            'overtime_minutes' => 60,
            'gross_total' => 2_681_250,
        ]);
    }

    public function test_automatic_sp1_is_effective_immediately_and_blocks_bonus_in_payroll(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Late Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-11-03',
            'shift_code' => '1',
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => '2026-11-03',
            'punches' => json_encode(['07:01:00', '14:30:00']),
            'late_minutes' => 31,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();

        $payroll = DB::table('payrolls')->where('employee_id', $employee->id)->firstOrFail();
        $this->assertDatabaseHas('warning_letters', [
            'employee_id' => $employee->id,
            'level' => 1,
            'status' => 'issued',
            'source' => 'attendance',
            'expires_at' => '2026-12-02',
        ]);

        $this->post(route('hr.operations.store', ['module' => 'payroll']), [
            'payroll_id' => $payroll->id,
            'work_days' => 1,
            'daily_salary' => 80_000,
            'bonus' => 25_000,
            'finger_violations' => 0,
            'finger_deduction' => 0,
            'late_count' => 1,
            'late_deduction' => 0,
            'material_deduction' => 0,
            'cash_advance' => 0,
            'warning_deduction' => 0,
            'kpi_score' => 34,
            'kpi_max_score' => 35,
            'notes' => '',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'work_days' => 1,
            'bonus' => 25_000,
            'gross_total' => 80_000,
        ]);

        $this->get(route('hr.operations.index', ['module' => 'payroll', 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertSee('PEROLEHAN POINT KPI: — / 30')
            ->assertSee('BONUS: Rp 0 (ditahan karena SP1 aktif)');
        $this->assertDatabaseMissing('warning_letters', [
            'employee_id' => $employee->id,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'bonus' => 25_000,
            'gross_total' => 80_000,
        ]);
    }

    public function test_supervisor_can_filter_warning_history_by_search_level_status_and_date(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $targetEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Target Filter Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $otherEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Other Filter Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $createWarning = function (
            Employee $employee,
            string $reason,
            string $status,
            string $issuedAt,
            string $expiresAt,
        ) use ($supervisor): void {
            DB::table('warning_letters')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'level' => 2,
                'reason_type' => 'manual',
                'source' => 'manual',
                'reason' => $reason,
                'issued_at' => $issuedAt,
                'expires_at' => $expiresAt,
                'status' => $status,
                'issued_by' => $supervisor->id,
                'created_by' => $supervisor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };
        $createWarning(
            $targetEmployee,
            'Alasan aktif yang dicari',
            'issued',
            now()->subDays(5)->toDateString(),
            now()->addDays(20)->toDateString(),
        );
        $createWarning(
            $targetEmployee,
            'Alasan pengajuan tertunda',
            'pending',
            now()->subDays(4)->toDateString(),
            now()->addDays(21)->toDateString(),
        );
        $createWarning(
            $otherEmployee,
            'Alasan karyawan lain',
            'issued',
            now()->subDays(3)->toDateString(),
            now()->addDays(22)->toDateString(),
        );
        $createWarning(
            $targetEmployee,
            'Alasan SP kedaluwarsa',
            'issued',
            now()->subDays(40)->toDateString(),
            now()->subDays(10)->toDateString(),
        );

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', [
                'module' => 'warnings',
                'warning_search' => 'Target Filter',
                'warning_level' => '2',
                'warning_status' => 'active',
                'warning_date_from' => now()->subDays(10)->toDateString(),
                'warning_date_to' => today()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Alasan aktif yang dicari')
            ->assertDontSee('Alasan pengajuan tertunda')
            ->assertDontSee('Alasan karyawan lain')
            ->assertSee('Filter riwayat SP');

        $this->get(route('hr.operations.index', [
            'module' => 'warnings',
            'warning_status' => 'expired',
        ]))
            ->assertOk()
            ->assertSee('Alasan SP kedaluwarsa')
            ->assertDontSee('Alasan aktif yang dicari');
    }

    public function test_two_over_thirty_minute_lates_after_sp1_automatically_issue_sp2_and_deduct_200000(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Repeated Late Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        DB::table('warning_letters')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'level' => 1,
            'reason_type' => 'attendance',
            'source' => 'manual',
            'reason' => 'SP1 sebelumnya',
            'issued_at' => '2026-11-01',
            'expires_at' => '2026-11-30',
            'status' => 'issued',
            'issued_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach (['2026-11-02', '2026-11-03'] as $date) {
            DB::table('attendance_logs')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employee->id,
                'work_date' => $date,
                'punches' => json_encode(['07:01:00', '14:30:00']),
                'late_minutes' => 31,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('warning_letters', [
            'employee_id' => $employee->id,
            'level' => 2,
            'source' => 'attendance',
            'status' => 'issued',
        ]);
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'warning_deduction' => 200_000,
            'bonus' => 0,
        ]);
    }

    public function test_sp_warnings_are_sequential_and_sp2_deduction_is_recalculated_into_payroll(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Sequential Warning Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        $payroll = DB::table('payrolls')->where('employee_id', $employee->id)->firstOrFail();
        $this->post(route('hr.operations.store', ['module' => 'payroll']), [
            'payroll_id' => $payroll->id,
            'work_days' => 27,
            'daily_salary' => 80_000,
            'bonus' => 50_000,
            'finger_violations' => 0,
            'finger_deduction' => 0,
            'late_count' => 0,
            'late_deduction' => 0,
            'material_deduction' => 0,
            'cash_advance' => 0,
            'warning_deduction' => 0,
            'kpi_score' => null,
            'kpi_max_score' => 35,
            'notes' => '',
        ])->assertSessionHasNoErrors();

        $this->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'other',
            'reason' => 'Pelanggaran pertama',
            'issued_at' => '2026-11-04',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('warning_letters', [
            'employee_id' => $employee->id,
            'level' => 1,
            'expires_at' => '2026-12-03',
        ]);
        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'warning_deduction' => 0,
            'gross_total' => 2_160_000,
            'net_total' => 2_160_000,
        ]);

        $this->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'repeated_violation',
            'reason' => 'Pelanggaran berulang setelah evaluasi',
            'issued_at' => '2026-11-05',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('warning_letters', [
            'employee_id' => $employee->id,
            'level' => 2,
            'expires_at' => '2026-12-04',
        ]);
        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'warning_deduction' => 200_000,
            'gross_total' => 2_160_000,
            'deduction_total' => 200_000,
            'net_total' => 1_960_000,
        ]);

        $this->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'other',
            'reason' => 'Pelanggaran ketiga',
            'issued_at' => '2026-11-06',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('warning_letters', [
            'employee_id' => $employee->id,
            'level' => 3,
            'status' => 'issued',
        ]);

        $this->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'other',
            'reason' => 'Mencoba menerbitkan SP4',
            'issued_at' => '2026-11-06',
        ])->assertSessionHasErrors('operation');
        $this->assertDatabaseCount('warning_letters', 3);
    }

    public function test_issued_warning_details_can_be_corrected_and_draft_payroll_is_resynchronized(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Warning Edit Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        $payroll = DB::table('payrolls')->where('employee_id', $employee->id)->firstOrFail();
        $this->post(route('hr.operations.store', ['module' => 'payroll']), [
            'payroll_id' => $payroll->id,
            'work_days' => 27,
            'daily_salary' => 80_000,
            'bonus' => 50_000,
            'finger_violations' => 0,
            'finger_deduction' => 0,
            'late_count' => 0,
            'late_deduction' => 0,
            'material_deduction' => 0,
            'cash_advance' => 0,
            'warning_deduction' => 0,
            'kpi_score' => null,
            'kpi_max_score' => 35,
            'notes' => '',
        ])->assertSessionHasNoErrors();
        $this->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'other',
            'reason' => 'Alasan lama',
            'issued_at' => '2026-11-04',
        ])->assertSessionHasNoErrors();
        $warning = DB::table('warning_letters')->where('employee_id', $employee->id)->firstOrFail();

        $this->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]), [
            'action' => 'edit-issued',
            'reason_type' => 'lateness',
            'reason' => 'Alasan yang sudah dikoreksi',
            'issued_at' => '2026-10-01',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('warning_letters', [
            'id' => $warning->id,
            'level' => 1,
            'reason_type' => 'lateness',
            'reason' => 'Alasan yang sudah dikoreksi',
            'issued_at' => '2026-10-01',
            'expires_at' => '2026-10-31',
        ]);
        $this->assertDatabaseHas('payrolls', [
            'id' => $payroll->id,
            'bonus' => 50_000,
            'gross_total' => 2_210_000,
            'net_total' => 2_210_000,
        ]);
        $this->get(route('hr.operations.index', ['module' => 'warnings']))
            ->assertOk()
            ->assertSee('Edit alasan / tanggal')
            ->assertSee('Alasan yang sudah dikoreksi');
    }

    public function test_issued_warning_cannot_be_edited_when_affected_payroll_is_locked(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Locked Warning Edit Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        DB::table('payrolls')->where('employee_id', $employee->id)->update(['status' => 'approved']);
        $this->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'other',
            'reason' => 'Alasan awal',
            'issued_at' => '2026-11-04',
        ])->assertSessionHasNoErrors();
        $warning = DB::table('warning_letters')->where('employee_id', $employee->id)->firstOrFail();

        $this->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]), [
            'action' => 'edit-issued',
            'reason_type' => 'lateness',
            'reason' => 'Perubahan yang harus ditolak',
            'issued_at' => '2026-11-05',
        ])->assertSessionHasErrors('operation');

        $this->assertDatabaseHas('warning_letters', [
            'id' => $warning->id,
            'reason_type' => 'other',
            'reason' => 'Alasan awal',
            'issued_at' => '2026-11-04',
        ]);
    }

    public function test_editing_sp3_date_updates_the_employee_termination_date(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'SP3 Date Edit Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'theft',
            'reason' => 'Pelanggaran',
            'issued_at' => '2026-11-04',
        ])->assertSessionHasNoErrors();
        $warning = DB::table('warning_letters')->where('employee_id', $employee->id)->firstOrFail();

        $this->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]), [
            'action' => 'edit-issued',
            'reason_type' => 'theft',
            'reason' => 'Pelanggaran yang dikoreksi',
            'issued_at' => '2026-11-06',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'employment_status' => Employee::STATUS_RESIGNED,
            'resigned_at' => '2026-11-06',
        ]);
        $this->assertDatabaseHas('warning_letters', [
            'id' => $warning->id,
            'level' => 3,
            'issued_at' => '2026-11-06',
            'expires_at' => '2026-11-06',
        ]);
    }

    public function test_supervisor_submits_sp_for_manager_approval_and_can_edit_or_delete_own_pending_request(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Supervisor Warning Request Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $otherEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Supervisor Warning Delete Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'other',
            'reason' => 'Pengajuan awal',
            'issued_at' => '2026-11-04',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan SP1 terkirim dan menunggu persetujuan Manajer.');
        $pending = DB::table('warning_letters')->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame('pending', $pending->status);
        $this->assertSame($supervisor->id, $pending->created_by);

        $this->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $pending->id]), [
            'action' => 'edit-pending',
            'employee_id' => $employee->id,
            'reason_type' => 'lateness',
            'reason' => 'Pengajuan diperbaiki',
            'issued_at' => '2026-11-05',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('warning_letters', [
            'id' => $pending->id,
            'status' => 'pending',
            'reason_type' => 'lateness',
            'reason' => 'Pengajuan diperbaiki',
            'issued_at' => '2026-11-05',
        ]);

        $this->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $pending->id]), [
            'action' => 'issue',
        ])->assertForbidden();
        $this->actingAs($manager)->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $pending->id]), [
            'action' => 'issue',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('warning_letters', [
            'id' => $pending->id,
            'status' => 'issued',
            'issued_by' => $manager->id,
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $otherEmployee->id,
            'reason_type' => 'other',
            'reason' => 'Pengajuan yang dihapus',
            'issued_at' => '2026-11-06',
        ])->assertSessionHasNoErrors();
        $pendingToDelete = DB::table('warning_letters')->where('employee_id', $otherEmployee->id)->firstOrFail();
        $this->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $pendingToDelete->id]), [
            'action' => 'delete-pending',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('warning_letters', ['id' => $pendingToDelete->id]);
    }

    public function test_supervisor_issued_warning_changes_are_approved_by_manager_before_application(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Warning Change Approval Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'other',
            'reason' => 'Alasan resmi',
            'issued_at' => '2026-11-04',
        ])->assertSessionHasNoErrors();
        $warning = DB::table('warning_letters')->where('employee_id', $employee->id)->firstOrFail();

        $this->actingAs($supervisor)->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]), [
            'action' => 'request-issued-change',
            'request_type' => 'update',
            'reason_type' => 'lateness',
            'reason' => 'Perubahan yang diajukan',
            'issued_at' => '2026-11-06',
        ])->assertSessionHasNoErrors();
        $this->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]), [
            'action' => 'request-issued-change',
            'request_type' => 'delete',
        ])->assertSessionHasErrors('operation');
        $this->assertDatabaseCount('warning_letter_change_requests', 1);
        $this->get(route('hr.operations.index', ['module' => 'warnings']))
            ->assertOk()
            ->assertSee('SP ini sudah memiliki perubahan yang menunggu persetujuan Manajer.')
            ->assertSee('Perubahan menunggu persetujuan Manajer');
        $change = DB::table('warning_letter_change_requests')->where('warning_letter_id', $warning->id)->firstOrFail();
        $this->assertDatabaseHas('warning_letters', [
            'id' => $warning->id,
            'reason' => 'Alasan resmi',
            'issued_at' => '2026-11-04',
        ]);

        $this->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $change->id]), [
            'action' => 'approve-warning-change',
        ])->assertForbidden();
        $this->actingAs($manager)->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $change->id]), [
            'action' => 'approve-warning-change',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('warning_letters', [
            'id' => $warning->id,
            'reason_type' => 'lateness',
            'reason' => 'Perubahan yang diajukan',
            'issued_at' => '2026-11-06',
            'expires_at' => '2026-12-05',
        ]);
        $this->assertDatabaseHas('warning_letter_change_requests', [
            'id' => $change->id,
            'status' => 'approved',
            'decided_by' => $manager->id,
        ]);
    }

    public function test_manager_approved_sp3_deletion_restores_employee_status_and_login(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staffUser = User::factory()->create(['role' => User::ROLE_LEADER, 'is_active' => true]);
        $employee = Employee::create([
            'user_id' => $staffUser->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Reinstated SP3 Staff',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'warnings']), [
            'employee_id' => $employee->id,
            'reason_type' => 'theft',
            'reason' => 'Pelanggaran SP3',
            'issued_at' => '2026-11-04',
        ])->assertSessionHasNoErrors();
        $warning = DB::table('warning_letters')->where('employee_id', $employee->id)->firstOrFail();

        $this->actingAs($supervisor)->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]), [
            'action' => 'request-issued-change',
            'request_type' => 'delete',
        ])->assertSessionHasNoErrors();
        $change = DB::table('warning_letter_change_requests')->where('warning_letter_id', $warning->id)->firstOrFail();
        $this->actingAs($manager)->post(route('hr.operations.action', ['module' => 'warnings', 'id' => $change->id]), [
            'action' => 'approve-warning-change',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('warning_letters', ['id' => $warning->id, 'status' => 'revoked']);
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'employment_status' => Employee::STATUS_CONTRACT,
            'resigned_at' => null,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $staffUser->id,
            'role' => User::ROLE_LEADER,
            'is_active' => true,
        ]);
    }

    public function test_attendance_import_outlet_defaults_to_the_selected_outlet_filter(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Default Import Outlet Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'attendance', 'outlet_id' => $outlet->id]))
            ->assertOk()
            ->assertSee('value="'.$outlet->id.'" selected', false);
        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'attendance']))
            ->assertOk()
            ->assertSee('value="'.$outlet->id.'" selected', false);
    }

    public function test_overtime_shift_assignment_creates_and_cleans_up_an_off_schedule_when_none_exists(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $covering = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Unscheduled Covering Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 90_000,
        ]);
        $replacement = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Absent Scheduled Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $covering->id,
            'work_date' => '2026-11-03',
            'overtime_shift_code' => '2',
            'overtime_replacement_employee_id' => $replacement->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('staff_schedules', [
            'employee_id' => $covering->id,
            'work_date' => '2026-11-03',
            'shift_code' => 'OFF',
            'overtime_shift_code' => '2',
            'overtime_replacement_employee_id' => $replacement->id,
            'overtime_schedule_generated' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'schedules', 'month' => 11, 'year' => 2026, 'week' => 2]))
            ->assertOk()
            ->assertSee('Shift tambahan 2')
            ->assertSee('menggantikan Absent Scheduled Staff')
            ->assertSee('Shift yang dikerjakan pengganti')
            ->assertSee('Staf yang jadwalnya digantikan')
            ->assertSee('bukan dua orang atau 2K');

        DB::table('attendance_logs')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $covering->id,
            'work_date' => '2026-11-03',
            'punches' => json_encode(['14:00:00', '22:00:00']),
            'finger_count' => 2,
            'late_minutes' => 0,
            'work_hours' => 8,
            'absence_status' => 'present',
            'exception_confirmed' => false,
            'makeup_minutes' => 0,
            'penalty_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('hr.operations.index', ['module' => 'attendance', 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Shift pengganti yang ditugaskan: Shift 2')
            ->assertSee('Menggantikan: Absent Scheduled Staff')
            ->assertSee('Jadwal pribadi: OFF')
            ->assertSee('Hasil fingerprint: Shift 2');

        $this->post(route('hr.operations.store', ['module' => 'schedules']), [
            'employee_id' => $covering->id,
            'work_date' => '2026-11-03',
            'overtime_shift_code' => '',
            'overtime_replacement_employee_id' => '',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('staff_schedules', [
            'employee_id' => $covering->id,
            'work_date' => '2026-11-03',
        ]);
    }

    public function test_attendance_import_does_not_replace_an_existing_fingerprint_id(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employee_number' => '22',
            'fingerprint_id' => 'MACHINE-22',
            'full_name' => 'Ayu Test',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $path = $this->createMonthlyLogWorkbook('Ayu Test', 22);

        try {
            $upload = new UploadedFile($path, 'monthly-log.xls', 'application/vnd.ms-excel', null, true);
            $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
                'file' => $upload,
                'import_outlet_id' => $outlet->id,
                'period_month' => 9,
                'period_year' => 2026,
            ])->assertSessionHasNoErrors();
        } finally {
            unlink($path);
        }

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'fingerprint_id' => 'MACHINE-22',
        ]);
    }

    public function test_briefings_support_multiple_checklist_points_and_show_progress_and_evidence_to_supervisors(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        Storage::fake('public');
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Briefing Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);

        $periodDate = now()->startOfWeek(Carbon::MONDAY)->addDays(1);
        if ($periodDate->lt(now()->startOfDay())) {
            $periodDate->addWeek();
        }
        $this->actingAs($leader)->post(route('hr.operations.store', ['module' => 'briefings']), [
            'period_date' => $periodDate->toDateString(),
            'point_items' => ['Cek kebersihan area', 'Lengkapi stok', 'Rapikan penyimpanan'],
            'photo' => UploadedFile::fake()->image('briefing.jpg'),
            'notes' => 'Bukti briefing',
        ])->assertSessionHasNoErrors();
        $this->post(route('hr.operations.store', ['module' => 'briefings']), [
            'period_date' => $periodDate->toDateString(),
            'point_items' => ['Poin satu', 'Poin dua'],
        ])->assertSessionHasErrors('period_date');

        $briefingId = DB::table('briefing_points')->value('id');
        $items = DB::table('briefing_checklist_items')->where('briefing_id', $briefingId)->orderBy('sort_order')->get();
        $this->assertCount(3, $items);
        $this->assertSame('Cek kebersihan area', $items[0]->item_text);
        $this->assertNotNull(DB::table('briefing_points')->where('id', $briefingId)->value('photo_path'));

        $this->post(route('hr.operations.action', ['module' => 'briefings', 'id' => $briefingId]), [
            'action' => 'update-progress',
            'item_id' => $items[0]->id,
            'is_completed' => 1,
            'progress_note' => 'Area sudah dicek',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('briefing_checklist_items', [
            'id' => $items[0]->id,
            'is_completed' => true,
            'progress_note' => 'Area sudah dicek',
        ]);
        $this->assertDatabaseHas('briefing_points', [
            'id' => $briefingId,
            'leader_progress' => '1/3 poin selesai',
        ]);
        $this->get(route('hr.operations.index', ['module' => 'briefings']))
            ->assertOk()
            ->assertSee('Area sudah dicek')
            ->assertSee('Belum selesai');

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'approvals']))
            ->assertOk()
            ->assertSee('Cek kebersihan area')
            ->assertSee('1/3 poin selesai')
            ->assertSee('Lihat bukti foto')
            ->assertSee('Bukti briefing');

        $this->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $briefingId]), [
            'type' => 'briefing_points',
            'action' => 'update-progress',
            'item_id' => $items[1]->id,
            'is_completed' => 1,
            'progress_note' => 'Stok sudah dilengkapi',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('briefing_checklist_items', [
            'id' => $items[1]->id,
            'is_completed' => true,
            'progress_note' => 'Stok sudah dilengkapi',
        ]);
        $this->assertDatabaseHas('briefing_points', [
            'id' => $briefingId,
            'leader_progress' => '2/3 poin selesai',
        ]);
    }

    public function test_approval_history_is_searchable_and_shows_staff_location_and_submitter(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Other Test Outlet',
            'code' => 'OTHER',
        ]);
        $otherDivision = Division::create([
            'code' => 'OTHER',
            'name' => 'Other Test Division',
        ]);
        $leader = User::factory()->create(['role' => User::ROLE_LEADER, 'name' => 'Leader Login']);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Leader Amira',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $staff = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Staff Rini',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $outsideStaff = Employee::create([
            'outlet_id' => $otherOutlet->id,
            'division_id' => $otherDivision->id,
            'full_name' => 'Outside Outlet Staff',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $now = now();

        DB::table('maintenance_forms')->insert([
            'id' => (string) Str::uuid(),
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'period_month' => 11,
            'period_year' => 2026,
            'item_name' => 'Mesin kopi',
            'pic' => 'Staff Rini',
            'reported_at' => '2026-11-03',
            'details' => 'Perlu diperiksa',
            'progress' => 'process',
            'approval_status' => 'approved',
            'created_by' => $leader->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('leave_requests')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $staff->id,
            'request_type' => 'off',
            'requested_date' => '2026-11-10',
            'reason' => 'Keperluan keluarga',
            'status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('leave_requests')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $outsideStaff->id,
            'request_type' => 'off',
            'requested_date' => '2026-11-10',
            'reason' => 'Tidak boleh terlihat SPV lain',
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('attendance_exceptions')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $staff->id,
            'work_date' => '2026-11-12',
            'exception_type' => 'college',
            'reason' => 'Jadwal kuliah',
            'status' => 'rejected',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'approvals']))
            ->assertOk()
            ->assertSee('Leader Amira')
            ->assertSee('Staff Rini')
            ->assertSee($outlet->name)
            ->assertSee($division->name)
            ->assertSee('Mesin kopi')
            ->assertSee('Keperluan keluarga')
            ->assertSee('Jadwal kuliah')
            ->assertSee('APPROVED')
            ->assertSee('REJECTED')
            ->assertDontSee('Outside Outlet Staff');

        $this->get(route('hr.operations.index', [
            'module' => 'approvals',
            'approval_date_from' => '2026-11-01',
            'approval_date_to' => '2026-11-30',
            'approval_outlet_id' => $outlet->id,
            'approval_division_id' => $division->id,
            'approval_status' => 'approved',
            'approval_search' => 'Mesin kopi',
        ]))
            ->assertOk()
            ->assertDontSee('Keperluan keluarga')
            ->assertDontSee('Jadwal kuliah')
            ->assertSee('Mesin kopi');
    }

    public function test_maintenance_report_accepts_and_displays_an_attached_photo(): void
    {
        Storage::fake('public');
        [$outlet, $division] = $this->createWorkplace();
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Maintenance Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $photo = UploadedFile::fake()->image('broken-machine.jpg');

        $this->actingAs($leader)->post(route('hr.operations.store', ['module' => 'maintenance']), [
            'item_name' => 'Mesin kopi',
            'reported_at' => now()->toDateString(),
            'details' => 'Mesin mengeluarkan suara tidak normal.',
            'progress' => 'pending',
            'photo' => $photo,
        ])->assertSessionHasNoErrors();

        $form = DB::table('maintenance_forms')->where('item_name', 'Mesin kopi')->firstOrFail();
        $this->assertSame('Maintenance Leader', $form->pic);
        $this->assertSame($outlet->id, $form->outlet_id);
        $this->assertSame($division->id, $form->division_id);
        $this->assertNotEmpty($form->photo_path);
        Storage::disk('public')->assertExists($form->photo_path);

        $this->get(route('hr.operations.index', ['module' => 'maintenance', 'month' => now()->month, 'year' => now()->year]))
            ->assertOk()
            ->assertDontSee('Penanggung jawab: Maintenance Leader')
            ->assertDontSee('name="pic"', false)
            ->assertDontSee('Penanggung jawab perbaikan')
            ->assertSee('bg-amber-100 text-amber-800')
            ->assertSee('PENDING')
            ->assertSee('Lihat foto')
            ->assertSee(asset('storage/'.$form->photo_path), false);

        $approvalResponse = $this->actingAs($supervisor)
            ->get(route('hr.operations.index', ['module' => 'approvals', 'month' => now()->month, 'year' => now()->year]));
        $approvalResponse->assertOk()
            ->assertDontSee('Penanggung jawab: Maintenance Leader')
            ->assertSee('bg-amber-100 text-amber-800')
            ->assertSee('PENDING')
            ->assertSee('Lihat foto maintenance')
            ->assertSee(asset('storage/'.$form->photo_path), false);
        DB::table('maintenance_forms')->where('id', $form->id)->update(['approval_status' => 'approved']);
        $approvedResponse = $this->get(route('hr.operations.index', ['module' => 'approvals', 'month' => now()->month, 'year' => now()->year]));
        $approvedResponse->assertOk()
            ->assertSee('Lihat foto maintenance');
        $this->assertSame(1, substr_count($approvedResponse->getContent(), '>APPROVED</span>'));
    }

    public function test_kpi_import_calculates_crew_average_for_cutoff_period(): void
    {
        $outlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Test Outlet',
            'code' => 'TEST',
        ]);
        $division = Division::create([
            'code' => 'CS',
            'name' => 'Kasir/Server',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Ayu Test',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 100_000,
        ]);
        DB::table('payrolls')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'period_month' => 10,
            'period_year' => 2026,
            'daily_salary' => 100_000,
            'generated_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $csv = implode("\n", [
            'Timestamp,Divisi,Nama Penilai,Nama Team,1. Kehadiran,1.a Keterangan,2. Pelayanan,3. Kualitas,4. Komunikasi,5. Kerjasama,6. Kecepatan',
            '2026-09-26 10:00:00,Kasir/Server,Leader A,Ayu Test,5,baik,4,4,3,5,4',
            '2026-10-10 10:00:00,Kasir/Server,Leader B,Ayu Test,4,bagus,5,3,5,4,4',
        ]);

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'request_type' => 'kpi_import',
            'evaluation_type' => 'crew',
            'import_outlet_id' => $outlet->id,
            'kpi_file' => UploadedFile::fake()->createWithContent('crew.csv', $csv),
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('kpi_imports', [
            'outlet_id' => $outlet->id,
            'evaluation_type' => 'crew',
            'rows_imported' => 2,
        ]);
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'period_month' => 10,
            'period_year' => 2026,
            'kpi_score' => 25,
            'kpi_max_score' => 30,
            'daily_salary' => 100_000,
        ]);
        $this->assertDatabaseCount('kpi_evaluations', 2);
        $evaluations = DB::table('kpi_evaluations')->get();
        $this->assertStringNotContainsString('Leader A', $evaluations[0]->answers);
        $this->assertStringNotContainsString('Leader B', $evaluations[1]->answers);

        DB::table('payrolls')->where('employee_id', $employee->id)->update(['status' => 'approved']);
        $replacementCsv = implode("\n", [
            'Timestamp,Divisi,Nama Penilai,Nama Team,1. Kehadiran,1.a Keterangan,2. Pelayanan,3. Kualitas,4. Komunikasi,5. Kerjasama,6. Kecepatan',
            '2026-10-12 10:00:00,Kasir/Server,Leader C,Ayu Test,1,review,1,1,1,1,1',
        ]);
        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'request_type' => 'kpi_import',
            'evaluation_type' => 'crew',
            'import_outlet_id' => $outlet->id,
            'kpi_file' => UploadedFile::fake()->createWithContent('crew-updated.csv', $replacementCsv),
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'status' => 'approved',
            'kpi_score' => 25,
        ]);
        $this->assertDatabaseCount('kpi_evaluations', 1);
    }

    public function test_kpi_import_can_create_pending_profiles_for_unmatched_crew(): void
    {
        $outlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Test Outlet',
            'code' => 'TEST',
        ]);
        $division = Division::create([
            'code' => 'KITCHEN',
            'name' => 'Kitchen',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $existingEmployee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Wahyu',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $csv = implode("\n", [
            'Timestamp,Divisi,Nama Penilai,Nama Team,1. Kehadiran,1.a Keterangan,2. Pelayanan,3. Kualitas,4. Komunikasi,5. Kerjasama,6. Kecepatan',
            '2026-10-12 10:00:00,Kitchen,Leader A,Hisyam (Kitchen),5,baik,4,4,3,5,4',
        ]);

        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'request_type' => 'kpi_import',
            'evaluation_type' => 'crew',
            'import_outlet_id' => $outlet->id,
            'create_missing_profiles' => '1',
            'kpi_file' => UploadedFile::fake()->createWithContent('crew.csv', $csv),
        ])->assertSessionHasNoErrors();

        $employee = Employee::query()->where('full_name', 'Hisyam')->firstOrFail();
        $this->assertSame($outlet->id, $employee->outlet_id);
        $this->assertSame($division->id, $employee->division_id);
        $this->assertSame('crew', $employee->position);
        $this->assertSame(Employee::STATUS_PENDING_ASSIGNMENT, $employee->employment_status);
        $this->assertSame(0, $employee->daily_base_salary);
        $this->assertDatabaseHas('kpi_evaluations', [
            'employee_id' => $employee->id,
            'period_month' => 10,
            'period_year' => 2026,
        ]);
        $this->assertDatabaseMissing('payrolls', ['employee_id' => $employee->id]);
        $this->assertDatabaseMissing('payrolls', ['employee_id' => $existingEmployee->id]);
    }

    public function test_manager_can_set_default_and_period_bonus_without_access_to_full_payroll(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Bonus Crew',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);

        $this->actingAs($manager)
            ->get(route('hr.operations.index', ['module' => 'payroll-bonuses', 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Bonus Crew')
            ->assertDontSee('Gaji per hari');

        $this->post(route('hr.operations.store', ['module' => 'payroll-bonuses']), [
            'employee_id' => $employee->id,
            'default_bonus' => 10_000,
            'period_bonus' => 20_000,
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'default_bonus' => 10_000,
        ]);
        $this->assertDatabaseHas('employee_bonus_periods', [
            'employee_id' => $employee->id,
            'period_month' => 11,
            'period_year' => 2026,
            'amount' => 20_000,
        ]);
        $this->assertDatabaseMissing('payrolls', [
            'employee_id' => $employee->id,
            'period_month' => 11,
            'period_year' => 2026,
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->post(route('hr.operations.store', ['module' => 'payroll']), [
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'period_month' => 11,
            'period_year' => 2026,
            'bonus' => 20_000,
        ]);

        $this->actingAs($manager)->post(route('hr.operations.store', ['module' => 'payroll-bonuses']), [
            'employee_id' => $employee->id,
            'default_bonus' => 10_000,
            'clear_period_bonus' => 1,
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('employee_bonus_periods', [
            'employee_id' => $employee->id,
            'period_month' => 11,
            'period_year' => 2026,
        ]);
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'period_month' => 11,
            'period_year' => 2026,
            'bonus' => 10_000,
        ]);
        DB::table('payrolls')->where('employee_id', $employee->id)->update(['status' => 'paid']);
        $this->actingAs($manager)->post(route('hr.operations.store', ['module' => 'payroll-bonuses']), [
            'employee_id' => $employee->id,
            'default_bonus' => 12_000,
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'default_bonus' => 12_000]);
        $this->assertDatabaseHas('payrolls', [
            'employee_id' => $employee->id,
            'period_month' => 11,
            'period_year' => 2026,
            'bonus' => 10_000,
            'status' => 'paid',
        ]);
        $this->get(route('hr.operations.index', ['module' => 'payroll']))->assertForbidden();
    }

    public function test_supervisor_can_manually_correct_attendance_with_audit_and_recalculation(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employee = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'employee_number' => 'ATT-100',
            'full_name' => 'Attendance Crew',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $logId = (string) Str::uuid();
        DB::table('attendance_logs')->insert([
            'id' => $logId,
            'employee_id' => $employee->id,
            'work_date' => '2026-11-12',
            'punches' => json_encode(['06:40:00', '14:30:00'], JSON_THROW_ON_ERROR),
            'finger_count' => 2,
            'late_minutes' => 10,
            'work_hours' => 8,
            'absence_status' => 'present',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($supervisor)->post(route('hr.operations.action', [
            'module' => 'attendance',
            'id' => $logId,
        ]), [
            'action' => 'manual-correction',
            'punch_in' => '06:35',
            'punch_out' => '14:45',
            'work_hours' => 8.25,
            'late_minutes' => 5,
            'absence_status' => 'present',
            'adjustment_reason' => 'Fingerprint terlambat terbaca; dikonfirmasi leader.',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance_logs', [
            'id' => $logId,
            'late_minutes' => 5,
            'work_hours' => 8.25,
            'manual_adjusted_by' => $supervisor->id,
            'manual_adjustment_reason' => 'Fingerprint terlambat terbaca; dikonfirmasi leader.',
        ]);
        $this->assertSame(
            ['06:35:00', '14:45:00'],
            json_decode(DB::table('attendance_logs')->where('id', $logId)->value('punches'), true, flags: JSON_THROW_ON_ERROR),
        );
        $this->assertDatabaseHas('attendance_log_adjustments', [
            'attendance_log_id' => $logId,
            'changed_by' => $supervisor->id,
            'reason' => 'Fingerprint terlambat terbaca; dikonfirmasi leader.',
        ]);
        $this->actingAs($supervisor)->post(route('hr.operations.store', ['module' => 'attendance']), [
            'file' => UploadedFile::fake()->createWithContent(
                'attendance.csv',
                "Employee ID,Date,Time,Name\nATT-100,2026-11-12,07:10,Attendance Crew\n",
            ),
            'import_outlet_id' => $outlet->id,
            'period_month' => 11,
            'period_year' => 2026,
        ])->assertSessionHasNoErrors();
        $this->assertSame(
            ['06:35:00', '14:45:00'],
            json_decode(DB::table('attendance_logs')->where('id', $logId)->value('punches'), true, flags: JSON_THROW_ON_ERROR),
        );

        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $this->actingAs($manager)->post(route('hr.operations.action', [
            'module' => 'attendance',
            'id' => $logId,
        ]), [
            'action' => 'manual-correction',
            'work_hours' => 8,
            'late_minutes' => 0,
            'absence_status' => 'present',
            'adjustment_reason' => 'Should not be permitted',
        ])->assertForbidden();
    }

    public function test_supervisor_can_export_payroll_for_one_employee_with_outlet_scope(): void
    {
        [$outlet, $division] = $this->createWorkplace();
        $otherOutlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Outside Outlet',
            'code' => 'OTHER',
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $this->assignSupervisorOutlet($supervisor, $outlet);
        $employees = [];

        foreach ([[$outlet, 'Crew Export'], [$otherOutlet, 'Outside Export']] as [$employeeOutlet, $name]) {
            $employee = Employee::create([
                'outlet_id' => $employeeOutlet->id,
                'division_id' => $division->id,
                'full_name' => $name,
                'position' => 'crew',
                'employment_status' => Employee::STATUS_CONTRACT,
                'daily_base_salary' => 80_000,
            ]);
            $payrollId = (string) Str::uuid();
            DB::table('payrolls')->insert([
                'id' => $payrollId,
                'employee_id' => $employee->id,
                'period_month' => 11,
                'period_year' => 2026,
                'daily_salary' => 80_000,
                'generated_by' => $supervisor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $employees[$name] = $payrollId;
        }

        $this->actingAs($supervisor)
            ->get(route('hr.operations.index', [
                'module' => 'payroll',
                'month' => 11,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertSee('Unduh slip karyawan (PNG)')
            ->assertSee('data-payroll-image-target="payroll-slip-'.$employees['Crew Export'].'"', false)
            ->assertDontSee('Outside Export');

        $this->actingAs($supervisor)
            ->get(route('hr.operations.payroll.export', ['id' => $employees['Crew Export']]))
            ->assertDownload('slip-gaji-crew-export-2026-11.xlsx');
        $this->get(route('hr.operations.payroll.export', ['id' => $employees['Outside Export']]))
            ->assertNotFound();
    }

    public function test_briefing_submission_closes_at_sunday_midnight(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-21 23:59:59'));
        try {
            [$outlet, $division] = $this->createWorkplace();
            $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
            Employee::create([
                'user_id' => $leader->id,
                'outlet_id' => $outlet->id,
                'division_id' => $division->id,
                'full_name' => 'Deadline Leader',
                'position' => 'leader',
                'employment_status' => Employee::STATUS_CONTRACT,
                'daily_base_salary' => 80_000,
            ]);

            $this->actingAs($leader)->post(route('hr.operations.store', ['module' => 'briefings']), [
                'period_date' => '2026-11-21',
                'point_items' => ['Poin satu', 'Poin dua'],
            ])->assertSessionHasNoErrors();

            Carbon::setTestNow(Carbon::parse('2026-11-22 00:00:00'));
            $this->post(route('hr.operations.store', ['module' => 'briefings']), [
                'period_date' => '2026-11-21',
                'point_items' => ['Poin baru satu', 'Poin baru dua'],
            ])->assertSessionHasErrors('period_date');
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createWorkplace(): array
    {
        $outlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Test Outlet',
            'code' => 'TEST',
        ]);
        $division = Division::create([
            'code' => 'TEST',
            'name' => 'Test Division',
        ]);

        return [$outlet, $division];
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

    private function createMonthlyLogWorkbook(
        string $employeeName = 'Ayu Test',
        int $reportNumber = 22,
        array $punchTimes = ['06:35', '14:30'],
        ?string $shiftCode = null,
    ): string {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Log');
        $sheet->setCellValue('A1', 'Data Log');
        $sheet->setCellValue('A3', 'Periode:');
        $sheet->setCellValue('C3', '2026/09/01 ~ 09/30');
        for ($day = 1; $day <= 30; $day++) {
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($day).'4';
            $sheet->setCellValue($cell, $day);
        }
        $sheet->setCellValue('A5', 'No: ');
        $sheet->setCellValue('C5', $reportNumber);
        $sheet->setCellValue('K5', $employeeName);
        $sheet->setCellValue('A6', implode("\n", $punchTimes)."\n");
        if ($shiftCode !== null) {
            $shiftSheet = $spreadsheet->createSheet();
            $shiftSheet->setTitle('Shift');
            $shiftSheet->setCellValue('A1', 'Tabel Shift');
            $shiftSheet->setCellValue('A2', 'Tgl:');
            $shiftSheet->setCellValue('B2', '2026/09/01 ~ 09/30');
            $shiftSheet->fromArray(['No', 'Nama', 'Departemen'], null, 'A3');
            for ($day = 1; $day <= 30; $day++) {
                $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($day + 3);
                $shiftSheet->setCellValue($column.'3', $day);
            }
            $shiftSheet->fromArray([$reportNumber, $employeeName, 'zocco'], null, 'A5');
            $shiftSheet->setCellValue('D5', $shiftCode);
        }

        $temporaryName = tempnam(sys_get_temp_dir(), 'zocco-monthly-log-');
        unlink($temporaryName);
        $path = $temporaryName.'.xls';
        (new Xls($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }
}
