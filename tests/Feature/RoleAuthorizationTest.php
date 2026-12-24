<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/__test/role-access', fn () => response()->noContent())
            ->middleware(['auth', 'role:leader,admin']);
        Route::get('/__test/manager-access', fn () => response()->noContent())
            ->middleware(['auth', 'role:manager,admin']);
    }

    public function test_a_leader_can_access_a_route_shared_with_admins(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_LEADER))
            ->get('/__test/role-access')
            ->assertNoContent();
    }

    public function test_an_admin_can_access_a_route_shared_with_staff(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_ADMIN))
            ->get('/__test/role-access')
            ->assertNoContent();
    }

    public function test_a_user_cannot_access_a_staff_route(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_USER))
            ->get('/__test/role-access')
            ->assertForbidden();
    }

    public function test_a_manager_can_access_a_manager_route(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_MANAGER))
            ->get('/__test/manager-access')
            ->assertNoContent();
    }

    public function test_a_supervisor_cannot_access_a_manager_only_route(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_SUPERVISOR))
            ->get('/__test/manager-access')
            ->assertForbidden();
    }

    public function test_leader_dashboard_shows_only_leader_navigation(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_LEADER))
            ->get(route('leader.dashboard'))
            ->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('Kelola Tim & Anggota Divisi')
            ->assertSee('Jadwal Shift Divisi')
            ->assertDontSee('Import & Rekap Presensi Fingerprint')
            ->assertDontSee('Ringkasan Operasional Multi-Outlet');
    }

    public function test_supervisor_dashboard_shows_only_supervisor_navigation(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_SUPERVISOR))
            ->get(route('supervisor.dashboard'))
            ->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('Import & Rekap Presensi Fingerprint')
            ->assertSee('Generator Slip Gaji (Payroll)')
            ->assertDontSee('Beans &amp; Merchandise')
            ->assertDontSee('Kelola Tim & Anggota Divisi')
            ->assertDontSee('Ringkasan Operasional Multi-Outlet');
    }

    public function test_manager_dashboard_shows_only_manager_navigation(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_MANAGER))
            ->get(route('manager.dashboard'))
            ->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('Ringkasan Operasional Multi-Outlet')
            ->assertSee('Schedule & Daily Activity SPV/Manager')
            ->assertSee('Rekap Presensi Semua Outlet')
            ->assertSee('Jadwal Shift Staf Semua Outlet')
            ->assertSee('Kelola Akun SPV & Outlet')
            ->assertSee('Kelola Tim & Anggota Outlet')
            ->assertSee('Pesanan Beans & Merchandise')
            ->assertDontSee('Kelola Tim & Anggota Divisi')
            ->assertDontSee('Import & Rekap Presensi Fingerprint');
    }

    public function test_staff_roles_can_open_their_own_dashboard_from_public_home(): void
    {
        $dashboards = [
            User::ROLE_ADMIN => ['route' => 'DashboardAdmin', 'label' => 'Dashboard Admin'],
            User::ROLE_LEADER => ['route' => 'leader.dashboard', 'label' => 'Dashboard Leader'],
            User::ROLE_SUPERVISOR => ['route' => 'supervisor.dashboard', 'label' => 'Dashboard Supervisor'],
            User::ROLE_MANAGER => ['route' => 'manager.dashboard', 'label' => 'Dashboard Manager'],
        ];

        foreach ($dashboards as $role => $dashboard) {
            $this->actingAs($this->userWithRole($role))
                ->get(route('home'))
                ->assertOk()
                ->assertSee(route($dashboard['route']), false)
                ->assertSee($dashboard['label']);
        }

        $this->actingAs($this->userWithRole(User::ROLE_USER))
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('Dashboard Admin')
            ->assertDontSee('Dashboard Leader')
            ->assertDontSee('Dashboard Supervisor')
            ->assertDontSee('Dashboard Manager');
    }

    public function test_a_guest_is_redirected_to_login_before_role_check(): void
    {
        $this->get('/__test/role-access')
            ->assertRedirect(route('login'));
    }

    public function test_non_admins_do_not_see_the_admin_sidebar(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_SUPERVISOR));

        $this->assertSame('', view('layouts.SidebarAdmin')->render());
    }

    public function test_admin_sidebar_shows_the_theme_toggle(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_ADMIN));

        $sidebar = view('layouts.SidebarAdmin')->render();

        $this->assertStringContainsString('data-theme-toggle', $sidebar);
        $this->assertStringContainsString('data-theme-icon="sun"', $sidebar);
    }

    private function userWithRole(string $role): User
    {
        return (new User)->forceFill([
            'id' => (string) Str::uuid(),
            'name' => 'Test '.ucfirst($role),
            'email' => $role.'@example.test',
            'password' => 'password',
            'role' => $role,
        ]);
    }
}
