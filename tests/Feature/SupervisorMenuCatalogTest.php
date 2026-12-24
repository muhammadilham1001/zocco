<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SupervisorMenuCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_only_sees_menus_from_assigned_outlets(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $assignedOutlet = $this->createOutlet('Assigned Cafe');
        $otherOutlet = $this->createOutlet('Other Cafe');
        $this->assignOutlet($supervisor, $assignedOutlet);
        $this->createMenu($assignedOutlet, 'Assigned Espresso');
        $this->createMenu($otherOutlet, 'Unassigned Espresso');

        $this->actingAs($supervisor)
            ->get(route('supervisor.menus'))
            ->assertOk()
            ->assertSee('Assigned Espresso')
            ->assertSee('Assigned Cafe')
            ->assertDontSee('Unassigned Espresso')
            ->assertDontSee('Other Cafe')
            ->assertSee('+ Tambah Produk')
            ->assertSee('Edit')
            ->assertSee('Hapus');

        $this->get(route('supervisor.menus', ['outlet_id' => $otherOutlet->id]))
            ->assertOk()
            ->assertDontSee('Assigned Espresso')
            ->assertDontSee('Unassigned Espresso')
            ->assertSee('Data menu tidak ditemukan.');
    }

    public function test_non_supervisors_cannot_open_supervisor_menu_catalog(): void
    {
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);

        $this->actingAs($leader)
            ->get(route('supervisor.menus'))
            ->assertForbidden();

        $this->post(route('supervisor.menus.store'))
            ->assertForbidden();
    }

    public function test_supervisor_can_create_and_update_menus_only_with_assigned_outlet_categories(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $assignedOutlet = $this->createOutlet('Assigned Cafe');
        $otherOutlet = $this->createOutlet('Other Cafe');
        $this->assignOutlet($supervisor, $assignedOutlet);
        $assignedCategory = $this->createCategory($assignedOutlet, 'Minuman');
        $otherCategory = $this->createCategory($otherOutlet, 'Makanan');
        $unassignedMenu = $this->createMenu($otherOutlet, 'Private Menu');

        $this->actingAs($supervisor)
            ->post(route('supervisor.menus.store'), [
                'name' => 'New Latte',
                'type' => 'minuman',
                'price' => '32000',
                'is_available' => '1',
                'outlet_id' => $assignedOutlet->id,
                'category_id' => $assignedCategory->id,
                'description' => 'Latte baru',
                'allow_custom_note' => '1',
            ])
            ->assertRedirect(route('supervisor.menus'));

        $menu = Menu::where('name', 'New Latte')->firstOrFail();
        $this->assertDatabaseHas('menus', [
            'id' => $menu->id,
            'outlet_id' => $assignedOutlet->id,
            'category_id' => $assignedCategory->id,
            'allow_custom_note' => true,
        ]);

        $this->put(route('supervisor.menus.update', $unassignedMenu->id), [])
            ->assertNotFound();

        $this->put(route('supervisor.menus.update', $menu->id), [
            'name' => 'Unassigned Transfer',
            'type' => 'makanan',
            'price' => '35000',
            'is_available' => '1',
            'outlet_id' => $otherOutlet->id,
            'category_id' => $otherCategory->id,
        ])
            ->assertSessionHasErrors(['outlet_id']);

        $this->put(route('supervisor.menus.update', $menu->id), [
            'name' => 'Updated Latte',
            'type' => 'minuman',
            'price' => '34000',
            'is_available' => '0',
            'outlet_id' => $assignedOutlet->id,
            'category_id' => $assignedCategory->id,
            'description' => 'Deskripsi diperbarui',
        ])
            ->assertRedirect(route('supervisor.menus'));

        $this->assertDatabaseHas('menus', [
            'id' => $menu->id,
            'name' => 'Updated Latte',
            'price' => 34000,
            'is_available' => false,
            'allow_custom_note' => false,
        ]);
    }

    public function test_supervisor_can_delete_unused_assigned_menus_but_not_unassigned_or_reserved_menus(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $assignedOutlet = $this->createOutlet('Assigned Cafe');
        $otherOutlet = $this->createOutlet('Other Cafe');
        $this->assignOutlet($supervisor, $assignedOutlet);
        $assignedMenu = $this->createMenu($assignedOutlet, 'Unused Menu');
        $unassignedMenu = $this->createMenu($otherOutlet, 'Other Menu');
        $reservedMenu = $this->createMenu($assignedOutlet, 'Reserved Menu');

        $customer = User::factory()->create();
        $reservationId = DB::table('reservations')->insertGetId([
            'user_id' => $customer->id,
            'outlet_id' => $assignedOutlet->id,
            'customer_name' => 'Test Customer',
            'phone_number' => '08123456789',
            'reservation_date' => now()->toDateString(),
            'reservation_time' => '18:00:00',
            'guests' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('reservation_items')->insert([
            'reservation_id' => $reservationId,
            'menu_id' => $reservedMenu->id,
            'quantity' => 1,
            'price_at_order' => $reservedMenu->price,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($supervisor)
            ->delete(route('supervisor.menus.destroy', $unassignedMenu->id))
            ->assertNotFound();

        $this->delete(route('supervisor.menus.destroy', $reservedMenu->id))
            ->assertRedirect(route('supervisor.menus'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('menus', ['id' => $reservedMenu->id]);
        $this->assertDatabaseHas('reservation_items', ['menu_id' => $reservedMenu->id]);

        $this->delete(route('supervisor.menus.destroy', $assignedMenu->id))
            ->assertRedirect(route('supervisor.menus'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('menus', ['id' => $assignedMenu->id]);
    }

    private function createOutlet(string $name): Outlet
    {
        return Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'code' => Str::upper(Str::random(8)),
        ]);
    }

    private function assignOutlet(User $supervisor, Outlet $outlet): void
    {
        DB::table('spv_outlet_assignments')->insert([
            'user_id' => $supervisor->id,
            'outlet_id' => $outlet->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createMenu(Outlet $outlet, string $name): Menu
    {
        $category = $this->createCategory($outlet, 'Minuman');

        return Menu::create([
            'outlet_id' => $outlet->id,
            'category_id' => $category->id,
            'name' => $name,
            'type' => 'minuman',
            'description' => 'Kopi pilihan',
            'price' => 25000,
            'is_available' => true,
        ]);
    }

    private function createCategory(Outlet $outlet, string $name): Category
    {
        return Category::create([
            'outlet_id' => $outlet->id,
            'name' => $name,
        ]);
    }
}
