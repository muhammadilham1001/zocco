<?php

namespace Tests\Feature;

use App\Jobs\SendBeanOrderWhatsAppNotification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppCloudApiServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_order_notifications_cover_beans_and_merchandise(): void
    {
        config([
            'queue.default' => 'database',
            'services.whatsapp.cloud_api_version' => 'v23.0',
            'services.whatsapp.phone_number_id' => '123456789',
            'services.whatsapp.access_token' => 'test-access-token',
            'services.whatsapp.admin_phone' => '085704136810',
            'services.whatsapp.order_template' => 'zocco_bean_order_alert',
            'services.whatsapp.template_language' => 'id',
        ]);
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test']]], 200),
        ]);

        $service = app(WhatsAppCloudApiService::class);
        $beanOrder = $this->createProductOrder('bean', 'ZC-TEST-BEAN', 'Test Coffee');
        $merchandiseOrder = $this->createProductOrder('merch', 'ZC-TEST-MERCH', 'Zocco Tumbler');
        (new SendBeanOrderWhatsAppNotification($beanOrder->id))->handle($service);
        (new SendBeanOrderWhatsAppNotification($merchandiseOrder->id))->handle($service);

        Http::assertSent(function ($request): bool {
            $message = $request['template']['components'][0]['parameters'][0]['text'] ?? '';

            return $request->url() === 'https://graph.facebook.com/v23.0/123456789/messages'
                && $request['to'] === '6285704136810'
                && $request['template']['name'] === 'zocco_bean_order_alert'
                && (str_contains($message, 'ZC-TEST-BEAN') || str_contains($message, 'ZC-TEST-MERCH'))
                && $request->hasHeader('Authorization', 'Bearer test-access-token');
        });
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains(
            $request['template']['components'][0]['parameters'][0]['text'] ?? '',
            'Zocco Tumbler',
        ));
    }

    private function createProductOrder(string $productType, string $orderNumber, string $productName): Order
    {
        $user = User::factory()->create();
        $order = Order::create([
            'order_number' => $orderNumber,
            'user_id' => $user->id,
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '081234567890',
            'fulfillment_method' => 'ojol',
            'shipping_address' => 'Jalan Mawar No. 1',
            'shipping_city' => 'Dalam kota',
            'shipping_province' => 'Dalam kota',
            'shipping_area_name' => 'Ojol dalam kota',
            'subtotal' => 25000,
            'total' => 25000,
            'payment_method' => 'whatsapp_confirmation',
            'is_auto_payment' => false,
            'shipping_cost' => 0,
            'status' => 'waiting_confirmation',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_type' => $productType,
            'product_id' => 1,
            'product_name' => $productName,
            'quantity' => 1,
            'price' => 25000,
            'subtotal' => 25000,
        ]);

        return $order;
    }
}
