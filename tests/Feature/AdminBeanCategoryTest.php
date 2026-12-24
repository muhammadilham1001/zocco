<?php

namespace Tests\Feature;

use App\Models\CoffeeBean;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBeanCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_update_a_bean_category(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $beanData = [
            'name' => 'Gayo Wine',
            'origin' => 'Aceh',
            'category' => 'Arabika',
            'price_250g' => 120000,
            'global_stock_kg' => 10,
        ];

        $this->actingAs($admin)
            ->post(route('beans.store'), $beanData)
            ->assertRedirect();

        $bean = CoffeeBean::where('name', 'Gayo Wine')->firstOrFail();
        $this->assertSame('Arabika', $bean->category);

        $this->actingAs($admin)
            ->put(route('beans.update', $bean), [...$beanData, 'category' => 'Blend'])
            ->assertRedirect();

        $this->assertDatabaseHas('coffee_beans', [
            'id' => $bean->id,
            'category' => 'Blend',
        ]);

        $this->actingAs($admin)
            ->get(route('ManajemenBeanmer'))
            ->assertOk()
            ->assertSee('Kategori (contoh: Arabika)')
            ->assertSee('Blend');
    }

    public function test_bean_category_is_required_when_saving_a_bean(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('beans.store'), [
                'name' => 'Gayo Wine',
                'origin' => 'Aceh',
                'price_250g' => 120000,
                'global_stock_kg' => 10,
            ])
            ->assertSessionHasErrors('category');
    }
}
