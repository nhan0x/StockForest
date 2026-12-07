<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lưu các dòng Excel Salework bị bỏ qua vì mã sản phẩm chưa ghép với danh mục. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ops_reconciliations') || Schema::hasColumn('ops_reconciliations', 'unmapped_lines')) {
            return;
        }

        Schema::table('ops_reconciliations', function (Blueprint $table): void {
            $table->json('unmapped_lines')->nullable()->after('excel_slips');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('ops_reconciliations', 'unmapped_lines')) {
            return;
        }

        Schema::table('ops_reconciliations', function (Blueprint $table): void {
            $table->dropColumn('unmapped_lines');
        });
    }
};
