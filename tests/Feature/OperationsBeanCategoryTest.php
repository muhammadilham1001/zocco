<?php

namespace Tests\Feature;

use App\Models\BeanCategory;
use App\Models\CoffeeBean;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\OutletSeeder;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationsBeanCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_rename_and_delete_unused_bean_categories(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $this->actingAs($manager)
            ->get(route('operations.beans.index'))
            ->assertOk()
            ->assertSee('Kategori Beans')
            ->assertSee('Tambah Kategori');

        $this->post(route('operations.beans.categories.store'), ['name' => 'Arabika'])
            ->assertRedirect();
        $category = BeanCategory::where('name', 'Arabika')->firstOrFail();

        $this->put(route('operations.beans.categories.update', $category->id), ['name' => 'Robusta'])
            ->assertRedirect();
        $this->assertDatabaseHas('bean_categories', ['id' => $category->id, 'name' => 'Robusta']);

        $this->delete(route('operations.beans.categories.destroy', $category->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('bean_categories', ['id' => $category->id]);
    }

    public function test_renaming_category_updates_beans_and_used_categories_cannot_be_deleted(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $category = BeanCategory::create(['name' => 'Arabika']);
        $bean = CoffeeBean::create([
            'name' => 'Gayo',
            'origin' => 'Aceh',
            'category' => $category->name,
            'price_250g' => 85000,
            'global_stock_kg' => 10,
        ]);

        $this->actingAs($manager)
            ->put(route('operations.beans.categories.update', $category->id), ['name' => 'Arabika Gayo'])
            ->assertRedirect();

        $this->assertDatabaseHas('coffee_beans', ['id' => $bean->id, 'category' => 'Arabika Gayo']);

        $this->delete(route('operations.beans.categories.destroy', $category->id))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('bean_categories', ['id' => $category->id]);
    }

    public function test_supervisors_cannot_manage_bean_categories_or_create_beans(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $category = BeanCategory::create(['name' => 'Arabika']);

        $this->actingAs($supervisor)
            ->post(route('operations.beans.categories.store'), ['name' => 'Blend'])
            ->assertForbidden();

        $this->put(route('operations.beans.categories.update', $category->id), ['name' => 'Blend'])
            ->assertForbidden();

        $this->delete(route('operations.beans.categories.destroy', $category->id))
            ->assertForbidden();

        $this->post(route('operations.beans.store'), [
            'name' => 'Invalid Category Bean',
            'origin' => 'Malang',
            'category' => 'Not Managed',
            'price_250g' => 85000,
            'global_stock_kg' => 12,
        ])->assertForbidden();

        $this->assertDatabaseMissing('coffee_beans', ['name' => 'Invalid Category Bean']);
    }

    public function test_legacy_admin_bean_creation_adds_its_category_to_the_manager_list(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('beans.store'), [
                'name' => 'Admin Catalog Bean',
                'origin' => 'Malang',
                'category' => 'Single Origin',
                'price_250g' => 85000,
                'global_stock_kg' => 12,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('bean_categories', ['name' => 'Single Origin']);
    }

    public function test_product_seeder_registers_categories_for_seeded_beans(): void
    {
        $this->seed([
            OutletSeeder::class,
            CategorySeeder::class,
            ProductSeeder::class,
        ]);

        $this->assertDatabaseHas('bean_categories', ['name' => 'Arabika']);
        $this->assertDatabaseHas('bean_categories', ['name' => 'Robusta']);
    }
}
