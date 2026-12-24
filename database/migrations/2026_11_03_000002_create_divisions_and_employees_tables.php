<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('divisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('outlet_id', 255);
            $table->foreign('outlet_id')->references('id')->on('outlets')->restrictOnDelete();
            $table->foreignUuid('division_id')->constrained()->restrictOnDelete();
            $table->string('employee_number', 64)->nullable()->unique();
            $table->string('fingerprint_id', 64)->nullable()->unique();
            $table->string('full_name');
            $table->string('position')->nullable();
            $table->string('employment_status', 32)->default('training')->index();
            $table->date('hired_at')->nullable();
            $table->date('training_ends_at')->nullable();
            $table->date('contract_starts_at')->nullable();
            $table->date('contract_ends_at')->nullable();
            $table->date('resigned_at')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number', 64)->nullable();
            $table->string('bank_account_holder')->nullable();
            $table->unsignedBigInteger('daily_base_salary')->default(0);
            $table->timestamps();
            $table->index(['outlet_id', 'division_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
        Schema::dropIfExists('divisions');
    }
};
