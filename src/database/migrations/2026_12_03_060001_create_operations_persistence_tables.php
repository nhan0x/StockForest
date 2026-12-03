<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ops_print_day_states', function (Blueprint $table): void {
            $table->id();
            $table->string('business_date', 10)->unique();
            $table->unsignedInteger('current_session_no')->default(1);
            $table->boolean('is_new_day_reset')->default(false);
            $table->json('draft_manual_entries')->nullable();
            $table->json('pending_extra_items')->nullable();
            $table->json('submitted_sessions')->nullable();
            $table->json('confirmed_export_slip')->nullable();
            $table->timestamps();
        });

        Schema::create('ops_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->string('business_date', 20)->unique();
            $table->string('file_name', 255);
            $table->string('uploaded_at_label', 40)->nullable();
            $table->json('excel_slips');
            $table->json('discrepancy_reasons')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by', 80)->nullable();
            $table->timestamps();
        });

        Schema::create('ops_warehouse_states', function (Blueprint $table): void {
            $table->string('state_key', 40)->primary();
            $table->unsignedInteger('version')->default(2);
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_warehouse_states');
        Schema::dropIfExists('ops_reconciliations');
        Schema::dropIfExists('ops_print_day_states');
    }
};
