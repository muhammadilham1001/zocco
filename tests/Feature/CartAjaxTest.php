<?php

namespace Tests\Feature;

use App\Models\CoffeeBean;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CartAjaxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('coffee_beans');
        Schema::dropIfExists('merchandises');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('coffee_beans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('global_stock_kg');
            $table->decimal('price_250g', 12, 2);
            $table->timestamps();
        });
        Schema::create('merchandises', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('global_stock_unit');
            $table->decimal('price', 12, 2);
            $table->timestamps();
        });
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id');
            $table->string('product_type');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'product_type', 'product_id']);
        });
    }

    public function test_adding_to_cart_returns_updated_quantity_without_redirecting(): void
    {
        $user = User::create([
            'name' => 'Cart Customer',
            'email' => 'cart@example.test',
            'password' => 'password',
        ]);
        $bean = CoffeeBean::create([
            'name' => 'Test Coffee',
            'global_stock_kg' => 2,
            'price_250g' => 25000,
        ]);

        $response = $this->actingAs($user)->postJson(route('cart.add'), [
            'product_type' => 'bean',
            'product_id' => $bean->id,
            'quantity' => 2,
        ]);

        $response->assertOk()
            ->assertJson([
                'message' => 'Produk ditambahkan ke keranjang.',
                'cart_count' => 2,
            ]);
        $this->assertDatabaseHas('cart_items', [
            'user_id' => $user->id,
            'product_id' => $bean->id,
            'quantity' => 2,
        ]);
    }

    public function test_cart_shortcuts_are_hidden_until_the_cart_has_products(): void
    {
        $user = User::create([
            'name' => 'Cart Customer',
            'email' => 'cart@example.test',
            'password' => 'password',
        ]);
        $this->actingAs($user);

        $emptyCartHtml = view('partials.cart-quick-access')->render();
        preg_match('/<a href="[^"]*"\\s+class="([^"]*)"\\s+aria-label="Buka keranjang belanja" data-cart-entry>/', $emptyCartHtml, $emptyLink);
        $this->assertNotEmpty($emptyLink);
        $this->assertStringContainsString('hidden', $emptyLink[1]);

        $bean = CoffeeBean::create([
            'name' => 'Test Coffee',
            'global_stock_kg' => 2,
            'price_250g' => 25000,
        ]);
        \App\Models\CartItem::create([
            'user_id' => $user->id,
            'product_type' => 'bean',
            'product_id' => $bean->id,
            'quantity' => 1,
        ]);

        $filledCartHtml = view('partials.cart-quick-access')->render();
        preg_match('/<a href="[^"]*"\\s+class="([^"]*)"\\s+aria-label="Buka keranjang belanja" data-cart-entry>/', $filledCartHtml, $filledLink);
        $this->assertNotEmpty($filledLink);
        $this->assertStringNotContainsString('hidden', $filledLink[1]);
    }

    public function test_add_to_cart_returns_stock_errors_as_json(): void
    {
        $user = User::create([
            'name' => 'Cart Customer',
            'email' => 'cart@example.test',
            'password' => 'password',
        ]);
        $bean = CoffeeBean::create([
            'name' => 'Low Stock Coffee',
            'global_stock_kg' => 0,
            'price_250g' => 25000,
        ]);

        $response = $this->actingAs($user)->postJson(route('cart.add'), [
            'product_type' => 'bean',
            'product_id' => $bean->id,
            'quantity' => 1,
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('message', 'Stok Low Stock Coffee tidak cukup. Stok tersedia setara 0 kemasan (250g).');
        $this->assertDatabaseCount('cart_items', 0);
    }
}
