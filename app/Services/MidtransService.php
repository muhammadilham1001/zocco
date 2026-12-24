<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Log;

class MidtransService
{
    protected string $serverKey;
    protected string $clientKey;
    protected bool $isProduction;
    protected string $baseUrl;

    public function __construct()
    {
        $this->serverKey = config('services.midtrans.server_key', '');
        $this->clientKey = config('services.midtrans.client_key', '');
        $this->isProduction = (bool) config('services.midtrans.is_production', false);

        if ($this->isProduction) {
            $this->baseUrl = 'https://api.midtrans.com/v2';
        } else {
            $this->baseUrl = 'https://api.sandbox.midtrans.com/v2';
        }
    }

    /**
     * Cek apakah Midtrans siap digunakan (client key & server key terisi).
     */
    public function isReady(): bool
    {
        return ! empty($this->serverKey) && ! empty($this->clientKey);
    }

    /**
     * Dapatkan client key untuk Snap.js.
     */
    public function getClientKey(): string
    {
        return $this->clientKey;
    }

    /**
     * Dapatkan status production.
     */
    public function isProduction(): bool
    {
        return $this->isProduction;
    }

    /**
     * Buat Snap Token untuk pembayaran Midtrans.
     *
     * @param Order $order Order yang sudah di-load items-nya
     * @return string|null Snap token atau null jika gagal
     */
    public function createSnapToken(Order $order): ?string
    {
        if (! $this->isReady()) {
            Log::warning('Midtrans tidak dikonfigurasi.');
            return null;
        }

        $items = $order->items->map(function ($item) {
            return [
                'id' => $item->product_type . '-' . $item->product_id,
                'price' => (int) $item->price,
                'quantity' => $item->quantity,
                'name' => substr($item->product_name, 0, 50),
            ];
        })->toArray();

        if ((float) $order->shipping_cost > 0) {
            $items[] = [
                'id' => 'shipping',
                'price' => (int) $order->shipping_cost,
                'quantity' => 1,
                'name' => 'Ongkos Kirim (' . strtoupper($order->courier ?? '') . ' - ' . ($order->courier_service ?? '') . ')',
            ];
        }

        $payload = [
            'transaction_details' => [
                'order_id' => $order->order_number,
                'gross_amount' => (int) $order->total,
            ],
            'item_details' => $items,
            'customer_details' => [
                'first_name' => $order->recipient_name,
                'phone' => $order->recipient_phone,
                'shipping_address' => [
                    'first_name' => $order->recipient_name,
                    'phone' => $order->recipient_phone,
                    'address' => $order->shipping_address,
                    'city' => $order->shipping_city,
                    'postal_code' => $order->shipping_postal_code ?? '',
                ],
            ],
        ];

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(15)->withHeaders([
                'Authorization' => 'Basic ' . base64_encode($this->serverKey . ':'),
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->post(
                ($this->isProduction ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com')
                    . '/snap/v1/transactions',
                $payload
            );

            if ($response->successful()) {
                $data = $response->json();
                $token = $data['token'] ?? null;

                if ($token) {
                    return $token;
                }

                Log::warning('Midtrans response tanpa token', ['response' => $data]);
            } else {
                Log::warning('Midtrans createSnapToken gagal', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Midtrans createSnapToken error: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Verifikasi notifikasi Midtrans (webhook).
     *
     * @param array $notificationPayload
     * @return array|null Data order yang sudah diproses, atau null jika gagal
     */
    public function verifyNotification(array $notificationPayload): ?array
    {
        if (! $this->isReady()) {
            return null;
        }

        try {
            $orderId = trim((string) ($notificationPayload['order_id'] ?? ''));
            if ($orderId === '') {
                return null;
            }

            $response = \Illuminate\Support\Facades\Http::timeout(10)->withHeaders([
                'Authorization' => 'Basic ' . base64_encode($this->serverKey . ':'),
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->get($this->baseUrl . '/' . rawurlencode($orderId) . '/status');

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('Midtrans verifyNotification gagal', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (\Exception $e) {
            Log::error('Midtrans verifyNotification error: ' . $e->getMessage());
        }

        return null;
    }
}
