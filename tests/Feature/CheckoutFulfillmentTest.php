<?php

namespace Tests\Feature;

use App\Mail\OrderNotificationMail;
use App\Models\CartItem;
use App\Models\CoffeeBean;
use App\Models\Merchandise;
use App\Models\Order;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\RajaOngkirService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class CheckoutFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_ojol_checkout_saves_order_and_shows_prepared_whatsapp_message(): void
    {
        Queue::fake();
        config(['services.whatsapp.admin_phone' => '085704136810']);
        $user = $this->createUserWithBeanCart();
        $this->mock(RajaOngkirService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('searchDestinations');
            $mock->shouldNotReceive('findCost');
        });
        $this->mock(MidtransService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('isReady');
            $mock->shouldNotReceive('createSnapToken');
        });

        $response = $this->actingAs($user)->postJson(route('checkout.store'), [
            'fulfillment_method' => 'ojol',
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '081234567890',
            'shipping_address' => 'Jalan Mawar No. 1',
            'payment_method' => 'whatsapp_confirmation',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Pesanan tercatat. Silakan kirim detail pesanan ke admin lewat WhatsApp untuk konfirmasi ongkir ojol dan pembayaran.')
            ->assertJsonPath('whatsapp_redirect_url', fn ($url) => str_contains($url, 'open_whatsapp=1'));

        $order = Order::with('items')->firstOrFail();
        $this->assertSame('ojol', $order->fulfillment_method);
        $this->assertSame('whatsapp_confirmation', $order->payment_method);
        $this->assertSame('waiting_confirmation', $order->status);
        $this->assertSame('0.00', $order->shipping_cost);
        $this->assertSame((float) $order->subtotal, (float) $order->total);
        Queue::assertNothingPushed();

        $this->actingAs($user)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('https://wa.me/6285704136810?text=', false)
            ->assertSee(rawurlencode('No. pesanan: '.$order->order_number), false)
            ->assertSee('Kirim detail pesanan lewat WhatsApp')
            ->assertSee(rawurlencode('Ongkir: Dikonfirmasi admin'), false);

        $this->actingAs($user)->get(route('orders.show', $order).'?open_whatsapp=1')
            ->assertOk()
            ->assertSee('window.location.replace(', false)
            ->assertSee('https://wa.me/6285704136810?text=', false);
    }

    public function test_pickup_checkout_has_no_shipping_charge_and_uses_existing_payment_flow(): void
    {
        Queue::fake();
        $user = $this->createUserWithBeanCart();
        $this->mock(RajaOngkirService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('searchDestinations');
            $mock->shouldNotReceive('findCost');
        });
        $this->mock(MidtransService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isReady')->once()->andReturn(true);
            $mock->shouldReceive('createSnapToken')->once()->andReturn('pickup-snap-token');
        });

        $this->actingAs($user)->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('beans 250 g/unit; merchandise')
            ->assertSee('Tarif dari RajaOngkir dihitung berdasarkan berat estimasi');

        $this->actingAs($user)->postJson(route('checkout.store'), [
            'fulfillment_method' => 'pickup',
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '081234567890',
            'payment_method' => 'midtrans_auto',
        ])->assertOk()
            ->assertJsonPath('whatsapp_redirect_url', fn ($url) => str_contains($url, 'open_whatsapp=1'));

        $order = Order::firstOrFail();
        $this->assertSame('pickup', $order->fulfillment_method);
        $this->assertSame('Ambil di Zocco Coffee Sulfat', $order->shipping_address);
        $this->assertSame('0.00', $order->shipping_cost);
        $this->assertSame('pickup-snap-token', $order->snap_token);
        $this->actingAs($user)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Zocco Coffee Roastery — Sulfat, Malang')
            ->assertDontSee('Cetak / Simpan Struk')
            ->assertSee('google.com/maps/search/?api=1&amp;query=Zocco%20Coffee%20Roastery%20Sulfat%20Malang', false);
        $order->update(['status' => 'completed', 'paid_at' => now()]);
        $this->actingAs($user)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Cetak / Simpan Struk')
            ->assertSee('STRUK PEMBELIAN')
            ->assertSee($order->order_number)
            ->assertSee('Test Coffee')
            ->assertSee('Zocco Coffee Roastery — Sulfat, Malang');
        Queue::assertNothingPushed();
    }

    public function test_merchandise_only_checkout_shows_the_prepared_whatsapp_message(): void
    {
        Queue::fake();
        config(['services.whatsapp.admin_phone' => '085704136810']);
        $user = $this->createUserWithMerchandiseCart();
        $this->mock(RajaOngkirService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('searchDestinations');
            $mock->shouldNotReceive('findCost');
        });
        $this->mock(MidtransService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isReady')->once()->andReturn(true);
            $mock->shouldReceive('createSnapToken')->once()->andReturn('merch-snap-token');
        });

        $this->actingAs($user)->postJson(route('checkout.store'), [
            'fulfillment_method' => 'pickup',
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '081234567890',
            'payment_method' => 'midtrans_auto',
        ])->assertOk();

        $order = Order::with('items')->firstOrFail();
        $this->assertSame('merch', $order->items->sole()->product_type);
        Queue::assertNothingPushed();

        $this->actingAs($user)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('https://wa.me/6285704136810?text=', false)
            ->assertSee('Kirim detail pesanan lewat WhatsApp');
    }

    public function test_new_order_emails_the_customer_and_every_manager_once(): void
    {
        Mail::fake();
        $user = $this->createUserWithBeanCart();
        $firstManager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $secondManager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $this->mock(RajaOngkirService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('searchDestinations');
            $mock->shouldNotReceive('findCost');
        });
        $this->mock(MidtransService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isReady')->once()->andReturn(true);
            $mock->shouldReceive('createSnapToken')->once()->andReturn('email-test-snap-token');
        });

        $this->actingAs($user)->postJson(route('checkout.store'), [
            'fulfillment_method' => 'pickup',
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '081234567890',
            'payment_method' => 'midtrans_auto',
        ])->assertOk()
            ->assertJsonPath('email_warning', false);

        Mail::assertSent(OrderNotificationMail::class, 3);
        Mail::assertSent(OrderNotificationMail::class, fn ($mail): bool => $mail->audience === 'customer' && $mail->hasTo($user->email)
        );
        Mail::assertSent(OrderNotificationMail::class, fn ($mail): bool => $mail->audience === 'manager'
            && $mail->hasTo($firstManager->email)
            && str_contains($mail->render(), 'Buka dashboard pesanan')
        );
        Mail::assertSent(OrderNotificationMail::class, fn ($mail): bool => $mail->audience === 'manager' && $mail->hasTo($secondManager->email)
        );
    }

    public function test_checkout_keeps_order_and_reports_warning_when_smtp_fails(): void
    {
        $user = $this->createUserWithBeanCart();
        Mail::shouldReceive('to')
            ->once()
            ->with($user->email)
            ->andThrow(new TransportException('SMTP unavailable'));
        $this->mock(RajaOngkirService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('searchDestinations');
            $mock->shouldNotReceive('findCost');
        });
        $this->mock(MidtransService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isReady')->once()->andReturn(true);
            $mock->shouldReceive('createSnapToken')->once()->andReturn('email-failure-snap-token');
        });

        $this->actingAs($user)->postJson(route('checkout.store'), [
            'fulfillment_method' => 'pickup',
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '081234567890',
            'payment_method' => 'midtrans_auto',
        ])->assertOk()
            ->assertJsonPath('email_warning', true);

        $this->assertDatabaseHas('orders', [
            'user_id' => $user->id,
            'recipient_name' => 'Test Buyer',
        ]);
    }

    private function createUserWithBeanCart(): User
    {
        $user = User::factory()->create();
        $bean = CoffeeBean::create([
            'name' => 'Test Coffee',
            'origin' => 'Aceh',
            'category' => 'Arabika',
            'global_stock_kg' => 5,
            'price_250g' => 25000,
        ]);
        CartItem::create([
            'user_id' => $user->id,
            'product_type' => 'bean',
            'product_id' => $bean->id,
            'quantity' => 1,
        ]);

        return $user;
    }

    private function createUserWithMerchandiseCart(): User
    {
        $user = User::factory()->create();
        $merchandise = Merchandise::create([
            'name' => 'Test Tumbler',
            'category' => 'Aksesoris',
            'global_stock_unit' => 5,
            'price' => 25000,
        ]);
        CartItem::create([
            'user_id' => $user->id,
            'product_type' => 'merch',
            'product_id' => $merchandise->id,
            'quantity' => 1,
        ]);

        return $user;
    }
}
