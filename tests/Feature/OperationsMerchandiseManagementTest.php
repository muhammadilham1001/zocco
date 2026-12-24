<?php

namespace Tests\Feature;

use App\Models\Merchandise;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsMerchandiseManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_update_and_delete_merchandise_for_an_outlet(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $outlet = $this->createOutlet('Zocco Coffee Roastery');
        $merchandiseData = [
            'outlet_id' => $outlet->id,
            'name' => 'Zocco Tumbler',
            'category' => 'Aksesoris',
            'price' => 95000,
            'global_stock_unit' => 20,
        ];

        $this->actingAs($manager)
            ->post(route('operations.merchandise.store'), $merchandiseData)
            ->assertRedirect();

        $merchandise = Merchandise::where('name', 'Zocco Tumbler')->firstOrFail();
        $this->assertDatabaseHas('merchandise_outlet_stock', [
            'merchandise_id' => $merchandise->id,
            'outlet_id' => $outlet->id,
            'stock_unit' => 20,
        ]);

        $this->put(route('operations.merchandise.update', $merchandise->id), [
            ...$merchandiseData,
            'name' => 'Updated Tumbler',
            'price' => 110000,
            'global_stock_unit' => 15,
        ])->assertRedirect();

        $this->assertDatabaseHas('merchandises', [
            'id' => $merchandise->id,
            'name' => 'Updated Tumbler',
            'price' => 110000,
            'global_stock_unit' => 15,
        ]);
        $this->assertDatabaseHas('merchandise_outlet_stock', [
            'merchandise_id' => $merchandise->id,
            'outlet_id' => $outlet->id,
            'stock_unit' => 15,
        ]);

        $this->delete(route('operations.merchandise.destroy', $merchandise->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('merchandises', ['id' => $merchandise->id]);
    }

    public function test_supervisors_cannot_access_merchandise_management(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);

        $this->actingAs($supervisor)
            ->post(route('operations.merchandise.store'), [])
            ->assertForbidden();

        $this->put(route('operations.merchandise.update', 'merchandise-id'), [])
            ->assertForbidden();

        $this->delete(route('operations.merchandise.destroy', 'merchandise-id'))
            ->assertForbidden();
    }

    private function createOutlet(string $name): Outlet
    {
        return Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'code' => Str::upper(Str::random(8)),
        ]);
    }

}
