<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lịch sử các tab "Nhập" và "XUẤT" của sheet QUẢN KHO, chép nguyên để tra cứu trên web.
 * Chỉ để xem: tồn kho tính từ số ban đầu (ops_stock_openings), không cộng lại các dòng này.
 * Mỗi lần nhập sheet thay toàn bộ bảng bằng bản mới nhất.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ops_stock_sheet_rows', function (Blueprint $table): void {
            $table->id();
            $table->string('direction', 8);
            $table->string('business_date', 10)->index();
            $table->string('occurred_at', 19);
            $table->string('barcode', 40)->nullable();
            $table->string('product_key', 24)->nullable()->index();
            $table->string('product_name', 160);
            $table->integer('quantity');
            $table->string('note', 255)->nullable();
            $table->unsignedInteger('sheet_row');
            $table->timestamps();

            $table->index(['direction', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_stock_sheet_rows');
    }
};
