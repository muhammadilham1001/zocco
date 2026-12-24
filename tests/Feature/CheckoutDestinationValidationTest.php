<?php

namespace Tests\Feature;

use App\Models\CoffeeBean;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\RajaOngkirService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;
use Tests\TestCase;

class CheckoutDestinationValidationTest extends TestCase
{
    private const DESTINATION = [
        'id' => 47935,
        'label' => 'ROWOKANGKUNG, ROWOKANGKUNG, LUMAJANG, JAWA TIMUR, 67359',
        'subdistrict_name' => 'ROWOKANGKUNG',
        'district_name' => 'ROWOKANGKUNG',
        'city_name' => 'LUMAJANG',
        'province_name' => 'JAWA TIMUR',
        'zip_code' => '67359',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['order_items', 'orders', 'cart_items', 'coffee_beans', 'merchandises', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('coffee_beans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('image_url')->nullable();
            $table->unsignedInteger('global_stock_kg');
            $table->decimal('price_250g', 12, 2);
            $table->timestamps();
        });
        Schema::create('merchandises', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('image_url')->nullable();
            $table->unsignedInteger('global_stock_unit');
            $table->decimal('price', 12, 2);
            $table->timestamps();
        });
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id');
            $table->string('product_type');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->nullable()->unique();
            $table->string('order_number')->unique();
            $table->uuid('user_id');
            $table->string('recipient_name');
            $table->string('recipient_phone');
            $table->string('fulfillment_method')->default('courier');
            $table->text('shipping_address');
            $table->string('shipping_city');
            $table->string('shipping_district')->nullable();
            $table->string('shipping_subdistrict')->nullable();
            $table->string('shipping_village')->nullable();
            $table->string('shipping_province');
            $table->string('shipping_postal_code')->nullable();
            $table->unsignedBigInteger('destination_city_id')->nullable();
            $table->string('destination_city_name')->nullable();
            $table->unsignedBigInteger('destination_district_id')->nullable();
            $table->unsignedBigInteger('destination_subdistrict_id')->nullable();
            $table->unsignedBigInteger('shipping_rate_id')->nullable();
            $table->string('shipping_area_name')->nullable();
            $table->string('courier')->nullable();
            $table->string('courier_service')->nullable();
            $table->decimal('shipping_cost', 12, 2)->default(0);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('total', 12, 2);
            $table->string('payment_method');
            $table->boolean('is_auto_payment')->default(false);
            $table->string('bank_destination_name')->nullable();
            $table->string('bank_destination_number')->nullable();
            $table->string('bank_destination_holder')->nullable();
            $table->string('payment_proof')->nullable();
            $table->string('snap_token')->nullable();
            $table->string('payment_type')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('va_bank')->nullable();
            $table->string('va_number')->nullable();
            $table->string('qr_code_url')->nullable();
            $table->timestamp('payment_expired_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('status');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('product_type');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name');
            $table->string('product_image')->nullable();
            $table->decimal('price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
        });
    }

    public function test_checkout_uses_provider_location_instead_of_tampered_address_location_fields(): void
    {
        $user = $this->createUserWithCart();

        $this->mock(RajaOngkirService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('searchDestinations')
                ->once()
                ->with(self::DESTINATION['label'])
                ->andReturn([self::DESTINATION]);
            $mock->shouldReceive('findCost')
                ->once()
                ->with(46771, 47935, 250, 'jnt', 'REG')
                ->andReturn([
                    'courier' => 'jnt',
                    'service' => 'REG',
                    'cost' => 16000,
                    'etd' => '2 day',
                    'description' => 'Reguler',
                ]);
        });
        $this->mock(MidtransService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isReady')->once()->andReturn(true);
            $mock->shouldReceive('createSnapToken')->once()->andReturn('test-snap-token');
        });

        $response = $this->actingAs($user)->postJson(route('checkout.store'), [
            'fulfillment_method' => 'courier',
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '081234567890',
            'shipping_address' => 'Jalan Mawar No. 1',
            'shipping_city' => 'JAKARTA',
            'shipping_district' => 'TANAH ABANG',
            'shipping_subdistrict' => 'BENDUNGAN HILIR',
            'shipping_province' => 'DKI JAKARTA',
            'shipping_postal_code' => '10210',
            'destination_city_id' => self::DESTINATION['id'],
            'destination_city_name' => self::DESTINATION['label'],
            'courier' => 'jnt',
            'courier_service' => 'REG',
            'payment_method' => 'midtrans_auto',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('orders', [
            'shipping_city' => 'LUMAJANG',
            'shipping_district' => 'ROWOKANGKUNG',
            'shipping_subdistrict' => 'ROWOKANGKUNG',
            'shipping_province' => 'JAWA TIMUR',
            'shipping_postal_code' => '67359',
            'destination_city_name' => self::DESTINATION['label'],
            'courier' => 'jnt',
        ]);
    }

    public function test_checkout_rejects_a_destination_id_not_returned_for_the_selected_location(): void
    {
        $user = User::create([
            'name' => 'Test Buyer',
            'email' => 'buyer@example.test',
            'password' => 'password',
        ]);

        $this->mock(RajaOngkirService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('searchDestinations')
                ->once()
                ->with(self::DESTINATION['label'])
                ->andReturn([array_merge(self::DESTINATION, ['id' => 99999])]);
        });

        $response = $this->actingAs($user)->postJson(route('checkout.store'), [
            'fulfillment_method' => 'courier',
            'recipient_name' => 'Test Buyer',
            'recipient_phone' => '081234567890',
            'shipping_address' => 'Jalan Mawar No. 1',
            'destination_city_id' => self::DESTINATION['id'],
            'destination_city_name' => self::DESTINATION['label'],
            'courier' => 'jne',
            'courier_service' => 'REG',
            'payment_method' => 'midtrans_auto',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('message', 'Lokasi tujuan tidak valid. Silakan cari dan pilih lokasi kembali.');
        $this->assertDatabaseCount('orders', 0);
    }

    private function createUserWithCart(): User
    {
        $user = User::create([
            'name' => 'Test Buyer',
            'email' => 'buyer@example.test',
            'password' => 'password',
        ]);
        $bean = CoffeeBean::create([
            'name' => 'Test Coffee',
            'global_stock_kg' => 5,
            'price_250g' => 25000,
        ]);
        \App\Models\CartItem::create([
            'user_id' => $user->id,
            'product_type' => 'bean',
            'product_id' => $bean->id,
            'quantity' => 1,
        ]);

        return $user;
    }
}
