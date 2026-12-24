<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_loads_monthly_reservation_chart_with_sqlite(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('DashboardAdmin'))
            ->assertOk()
            ->assertViewHas('chartData', fn (array $chartData) => count($chartData) === 12);
    }
}
