<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OrderNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $audience,
        public string $event,
    ) {
        $this->order->loadMissing('items');
    }

    public function build(): static
    {
        $subject = $this->audience === 'manager'
            ? 'Pesanan baru Beans & Merchandise: '.$this->order->order_number
            : match ($this->event) {
                'placed' => 'Pesanan Anda diterima: '.$this->order->order_number,
                default => 'Pembaruan pesanan: '.$this->order->order_number,
            };

        return $this->subject($subject)->view('emails.order-notification');
    }
}
