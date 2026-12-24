<?php

namespace Tests\Feature;

use App\Models\BeanCategory;
use App\Models\CoffeeBean;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationsBeanManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_managers_can_create_update_and_delete_beans(): void
    {
        BeanCategory::create(['name' => 'Arabika']);
        BeanCategory::create(['name' => 'Blend']);

        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $beanData = [
            'name' => 'Manager Coffee',
            'origin' => 'Malang',
            'category' => 'Arabika',
            'price_250g' => 85000,
            'global_stock_kg' => 12,
        ];

        $this->actingAs($manager)
            ->get(route('operations.beans.index'))
            ->assertOk()
            ->assertSee('Manajemen Produk')
            ->assertSee('Tambah Beans');

        $this->post(route('operations.beans.store'), $beanData)->assertRedirect();
        $bean = CoffeeBean::where('name', $beanData['name'])->firstOrFail();
        $this->assertSame('Arabika', $bean->category);

        $this->put(route('operations.beans.update', $bean->id), [
            ...$beanData,
            'category' => 'Blend',
        ])->assertRedirect();
        $this->assertDatabaseHas('coffee_beans', [
            'id' => $bean->id,
            'category' => 'Blend',
        ]);

        $this->delete(route('operations.beans.destroy', $bean->id))->assertRedirect();
        $this->assertDatabaseMissing('coffee_beans', ['id' => $bean->id]);
    }

    public function test_supervisors_cannot_access_beans_management(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);

        $this->actingAs($supervisor)
            ->get(route('operations.beans.index'))
            ->assertForbidden();

        $this->post(route('operations.beans.store'), [])
            ->assertForbidden();

        $this->put(route('operations.beans.update', 'bean-id'), [])
            ->assertForbidden();

        $this->delete(route('operations.beans.destroy', 'bean-id'))
            ->assertForbidden();
    }

    public function test_non_operations_roles_cannot_access_beans_management(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_LEADER]);

        $this->actingAs($user)
            ->get(route('operations.beans.index'))
            ->assertForbidden();
    }
}
