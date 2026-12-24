<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warning_letters', function (Blueprint $table) {
            $table->string('reason_type', 32)->default('manual');
            $table->string('source', 24)->default('manual');
            $table->string('signed_form_path')->nullable();
        });

        DB::table('warning_letters')
            ->whereIn('level', [1, 2])
            ->orderBy('id')
            ->chunk(100, function ($warnings) {
                foreach ($warnings as $warning) {
                    $expiresAt = Carbon::parse($warning->issued_at)->addMonthNoOverflow()->subDay()->toDateString();
                    DB::table('warning_letters')->where('id', $warning->id)->update([
                        'expires_at' => $expiresAt,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('warning_letters', function (Blueprint $table) {
            $table->dropColumn(['reason_type', 'source', 'signed_form_path']);
        });
    }
};
