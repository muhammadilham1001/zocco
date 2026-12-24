<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WhatsAppCloudApiService
{
    public function isConfigured(): bool
    {
        $requiredSettings = [
            config('services.whatsapp.phone_number_id'),
            config('services.whatsapp.access_token'),
            config('services.whatsapp.order_template'),
            config('services.whatsapp.template_language'),
            config('services.whatsapp.admin_phone'),
        ];

        if (in_array('', $requiredSettings, true) || in_array(null, $requiredSettings, true)) {
            return false;
        }

        try {
            $this->normalizePhone((string) config('services.whatsapp.admin_phone'));
        } catch (RuntimeException) {
            return false;
        }

        return true;
    }

    public function sendProductOrderNotification(Order $order): void
    {
        $phoneNumberId = (string) config('services.whatsapp.phone_number_id');
        $accessToken = (string) config('services.whatsapp.access_token');
        $template = (string) config('services.whatsapp.order_template');
        $language = (string) config('services.whatsapp.template_language');
        $apiVersion = (string) config('services.whatsapp.cloud_api_version');
        $recipient = $this->normalizePhone((string) config('services.whatsapp.admin_phone'));

        if ($phoneNumberId === '' || $accessToken === '' || $template === '' || $language === '') {
            throw new RuntimeException('WhatsApp Cloud API belum dikonfigurasi lengkap.');
        }

        if (! preg_match('/^v\d+\.\d+$/', $apiVersion)) {
            throw new RuntimeException('Versi WhatsApp Cloud API tidak valid.');
        }

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(10)
            ->post("https://graph.facebook.com/{$apiVersion}/{$phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => $recipient,
                'type' => 'template',
                'template' => [
                    'name' => $template,
                    'language' => ['code' => $language],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => [[
                            'type' => 'text',
                            'text' => $this->formatOrderMessage($order),
                        ]],
                    ]],
                ],
            ]);

        if (! $response->successful() || ! data_get($response->json(), 'messages.0.id')) {
            Log::error('WhatsApp product order notification failed.', [
                'order_id' => $order->id,
                'http_status' => $response->status(),
            ]);

            throw new RuntimeException('WhatsApp Cloud API gagal mengirim notifikasi pesanan produk.');
        }
    }

    public function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        if (! preg_match('/^62\d{8,13}$/', $phone)) {
            throw new RuntimeException('Nomor WhatsApp admin harus memakai format Indonesia yang valid.');
        }

        return $phone;
    }

    private function formatOrderMessage(Order $order): string
    {
        $items = $order->items
            ->map(fn ($item) => "{$item->product_name} x{$item->quantity} — Rp ".number_format((float) $item->subtotal, 0, ',', '.'))
            ->implode("\n");
        $fulfillment = match ($order->fulfillment_method) {
            'pickup' => 'Ambil di Zocco Coffee Sulfat',
            'ojol' => 'Ojol dalam kota — konfirmasi ongkir dan pembayaran lewat WhatsApp',
            default => 'Ekspedisi luar kota: '.($order->courier_service ?? $order->courier ?? '-'),
        };
        $shipping = $order->fulfillment_method === 'ojol'
            ? 'Menunggu konfirmasi ongkir'
            : 'Rp '.number_format((float) $order->shipping_cost, 0, ',', '.');

        $message = implode("\n", [
            "Pesanan produk baru: {$order->order_number}",
            "Pelanggan: {$order->recipient_name}",
            "Telepon: {$order->recipient_phone}",
            "Pilihan: {$fulfillment}",
            "Alamat: {$order->shipping_address}",
            "Item:",
            $items,
            'Subtotal: Rp '.number_format((float) $order->subtotal, 0, ',', '.'),
            "Ongkir: {$shipping}",
            'Total sementara: Rp '.number_format((float) $order->total, 0, ',', '.'),
            "Status: {$order->statusLabel()}",
        ]);

        return mb_substr($message, 0, 1000);
    }
}
