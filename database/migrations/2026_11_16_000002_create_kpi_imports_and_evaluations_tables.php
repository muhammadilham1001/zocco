<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpi_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('outlet_id', 255);
            $table->foreign('outlet_id')->references('id')->on('outlets')->cascadeOnDelete();
            $table->string('evaluation_type', 16);
            $table->foreignUuid('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('original_name');
            $table->char('file_hash', 64);
            $table->unsignedInteger('rows_imported')->default(0);
            $table->timestamps();
            $table->unique(['outlet_id', 'evaluation_type']);
        });

        Schema::create('kpi_evaluations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('kpi_import_id')->constrained('kpi_imports')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('score');
            $table->unsignedTinyInteger('max_score');
            $table->dateTime('submitted_at');
            $table->json('answers');
            $table->unsignedInteger('source_row');
            $table->timestamps();
            $table->unique(['kpi_import_id', 'source_row']);
            $table->index(['employee_id', 'period_year', 'period_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_evaluations');
        Schema::dropIfExists('kpi_imports');
    }
};
