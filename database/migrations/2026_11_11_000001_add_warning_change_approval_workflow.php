<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warning_letters', function (Blueprint $table) {
            $table->foreignUuid('created_by')->nullable()->after('issued_by')->constrained('users')->nullOnDelete();
            $table->string('termination_previous_status', 32)->nullable();
            $table->date('termination_previous_resigned_at')->nullable();
            $table->string('termination_previous_user_role', 32)->nullable();
            $table->boolean('termination_previous_user_active')->nullable();
        });

        Schema::create('warning_letter_change_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('warning_letter_id')->constrained('warning_letters')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('request_type', 16);
            $table->string('reason_type', 32)->nullable();
            $table->text('reason')->nullable();
            $table->date('issued_at')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['warning_letter_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warning_letter_change_requests');

        Schema::table('warning_letters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn([
                'termination_previous_status',
                'termination_previous_resigned_at',
                'termination_previous_user_role',
                'termination_previous_user_active',
            ]);
        });
    }
};
