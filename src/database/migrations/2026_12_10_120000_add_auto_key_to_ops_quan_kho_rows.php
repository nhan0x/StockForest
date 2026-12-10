<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dòng XUẤT tự lấy từ Phiên in đơn sửa được số trên web: số sửa tay lưu thành một dòng có auto_key = "ngày:sản phẩm",
 * thay cho TỔNG của Phiên in đơn ngày đó. Xoá dòng này thì lấy lại TỔNG.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_quan_kho_rows', function (Blueprint $table): void {
            $table->string('auto_key', 120)->nullable()->unique()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('ops_quan_kho_rows', function (Blueprint $table): void {
            $table->dropUnique(['auto_key']);
            $table->dropColumn('auto_key');
        });
    }
};
