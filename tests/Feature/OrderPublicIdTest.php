<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderPublicIdTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->nullable()->unique();
            $table->string('order_number');
            $table->timestamps();
        });
    }

    public function test_new_orders_get_a_random_public_id_for_their_routes(): void
    {
        $firstOrder = Order::create(['order_number' => 'ZC-TEST-000001']);
        $secondOrder = Order::create(['order_number' => 'ZC-TEST-000002']);

        $this->assertNotSame($firstOrder->public_id, $secondOrder->public_id);
        $this->assertSame($firstOrder->public_id, $firstOrder->getRouteKey());
        $this->assertSame('public_id', $firstOrder->getRouteKeyName());
        $this->assertSame(
            route('orders.show', $firstOrder->public_id),
            route('orders.show', $firstOrder)
        );
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $firstOrder->public_id
        );
    }
}
