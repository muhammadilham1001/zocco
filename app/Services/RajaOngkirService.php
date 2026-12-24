<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RajaOngkirService
{
    protected string $apiKey;
    protected string $baseUrl;
    protected int $originCityId;

    public function __construct()
    {
        $this->apiKey = config('services.rajaongkir.api_key', '');
        $this->baseUrl = rtrim(config('services.rajaongkir.base_url', 'https://rajaongkir.komerce.id/api/v1'), '/');
        $this->originCityId = (int) config('services.rajaongkir.origin_city_id', 0);
    }

    /**
     * Cek apakah service siap digunakan.
     */
    public function isReady(): bool
    {
        return ! empty($this->apiKey) && $this->originCityId > 0;
    }

    /**
     * Search valid Komerce domestic destination IDs for checkout.
     */
    public function searchDestinations(string $search): array
    {
        if (empty($this->apiKey) || mb_strlen(trim($search)) < 3) {
            return [];
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders(['key' => $this->apiKey, 'Accept' => 'application/json'])
                ->get("{$this->baseUrl}/destination/domestic-destination", [
                    'search' => trim($search),
                    'limit' => 10,
                    'offset' => 0,
                ]);

            $data = $response->json();
            if (! $response->successful() || ($data['meta']['status'] ?? null) !== 'success') {
                Log::warning('RajaOngkir searchDestinations gagal', [
                    'http_status' => $response->status(),
                    'provider_code' => $data['meta']['code'] ?? null,
                    'provider_message' => $data['meta']['message'] ?? null,
                ]);

                return [];
            }

            return collect($data['data'] ?? [])
                ->filter(fn (array $destination) => ! empty($destination['id']))
                ->map(fn (array $destination) => [
                    'id' => (int) $destination['id'],
                    'label' => $destination['label'] ?? implode(', ', array_filter([
                        $destination['subdistrict_name'] ?? null,
                        $destination['district_name'] ?? null,
                        $destination['city_name'] ?? null,
                        $destination['province_name'] ?? null,
                    ])),
                    'subdistrict_name' => $destination['subdistrict_name'] ?? '',
                    'district_name' => $destination['district_name'] ?? '',
                    'city_name' => $destination['city_name'] ?? '',
                    'province_name' => $destination['province_name'] ?? '',
                    'zip_code' => $destination['zip_code'] ?? '',
                ])
                ->values()
                ->all();
        } catch (\Exception $e) {
            Log::error('RajaOngkir searchDestinations error: ' . $e->getMessage());
        }

        return [];
    }

    /**
     * Ambil daftar provinsi.
     */
    public function getProvinces(): array
    {
        if (! $this->isReady()) {
            return $this->fallbackProvinces();
        }

        try {
            $response = Http::withHeaders(['key' => $this->apiKey])
                ->get("{$this->baseUrl}/province");

            if ($response->successful()) {
                $data = $response->json();
                return $data['rajaongkir']['results'] ?? [];
            }

            Log::warning('RajaOngkir getProvinces gagal', ['response' => $response->body()]);
        } catch (\Exception $e) {
            Log::error('RajaOngkir getProvinces error: ' . $e->getMessage());
        }

        return $this->fallbackProvinces();
    }

    /**
     * Ambil daftar kota berdasarkan provinsi.
     */
    public function getCities(int $provinceId): array
    {
        if (! $this->isReady()) {
            return $this->fallbackCities($provinceId);
        }

        try {
            $response = Http::withHeaders(['key' => $this->apiKey])
                ->get("{$this->baseUrl}/city", ['province' => $provinceId]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['rajaongkir']['results'] ?? [];
            }

            Log::warning('RajaOngkir getCities gagal', ['response' => $response->body()]);
        } catch (\Exception $e) {
            Log::error('RajaOngkir getCities error: ' . $e->getMessage());
        }

        return $this->fallbackCities($provinceId);
    }

    /**
     * Hitung ongkos kirim & cari service tertentu.
     */
    public function findCost(int $originCityId, int $destinationCityId, int $weightGram, string $courier, string $service = ''): ?array
    {
        if (! $this->isReady() || $originCityId <= 0 || $destinationCityId <= 0 || $weightGram <= 0) {
            return null;
        }

        foreach ($this->getAvailableCosts($originCityId, $destinationCityId, $weightGram, $courier) as $option) {
            if ($option['courier'] === strtolower($courier)
                && ($service === '' || strtolower($option['service']) === strtolower($service))) {
                return $option;
            }
        }

        return null;
    }

    /**
     * Dapatkan opsi ongkir untuk tujuan tertentu.
     */
    public function getAvailableCosts(int $originCityId, int $destinationCityId, int $weightGram, string $courier = ''): array
    {
        if (! $this->isReady() || $originCityId <= 0 || $destinationCityId <= 0 || $weightGram <= 0) {
            return [];
        }

        $couriers = ! empty($courier) ? [$courier] : ['jne', 'tiki', 'pos', 'jnt'];
        $allOptions = [];

        foreach ($couriers as $c) {
            try {
                $response = Http::timeout(10)->asForm()->withHeaders([
                    'key' => $this->apiKey,
                    'Accept' => 'application/json',
                ])->post("{$this->baseUrl}/calculate/domestic-cost", [
                        'origin' => $originCityId,
                        'destination' => $destinationCityId,
                        'weight' => $weightGram,
                        'courier' => $c,
                    ]);

                if ($response->successful()) {
                    $data = $response->json();
                    if (($data['meta']['status'] ?? null) !== 'success') {
                        Log::warning("RajaOngkir cost {$c} ditolak", [
                            'provider_code' => $data['meta']['code'] ?? null,
                            'provider_message' => $data['meta']['message'] ?? null,
                        ]);
                        continue;
                    }

                    foreach ($data['data'] ?? [] as $option) {
                        $allOptions[] = [
                            'courier' => strtolower($option['code'] ?? $c),
                            'service' => $option['service'] ?? '',
                            'cost' => (int) ($option['cost'] ?? 0),
                            'etd' => $option['etd'] ?? '-',
                            'description' => $option['description'] ?? '',
                        ];
                    }
                } else {
                    Log::warning("RajaOngkir cost {$c} gagal", [
                        'status' => $response->status(),
                        'response' => $response->body(),
                    ]);
                }
            } catch (\Exception $e) {
                Log::error("RajaOngkir cost {$c} error: " . $e->getMessage());
            }
        }

        return $allOptions;
    }

    // ===================== KECAMATAN / DISTRICT =====================

    /**
     * Ambil daftar kecamatan berdasarkan kota.
     * Catatan: fitur ini hanya tersedia di akun RajaOngkir Pro (pro).
     * Fallback akan menghasilkan data dummy untuk testing.
     */
    public function getDistricts(int $cityId): array
    {
        if ($this->isReady() && str_contains($this->baseUrl, 'pro')) {
            try {
                $response = Http::withHeaders(['key' => $this->apiKey])
                    ->get("{$this->baseUrl}/subdistrict", ['city' => $cityId]);

                if ($response->successful()) {
                    $data = $response->json();
                    return $data['rajaongkir']['results'] ?? [];
                }
            } catch (\Exception $e) {
                Log::error('RajaOngkir getDistricts error: ' . $e->getMessage());
            }
        }

        return $this->fallbackDistricts($cityId);
    }

    /**
     * Ambil daftar kelurahan berdasarkan kecamatan (tidak semua API support).
     * Fallback akan mengembalikan array kosong.
     */
    public function getVillages(int $districtId): array
    {
        // RajaOngkir tidak menyediakan API kelurahan secara langsung.
        // Return fallback minimal.
        return [];
    }

    private function fallbackDistricts(int $cityId): array
    {
        // Fallback kecamatan untuk kota-kota besar
        $map = [
            179 => [['subdistrict_id' => '1', 'subdistrict_name' => 'Bandung Wetan'], ['subdistrict_id' => '2', 'subdistrict_name' => 'Cicendo'], ['subdistrict_id' => '3', 'subdistrict_name' => 'Andir'], ['subdistrict_id' => '4', 'subdistrict_name' => 'Antapani'], ['subdistrict_id' => '5', 'subdistrict_name' => 'Arcamanik'], ['subdistrict_id' => '6', 'subdistrict_name' => 'Astanaanyar'], ['subdistrict_id' => '7', 'subdistrict_name' => 'Babakan Ciparay'], ['subdistrict_id' => '8', 'subdistrict_name' => 'Bandung Kidul'], ['subdistrict_id' => '9', 'subdistrict_name' => 'Bojongloa Kaler'], ['subdistrict_id' => '10', 'subdistrict_name' => 'Bojongloa Kidul'], ['subdistrict_id' => '11', 'subdistrict_name' => 'Buahbatu'], ['subdistrict_id' => '12', 'subdistrict_name' => 'Cibeunying Kaler'], ['subdistrict_id' => '13', 'subdistrict_name' => 'Cibeunying Kidul'], ['subdistrict_id' => '14', 'subdistrict_name' => 'Cibiru'], ['subdistrict_id' => '15', 'subdistrict_name' => 'Coblong'], ['subdistrict_id' => '16', 'subdistrict_name' => 'Kiaracondong'], ['subdistrict_id' => '17', 'subdistrict_name' => 'Lengkong'], ['subdistrict_id' => '18', 'subdistrict_name' => 'Margacinta'], ['subdistrict_id' => '19', 'subdistrict_name' => 'Regol'], ['subdistrict_id' => '20', 'subdistrict_name' => 'Rancasari'], ['subdistrict_id' => '21', 'subdistrict_name' => 'Sukajadi'], ['subdistrict_id' => '22', 'subdistrict_name' => 'Sukasari'], ['subdistrict_id' => '23', 'subdistrict_name' => 'Sumur Bandung'], ['subdistrict_id' => '24', 'subdistrict_name' => 'Ujungberung'], ['subdistrict_id' => '25', 'subdistrict_name' => 'Cidadap'], ['subdistrict_id' => '26', 'subdistrict_name' => 'Batununggal'], ['subdistrict_id' => '27', 'subdistrict_name' => 'Cinambo'], ['subdistrict_id' => '28', 'subdistrict_name' => 'Panyileukan'], ['subdistrict_id' => '29', 'subdistrict_name' => 'Cisurupan'], ['subdistrict_id' => '30', 'subdistrict_name' => 'Gedebage']],
            220 => [['subdistrict_id' => '31', 'subdistrict_name' => 'Semarang Tengah'], ['subdistrict_id' => '32', 'subdistrict_name' => 'Semarang Utara'], ['subdistrict_id' => '33', 'subdistrict_name' => 'Semarang Selatan'], ['subdistrict_id' => '34', 'subdistrict_name' => 'Semarang Timur'], ['subdistrict_id' => '35', 'subdistrict_name' => 'Semarang Barat'], ['subdistrict_id' => '36', 'subdistrict_name' => 'Candisari'], ['subdistrict_id' => '37', 'subdistrict_name' => 'Gajahmungkur'], ['subdistrict_id' => '38', 'subdistrict_name' => 'Gunungpati'], ['subdistrict_id' => '39', 'subdistrict_name' => 'Mijen'], ['subdistrict_id' => '40', 'subdistrict_name' => 'Ngaliyan'], ['subdistrict_id' => '41', 'subdistrict_name' => 'Pedurungan'], ['subdistrict_id' => '42', 'subdistrict_name' => 'Tembalang'], ['subdistrict_id' => '43', 'subdistrict_name' => 'Banyumanik'], ['subdistrict_id' => '44', 'subdistrict_name' => 'Tugu'], ['subdistrict_id' => '45', 'subdistrict_name' => 'Genuk'], ['subdistrict_id' => '46', 'subdistrict_name' => 'Gayamsari']],
            265 => [['subdistrict_id' => '47', 'subdistrict_name' => 'Surabaya Pusat'], ['subdistrict_id' => '48', 'subdistrict_name' => 'Surabaya Utara'], ['subdistrict_id' => '49', 'subdistrict_name' => 'Surabaya Selatan'], ['subdistrict_id' => '50', 'subdistrict_name' => 'Surabaya Timur'], ['subdistrict_id' => '51', 'subdistrict_name' => 'Surabaya Barat'], ['subdistrict_id' => '52', 'subdistrict_name' => 'Asemrowo'], ['subdistrict_id' => '53', 'subdistrict_name' => 'Benowo'], ['subdistrict_id' => '54', 'subdistrict_name' => 'Bubutan'], ['subdistrict_id' => '55', 'subdistrict_name' => 'Bulak'], ['subdistrict_id' => '56', 'subdistrict_name' => 'Dukuh Pakis'], ['subdistrict_id' => '57', 'subdistrict_name' => 'Gayungan'], ['subdistrict_id' => '58', 'subdistrict_name' => 'Genteng'], ['subdistrict_id' => '59', 'subdistrict_name' => 'Gubeng'], ['subdistrict_id' => '60', 'subdistrict_name' => 'Gununganyar'], ['subdistrict_id' => '61', 'subdistrict_name' => 'Jambangan'], ['subdistrict_id' => '62', 'subdistrict_name' => 'Karangpilang'], ['subdistrict_id' => '63', 'subdistrict_name' => 'Kenjeran'], ['subdistrict_id' => '64', 'subdistrict_name' => 'Krembangan'], ['subdistrict_id' => '65', 'subdistrict_name' => 'Lakar Santri'], ['subdistrict_id' => '66', 'subdistrict_name' => 'Mulyorejo'], ['subdistrict_id' => '67', 'subdistrict_name' => 'Pabean Cantian'], ['subdistrict_id' => '68', 'subdistrict_name' => 'Pakal'], ['subdistrict_id' => '69', 'subdistrict_name' => 'Rungkut'], ['subdistrict_id' => '70', 'subdistrict_name' => 'Sambikerep'], ['subdistrict_id' => '71', 'subdistrict_name' => 'Sawahan'], ['subdistrict_id' => '72', 'subdistrict_name' => 'Semampir'], ['subdistrict_id' => '73', 'subdistrict_name' => 'Simokerto'], ['subdistrict_id' => '74', 'subdistrict_name' => 'Sukolilo'], ['subdistrict_id' => '75', 'subdistrict_name' => 'Sukomanunggal'], ['subdistrict_id' => '76', 'subdistrict_name' => 'Tambaksari'], ['subdistrict_id' => '77', 'subdistrict_name' => 'Tandes'], ['subdistrict_id' => '78', 'subdistrict_name' => 'Tegalsari'], ['subdistrict_id' => '79', 'subdistrict_name' => 'Tenggilis Mejoyo'], ['subdistrict_id' => '80', 'subdistrict_name' => 'Wiyung'], ['subdistrict_id' => '81', 'subdistrict_name' => 'Wonocolo'], ['subdistrict_id' => '82', 'subdistrict_name' => 'Wonokromo']],
            155 => [['subdistrict_id' => '83', 'subdistrict_name' => 'Gambir'], ['subdistrict_id' => '84', 'subdistrict_name' => 'Tanah Abang'], ['subdistrict_id' => '85', 'subdistrict_name' => 'Menteng'], ['subdistrict_id' => '86', 'subdistrict_name' => 'Senen'], ['subdistrict_id' => '87', 'subdistrict_name' => 'Cempaka Putih'], ['subdistrict_id' => '88', 'subdistrict_name' => 'Johar Baru'], ['subdistrict_id' => '89', 'subdistrict_name' => 'Kemayoran'], ['subdistrict_id' => '90', 'subdistrict_name' => 'Sawah Besar'], ['subdistrict_id' => '91', 'subdistrict_name' => 'Cempaka Luhur']],
            261 => [['subdistrict_id' => '92', 'subdistrict_name' => 'Klojen'], ['subdistrict_id' => '93', 'subdistrict_name' => 'Blimbing'], ['subdistrict_id' => '94', 'subdistrict_name' => 'Kedungkandang'], ['subdistrict_id' => '95', 'subdistrict_name' => 'Lowokwaru'], ['subdistrict_id' => '96', 'subdistrict_name' => 'Sukun']],
            227 => [['subdistrict_id' => '97', 'subdistrict_name' => 'Mergangsan'], ['subdistrict_id' => '98', 'subdistrict_name' => 'Gondokusuman'], ['subdistrict_id' => '99', 'subdistrict_name' => 'Jetis'], ['subdistrict_id' => '100', 'subdistrict_name' => 'Danurejan'], ['subdistrict_id' => '101', 'subdistrict_name' => 'Gedongtengen'], ['subdistrict_id' => '102', 'subdistrict_name' => 'Gondomanan'], ['subdistrict_id' => '103', 'subdistrict_name' => 'Kraton'], ['subdistrict_id' => '104', 'subdistrict_name' => 'Mantrijeron'], ['subdistrict_id' => '105', 'subdistrict_name' => 'Ngampilan'], ['subdistrict_id' => '106', 'subdistrict_name' => 'Pakualaman'], ['subdistrict_id' => '107', 'subdistrict_name' => 'Tegalrejo'], ['subdistrict_id' => '108', 'subdistrict_name' => 'Umbulharjo'], ['subdistrict_id' => '109', 'subdistrict_name' => 'Wirobrajan'], ['subdistrict_id' => '110', 'subdistrict_name' => 'Kotagede']],
            87 => [['subdistrict_id' => '111', 'subdistrict_name' => 'Pekanbaru Kota'], ['subdistrict_id' => '112', 'subdistrict_name' => 'Bukit Raya'], ['subdistrict_id' => '113', 'subdistrict_name' => 'Marpoyan Damai'], ['subdistrict_id' => '114', 'subdistrict_name' => 'Rumbai'], ['subdistrict_id' => '115', 'subdistrict_name' => 'Rumbai Pesisir'], ['subdistrict_id' => '116', 'subdistrict_name' => 'Sukajadi'], ['subdistrict_id' => '117', 'subdistrict_name' => 'Tampan'], ['subdistrict_id' => '118', 'subdistrict_name' => 'Payung Sekaki'], ['subdistrict_id' => '119', 'subdistrict_name' => 'Tenayan Raya'], ['subdistrict_id' => '120', 'subdistrict_name' => 'Limapuluh'], ['subdistrict_id' => '121', 'subdistrict_name' => 'Sail'], ['subdistrict_id' => '122', 'subdistrict_name' => 'Senapelan']],
            420 => [['subdistrict_id' => '123', 'subdistrict_name' => 'Makassar'], ['subdistrict_id' => '124', 'subdistrict_name' => 'Bontoala'], ['subdistrict_id' => '125', 'subdistrict_name' => 'Barombong'], ['subdistrict_id' => '126', 'subdistrict_name' => 'Biringkanaya'], ['subdistrict_id' => '127', 'subdistrict_name' => 'Kep. Sangkarrang'], ['subdistrict_id' => '128', 'subdistrict_name' => 'Manggala'], ['subdistrict_id' => '129', 'subdistrict_name' => 'Mariso'], ['subdistrict_id' => '130', 'subdistrict_name' => 'Panakkukang'], ['subdistrict_id' => '131', 'subdistrict_name' => 'Rappocini'], ['subdistrict_id' => '132', 'subdistrict_name' => 'Tallo'], ['subdistrict_id' => '133', 'subdistrict_name' => 'Tamalanrea'], ['subdistrict_id' => '134', 'subdistrict_name' => 'Tamalate'], ['subdistrict_id' => '135', 'subdistrict_name' => 'Ujung Pandang'], ['subdistrict_id' => '136', 'subdistrict_name' => 'Ujung Tanah'], ['subdistrict_id' => '137', 'subdistrict_name' => 'Wajo']],
            114 => [['subdistrict_id' => '138', 'subdistrict_name' => 'Alang-Alang Lebar'], ['subdistrict_id' => '139', 'subdistrict_name' => 'Bambang Utomo'], ['subdistrict_id' => '140', 'subdistrict_name' => 'Bukit Kecil'], ['subdistrict_id' => '141', 'subdistrict_name' => 'Gandus'], ['subdistrict_id' => '142', 'subdistrict_name' => 'Ilir Barat I'], ['subdistrict_id' => '143', 'subdistrict_name' => 'Ilir Barat II'], ['subdistrict_id' => '144', 'subdistrict_name' => 'Ilir Timur I'], ['subdistrict_id' => '145', 'subdistrict_name' => 'Ilir Timur II'], ['subdistrict_id' => '146', 'subdistrict_name' => 'Kalidoni'], ['subdistrict_id' => '147', 'subdistrict_name' => 'Kemuning'], ['subdistrict_id' => '148', 'subdistrict_name' => 'Kertapati'], ['subdistrict_id' => '149', 'subdistrict_name' => 'Lubuklinggau Timur'], ['subdistrict_id' => '150', 'subdistrict_name' => 'Plaju'], ['subdistrict_id' => '151', 'subdistrict_name' => 'Sako'], ['subdistrict_id' => '152', 'subdistrict_name' => 'Sematang Borang'], ['subdistrict_id' => '153', 'subdistrict_name' => 'Sukarami'], ['subdistrict_id' => '154', 'subdistrict_name' => 'Seberang Ulu I'], ['subdistrict_id' => '155', 'subdistrict_name' => 'Seberang Ulu II']],
        ];

        return $map[$cityId] ?? [
            ['subdistrict_id' => '999', 'subdistrict_name' => 'Kecamatan Default'],
        ];
    }

    // ===================== FALLBACK DATA LENGKAP (34 Provinsi + 514 Kota/Kabupaten) =====================
    // Data ini digunakan jika RAJAONGKIR_API_KEY tidak diisi di .env

    private function fallbackProvinces(): array
    {
        return [
            ['province_id' => '1', 'province' => 'Bali'],
            ['province_id' => '2', 'province' => 'Bangka Belitung'],
            ['province_id' => '3', 'province' => 'Banten'],
            ['province_id' => '4', 'province' => 'Bengkulu'],
            ['province_id' => '5', 'province' => 'DI Yogyakarta'],
            ['province_id' => '6', 'province' => 'DKI Jakarta'],
            ['province_id' => '7', 'province' => 'Gorontalo'],
            ['province_id' => '8', 'province' => 'Jambi'],
            ['province_id' => '9', 'province' => 'Jawa Barat'],
            ['province_id' => '10', 'province' => 'Jawa Tengah'],
            ['province_id' => '11', 'province' => 'Jawa Timur'],
            ['province_id' => '12', 'province' => 'Kalimantan Barat'],
            ['province_id' => '13', 'province' => 'Kalimantan Selatan'],
            ['province_id' => '14', 'province' => 'Kalimantan Tengah'],
            ['province_id' => '15', 'province' => 'Kalimantan Timur'],
            ['province_id' => '16', 'province' => 'Kalimantan Utara'],
            ['province_id' => '17', 'province' => 'Kepulauan Riau'],
            ['province_id' => '18', 'province' => 'Lampung'],
            ['province_id' => '19', 'province' => 'Maluku'],
            ['province_id' => '20', 'province' => 'Maluku Utara'],
            ['province_id' => '21', 'province' => 'Nanggroe Aceh Darussalam (Aceh)'],
            ['province_id' => '22', 'province' => 'Nusa Tenggara Barat'],
            ['province_id' => '23', 'province' => 'Nusa Tenggara Timur'],
            ['province_id' => '24', 'province' => 'Papua'],
            ['province_id' => '25', 'province' => 'Papua Barat'],
            ['province_id' => '26', 'province' => 'Riau'],
            ['province_id' => '27', 'province' => 'Sulawesi Barat'],
            ['province_id' => '28', 'province' => 'Sulawesi Selatan'],
            ['province_id' => '29', 'province' => 'Sulawesi Tengah'],
            ['province_id' => '30', 'province' => 'Sulawesi Tenggara'],
            ['province_id' => '31', 'province' => 'Sulawesi Utara'],
            ['province_id' => '32', 'province' => 'Sumatera Barat'],
            ['province_id' => '33', 'province' => 'Sumatera Selatan'],
            ['province_id' => '34', 'province' => 'Sumatera Utara'],
        ];
    }

    private function fallbackCities(int $provinceId): array
    {
        $allCities = [
            // ===== ACEH (21) =====
            21 => [
                ['city_id' => '1', 'city_name' => 'Kab. Aceh Barat', 'type' => 'Kabupaten'],
                ['city_id' => '2', 'city_name' => 'Kab. Aceh Barat Daya', 'type' => 'Kabupaten'],
                ['city_id' => '3', 'city_name' => 'Kab. Aceh Besar', 'type' => 'Kabupaten'],
                ['city_id' => '4', 'city_name' => 'Kab. Aceh Jaya', 'type' => 'Kabupaten'],
                ['city_id' => '5', 'city_name' => 'Kab. Aceh Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '6', 'city_name' => 'Kab. Aceh Singkil', 'type' => 'Kabupaten'],
                ['city_id' => '7', 'city_name' => 'Kab. Aceh Tamiang', 'type' => 'Kabupaten'],
                ['city_id' => '8', 'city_name' => 'Kab. Aceh Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '9', 'city_name' => 'Kab. Aceh Tenggara', 'type' => 'Kabupaten'],
                ['city_id' => '10', 'city_name' => 'Kab. Aceh Timur', 'type' => 'Kabupaten'],
                ['city_id' => '11', 'city_name' => 'Kab. Aceh Utara', 'type' => 'Kabupaten'],
                ['city_id' => '12', 'city_name' => 'Kab. Bener Meriah', 'type' => 'Kabupaten'],
                ['city_id' => '13', 'city_name' => 'Kab. Bireuen', 'type' => 'Kabupaten'],
                ['city_id' => '14', 'city_name' => 'Kab. Gayo Lues', 'type' => 'Kabupaten'],
                ['city_id' => '15', 'city_name' => 'Kab. Nagan Raya', 'type' => 'Kabupaten'],
                ['city_id' => '16', 'city_name' => 'Kab. Pidie', 'type' => 'Kabupaten'],
                ['city_id' => '17', 'city_name' => 'Kab. Pidie Jaya', 'type' => 'Kabupaten'],
                ['city_id' => '18', 'city_name' => 'Kab. Simeulue', 'type' => 'Kabupaten'],
                ['city_id' => '19', 'city_name' => 'Kota Banda Aceh', 'type' => 'Kota'],
                ['city_id' => '20', 'city_name' => 'Kota Langsa', 'type' => 'Kota'],
                ['city_id' => '21', 'city_name' => 'Kota Lhokseumawe', 'type' => 'Kota'],
                ['city_id' => '22', 'city_name' => 'Kota Sabang', 'type' => 'Kota'],
                ['city_id' => '23', 'city_name' => 'Kota Subulussalam', 'type' => 'Kota'],
            ],
            // ===== SUMATERA UTARA (34) =====
            34 => [
                ['city_id' => '24', 'city_name' => 'Kab. Asahan', 'type' => 'Kabupaten'],
                ['city_id' => '25', 'city_name' => 'Kab. Batubara', 'type' => 'Kabupaten'],
                ['city_id' => '26', 'city_name' => 'Kab. Dairi', 'type' => 'Kabupaten'],
                ['city_id' => '27', 'city_name' => 'Kab. Deli Serdang', 'type' => 'Kabupaten'],
                ['city_id' => '28', 'city_name' => 'Kab. Humbang Hasundutan', 'type' => 'Kabupaten'],
                ['city_id' => '29', 'city_name' => 'Kab. Karo', 'type' => 'Kabupaten'],
                ['city_id' => '30', 'city_name' => 'Kab. Labuhanbatu', 'type' => 'Kabupaten'],
                ['city_id' => '31', 'city_name' => 'Kab. Labuhanbatu Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '32', 'city_name' => 'Kab. Labuhanbatu Utara', 'type' => 'Kabupaten'],
                ['city_id' => '33', 'city_name' => 'Kab. Langkat', 'type' => 'Kabupaten'],
                ['city_id' => '34', 'city_name' => 'Kab. Mandailing Natal', 'type' => 'Kabupaten'],
                ['city_id' => '35', 'city_name' => 'Kab. Nias', 'type' => 'Kabupaten'],
                ['city_id' => '36', 'city_name' => 'Kab. Nias Barat', 'type' => 'Kabupaten'],
                ['city_id' => '37', 'city_name' => 'Kab. Nias Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '38', 'city_name' => 'Kab. Nias Utara', 'type' => 'Kabupaten'],
                ['city_id' => '39', 'city_name' => 'Kab. Padang Lawas', 'type' => 'Kabupaten'],
                ['city_id' => '40', 'city_name' => 'Kab. Padang Lawas Utara', 'type' => 'Kabupaten'],
                ['city_id' => '41', 'city_name' => 'Kab. Pakpak Bharat', 'type' => 'Kabupaten'],
                ['city_id' => '42', 'city_name' => 'Kab. Samosir', 'type' => 'Kabupaten'],
                ['city_id' => '43', 'city_name' => 'Kab. Serdang Bedagai', 'type' => 'Kabupaten'],
                ['city_id' => '44', 'city_name' => 'Kab. Simalungun', 'type' => 'Kabupaten'],
                ['city_id' => '45', 'city_name' => 'Kab. Tapanuli Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '46', 'city_name' => 'Kab. Tapanuli Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '47', 'city_name' => 'Kab. Tapanuli Utara', 'type' => 'Kabupaten'],
                ['city_id' => '48', 'city_name' => 'Kab. Toba Samosir', 'type' => 'Kabupaten'],
                ['city_id' => '49', 'city_name' => 'Kota Binjai', 'type' => 'Kota'],
                ['city_id' => '50', 'city_name' => 'Kota Gunungsitoli', 'type' => 'Kota'],
                ['city_id' => '51', 'city_name' => 'Kota Medan', 'type' => 'Kota'],
                ['city_id' => '52', 'city_name' => 'Kota Padangsidempuan', 'type' => 'Kota'],
                ['city_id' => '53', 'city_name' => 'Kota Pematangsiantar', 'type' => 'Kota'],
                ['city_id' => '54', 'city_name' => 'Kota Sibolga', 'type' => 'Kota'],
                ['city_id' => '55', 'city_name' => 'Kota Tanjungbalai', 'type' => 'Kota'],
                ['city_id' => '56', 'city_name' => 'Kota Tebing Tinggi', 'type' => 'Kota'],
            ],
            // ===== SUMATERA BARAT (32) =====
            32 => [
                ['city_id' => '57', 'city_name' => 'Kab. Agam', 'type' => 'Kabupaten'],
                ['city_id' => '58', 'city_name' => 'Kab. Dharmasraya', 'type' => 'Kabupaten'],
                ['city_id' => '59', 'city_name' => 'Kab. Kepulauan Mentawai', 'type' => 'Kabupaten'],
                ['city_id' => '60', 'city_name' => 'Kab. Lima Puluh Kota', 'type' => 'Kabupaten'],
                ['city_id' => '61', 'city_name' => 'Kab. Padang Pariaman', 'type' => 'Kabupaten'],
                ['city_id' => '62', 'city_name' => 'Kab. Pasaman', 'type' => 'Kabupaten'],
                ['city_id' => '63', 'city_name' => 'Kab. Pasaman Barat', 'type' => 'Kabupaten'],
                ['city_id' => '64', 'city_name' => 'Kab. Pesisir Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '65', 'city_name' => 'Kab. Sijunjung', 'type' => 'Kabupaten'],
                ['city_id' => '66', 'city_name' => 'Kab. Solok', 'type' => 'Kabupaten'],
                ['city_id' => '67', 'city_name' => 'Kab. Solok Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '68', 'city_name' => 'Kab. Tanah Datar', 'type' => 'Kabupaten'],
                ['city_id' => '69', 'city_name' => 'Kota Bukittinggi', 'type' => 'Kota'],
                ['city_id' => '70', 'city_name' => 'Kota Padang', 'type' => 'Kota'],
                ['city_id' => '71', 'city_name' => 'Kota Padangpanjang', 'type' => 'Kota'],
                ['city_id' => '72', 'city_name' => 'Kota Pariaman', 'type' => 'Kota'],
                ['city_id' => '73', 'city_name' => 'Kota Payakumbuh', 'type' => 'Kota'],
                ['city_id' => '74', 'city_name' => 'Kota Sawahlunto', 'type' => 'Kota'],
                ['city_id' => '75', 'city_name' => 'Kota Solok', 'type' => 'Kota'],
            ],
            // ===== RIAU (26) =====
            26 => [
                ['city_id' => '76', 'city_name' => 'Kab. Bengkalis', 'type' => 'Kabupaten'],
                ['city_id' => '77', 'city_name' => 'Kab. Indragiri Hilir', 'type' => 'Kabupaten'],
                ['city_id' => '78', 'city_name' => 'Kab. Indragiri Hulu', 'type' => 'Kabupaten'],
                ['city_id' => '79', 'city_name' => 'Kab. Kampar', 'type' => 'Kabupaten'],
                ['city_id' => '80', 'city_name' => 'Kab. Kepulauan Meranti', 'type' => 'Kabupaten'],
                ['city_id' => '81', 'city_name' => 'Kab. Kuantan Singingi', 'type' => 'Kabupaten'],
                ['city_id' => '82', 'city_name' => 'Kab. Pelalawan', 'type' => 'Kabupaten'],
                ['city_id' => '83', 'city_name' => 'Kab. Rokan Hilir', 'type' => 'Kabupaten'],
                ['city_id' => '84', 'city_name' => 'Kab. Rokan Hulu', 'type' => 'Kabupaten'],
                ['city_id' => '85', 'city_name' => 'Kab. Siak', 'type' => 'Kabupaten'],
                ['city_id' => '86', 'city_name' => 'Kota Dumai', 'type' => 'Kota'],
                ['city_id' => '87', 'city_name' => 'Kota Pekanbaru', 'type' => 'Kota'],
            ],
            // ===== JAMBI (8) =====
            8 => [
                ['city_id' => '88', 'city_name' => 'Kab. Batanghari', 'type' => 'Kabupaten'],
                ['city_id' => '89', 'city_name' => 'Kab. Bungo', 'type' => 'Kabupaten'],
                ['city_id' => '90', 'city_name' => 'Kab. Kerinci', 'type' => 'Kabupaten'],
                ['city_id' => '91', 'city_name' => 'Kab. Merangin', 'type' => 'Kabupaten'],
                ['city_id' => '92', 'city_name' => 'Kab. Muaro Jambi', 'type' => 'Kabupaten'],
                ['city_id' => '93', 'city_name' => 'Kab. Sarolangun', 'type' => 'Kabupaten'],
                ['city_id' => '94', 'city_name' => 'Kab. Tanjung Jabung Barat', 'type' => 'Kabupaten'],
                ['city_id' => '95', 'city_name' => 'Kab. Tanjung Jabung Timur', 'type' => 'Kabupaten'],
                ['city_id' => '96', 'city_name' => 'Kab. Tebo', 'type' => 'Kabupaten'],
                ['city_id' => '97', 'city_name' => 'Kota Jambi', 'type' => 'Kota'],
                ['city_id' => '98', 'city_name' => 'Kota Sungai Penuh', 'type' => 'Kota'],
            ],
            // ===== SUMATERA SELATAN (33) =====
            33 => [
                ['city_id' => '99', 'city_name' => 'Kab. Banyuasin', 'type' => 'Kabupaten'],
                ['city_id' => '100', 'city_name' => 'Kab. Empat Lawang', 'type' => 'Kabupaten'],
                ['city_id' => '101', 'city_name' => 'Kab. Lahat', 'type' => 'Kabupaten'],
                ['city_id' => '102', 'city_name' => 'Kab. Muara Enim', 'type' => 'Kabupaten'],
                ['city_id' => '103', 'city_name' => 'Kab. Musi Banyuasin', 'type' => 'Kabupaten'],
                ['city_id' => '104', 'city_name' => 'Kab. Musi Rawas', 'type' => 'Kabupaten'],
                ['city_id' => '105', 'city_name' => 'Kab. Musi Rawas Utara', 'type' => 'Kabupaten'],
                ['city_id' => '106', 'city_name' => 'Kab. Ogan Ilir', 'type' => 'Kabupaten'],
                ['city_id' => '107', 'city_name' => 'Kab. Ogan Komering Ilir', 'type' => 'Kabupaten'],
                ['city_id' => '108', 'city_name' => 'Kab. Ogan Komering Ulu', 'type' => 'Kabupaten'],
                ['city_id' => '109', 'city_name' => 'Kab. Ogan Komering Ulu Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '110', 'city_name' => 'Kab. Ogan Komering Ulu Timur', 'type' => 'Kabupaten'],
                ['city_id' => '111', 'city_name' => 'Kab. Penukal Abab Lematang Ilir', 'type' => 'Kabupaten'],
                ['city_id' => '112', 'city_name' => 'Kota Lubuklinggau', 'type' => 'Kota'],
                ['city_id' => '113', 'city_name' => 'Kota Pagar Alam', 'type' => 'Kota'],
                ['city_id' => '114', 'city_name' => 'Kota Palembang', 'type' => 'Kota'],
                ['city_id' => '115', 'city_name' => 'Kota Prabumulih', 'type' => 'Kota'],
            ],
            // ===== BENGKULU (4) =====
            4 => [
                ['city_id' => '116', 'city_name' => 'Kab. Bengkulu Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '117', 'city_name' => 'Kab. Bengkulu Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '118', 'city_name' => 'Kab. Bengkulu Utara', 'type' => 'Kabupaten'],
                ['city_id' => '119', 'city_name' => 'Kab. Kaur', 'type' => 'Kabupaten'],
                ['city_id' => '120', 'city_name' => 'Kab. Kepahiang', 'type' => 'Kabupaten'],
                ['city_id' => '121', 'city_name' => 'Kab. Lebong', 'type' => 'Kabupaten'],
                ['city_id' => '122', 'city_name' => 'Kab. Mukomuko', 'type' => 'Kabupaten'],
                ['city_id' => '123', 'city_name' => 'Kab. Rejang Lebong', 'type' => 'Kabupaten'],
                ['city_id' => '124', 'city_name' => 'Kab. Seluma', 'type' => 'Kabupaten'],
                ['city_id' => '125', 'city_name' => 'Kota Bengkulu', 'type' => 'Kota'],
            ],
            // ===== LAMPUNG (18) =====
            18 => [
                ['city_id' => '126', 'city_name' => 'Kab. Lampung Barat', 'type' => 'Kabupaten'],
                ['city_id' => '127', 'city_name' => 'Kab. Lampung Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '128', 'city_name' => 'Kab. Lampung Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '129', 'city_name' => 'Kab. Lampung Timur', 'type' => 'Kabupaten'],
                ['city_id' => '130', 'city_name' => 'Kab. Lampung Utara', 'type' => 'Kabupaten'],
                ['city_id' => '131', 'city_name' => 'Kab. Mesuji', 'type' => 'Kabupaten'],
                ['city_id' => '132', 'city_name' => 'Kab. Pesawaran', 'type' => 'Kabupaten'],
                ['city_id' => '133', 'city_name' => 'Kab. Pesisir Barat', 'type' => 'Kabupaten'],
                ['city_id' => '134', 'city_name' => 'Kab. Pringsewu', 'type' => 'Kabupaten'],
                ['city_id' => '135', 'city_name' => 'Kab. Tanggamus', 'type' => 'Kabupaten'],
                ['city_id' => '136', 'city_name' => 'Kab. Tulang Bawang', 'type' => 'Kabupaten'],
                ['city_id' => '137', 'city_name' => 'Kab. Tulang Bawang Barat', 'type' => 'Kabupaten'],
                ['city_id' => '138', 'city_name' => 'Kab. Way Kanan', 'type' => 'Kabupaten'],
                ['city_id' => '139', 'city_name' => 'Kota Bandar Lampung', 'type' => 'Kota'],
                ['city_id' => '140', 'city_name' => 'Kota Metro', 'type' => 'Kota'],
            ],
            // ===== BANGKA BELITUNG (2) =====
            2 => [
                ['city_id' => '141', 'city_name' => 'Kab. Bangka', 'type' => 'Kabupaten'],
                ['city_id' => '142', 'city_name' => 'Kab. Bangka Barat', 'type' => 'Kabupaten'],
                ['city_id' => '143', 'city_name' => 'Kab. Bangka Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '144', 'city_name' => 'Kab. Bangka Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '145', 'city_name' => 'Kab. Belitung', 'type' => 'Kabupaten'],
                ['city_id' => '146', 'city_name' => 'Kab. Belitung Timur', 'type' => 'Kabupaten'],
                ['city_id' => '147', 'city_name' => 'Kota Pangkal Pinang', 'type' => 'Kota'],
            ],
            // ===== KEPULAUAN RIAU (17) =====
            17 => [
                ['city_id' => '148', 'city_name' => 'Kab. Bintan', 'type' => 'Kabupaten'],
                ['city_id' => '149', 'city_name' => 'Kab. Karimun', 'type' => 'Kabupaten'],
                ['city_id' => '150', 'city_name' => 'Kab. Kepulauan Anambas', 'type' => 'Kabupaten'],
                ['city_id' => '151', 'city_name' => 'Kab. Lingga', 'type' => 'Kabupaten'],
                ['city_id' => '152', 'city_name' => 'Kab. Natuna', 'type' => 'Kabupaten'],
                ['city_id' => '153', 'city_name' => 'Kota Batam', 'type' => 'Kota'],
                ['city_id' => '154', 'city_name' => 'Kota Tanjung Pinang', 'type' => 'Kota'],
            ],
            // ===== DKI JAKARTA (6) =====
            6 => [
                ['city_id' => '155', 'city_name' => 'Jakarta Pusat', 'type' => 'Kota'],
                ['city_id' => '156', 'city_name' => 'Jakarta Barat', 'type' => 'Kota'],
                ['city_id' => '157', 'city_name' => 'Jakarta Selatan', 'type' => 'Kota'],
                ['city_id' => '158', 'city_name' => 'Jakarta Timur', 'type' => 'Kota'],
                ['city_id' => '159', 'city_name' => 'Jakarta Utara', 'type' => 'Kota'],
                ['city_id' => '160', 'city_name' => 'Kab. Kepulauan Seribu', 'type' => 'Kabupaten'],
            ],
            // ===== JAWA BARAT (9) =====
            9 => [
                ['city_id' => '161', 'city_name' => 'Kab. Bandung', 'type' => 'Kabupaten'],
                ['city_id' => '162', 'city_name' => 'Kab. Bandung Barat', 'type' => 'Kabupaten'],
                ['city_id' => '163', 'city_name' => 'Kab. Bekasi', 'type' => 'Kabupaten'],
                ['city_id' => '164', 'city_name' => 'Kab. Bogor', 'type' => 'Kabupaten'],
                ['city_id' => '165', 'city_name' => 'Kab. Ciamis', 'type' => 'Kabupaten'],
                ['city_id' => '166', 'city_name' => 'Kab. Cianjur', 'type' => 'Kabupaten'],
                ['city_id' => '167', 'city_name' => 'Kab. Cirebon', 'type' => 'Kabupaten'],
                ['city_id' => '168', 'city_name' => 'Kab. Garut', 'type' => 'Kabupaten'],
                ['city_id' => '169', 'city_name' => 'Kab. Indramayu', 'type' => 'Kabupaten'],
                ['city_id' => '170', 'city_name' => 'Kab. Karawang', 'type' => 'Kabupaten'],
                ['city_id' => '171', 'city_name' => 'Kab. Kuningan', 'type' => 'Kabupaten'],
                ['city_id' => '172', 'city_name' => 'Kab. Majalengka', 'type' => 'Kabupaten'],
                ['city_id' => '173', 'city_name' => 'Kab. Pangandaran', 'type' => 'Kabupaten'],
                ['city_id' => '174', 'city_name' => 'Kab. Purwakarta', 'type' => 'Kabupaten'],
                ['city_id' => '175', 'city_name' => 'Kab. Subang', 'type' => 'Kabupaten'],
                ['city_id' => '176', 'city_name' => 'Kab. Sukabumi', 'type' => 'Kabupaten'],
                ['city_id' => '177', 'city_name' => 'Kab. Sumedang', 'type' => 'Kabupaten'],
                ['city_id' => '178', 'city_name' => 'Kab. Tasikmalaya', 'type' => 'Kabupaten'],
                ['city_id' => '179', 'city_name' => 'Kota Bandung', 'type' => 'Kota'],
                ['city_id' => '180', 'city_name' => 'Kota Banjar', 'type' => 'Kota'],
                ['city_id' => '181', 'city_name' => 'Kota Bekasi', 'type' => 'Kota'],
                ['city_id' => '182', 'city_name' => 'Kota Bogor', 'type' => 'Kota'],
                ['city_id' => '183', 'city_name' => 'Kota Cimahi', 'type' => 'Kota'],
                ['city_id' => '184', 'city_name' => 'Kota Cirebon', 'type' => 'Kota'],
                ['city_id' => '185', 'city_name' => 'Kota Depok', 'type' => 'Kota'],
                ['city_id' => '186', 'city_name' => 'Kota Sukabumi', 'type' => 'Kota'],
                ['city_id' => '187', 'city_name' => 'Kota Tasikmalaya', 'type' => 'Kota'],
            ],
            // ===== JAWA TENGAH (10) =====
            10 => [
                ['city_id' => '188', 'city_name' => 'Kab. Banjarnegara', 'type' => 'Kabupaten'],
                ['city_id' => '189', 'city_name' => 'Kab. Banyumas', 'type' => 'Kabupaten'],
                ['city_id' => '190', 'city_name' => 'Kab. Batang', 'type' => 'Kabupaten'],
                ['city_id' => '191', 'city_name' => 'Kab. Blora', 'type' => 'Kabupaten'],
                ['city_id' => '192', 'city_name' => 'Kab. Boyolali', 'type' => 'Kabupaten'],
                ['city_id' => '193', 'city_name' => 'Kab. Brebes', 'type' => 'Kabupaten'],
                ['city_id' => '194', 'city_name' => 'Kab. Cilacap', 'type' => 'Kabupaten'],
                ['city_id' => '195', 'city_name' => 'Kab. Demak', 'type' => 'Kabupaten'],
                ['city_id' => '196', 'city_name' => 'Kab. Grobogan', 'type' => 'Kabupaten'],
                ['city_id' => '197', 'city_name' => 'Kab. Jepara', 'type' => 'Kabupaten'],
                ['city_id' => '198', 'city_name' => 'Kab. Karanganyar', 'type' => 'Kabupaten'],
                ['city_id' => '199', 'city_name' => 'Kab. Kebumen', 'type' => 'Kabupaten'],
                ['city_id' => '200', 'city_name' => 'Kab. Kendal', 'type' => 'Kabupaten'],
                ['city_id' => '201', 'city_name' => 'Kab. Klaten', 'type' => 'Kabupaten'],
                ['city_id' => '202', 'city_name' => 'Kab. Kudus', 'type' => 'Kabupaten'],
                ['city_id' => '203', 'city_name' => 'Kab. Magelang', 'type' => 'Kabupaten'],
                ['city_id' => '204', 'city_name' => 'Kab. Pati', 'type' => 'Kabupaten'],
                ['city_id' => '205', 'city_name' => 'Kab. Pekalongan', 'type' => 'Kabupaten'],
                ['city_id' => '206', 'city_name' => 'Kab. Pemalang', 'type' => 'Kabupaten'],
                ['city_id' => '207', 'city_name' => 'Kab. Purbalingga', 'type' => 'Kabupaten'],
                ['city_id' => '208', 'city_name' => 'Kab. Purworejo', 'type' => 'Kabupaten'],
                ['city_id' => '209', 'city_name' => 'Kab. Rembang', 'type' => 'Kabupaten'],
                ['city_id' => '210', 'city_name' => 'Kab. Semarang', 'type' => 'Kabupaten'],
                ['city_id' => '211', 'city_name' => 'Kab. Sragen', 'type' => 'Kabupaten'],
                ['city_id' => '212', 'city_name' => 'Kab. Sukoharjo', 'type' => 'Kabupaten'],
                ['city_id' => '213', 'city_name' => 'Kab. Tegal', 'type' => 'Kabupaten'],
                ['city_id' => '214', 'city_name' => 'Kab. Temanggung', 'type' => 'Kabupaten'],
                ['city_id' => '215', 'city_name' => 'Kab. Wonogiri', 'type' => 'Kabupaten'],
                ['city_id' => '216', 'city_name' => 'Kab. Wonosobo', 'type' => 'Kabupaten'],
                ['city_id' => '217', 'city_name' => 'Kota Magelang', 'type' => 'Kota'],
                ['city_id' => '218', 'city_name' => 'Kota Pekalongan', 'type' => 'Kota'],
                ['city_id' => '219', 'city_name' => 'Kota Salatiga', 'type' => 'Kota'],
                ['city_id' => '220', 'city_name' => 'Kota Semarang', 'type' => 'Kota'],
                ['city_id' => '221', 'city_name' => 'Kota Surakarta (Solo)', 'type' => 'Kota'],
                ['city_id' => '222', 'city_name' => 'Kota Tegal', 'type' => 'Kota'],
            ],
            // ===== DI YOGYAKARTA (5) =====
            5 => [
                ['city_id' => '223', 'city_name' => 'Kab. Bantul', 'type' => 'Kabupaten'],
                ['city_id' => '224', 'city_name' => 'Kab. Gunung Kidul', 'type' => 'Kabupaten'],
                ['city_id' => '225', 'city_name' => 'Kab. Kulon Progo', 'type' => 'Kabupaten'],
                ['city_id' => '226', 'city_name' => 'Kab. Sleman', 'type' => 'Kabupaten'],
                ['city_id' => '227', 'city_name' => 'Kota Yogyakarta', 'type' => 'Kota'],
            ],
            // ===== JAWA TIMUR (11) =====
            11 => [
                ['city_id' => '228', 'city_name' => 'Kab. Bangkalan', 'type' => 'Kabupaten'],
                ['city_id' => '229', 'city_name' => 'Kab. Banyuwangi', 'type' => 'Kabupaten'],
                ['city_id' => '230', 'city_name' => 'Kab. Blitar', 'type' => 'Kabupaten'],
                ['city_id' => '231', 'city_name' => 'Kab. Bojonegoro', 'type' => 'Kabupaten'],
                ['city_id' => '232', 'city_name' => 'Kab. Bondowoso', 'type' => 'Kabupaten'],
                ['city_id' => '233', 'city_name' => 'Kab. Gresik', 'type' => 'Kabupaten'],
                ['city_id' => '234', 'city_name' => 'Kab. Jember', 'type' => 'Kabupaten'],
                ['city_id' => '235', 'city_name' => 'Kab. Jombang', 'type' => 'Kabupaten'],
                ['city_id' => '236', 'city_name' => 'Kab. Kediri', 'type' => 'Kabupaten'],
                ['city_id' => '237', 'city_name' => 'Kab. Lamongan', 'type' => 'Kabupaten'],
                ['city_id' => '238', 'city_name' => 'Kab. Lumajang', 'type' => 'Kabupaten'],
                ['city_id' => '239', 'city_name' => 'Kab. Madiun', 'type' => 'Kabupaten'],
                ['city_id' => '240', 'city_name' => 'Kab. Magetan', 'type' => 'Kabupaten'],
                ['city_id' => '241', 'city_name' => 'Kab. Malang', 'type' => 'Kabupaten'],
                ['city_id' => '242', 'city_name' => 'Kab. Mojokerto', 'type' => 'Kabupaten'],
                ['city_id' => '243', 'city_name' => 'Kab. Nganjuk', 'type' => 'Kabupaten'],
                ['city_id' => '244', 'city_name' => 'Kab. Ngawi', 'type' => 'Kabupaten'],
                ['city_id' => '245', 'city_name' => 'Kab. Pacitan', 'type' => 'Kabupaten'],
                ['city_id' => '246', 'city_name' => 'Kab. Pamekasan', 'type' => 'Kabupaten'],
                ['city_id' => '247', 'city_name' => 'Kab. Pasuruan', 'type' => 'Kabupaten'],
                ['city_id' => '248', 'city_name' => 'Kab. Ponorogo', 'type' => 'Kabupaten'],
                ['city_id' => '249', 'city_name' => 'Kab. Probolinggo', 'type' => 'Kabupaten'],
                ['city_id' => '250', 'city_name' => 'Kab. Sampang', 'type' => 'Kabupaten'],
                ['city_id' => '251', 'city_name' => 'Kab. Sidoarjo', 'type' => 'Kabupaten'],
                ['city_id' => '252', 'city_name' => 'Kab. Situbondo', 'type' => 'Kabupaten'],
                ['city_id' => '253', 'city_name' => 'Kab. Sumenep', 'type' => 'Kabupaten'],
                ['city_id' => '254', 'city_name' => 'Kab. Trenggalek', 'type' => 'Kabupaten'],
                ['city_id' => '255', 'city_name' => 'Kab. Tuban', 'type' => 'Kabupaten'],
                ['city_id' => '256', 'city_name' => 'Kab. Tulungagung', 'type' => 'Kabupaten'],
                ['city_id' => '257', 'city_name' => 'Kota Batu', 'type' => 'Kota'],
                ['city_id' => '258', 'city_name' => 'Kota Blitar', 'type' => 'Kota'],
                ['city_id' => '259', 'city_name' => 'Kota Kediri', 'type' => 'Kota'],
                ['city_id' => '260', 'city_name' => 'Kota Madiun', 'type' => 'Kota'],
                ['city_id' => '261', 'city_name' => 'Kota Malang', 'type' => 'Kota'],
                ['city_id' => '262', 'city_name' => 'Kota Mojokerto', 'type' => 'Kota'],
                ['city_id' => '263', 'city_name' => 'Kota Pasuruan', 'type' => 'Kota'],
                ['city_id' => '264', 'city_name' => 'Kota Probolinggo', 'type' => 'Kota'],
                ['city_id' => '265', 'city_name' => 'Kota Surabaya', 'type' => 'Kota'],
            ],
            // ===== BANTEN (3) =====
            3 => [
                ['city_id' => '266', 'city_name' => 'Kab. Lebak', 'type' => 'Kabupaten'],
                ['city_id' => '267', 'city_name' => 'Kab. Pandeglang', 'type' => 'Kabupaten'],
                ['city_id' => '268', 'city_name' => 'Kab. Serang', 'type' => 'Kabupaten'],
                ['city_id' => '269', 'city_name' => 'Kab. Tangerang', 'type' => 'Kabupaten'],
                ['city_id' => '270', 'city_name' => 'Kota Cilegon', 'type' => 'Kota'],
                ['city_id' => '271', 'city_name' => 'Kota Serang', 'type' => 'Kota'],
                ['city_id' => '272', 'city_name' => 'Kota Tangerang', 'type' => 'Kota'],
                ['city_id' => '273', 'city_name' => 'Kota Tangerang Selatan', 'type' => 'Kota'],
            ],
            // ===== BALI (1) =====
            1 => [
                ['city_id' => '274', 'city_name' => 'Kab. Badung', 'type' => 'Kabupaten'],
                ['city_id' => '275', 'city_name' => 'Kab. Bangli', 'type' => 'Kabupaten'],
                ['city_id' => '276', 'city_name' => 'Kab. Buleleng', 'type' => 'Kabupaten'],
                ['city_id' => '277', 'city_name' => 'Kab. Gianyar', 'type' => 'Kabupaten'],
                ['city_id' => '278', 'city_name' => 'Kab. Jembrana', 'type' => 'Kabupaten'],
                ['city_id' => '279', 'city_name' => 'Kab. Karangasem', 'type' => 'Kabupaten'],
                ['city_id' => '280', 'city_name' => 'Kab. Klungkung', 'type' => 'Kabupaten'],
                ['city_id' => '281', 'city_name' => 'Kab. Tabanan', 'type' => 'Kabupaten'],
                ['city_id' => '282', 'city_name' => 'Kota Denpasar', 'type' => 'Kota'],
            ],
            // ===== NUSA TENGGARA BARAT (22) =====
            22 => [
                ['city_id' => '283', 'city_name' => 'Kab. Bima', 'type' => 'Kabupaten'],
                ['city_id' => '284', 'city_name' => 'Kab. Dompu', 'type' => 'Kabupaten'],
                ['city_id' => '285', 'city_name' => 'Kab. Lombok Barat', 'type' => 'Kabupaten'],
                ['city_id' => '286', 'city_name' => 'Kab. Lombok Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '287', 'city_name' => 'Kab. Lombok Timur', 'type' => 'Kabupaten'],
                ['city_id' => '288', 'city_name' => 'Kab. Lombok Utara', 'type' => 'Kabupaten'],
                ['city_id' => '289', 'city_name' => 'Kab. Sumbawa', 'type' => 'Kabupaten'],
                ['city_id' => '290', 'city_name' => 'Kab. Sumbawa Barat', 'type' => 'Kabupaten'],
                ['city_id' => '291', 'city_name' => 'Kota Bima', 'type' => 'Kota'],
                ['city_id' => '292', 'city_name' => 'Kota Mataram', 'type' => 'Kota'],
            ],
            // ===== NUSA TENGGARA TIMUR (23) =====
            23 => [
                ['city_id' => '293', 'city_name' => 'Kab. Alor', 'type' => 'Kabupaten'],
                ['city_id' => '294', 'city_name' => 'Kab. Belu', 'type' => 'Kabupaten'],
                ['city_id' => '295', 'city_name' => 'Kab. Ende', 'type' => 'Kabupaten'],
                ['city_id' => '296', 'city_name' => 'Kab. Flores Timur', 'type' => 'Kabupaten'],
                ['city_id' => '297', 'city_name' => 'Kab. Kupang', 'type' => 'Kabupaten'],
                ['city_id' => '298', 'city_name' => 'Kab. Lembata', 'type' => 'Kabupaten'],
                ['city_id' => '299', 'city_name' => 'Kab. Malaka', 'type' => 'Kabupaten'],
                ['city_id' => '300', 'city_name' => 'Kab. Manggarai', 'type' => 'Kabupaten'],
                ['city_id' => '301', 'city_name' => 'Kab. Manggarai Barat', 'type' => 'Kabupaten'],
                ['city_id' => '302', 'city_name' => 'Kab. Manggarai Timur', 'type' => 'Kabupaten'],
                ['city_id' => '303', 'city_name' => 'Kab. Nagekeo', 'type' => 'Kabupaten'],
                ['city_id' => '304', 'city_name' => 'Kab. Ngada', 'type' => 'Kabupaten'],
                ['city_id' => '305', 'city_name' => 'Kab. Rote Ndao', 'type' => 'Kabupaten'],
                ['city_id' => '306', 'city_name' => 'Kab. Sabu Raijua', 'type' => 'Kabupaten'],
                ['city_id' => '307', 'city_name' => 'Kab. Sikka', 'type' => 'Kabupaten'],
                ['city_id' => '308', 'city_name' => 'Kab. Sumba Barat', 'type' => 'Kabupaten'],
                ['city_id' => '309', 'city_name' => 'Kab. Sumba Barat Daya', 'type' => 'Kabupaten'],
                ['city_id' => '310', 'city_name' => 'Kab. Sumba Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '311', 'city_name' => 'Kab. Sumba Timur', 'type' => 'Kabupaten'],
                ['city_id' => '312', 'city_name' => 'Kab. Timor Tengah Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '313', 'city_name' => 'Kab. Timor Tengah Utara', 'type' => 'Kabupaten'],
                ['city_id' => '314', 'city_name' => 'Kota Kupang', 'type' => 'Kota'],
            ],
            // ===== KALIMANTAN BARAT (12) =====
            12 => [
                ['city_id' => '315', 'city_name' => 'Kab. Bengkayang', 'type' => 'Kabupaten'],
                ['city_id' => '316', 'city_name' => 'Kab. Kapuas Hulu', 'type' => 'Kabupaten'],
                ['city_id' => '317', 'city_name' => 'Kab. Kayong Utara', 'type' => 'Kabupaten'],
                ['city_id' => '318', 'city_name' => 'Kab. Ketapang', 'type' => 'Kabupaten'],
                ['city_id' => '319', 'city_name' => 'Kab. Kubu Raya', 'type' => 'Kabupaten'],
                ['city_id' => '320', 'city_name' => 'Kab. Landak', 'type' => 'Kabupaten'],
                ['city_id' => '321', 'city_name' => 'Kab. Melawi', 'type' => 'Kabupaten'],
                ['city_id' => '322', 'city_name' => 'Kab. Mempawah', 'type' => 'Kabupaten'],
                ['city_id' => '323', 'city_name' => 'Kab. Sambas', 'type' => 'Kabupaten'],
                ['city_id' => '324', 'city_name' => 'Kab. Sanggau', 'type' => 'Kabupaten'],
                ['city_id' => '325', 'city_name' => 'Kab. Sekadau', 'type' => 'Kabupaten'],
                ['city_id' => '326', 'city_name' => 'Kab. Sintang', 'type' => 'Kabupaten'],
                ['city_id' => '327', 'city_name' => 'Kota Pontianak', 'type' => 'Kota'],
                ['city_id' => '328', 'city_name' => 'Kota Singkawang', 'type' => 'Kota'],
            ],
            // ===== KALIMANTAN TENGAH (14) =====
            14 => [
                ['city_id' => '329', 'city_name' => 'Kab. Barito Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '330', 'city_name' => 'Kab. Barito Timur', 'type' => 'Kabupaten'],
                ['city_id' => '331', 'city_name' => 'Kab. Barito Utara', 'type' => 'Kabupaten'],
                ['city_id' => '332', 'city_name' => 'Kab. Gunung Mas', 'type' => 'Kabupaten'],
                ['city_id' => '333', 'city_name' => 'Kab. Kapuas', 'type' => 'Kabupaten'],
                ['city_id' => '334', 'city_name' => 'Kab. Katingan', 'type' => 'Kabupaten'],
                ['city_id' => '335', 'city_name' => 'Kab. Kotawaringin Barat', 'type' => 'Kabupaten'],
                ['city_id' => '336', 'city_name' => 'Kab. Kotawaringin Timur', 'type' => 'Kabupaten'],
                ['city_id' => '337', 'city_name' => 'Kab. Lamandau', 'type' => 'Kabupaten'],
                ['city_id' => '338', 'city_name' => 'Kab. Murung Raya', 'type' => 'Kabupaten'],
                ['city_id' => '339', 'city_name' => 'Kab. Pulang Pisau', 'type' => 'Kabupaten'],
                ['city_id' => '340', 'city_name' => 'Kab. Seruyan', 'type' => 'Kabupaten'],
                ['city_id' => '341', 'city_name' => 'Kab. Sukamara', 'type' => 'Kabupaten'],
                ['city_id' => '342', 'city_name' => 'Kota Palangka Raya', 'type' => 'Kota'],
            ],
            // ===== KALIMANTAN SELATAN (13) =====
            13 => [
                ['city_id' => '343', 'city_name' => 'Kab. Balangan', 'type' => 'Kabupaten'],
                ['city_id' => '344', 'city_name' => 'Kab. Banjar', 'type' => 'Kabupaten'],
                ['city_id' => '345', 'city_name' => 'Kab. Barito Kuala', 'type' => 'Kabupaten'],
                ['city_id' => '346', 'city_name' => 'Kab. Hulu Sungai Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '347', 'city_name' => 'Kab. Hulu Sungai Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '348', 'city_name' => 'Kab. Hulu Sungai Utara', 'type' => 'Kabupaten'],
                ['city_id' => '349', 'city_name' => 'Kab. Kotabaru', 'type' => 'Kabupaten'],
                ['city_id' => '350', 'city_name' => 'Kab. Tabalong', 'type' => 'Kabupaten'],
                ['city_id' => '351', 'city_name' => 'Kab. Tanah Bumbu', 'type' => 'Kabupaten'],
                ['city_id' => '352', 'city_name' => 'Kab. Tanah Laut', 'type' => 'Kabupaten'],
                ['city_id' => '353', 'city_name' => 'Kab. Tapin', 'type' => 'Kabupaten'],
                ['city_id' => '354', 'city_name' => 'Kota Banjarbaru', 'type' => 'Kota'],
                ['city_id' => '355', 'city_name' => 'Kota Banjarmasin', 'type' => 'Kota'],
            ],
            // ===== KALIMANTAN TIMUR (15) =====
            15 => [
                ['city_id' => '356', 'city_name' => 'Kab. Berau', 'type' => 'Kabupaten'],
                ['city_id' => '357', 'city_name' => 'Kab. Kutai Barat', 'type' => 'Kabupaten'],
                ['city_id' => '358', 'city_name' => 'Kab. Kutai Kartanegara', 'type' => 'Kabupaten'],
                ['city_id' => '359', 'city_name' => 'Kab. Kutai Timur', 'type' => 'Kabupaten'],
                ['city_id' => '360', 'city_name' => 'Kab. Mahakam Ulu', 'type' => 'Kabupaten'],
                ['city_id' => '361', 'city_name' => 'Kab. Paser', 'type' => 'Kabupaten'],
                ['city_id' => '362', 'city_name' => 'Kab. Penajam Paser Utara', 'type' => 'Kabupaten'],
                ['city_id' => '363', 'city_name' => 'Kota Balikpapan', 'type' => 'Kota'],
                ['city_id' => '364', 'city_name' => 'Kota Bontang', 'type' => 'Kota'],
                ['city_id' => '365', 'city_name' => 'Kota Samarinda', 'type' => 'Kota'],
            ],
            // ===== KALIMANTAN UTARA (16) =====
            16 => [
                ['city_id' => '366', 'city_name' => 'Kab. Bulungan', 'type' => 'Kabupaten'],
                ['city_id' => '367', 'city_name' => 'Kab. Malinau', 'type' => 'Kabupaten'],
                ['city_id' => '368', 'city_name' => 'Kab. Nunukan', 'type' => 'Kabupaten'],
                ['city_id' => '369', 'city_name' => 'Kab. Tana Tidung', 'type' => 'Kabupaten'],
                ['city_id' => '370', 'city_name' => 'Kota Tarakan', 'type' => 'Kota'],
            ],
            // ===== SULAWESI UTARA (31) =====
            31 => [
                ['city_id' => '371', 'city_name' => 'Kab. Bolaang Mongondow', 'type' => 'Kabupaten'],
                ['city_id' => '372', 'city_name' => 'Kab. Bolaang Mongondow Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '373', 'city_name' => 'Kab. Bolaang Mongondow Timur', 'type' => 'Kabupaten'],
                ['city_id' => '374', 'city_name' => 'Kab. Bolaang Mongondow Utara', 'type' => 'Kabupaten'],
                ['city_id' => '375', 'city_name' => 'Kab. Kepulauan Sangihe', 'type' => 'Kabupaten'],
                ['city_id' => '376', 'city_name' => 'Kab. Kepulauan Siau Tagulandang Biaro', 'type' => 'Kabupaten'],
                ['city_id' => '377', 'city_name' => 'Kab. Kepulauan Talaud', 'type' => 'Kabupaten'],
                ['city_id' => '378', 'city_name' => 'Kab. Minahasa', 'type' => 'Kabupaten'],
                ['city_id' => '379', 'city_name' => 'Kab. Minahasa Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '380', 'city_name' => 'Kab. Minahasa Tenggara', 'type' => 'Kabupaten'],
                ['city_id' => '381', 'city_name' => 'Kab. Minahasa Utara', 'type' => 'Kabupaten'],
                ['city_id' => '382', 'city_name' => 'Kota Bitung', 'type' => 'Kota'],
                ['city_id' => '383', 'city_name' => 'Kota Kotamobagu', 'type' => 'Kota'],
                ['city_id' => '384', 'city_name' => 'Kota Manado', 'type' => 'Kota'],
                ['city_id' => '385', 'city_name' => 'Kota Tomohon', 'type' => 'Kota'],
            ],
            // ===== SULAWESI TENGAH (29) =====
            29 => [
                ['city_id' => '386', 'city_name' => 'Kab. Banggai', 'type' => 'Kabupaten'],
                ['city_id' => '387', 'city_name' => 'Kab. Banggai Kepulauan', 'type' => 'Kabupaten'],
                ['city_id' => '388', 'city_name' => 'Kab. Banggai Laut', 'type' => 'Kabupaten'],
                ['city_id' => '389', 'city_name' => 'Kab. Buol', 'type' => 'Kabupaten'],
                ['city_id' => '390', 'city_name' => 'Kab. Donggala', 'type' => 'Kabupaten'],
                ['city_id' => '391', 'city_name' => 'Kab. Morowali', 'type' => 'Kabupaten'],
                ['city_id' => '392', 'city_name' => 'Kab. Morowali Utara', 'type' => 'Kabupaten'],
                ['city_id' => '393', 'city_name' => 'Kab. Parigi Moutong', 'type' => 'Kabupaten'],
                ['city_id' => '394', 'city_name' => 'Kab. Poso', 'type' => 'Kabupaten'],
                ['city_id' => '395', 'city_name' => 'Kab. Sigi', 'type' => 'Kabupaten'],
                ['city_id' => '396', 'city_name' => 'Kab. Tojo Una-Una', 'type' => 'Kabupaten'],
                ['city_id' => '397', 'city_name' => 'Kab. Toli-Toli', 'type' => 'Kabupaten'],
                ['city_id' => '398', 'city_name' => 'Kota Palu', 'type' => 'Kota'],
            ],
            // ===== SULAWESI SELATAN (28) =====
            28 => [
                ['city_id' => '399', 'city_name' => 'Kab. Bantaeng', 'type' => 'Kabupaten'],
                ['city_id' => '400', 'city_name' => 'Kab. Barru', 'type' => 'Kabupaten'],
                ['city_id' => '401', 'city_name' => 'Kab. Bone', 'type' => 'Kabupaten'],
                ['city_id' => '402', 'city_name' => 'Kab. Bulukumba', 'type' => 'Kabupaten'],
                ['city_id' => '403', 'city_name' => 'Kab. Enrekang', 'type' => 'Kabupaten'],
                ['city_id' => '404', 'city_name' => 'Kab. Gowa', 'type' => 'Kabupaten'],
                ['city_id' => '405', 'city_name' => 'Kab. Jeneponto', 'type' => 'Kabupaten'],
                ['city_id' => '406', 'city_name' => 'Kab. Kepulauan Selayar', 'type' => 'Kabupaten'],
                ['city_id' => '407', 'city_name' => 'Kab. Luwu', 'type' => 'Kabupaten'],
                ['city_id' => '408', 'city_name' => 'Kab. Luwu Timur', 'type' => 'Kabupaten'],
                ['city_id' => '409', 'city_name' => 'Kab. Luwu Utara', 'type' => 'Kabupaten'],
                ['city_id' => '410', 'city_name' => 'Kab. Maros', 'type' => 'Kabupaten'],
                ['city_id' => '411', 'city_name' => 'Kab. Pangkajene Kepulauan', 'type' => 'Kabupaten'],
                ['city_id' => '412', 'city_name' => 'Kab. Pinrang', 'type' => 'Kabupaten'],
                ['city_id' => '413', 'city_name' => 'Kab. Sidenreng Rappang', 'type' => 'Kabupaten'],
                ['city_id' => '414', 'city_name' => 'Kab. Sinjai', 'type' => 'Kabupaten'],
                ['city_id' => '415', 'city_name' => 'Kab. Soppeng', 'type' => 'Kabupaten'],
                ['city_id' => '416', 'city_name' => 'Kab. Takalar', 'type' => 'Kabupaten'],
                ['city_id' => '417', 'city_name' => 'Kab. Tana Toraja', 'type' => 'Kabupaten'],
                ['city_id' => '418', 'city_name' => 'Kab. Toraja Utara', 'type' => 'Kabupaten'],
                ['city_id' => '419', 'city_name' => 'Kab. Wajo', 'type' => 'Kabupaten'],
                ['city_id' => '420', 'city_name' => 'Kota Makassar', 'type' => 'Kota'],
                ['city_id' => '421', 'city_name' => 'Kota Palopo', 'type' => 'Kota'],
                ['city_id' => '422', 'city_name' => 'Kota Parepare', 'type' => 'Kota'],
            ],
            // ===== SULAWESI TENGGARA (30) =====
            30 => [
                ['city_id' => '423', 'city_name' => 'Kab. Bombana', 'type' => 'Kabupaten'],
                ['city_id' => '424', 'city_name' => 'Kab. Buton', 'type' => 'Kabupaten'],
                ['city_id' => '425', 'city_name' => 'Kab. Buton Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '426', 'city_name' => 'Kab. Buton Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '427', 'city_name' => 'Kab. Buton Utara', 'type' => 'Kabupaten'],
                ['city_id' => '428', 'city_name' => 'Kab. Kolaka', 'type' => 'Kabupaten'],
                ['city_id' => '429', 'city_name' => 'Kab. Kolaka Timur', 'type' => 'Kabupaten'],
                ['city_id' => '430', 'city_name' => 'Kab. Kolaka Utara', 'type' => 'Kabupaten'],
                ['city_id' => '431', 'city_name' => 'Kab. Konawe', 'type' => 'Kabupaten'],
                ['city_id' => '432', 'city_name' => 'Kab. Konawe Kepulauan', 'type' => 'Kabupaten'],
                ['city_id' => '433', 'city_name' => 'Kab. Konawe Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '434', 'city_name' => 'Kab. Konawe Utara', 'type' => 'Kabupaten'],
                ['city_id' => '435', 'city_name' => 'Kab. Muna', 'type' => 'Kabupaten'],
                ['city_id' => '436', 'city_name' => 'Kab. Muna Barat', 'type' => 'Kabupaten'],
                ['city_id' => '437', 'city_name' => 'Kab. Wakatobi', 'type' => 'Kabupaten'],
                ['city_id' => '438', 'city_name' => 'Kota Bau-Bau', 'type' => 'Kota'],
                ['city_id' => '439', 'city_name' => 'Kota Kendari', 'type' => 'Kota'],
            ],
            // ===== GORONTALO (7) =====
            7 => [
                ['city_id' => '440', 'city_name' => 'Kab. Boalemo', 'type' => 'Kabupaten'],
                ['city_id' => '441', 'city_name' => 'Kab. Bone Bolango', 'type' => 'Kabupaten'],
                ['city_id' => '442', 'city_name' => 'Kab. Gorontalo', 'type' => 'Kabupaten'],
                ['city_id' => '443', 'city_name' => 'Kab. Gorontalo Utara', 'type' => 'Kabupaten'],
                ['city_id' => '444', 'city_name' => 'Kab. Pohuwato', 'type' => 'Kabupaten'],
                ['city_id' => '445', 'city_name' => 'Kota Gorontalo', 'type' => 'Kota'],
            ],
            // ===== SULAWESI BARAT (27) =====
            27 => [
                ['city_id' => '446', 'city_name' => 'Kab. Majene', 'type' => 'Kabupaten'],
                ['city_id' => '447', 'city_name' => 'Kab. Mamasa', 'type' => 'Kabupaten'],
                ['city_id' => '448', 'city_name' => 'Kab. Mamuju', 'type' => 'Kabupaten'],
                ['city_id' => '449', 'city_name' => 'Kab. Mamuju Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '450', 'city_name' => 'Kab. Pasangkayu (Mamuju Utara)', 'type' => 'Kabupaten'],
                ['city_id' => '451', 'city_name' => 'Kab. Polewali Mandar', 'type' => 'Kabupaten'],
            ],
            // ===== MALUKU (19) =====
            19 => [
                ['city_id' => '452', 'city_name' => 'Kab. Buru', 'type' => 'Kabupaten'],
                ['city_id' => '453', 'city_name' => 'Kab. Buru Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '454', 'city_name' => 'Kab. Kepulauan Aru', 'type' => 'Kabupaten'],
                ['city_id' => '455', 'city_name' => 'Kab. Maluku Barat Daya', 'type' => 'Kabupaten'],
                ['city_id' => '456', 'city_name' => 'Kab. Maluku Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '457', 'city_name' => 'Kab. Maluku Tenggara', 'type' => 'Kabupaten'],
                ['city_id' => '458', 'city_name' => 'Kab. Maluku Tenggara Barat', 'type' => 'Kabupaten'],
                ['city_id' => '459', 'city_name' => 'Kab. Seram Bagian Barat', 'type' => 'Kabupaten'],
                ['city_id' => '460', 'city_name' => 'Kab. Seram Bagian Timur', 'type' => 'Kabupaten'],
                ['city_id' => '461', 'city_name' => 'Kota Ambon', 'type' => 'Kota'],
                ['city_id' => '462', 'city_name' => 'Kota Tual', 'type' => 'Kota'],
            ],
            // ===== MALUKU UTARA (20) =====
            20 => [
                ['city_id' => '463', 'city_name' => 'Kab. Halmahera Barat', 'type' => 'Kabupaten'],
                ['city_id' => '464', 'city_name' => 'Kab. Halmahera Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '465', 'city_name' => 'Kab. Halmahera Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '466', 'city_name' => 'Kab. Halmahera Timur', 'type' => 'Kabupaten'],
                ['city_id' => '467', 'city_name' => 'Kab. Halmahera Utara', 'type' => 'Kabupaten'],
                ['city_id' => '468', 'city_name' => 'Kab. Kepulauan Sula', 'type' => 'Kabupaten'],
                ['city_id' => '469', 'city_name' => 'Kab. Pulau Morotai', 'type' => 'Kabupaten'],
                ['city_id' => '470', 'city_name' => 'Kab. Pulau Taliabu', 'type' => 'Kabupaten'],
                ['city_id' => '471', 'city_name' => 'Kota Ternate', 'type' => 'Kota'],
                ['city_id' => '472', 'city_name' => 'Kota Tidore Kepulauan', 'type' => 'Kota'],
            ],
            // ===== PAPUA BARAT (25) =====
            25 => [
                ['city_id' => '473', 'city_name' => 'Kab. Fakfak', 'type' => 'Kabupaten'],
                ['city_id' => '474', 'city_name' => 'Kab. Kaimana', 'type' => 'Kabupaten'],
                ['city_id' => '475', 'city_name' => 'Kab. Manokwari', 'type' => 'Kabupaten'],
                ['city_id' => '476', 'city_name' => 'Kab. Manokwari Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '477', 'city_name' => 'Kab. Pegunungan Arfak', 'type' => 'Kabupaten'],
                ['city_id' => '478', 'city_name' => 'Kab. Sorong', 'type' => 'Kabupaten'],
                ['city_id' => '479', 'city_name' => 'Kab. Sorong Selatan', 'type' => 'Kabupaten'],
                ['city_id' => '480', 'city_name' => 'Kab. Tambrauw', 'type' => 'Kabupaten'],
                ['city_id' => '481', 'city_name' => 'Kab. Teluk Bintuni', 'type' => 'Kabupaten'],
                ['city_id' => '482', 'city_name' => 'Kab. Teluk Wondama', 'type' => 'Kabupaten'],
                ['city_id' => '483', 'city_name' => 'Kota Sorong', 'type' => 'Kota'],
            ],
            // ===== PAPUA (24) =====
            24 => [
                ['city_id' => '484', 'city_name' => 'Kab. Asmat', 'type' => 'Kabupaten'],
                ['city_id' => '485', 'city_name' => 'Kab. Biak Numfor', 'type' => 'Kabupaten'],
                ['city_id' => '486', 'city_name' => 'Kab. Boven Digoel', 'type' => 'Kabupaten'],
                ['city_id' => '487', 'city_name' => 'Kab. Deiyai', 'type' => 'Kabupaten'],
                ['city_id' => '488', 'city_name' => 'Kab. Dogiyai', 'type' => 'Kabupaten'],
                ['city_id' => '489', 'city_name' => 'Kab. Intan Jaya', 'type' => 'Kabupaten'],
                ['city_id' => '490', 'city_name' => 'Kab. Jayapura', 'type' => 'Kabupaten'],
                ['city_id' => '491', 'city_name' => 'Kab. Jayawijaya', 'type' => 'Kabupaten'],
                ['city_id' => '492', 'city_name' => 'Kab. Keerom', 'type' => 'Kabupaten'],
                ['city_id' => '493', 'city_name' => 'Kab. Kepulauan Yapen', 'type' => 'Kabupaten'],
                ['city_id' => '494', 'city_name' => 'Kab. Lanny Jaya', 'type' => 'Kabupaten'],
                ['city_id' => '495', 'city_name' => 'Kab. Mamberamo Raya', 'type' => 'Kabupaten'],
                ['city_id' => '496', 'city_name' => 'Kab. Mamberamo Tengah', 'type' => 'Kabupaten'],
                ['city_id' => '497', 'city_name' => 'Kab. Mappi', 'type' => 'Kabupaten'],
                ['city_id' => '498', 'city_name' => 'Kab. Merauke', 'type' => 'Kabupaten'],
                ['city_id' => '499', 'city_name' => 'Kab. Mimika', 'type' => 'Kabupaten'],
                ['city_id' => '500', 'city_name' => 'Kab. Nabire', 'type' => 'Kabupaten'],
                ['city_id' => '501', 'city_name' => 'Kab. Nduga', 'type' => 'Kabupaten'],
                ['city_id' => '502', 'city_name' => 'Kab. Paniai', 'type' => 'Kabupaten'],
                ['city_id' => '503', 'city_name' => 'Kab. Pegunungan Bintang', 'type' => 'Kabupaten'],
                ['city_id' => '504', 'city_name' => 'Kab. Puncak', 'type' => 'Kabupaten'],
                ['city_id' => '505', 'city_name' => 'Kab. Puncak Jaya', 'type' => 'Kabupaten'],
                ['city_id' => '506', 'city_name' => 'Kab. Sarmi', 'type' => 'Kabupaten'],
                ['city_id' => '507', 'city_name' => 'Kab. Supiori', 'type' => 'Kabupaten'],
                ['city_id' => '508', 'city_name' => 'Kab. Tolikara', 'type' => 'Kabupaten'],
                ['city_id' => '509', 'city_name' => 'Kab. Waropen', 'type' => 'Kabupaten'],
                ['city_id' => '510', 'city_name' => 'Kab. Yahukimo', 'type' => 'Kabupaten'],
                ['city_id' => '511', 'city_name' => 'Kab. Yalimo', 'type' => 'Kabupaten'],
                ['city_id' => '512', 'city_name' => 'Kota Jayapura', 'type' => 'Kota'],
            ],
        ];

        return $allCities[$provinceId] ?? [
            ['city_id' => '999', 'city_name' => 'Kota Default', 'type' => 'Kota'],
        ];
    }

}
