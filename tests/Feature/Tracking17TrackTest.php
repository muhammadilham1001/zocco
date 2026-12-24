<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Tracking17TrackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Tracking17TrackTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_can_refresh_tracking_from_17track(): void
    {
        config(['services.tracking_17track.api_key' => 'test-api-key']);
        Http::fake([
            '*api.17track.net/track/v2.4/register' => Http::response([
                'code' => 0,
                'data' => ['accepted' => [['number' => 'JNT123456789']], 'rejected' => []],
            ]),
            '*api.17track.net/track/v2.4/gettrackinfo' => Http::response([
                'code' => 0,
                'data' => ['accepted' => [[
                    'number' => 'JNT123456789',
                    'track_info' => [
                        'latest_status' => ['status' => 'InTransit', 'sub_status_descr' => 'Paket bergerak'],
                        'tracking' => ['providers' => [[
                            'events' => [[
                                'time_iso' => '2026-12-18T10:00:00+07:00',
                                'description' => 'Paket tiba di Malang',
                                'location' => 'Malang',
                                'address' => ['coordinates' => ['latitude' => -7.95, 'longitude' => 112.63]],
                            ]],
                        ]]],
                    ],
                ]], 'rejected' => []],
            ]),
        ]);

        $buyer = User::factory()->create();
        $order = $this->createCourierOrder($buyer);

        $this->actingAs($buyer)
            ->post(route('orders.tracking.refresh', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('Dalam perjalanan', $order->fresh()->tracking_data['status_label']);
        $this->assertSame(-7.95, $order->fresh()->tracking_data['map_location']['latitude']);
        $this->assertNotNull($order->fresh()->tracking_registered_at);
        $this->assertNotNull($order->fresh()->tracking_synced_at);
        Http::assertSent(fn (ClientRequest $request): bool => $request->hasHeader('17token', 'test-api-key'));

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Peta lokasi event kurir')
            ->assertSee('bukan GPS kendaraan kurir secara live');
    }

    public function test_manager_registers_the_saved_tracking_number_with_17track(): void
    {
        config(['services.tracking_17track.api_key' => 'test-api-key']);
        Http::fake([
            '*api.17track.net/track/v2.4/register' => Http::response([
                'code' => 0,
                'data' => ['accepted' => [['number' => 'JNT123456789']], 'rejected' => []],
            ]),
        ]);
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $order = $this->createCourierOrder(User::factory()->create());

        $this->actingAs($manager)
            ->put(route('manager.orders.tracking', $order), ['tracking_number' => $order->tracking_number])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($order->fresh()->tracking_registered_at);
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/register'));
    }

    public function test_tracking_refresh_is_limited_to_the_order_owner(): void
    {
        $buyer = User::factory()->create();
        $order = $this->createCourierOrder($buyer);

        $this->actingAs(User::factory()->create())
            ->post(route('orders.tracking.refresh', $order))
            ->assertNotFound();

        $this->assertNull($order->fresh()->tracking_data);
    }

    public function test_webhook_accepts_signed_batches_and_rejects_invalid_signatures(): void
    {
        config(['services.tracking_17track.api_key' => 'test-api-key']);
        $buyer = User::factory()->create();
        $order = $this->createCourierOrder($buyer);
        $detail = [
            'number' => $order->tracking_number,
            'tag' => $order->public_id,
            'track_info' => [
                'latest_status' => ['status' => 'Delivered'],
                'tracking' => ['providers' => []],
            ],
        ];
        $body = json_encode([
            'event' => 'TRACKING_UPDATED',
            'data' => [$detail],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', route('tracking.17track.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SIGN' => hash('sha256', $body.'/test-api-key'),
        ], $body)->assertNoContent();

        $this->assertSame('Delivered', $order->fresh()->tracking_data['status']);
        $this->assertNotNull($order->fresh()->tracking_registered_at);

        $this->call('POST', route('tracking.17track.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SIGN' => 'invalid',
        ], $body)->assertUnauthorized();

        $this->assertSame('Delivered', $order->fresh()->tracking_data['status']);
    }

    public function test_tracking_map_is_omitted_when_provider_coordinates_are_invalid(): void
    {
        $tracking = new Tracking17TrackService;

        $data = $tracking->normalize([
            'track_info' => [
                'tracking' => ['providers' => [[
                    'events' => [[
                        'address' => ['coordinates' => ['latitude' => 100, 'longitude' => 200]],
                    ]],
                ]]],
            ],
        ]);

        $this->assertNull($data['map_location']);
    }

    private function createCourierOrder(User $buyer): Order
    {
        $order = Order::create([
            'order_number' => 'ZC-'.strtoupper(fake()->bothify('########')),
            'user_id' => $buyer->id,
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '08123456789',
            'fulfillment_method' => 'courier',
            'courier' => 'jnt',
            'courier_service' => 'REG',
            'tracking_number' => 'JNT123456789',
            'shipping_address' => 'Jalan Test No. 1',
            'shipping_city' => 'Malang',
            'shipping_province' => 'Jawa Timur',
            'subtotal' => 50000,
            'shipping_cost' => 10000,
            'total' => 60000,
            'payment_method' => 'manual_transfer',
            'is_auto_payment' => false,
            'status' => 'processing',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_type' => 'bean',
            'product_id' => 1,
            'product_name' => 'Test Coffee',
            'quantity' => 1,
            'price' => 50000,
            'subtotal' => 50000,
        ]);

        return $order;
    }
}
