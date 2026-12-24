<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SendBeanOrderWhatsAppNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public function __construct(public int $orderId)
    {
    }

    public function backoff(): array
    {
        return [30, 60, 300, 900];
    }

    public function handle(WhatsAppCloudApiService $whatsApp): void
    {
        $order = Order::with('items')->findOrFail($this->orderId);

        if (! $order->items->contains(
            fn ($item) => in_array($item->product_type, ['bean', 'merch'], true),
        )) {
            return;
        }

        if (($this->connection ?? config('queue.default')) === 'sync') {
            Log::warning('WhatsApp order notification requires an asynchronous queue connection.', [
                'order_id' => $order->id,
            ]);

            return;
        }

        if (! $whatsApp->isConfigured()) {
            Log::error('WhatsApp order notification is blocked by incomplete or invalid configuration.', [
                'order_id' => $order->id,
            ]);

            throw new RuntimeException('WhatsApp Cloud API belum dikonfigurasi lengkap atau valid.');
        }

        $whatsApp->sendProductOrderNotification($order);
    }
}
