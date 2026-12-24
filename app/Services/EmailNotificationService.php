<?php

namespace App\Services;

use App\Mail\HrWorkflowNotificationMail;
use App\Mail\OrderNotificationMail;
use App\Mail\ReservationNotification;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\RfcComplianceException;

class EmailNotificationService
{
    public function sendWorkflowNotification(
        iterable $users,
        string $event,
        string $heading,
        string $summary,
        string $actionUrl,
        string $actionLabel,
        array $details = [],
        array $context = [],
    ): bool {
        $recipients = collect($users)
            ->filter(fn ($user) => $user instanceof User && $user->is_active && filled($user->email))
            ->unique(fn (User $user) => strtolower($user->email))
            ->values();

        if ($recipients->isEmpty()) {
            Log::warning('Email alur HR tidak dikirim karena tidak ada penerima aktif yang ditetapkan.', [
                ...$context,
                'event' => $event,
            ]);

            return false;
        }

        $sent = true;
        foreach ($recipients as $user) {
            $sent = $this->send(
                new HrWorkflowNotificationMail($heading, $summary, $actionUrl, $actionLabel, $details),
                $user->email,
                $event,
                [...$context, 'recipient_user_id' => $user->id],
            ) && $sent;
        }

        return $sent;
    }

    public function sendNewOrderNotifications(Order $order): bool
    {
        $order->loadMissing(['items', 'user']);
        $recipients = [];

        if ($order->user?->email) {
            $recipients[strtolower($order->user->email)] = [
                'email' => $order->user->email,
                'audience' => 'customer',
            ];
        }

        $managers = User::query()
            ->where('role', User::ROLE_MANAGER)
            ->whereNotNull('email')
            ->pluck('email');

        foreach ($managers as $email) {
            $recipients[strtolower($email)] ??= [
                'email' => $email,
                'audience' => 'manager',
            ];
        }

        $sent = $recipients !== [];
        foreach ($recipients as $recipient) {
            $sent = $this->send(
                new OrderNotificationMail($order, $recipient['audience'], 'placed'),
                $recipient['email'],
                'order_created',
                ['order_id' => $order->id],
            ) && $sent;
        }

        if ($recipients === []) {
            Log::error('Email pesanan baru tidak dikirim karena tidak ada penerima.', [
                'order_id' => $order->id,
            ]);
        }

        return $sent;
    }

    public function sendOrderStatusNotification(Order $order): bool
    {
        $order->loadMissing(['items', 'user']);
        $email = $order->user?->email;

        if (! $email) {
            Log::error('Email perubahan status pesanan tidak dikirim karena email pelanggan tidak tersedia.', [
                'order_id' => $order->id,
            ]);

            return false;
        }

        return $this->send(
            new OrderNotificationMail($order, 'customer', 'status_changed'),
            $email,
            'order_status_changed',
            ['order_id' => $order->id],
        );
    }

    public function sendReservationNotification(Reservation $reservation, string $event, string $audience): bool
    {
        $reservation->loadMissing(['outlet', 'user']);
        $email = $audience === 'admin'
            ? $reservation->outlet?->email
            : ($reservation->customer_email ?: $reservation->user?->email);

        if (! $email) {
            Log::warning('Email notifikasi reservasi tidak dikirim karena alamat penerima tidak tersedia.', [
                'reservation_id' => $reservation->id,
                'event' => $event,
                'audience' => $audience,
            ]);

            return false;
        }

        return $this->send(
            new ReservationNotification($reservation, $audience, $event),
            $email,
            'reservation_'.$event,
            ['reservation_id' => $reservation->id],
        );
    }

    private function send(Mailable $mail, string $email, string $event, array $context): bool
    {
        try {
            Mail::to($email)->send($mail);

            return true;
        } catch (TransportExceptionInterface|RfcComplianceException $exception) {
            Log::error('Email notifikasi gagal dikirim.', [
                ...$context,
                'event' => $event,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
