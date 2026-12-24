<?php

namespace Tests\Feature;

use App\Models\BeanCategory;
use App\Models\Category;
use App\Models\CoffeeBean;
use App\Models\Menu;
use App\Models\Outlet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_catalog_lists_bean_categories_and_handles_missing_product_images(): void
    {
        BeanCategory::create(['name' => 'Arabika']);
        BeanCategory::create(['name' => 'Robusta']);
        BeanCategory::create(['name' => 'Blend']);

        CoffeeBean::create([
            'name' => 'Gayo Test',
            'origin' => 'Aceh',
            'description' => 'Rasa cokelat dengan aroma rempah.',
            'category' => 'Arabika',
            'global_stock_kg' => 12,
            'price_250g' => 95000,
        ]);
        CoffeeBean::create([
            'name' => 'Dampit Test',
            'origin' => 'Malang',
            'category' => 'Robusta',
            'global_stock_kg' => 8,
            'price_250g' => 85000,
        ]);

        $this->get(route('products'))
            ->assertOk()
            ->assertSee('Katalog Produk')
            ->assertSee('Coffee Beans')
            ->assertSee('Arabika')
            ->assertSee('Robusta')
            ->assertSee('Blend')
            ->assertSee('data-category="arabika"', false)
            ->assertSee('data-category="robusta"', false)
            ->assertSee('data-category="blend"', false)
            ->assertSee('grid-cols-2', false)
            ->assertSee('role="dialog"', false)
            ->assertSee('openProduct($el.dataset)', false)
            ->assertSee('Zocco Coffee')
            ->assertSee('Gayo Test')
            ->assertSee('Dampit Test')
            ->assertSee('data-description="Rasa cokelat dengan aroma rempah."', false);
    }

    public function test_outlet_full_menu_renders_featured_data_and_empty_menu_state(): void
    {
        $outlet = Outlet::create(['name' => 'Zocco Full Menu Test']);
        $category = Category::create([
            'name' => 'Kopi',
            'outlet_id' => $outlet->id,
        ]);
        Menu::create([
            'outlet_id' => $outlet->id,
            'category_id' => $category->id,
            'name' => 'Kopi Unggulan Test',
            'price' => 28_000,
            'is_available' => true,
        ]);

        $this->get(route('DetailMenu', $outlet->id))
            ->assertOk()
            ->assertSee('Zocco Full Menu Test')
            ->assertSee('Kopi Unggulan Test')
            ->assertSee('featuredMenus', false);

        $emptyOutlet = Outlet::create(['name' => 'Zocco Empty Menu Test']);

        $this->get(route('DetailMenu', $emptyOutlet->id))
            ->assertOk()
            ->assertSee('Menu sedang disiapkan');
    }
}
