<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('briefing_checklist_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('briefing_id')->constrained('briefing_points')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->text('item_text');
            $table->boolean('is_completed')->default(false);
            $table->text('progress_note')->nullable();
            $table->timestamps();
            $table->index(['briefing_id', 'sort_order']);
        });

        DB::table('briefing_points')->orderBy('id')->chunk(100, function ($briefings) {
            foreach ($briefings as $briefing) {
                DB::table('briefing_checklist_items')->insert([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'briefing_id' => $briefing->id,
                    'sort_order' => 1,
                    'item_text' => $briefing->point_brief,
                    'is_completed' => false,
                    'progress_note' => $briefing->leader_progress,
                    'created_at' => $briefing->created_at,
                    'updated_at' => $briefing->updated_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('briefing_checklist_items');
    }
};
