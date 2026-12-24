<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('payrolls')
            ->where('status', 'held')
            ->update([
                'status' => 'draft',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // The previous status cannot be distinguished from other held payrolls.
    }
};
