<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('outlet_id', 255)->nullable()->change();
            $table->foreignUuid('division_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('employees')->whereNull('outlet_id')->orWhereNull('division_id')->exists()) {
            throw new RuntimeException('Cannot roll back unassigned employee support while employees have no outlet or division.');
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->string('outlet_id', 255)->nullable(false)->change();
            $table->foreignUuid('division_id')->nullable(false)->change();
        });
    }
};
