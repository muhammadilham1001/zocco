<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GuestReservationSchemaTest extends TestCase
{
    public function test_reservation_user_reference_can_be_null_for_guest_bookings(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
        });
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
        });

        $migration = require database_path('migrations/2026_10_26_000001_make_reservation_user_nullable.php');
        $migration->up();

        DB::table('reservations')->insert(['user_id' => null]);

        $userColumn = collect(Schema::getColumns('reservations'))
            ->firstWhere('name', 'user_id');

        $this->assertTrue($userColumn['nullable']);
        $this->assertDatabaseHas('reservations', ['user_id' => null]);
    }
}
