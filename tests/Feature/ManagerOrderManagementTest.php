<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ManagerOrderManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_verify_a_manual_payment_and_manage_fulfillment_statuses(): void
    {
        Mail::fake();
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $buyer = User::factory()->create();
        $order = $this->createOrder($buyer, 'bean', 'Arabica Gayo', 'manual_transfer', 'waiting_confirmation', 'payment_proofs/proof.jpg');
        $unrelatedOrder = $this->createOrder($buyer, 'menu', 'Latte', 'manual_transfer', 'waiting_confirmation', 'payment_proofs/menu.jpg');

        $this->actingAs($manager)
            ->get(route('manager.orders.index'))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Arabica Gayo')
            ->assertSee('Foto Bukti Pembayaran')
            ->assertSee('Lihat foto bukti')
            ->assertSee('payment_proofs/proof.jpg')
            ->assertSee('Konfirmasi pembayaran')
            ->assertDontSee($unrelatedOrder->order_number);

        $this->post(route('manager.orders.status', $order), ['status' => 'paid'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'paid',
            'payment_verified_by' => $manager->id,
        ]);
        $this->assertNotNull($order->fresh()->paid_at);

        foreach (['processing', 'shipped', 'completed'] as $status) {
            $this->post(route('manager.orders.status', $order), ['status' => $status])
                ->assertRedirect()
                ->assertSessionHas('success');
            $this->assertSame($status, $order->fresh()->status);
        }

        Mail::assertSent(\App\Mail\OrderNotificationMail::class, 4);
        Mail::assertSent(\App\Mail\OrderNotificationMail::class, fn ($mail): bool =>
            $mail->audience === 'customer' && $mail->hasTo($buyer->email)
        );
    }

    public function test_manager_order_filters_submit_automatically_without_apply_button(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $this->actingAs($manager)
            ->get(route('manager.orders.index'))
            ->assertOk()
            ->assertSee('data-manager-order-filters', false)
            ->assertSee('data-order-search', false)
            ->assertSee('data-auto-submit', false)
            ->assertSee('requestSubmit()', false)
            ->assertSee('Reset')
            ->assertDontSee('Terapkan');
    }

    public function test_manager_can_confirm_a_whatsapp_payment_for_merchandise(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $order = $this->createOrder(
            User::factory()->create(),
            'merch',
            'Zocco Tumbler',
            'whatsapp_confirmation',
            'waiting_confirmation',
        );

        $this->actingAs($manager)
            ->get(route('manager.orders.index', ['type' => 'merch']))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Zocco Tumbler')
            ->assertSee('Konfirmasi WhatsApp');

        $this->post(route('manager.orders.status', $order), ['status' => 'paid'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'paid',
            'payment_verified_by' => $manager->id,
        ]);
    }

    public function test_manager_cannot_approve_unverified_or_midtrans_payments_manually(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $buyer = User::factory()->create();
        $missingProof = $this->createOrder($buyer, 'bean', 'Missing Proof', 'manual_transfer', 'waiting_confirmation');
        $midtransOrder = $this->createOrder($buyer, 'merch', 'Midtrans Item', 'midtrans_auto', 'waiting_confirmation');
        $midtransOrder->update(['is_auto_payment' => true]);

        $this->actingAs($manager)
            ->post(route('manager.orders.status', $missingProof), ['status' => 'paid'])
            ->assertSessionHasErrors('status');
        $this->assertSame('waiting_confirmation', $missingProof->fresh()->status);

        $this->post(route('manager.orders.status', $midtransOrder), ['status' => 'paid'])
            ->assertSessionHasErrors('status');
        $this->assertSame('waiting_confirmation', $midtransOrder->fresh()->status);
        $this->assertNull($midtransOrder->fresh()->payment_verified_by);
    }

    public function test_manager_can_reject_a_pending_order_with_a_reason_visible_to_the_buyer(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $buyer = User::factory()->create();
        $order = $this->createOrder(
            $buyer,
            'merch',
            'Zocco Tumbler',
            'manual_transfer',
            'waiting_confirmation',
            'payment_proofs/invalid.jpg',
        );

        $this->actingAs($manager)
            ->post(route('manager.orders.status', $order), [
                'status' => 'cancelled',
                'rejection_reason' => 'Bukti transfer tidak sesuai dengan total pesanan.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'cancelled',
            'rejection_reason' => 'Bukti transfer tidak sesuai dengan total pesanan.',
            'rejected_by' => $manager->id,
        ]);

        $this->actingAs($buyer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Pesanan ditolak')
            ->assertSee('Bukti transfer tidak sesuai dengan total pesanan.');
    }

    public function test_manager_must_enter_a_reason_and_cannot_reject_paid_orders(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $buyer = User::factory()->create();
        $pendingOrder = $this->createOrder(
            $buyer,
            'bean',
            'Pending Coffee',
            'whatsapp_confirmation',
            'waiting_confirmation',
        );
        $paidOrder = $this->createOrder($buyer, 'bean', 'Paid Coffee', 'manual_transfer', 'paid');

        $this->actingAs($manager)
            ->post(route('manager.orders.status', $pendingOrder), [
                'status' => 'cancelled',
                'rejection_reason' => 'No',
            ])
            ->assertSessionHasErrors('rejection_reason');
        $this->assertSame('waiting_confirmation', $pendingOrder->fresh()->status);

        $this->post(route('manager.orders.status', $paidOrder), [
            'status' => 'cancelled',
            'rejection_reason' => 'Pesanan tidak dapat dipenuhi.',
        ])->assertSessionHasErrors('status');
        $this->assertSame('paid', $paidOrder->fresh()->status);
    }

    public function test_manager_saves_tracking_number_and_must_add_it_before_shipping_courier_orders(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $buyer = User::factory()->create();
        $order = $this->createOrder($buyer, 'bean', 'Arabica Gayo', 'manual_transfer', 'processing');
        $order->update([
            'fulfillment_method' => 'courier',
            'courier' => 'jnt',
            'courier_service' => 'REG',
        ]);

        $this->actingAs($manager)
            ->post(route('manager.orders.status', $order), ['status' => 'shipped'])
            ->assertSessionHasErrors('status');
        $this->assertSame('processing', $order->fresh()->status);

        $this->put(route('manager.orders.tracking', $order), ['tracking_number' => 'JNT123456789'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'tracking_number' => 'JNT123456789',
        ]);

        $this->post(route('manager.orders.status', $order), ['status' => 'shipped'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($buyer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Pelacakan paket')
            ->assertSee('JNT123456789')
            ->assertSee('https://jet.co.id/track', false);
    }

    public function test_tracking_portals_use_live_carrier_pages(): void
    {
        $portals = [
            'jne' => 'https://www.jne.co.id/en/tracking-package',
            'tiki' => 'https://www.tiki.id/',
            'pos' => 'https://www.posindonesia.co.id/id/tracking',
            'jnt' => 'https://jet.co.id/track',
        ];

        foreach ($portals as $courier => $url) {
            $this->assertSame($url, (new Order(['courier' => $courier]))->trackingPortalUrl());
        }
    }

    public function test_non_managers_cannot_view_or_change_product_orders(): void
    {
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        $order = $this->createOrder(
            User::factory()->create(),
            'bean',
            'Restricted Coffee',
            'manual_transfer',
            'waiting_confirmation',
            'payment_proofs/restricted.jpg',
        );

        $this->actingAs($supervisor)
            ->get(route('manager.orders.index'))
            ->assertForbidden();

        $this->post(route('manager.orders.status', $order), ['status' => 'paid'])
            ->assertForbidden();

        $this->put(route('manager.orders.tracking', $order), ['tracking_number' => 'JNE123'])
            ->assertForbidden();
    }

    private function createOrder(
        User $buyer,
        string $productType,
        string $productName,
        string $paymentMethod,
        string $status,
        ?string $paymentProof = null,
    ): Order {
        $order = Order::create([
            'order_number' => 'ZC-'.strtoupper(Str::random(10)),
            'user_id' => $buyer->id,
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '08123456789',
            'fulfillment_method' => 'pickup',
            'shipping_address' => 'Ambil di Zocco Coffee Sulfat',
            'shipping_city' => 'Sulfat',
            'shipping_province' => 'Sulfat',
            'shipping_area_name' => 'Pickup di Zocco Coffee Sulfat',
            'subtotal' => 50000,
            'shipping_cost' => 0,
            'total' => 50000,
            'payment_method' => $paymentMethod,
            'is_auto_payment' => false,
            'payment_proof' => $paymentProof,
            'status' => $status,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_type' => $productType,
            'product_id' => 1,
            'product_name' => $productName,
            'quantity' => 2,
            'price' => 25000,
            'subtotal' => 50000,
        ]);

        return $order;
    }
}
