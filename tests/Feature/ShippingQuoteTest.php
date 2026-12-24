<?php

namespace Tests\Feature;

use App\Services\RajaOngkirService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShippingQuoteTest extends TestCase
{
    public function test_shipping_quote_is_unavailable_without_provider_configuration(): void
    {
        config([
            'services.rajaongkir.api_key' => '',
            'services.rajaongkir.origin_city_id' => 1,
        ]);

        $quotes = (new RajaOngkirService())->getAvailableCosts(1, 2, 500, 'jne');

        $this->assertSame([], $quotes);
        Http::assertNothingSent();
    }

    public function test_shipping_quote_returns_only_the_requested_live_service(): void
    {
        config([
            'services.rajaongkir.api_key' => 'test-api-key',
            'services.rajaongkir.base_url' => 'https://api.example.test/api/v1',
            'services.rajaongkir.origin_city_id' => 1,
        ]);
        Http::fake([
            'api.example.test/api/v1/calculate/domestic-cost' => Http::response([
                'meta' => ['status' => 'success'],
                'data' => [
                    [
                        'code' => 'jne',
                        'service' => 'REG',
                        'description' => 'Reguler',
                        'cost' => 25000,
                        'etd' => '2-3',
                    ],
                    [
                        'code' => 'jne',
                        'service' => 'OKE',
                        'description' => 'Ekonomis',
                        'cost' => 18000,
                        'etd' => '3-5',
                    ],
                ],
            ]),
        ]);

        $quote = (new RajaOngkirService())->findCost(1, 2, 500, 'jne', 'OKE');

        $this->assertSame([
            'courier' => 'jne',
            'service' => 'OKE',
            'cost' => 18000,
            'etd' => '3-5',
            'description' => 'Ekonomis',
        ], $quote);
        Http::assertSent(fn (Request $request) =>
            $request->data()['courier'] === 'jne'
            && $request->data()['weight'] === 500
            && $request->data()['origin'] === 1
            && $request->data()['destination'] === 2
        );
    }

    public function test_shipping_quote_does_not_substitute_another_service(): void
    {
        config([
            'services.rajaongkir.api_key' => 'test-api-key',
            'services.rajaongkir.base_url' => 'https://api.example.test/api/v1',
            'services.rajaongkir.origin_city_id' => 1,
        ]);
        Http::fake([
            'api.example.test/api/v1/calculate/domestic-cost' => Http::response([
                'meta' => ['status' => 'success'],
                'data' => [[
                    'code' => 'jne',
                    'service' => 'REG',
                    'description' => 'Reguler',
                    'cost' => 25000,
                    'etd' => '2-3',
                ]],
            ]),
        ]);

        $quote = (new RajaOngkirService())->findCost(1, 2, 500, 'jne', 'OKE');

        $this->assertNull($quote);
    }

    public function test_destination_search_returns_provider_ids_and_full_location_names(): void
    {
        config([
            'services.rajaongkir.api_key' => 'test-api-key',
            'services.rajaongkir.base_url' => 'https://api.example.test/api/v1',
        ]);
        Http::fake([
            'api.example.test/api/v1/destination/domestic-destination*' => Http::response([
                'meta' => ['status' => 'success'],
                'data' => [[
                    'id' => 68413,
                    'label' => 'Rowokangkung, Lumajang, Jawa Timur',
                    'subdistrict_name' => 'Rowokangkung',
                    'district_name' => 'Lumajang',
                    'city_name' => 'Kab. Lumajang',
                    'province_name' => 'Jawa Timur',
                    'zip_code' => '67359',
                ]],
            ]),
        ]);

        $destinations = (new RajaOngkirService())->searchDestinations('Rowokangkung');

        $this->assertSame(68413, $destinations[0]['id']);
        $this->assertSame('Kab. Lumajang', $destinations[0]['city_name']);
        Http::assertSent(fn (Request $request) =>
            str_contains($request->url(), 'domestic-destination')
            && str_contains($request->url(), 'search=Rowokangkung')
        );
    }
}
