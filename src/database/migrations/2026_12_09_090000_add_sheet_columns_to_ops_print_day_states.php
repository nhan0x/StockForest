<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_print_day_states', function (Blueprint $table): void {
            // Các cột nhập tay cả ngày của bảng THỐNG KÊ (Thiếu, Tiktok, NS, HT): {product_key: {thieu, tiktok, ns, ht}}
            $table->json('sheet_extra_columns')->nullable()->after('submitted_sessions');
            // Bảng note thiếu quà do nhân viên ghi khi kiểm đơn (chỉ là ghi chú, không trừ tồn)
            $table->json('gift_shortage_notes')->nullable()->after('sheet_extra_columns');
        });
    }

    public function down(): void
    {
        Schema::table('ops_print_day_states', function (Blueprint $table): void {
            $table->dropColumn(['sheet_extra_columns', 'gift_shortage_notes']);
        });
    }
};
