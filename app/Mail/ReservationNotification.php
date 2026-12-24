<?php

namespace App\Mail;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ReservationNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Reservation $reservation,
        public string $role = 'user',
        public string $event = 'status_changed',
    ) {}

    public function build(): static
    {
        $subject = match ($this->event) {
            'created' => 'Reservasi baru - Zocco Coffee',
            'payment_changed' => 'Pembaruan pembayaran reservasi - Zocco Coffee',
            'cancelled' => 'Reservasi dibatalkan - Zocco Coffee',
            default => 'Pembaruan status reservasi - Zocco Coffee',
        };

        return $this->subject($subject)->view('emails.reservation_notification');
    }
}
