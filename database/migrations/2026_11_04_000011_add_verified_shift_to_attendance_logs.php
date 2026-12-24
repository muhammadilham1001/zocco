<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->string('verified_shift_code', 24)->nullable()->after('work_date');
            $table->foreignUuid('verified_shift_by')->nullable()->after('verified_shift_code')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_shift_at')->nullable()->after('verified_shift_by');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_shift_by');
            $table->dropColumn(['verified_shift_code', 'verified_shift_at']);
        });
    }
};
