<?php

namespace Tests\Feature;

use App\Mail\OrderNotificationMail;
use App\Mail\ReservationNotification;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Reservation;
use App\Models\User;
use App\Services\EmailNotificationService;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;
use Tests\TestCase;

class EmailNotificationFlowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_reservation_notifications_reach_customer_and_outlet(): void
    {
        Mail::fake();
        $reservation = $this->createGuestReservation();
        $notifications = app(EmailNotificationService::class);

        $this->assertTrue($notifications->sendReservationNotification($reservation, 'created', 'user'));
        $this->assertTrue($notifications->sendReservationNotification($reservation, 'created', 'admin'));

        Mail::assertSent(ReservationNotification::class, 2);
        Mail::assertSent(ReservationNotification::class, fn (ReservationNotification $mail): bool => $mail->event === 'created'
            && $mail->role === 'user'
            && $mail->hasTo('guest@example.test')
            && str_contains($mail->render(), 'Guest Customer')
        );
        Mail::assertSent(ReservationNotification::class, fn (ReservationNotification $mail): bool => $mail->event === 'created'
            && $mail->role === 'admin'
            && $mail->hasTo('outlet@example.test')
        );
    }

    public function test_admin_reservation_status_change_emails_guest_using_saved_email(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $reservation = $this->createGuestReservation();

        $this->actingAs($admin)
            ->put(route('Reservation.updateStatus', $reservation->id), [
                'status' => 'confirmed',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertSent(ReservationNotification::class, fn (ReservationNotification $mail): bool => $mail->event === 'status_changed'
            && $mail->role === 'user'
            && $mail->hasTo('guest@example.test')
        );
    }

    public function test_customer_cancellation_keeps_history_and_notifies_outlet(): void
    {
        Mail::fake();
        $customer = User::factory()->create();
        $reservation = $this->createGuestReservation($customer);

        $this->actingAs($customer)
            ->delete(route('user.reservation.destroy', $reservation->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $reservation->fresh()->status);
        Mail::assertSent(ReservationNotification::class, fn (ReservationNotification $mail): bool => $mail->event === 'cancelled'
            && $mail->role === 'admin'
            && $mail->hasTo('outlet@example.test')
        );
    }

    public function test_admin_payment_status_change_emails_guest(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $reservation = $this->createGuestReservation();

        $this->actingAs($admin)
            ->put(route('Reservation.updatePayment', $reservation->id), [
                'payment_status' => 'paid',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('paid', $reservation->fresh()->payment_status);
        Mail::assertSent(ReservationNotification::class, fn (ReservationNotification $mail): bool => $mail->event === 'payment_changed'
            && $mail->role === 'user'
            && $mail->hasTo('guest@example.test')
        );
    }

    public function test_duplicate_midtrans_paid_webhook_sends_only_one_status_email(): void
    {
        Mail::fake();
        $buyer = User::factory()->create();
        $order = Order::create([
            'order_number' => 'ZC-EMAIL-TEST-01',
            'user_id' => $buyer->id,
            'recipient_name' => 'Email Test Buyer',
            'recipient_phone' => '081234567890',
            'fulfillment_method' => 'pickup',
            'shipping_address' => 'Ambil di Zocco Coffee Sulfat',
            'shipping_city' => 'Sulfat',
            'shipping_province' => 'Sulfat',
            'shipping_area_name' => 'Pickup di Zocco Coffee Sulfat',
            'subtotal' => 10000,
            'shipping_cost' => 0,
            'total' => 10000,
            'payment_method' => 'midtrans_auto',
            'is_auto_payment' => true,
            'status' => 'pending_payment',
        ]);
        $this->mock(MidtransService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('verifyNotification')->twice()->andReturn([
                'order_id' => 'ZC-EMAIL-TEST-01',
                'gross_amount' => '10000.00',
                'transaction_status' => 'settlement',
                'transaction_id' => 'midtrans-transaction-1',
            ]);
        });

        $this->postJson('/midtrans/notification')->assertOk();
        $this->postJson('/midtrans/notification')->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
        Mail::assertSent(OrderNotificationMail::class, 1);
        Mail::assertSent(OrderNotificationMail::class, fn (OrderNotificationMail $mail): bool => $mail->event === 'status_changed'
            && $mail->hasTo($buyer->email)
        );
    }

    private function createGuestReservation(?User $user = null): Reservation
    {
        $outlet = Outlet::create([
            'name' => 'Zocco Email Test',
            'email' => 'outlet@example.test',
        ]);

        return Reservation::create([
            'user_id' => $user?->id,
            'outlet_id' => $outlet->id,
            'customer_name' => 'Guest Customer',
            'phone_number' => '081234567890',
            'customer_email' => $user?->email ?? 'guest@example.test',
            'reservation_date' => now()->addDay()->toDateString(),
            'reservation_time' => '18:30:00',
            'guests' => 4,
            'status' => 'pending',
            'payment_status' => 'pending',
            'reservation_type' => 'reguler',
            'dp' => 200000,
        ]);
    }
}
