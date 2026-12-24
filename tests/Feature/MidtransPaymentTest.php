<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\MidtransService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    public function test_snap_token_is_not_simulated_when_midtrans_is_not_configured(): void
    {
        config([
            'services.midtrans.server_key' => '',
            'services.midtrans.client_key' => '',
        ]);
        Http::preventStrayRequests();

        $order = new Order();

        $this->assertNull((new MidtransService())->createSnapToken($order));
    }

    public function test_snap_uses_all_payment_channels_enabled_for_the_merchant(): void
    {
        config([
            'services.midtrans.server_key' => 'test-server-key',
            'services.midtrans.client_key' => 'test-client-key',
            'services.midtrans.is_production' => false,
        ]);
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token',
            ]),
        ]);

        $order = new Order([
            'order_number' => 'ZC-TEST-000001',
            'total' => 28000,
            'shipping_cost' => 3000,
            'courier' => 'jne',
            'courier_service' => 'REG',
            'recipient_name' => 'Test User',
            'recipient_phone' => '081234567890',
            'shipping_address' => 'Test address',
            'shipping_city' => 'Bandung',
        ]);
        $order->setRelation('items', new Collection());

        $token = (new MidtransService())->createSnapToken($order);

        $this->assertSame('snap-token', $token);
        Http::assertSent(fn (Request $request) =>
            ! array_key_exists('enabled_payments', $request->data())
            && $request->data()['transaction_details']['order_id'] === 'ZC-TEST-000001'
        );
    }

    public function test_midtrans_status_is_verified_using_the_server_status_endpoint(): void
    {
        config([
            'services.midtrans.server_key' => 'test-server-key',
            'services.midtrans.client_key' => 'test-client-key',
            'services.midtrans.is_production' => false,
        ]);
        Http::fake([
            'api.sandbox.midtrans.com/v2/ZC-TEST-000001/status' => Http::response([
                'order_id' => 'ZC-TEST-000001',
                'transaction_status' => 'settlement',
            ]),
        ]);

        $result = (new MidtransService())->verifyNotification([
            'order_id' => 'ZC-TEST-000001',
        ]);

        $this->assertSame('settlement', $result['transaction_status']);
    }
}
