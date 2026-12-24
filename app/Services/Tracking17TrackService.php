<?php

namespace App\Services;

use App\Exceptions\TrackingProviderException;
use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class Tracking17TrackService
{
    private string $apiKey;

    private string $baseUrl;

    public function __construct()
    {
        $this->apiKey = (string) config('services.tracking_17track.api_key', '');
        $this->baseUrl = rtrim(
            (string) config('services.tracking_17track.base_url', 'https://api.17track.net/track/v2.4'),
            '/',
        );
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function register(Order $order): void
    {
        $this->ensureConfigured();

        $response = $this->post('/register', [[
            'number' => $order->tracking_number,
            'tag' => $order->public_id,
            'order_no' => $order->order_number,
            'order_time' => $order->created_at?->format('Y/m/d') ?? now()->format('Y/m/d'),
            'origin_country' => 'ID',
            'destination_country' => 'ID',
            'lang' => 'id',
        ]]);

        $accepted = collect(data_get($response, 'data.accepted', []))
            ->first(fn ($item): bool => is_array($item) && ($item['number'] ?? null) === $order->tracking_number);

        if (! $accepted) {
            $rejected = collect(data_get($response, 'data.rejected', []))
                ->first(fn ($item): bool => is_array($item) && ($item['number'] ?? null) === $order->tracking_number);
            $message = data_get($rejected, 'error.message', '17TRACK tidak menerima nomor resi ini.');

            throw new TrackingProviderException($message);
        }

        $order->forceFill(['tracking_registered_at' => now()])->save();
    }

    public function fetch(Order $order): array
    {
        $this->ensureConfigured();

        $response = $this->post('/gettrackinfo', [[
            'number' => $order->tracking_number,
        ]]);

        $detail = collect(data_get($response, 'data.accepted', []))
            ->first(fn ($item): bool => is_array($item) && ($item['number'] ?? null) === $order->tracking_number);

        if (! $detail) {
            $rejected = collect(data_get($response, 'data.rejected', []))
                ->first(fn ($item): bool => is_array($item) && ($item['number'] ?? null) === $order->tracking_number);
            $message = data_get($rejected, 'error.message', 'Data pelacakan belum tersedia dari 17TRACK.');

            throw new TrackingProviderException($message);
        }

        return $this->normalize($detail);
    }

    public function normalize(array $detail): array
    {
        $trackInfo = $detail['track_info'] ?? [];
        $trackInfo = is_array($trackInfo) ? $trackInfo : [];
        $latestStatus = $trackInfo['latest_status'] ?? [];
        $latestStatus = is_array($latestStatus) ? $latestStatus : [];
        $tracking = $trackInfo['tracking'] ?? [];
        $tracking = is_array($tracking) ? $tracking : [];
        $providers = $tracking['providers'] ?? [];
        $providers = is_array($providers) ? $providers : [];
        $events = [];

        foreach ($providers as $provider) {
            if (! is_array($provider)) {
                continue;
            }

            $providerEvents = $provider['events'] ?? [];
            if (! is_array($providerEvents)) {
                continue;
            }

            foreach ($providerEvents as $event) {
                if (! is_array($event)) {
                    continue;
                }

                $address = $event['address'] ?? [];
                $address = is_array($address) ? $address : [];
                $coordinates = $address['coordinates'] ?? $event['coordinates'] ?? [];
                $coordinates = is_array($coordinates) ? $coordinates : [];
                $latitude = $coordinates['latitude'] ?? null;
                $longitude = $coordinates['longitude'] ?? null;
                $hasCoordinates = is_numeric($latitude)
                    && is_numeric($longitude)
                    && (float) $latitude >= -90
                    && (float) $latitude <= 90
                    && (float) $longitude >= -180
                    && (float) $longitude <= 180;
                $location = $event['location'] ?? null;

                if (! $location) {
                    $location = implode(', ', array_filter([
                        $address['city'] ?? null,
                        $address['state'] ?? null,
                        $address['country'] ?? null,
                    ]));
                }

                $events[] = [
                    'time' => $event['time_iso'] ?? $event['time_utc'] ?? null,
                    'message' => data_get($event, 'description_translation.description')
                        ?? $event['description']
                        ?? '',
                    'location' => $location,
                    'stage' => $event['stage'] ?? null,
                    'latitude' => $hasCoordinates ? (float) $latitude : null,
                    'longitude' => $hasCoordinates ? (float) $longitude : null,
                ];
            }
        }

        usort($events, static function (array $left, array $right): int {
            $leftTime = strtotime((string) ($left['time'] ?? '')) ?: 0;
            $rightTime = strtotime((string) ($right['time'] ?? '')) ?: 0;

            return $rightTime <=> $leftTime;
        });

        $mapLocation = collect($events)->first(
            fn (array $event): bool => $event['latitude'] !== null && $event['longitude'] !== null,
        );
        $timeMetrics = $trackInfo['time_metrics'] ?? [];
        $timeMetrics = is_array($timeMetrics) ? $timeMetrics : [];
        $estimatedDelivery = $timeMetrics['estimated_delivery_date'] ?? [];
        $estimatedDelivery = is_array($estimatedDelivery) ? $estimatedDelivery : [];
        $latestEvent = $trackInfo['latest_event'] ?? [];
        $latestEvent = is_array($latestEvent) ? $latestEvent : [];
        $status = is_string($latestStatus['status'] ?? null) ? $latestStatus['status'] : null;

        return [
            'status' => $status,
            'status_label' => $this->statusLabel($status),
            'description' => $latestStatus['sub_status_descr']
                ?? data_get($latestEvent, 'description_translation.description')
                ?? $latestEvent['description']
                ?? null,
            'estimated_delivery_from' => $estimatedDelivery['from'] ?? null,
            'estimated_delivery_to' => $estimatedDelivery['to'] ?? null,
            'events' => $events,
            'map_location' => $mapLocation ? [
                'latitude' => $mapLocation['latitude'],
                'longitude' => $mapLocation['longitude'],
                'label' => $mapLocation['location'] ?: 'Lokasi scan kurir',
                'time' => $mapLocation['time'],
            ] : null,
        ];
    }

    public function verifyWebhookSignature(string $body, ?string $signature): bool
    {
        if (! $this->isConfigured() || ! is_string($signature) || $signature === '') {
            return false;
        }

        return hash_equals(hash('sha256', $body.'/'.$this->apiKey), strtolower($signature));
    }

    private function post(string $path, array $body): array
    {
        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->withHeaders(['17token' => $this->apiKey])
                ->post($this->baseUrl.$path, $body);
        } catch (ConnectionException $exception) {
            throw new TrackingProviderException('Tidak dapat menghubungi layanan 17TRACK.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new TrackingProviderException('Layanan 17TRACK merespons HTTP '.$response->status().'.');
        }

        $payload = $response->json();
        if (! is_array($payload) || ($payload['code'] ?? null) !== 0) {
            $message = is_array($payload)
                ? (string) ($payload['msg'] ?? $payload['message'] ?? 'Respons 17TRACK tidak valid.')
                : 'Respons 17TRACK tidak valid.';

            throw new TrackingProviderException($message);
        }

        return $payload;
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new TrackingProviderException('API key 17TRACK belum dikonfigurasi.');
        }
    }

    private function statusLabel(?string $status): ?string
    {
        return match ($status) {
            'NotFound' => 'Belum ditemukan',
            'InfoReceived' => 'Informasi pengiriman diterima',
            'InTransit' => 'Dalam perjalanan',
            'Expired' => 'Kedaluwarsa',
            'AvailableForPickup' => 'Siap diambil',
            'OutForDelivery' => 'Sedang diantar',
            'DeliveryFailure' => 'Pengantaran gagal',
            'Delivered' => 'Terkirim',
            'Exception' => 'Perlu perhatian',
            default => $status,
        };
    }
}
