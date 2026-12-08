<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nhập · Xuất · Tồn thay cho các tab "Nhập", "XUẤT", "Master" của sheet QUẢN KHO.
 * - ops_stock_movements: phiếu ghi tay (nhập hàng mới về / bom·huỷ·hoàn, xuất khác). Xuất theo đơn lấy từ Phiên in đơn, không lưu ở đây.
 * - ops_stock_openings: số ban đầu của từng sản phẩm, tính từ đầu một ngày.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ops_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->string('business_date', 10)->index();
            $table->string('direction', 8);
            $table->string('kind', 24);
            $table->string('product_key', 24)->index();
            $table->unsignedInteger('quantity');
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->string('created_by', 120);
            $table->timestamp('deleted_at')->nullable();
            $table->string('deleted_by', 120)->nullable();
            $table->string('delete_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['direction', 'business_date']);
        });

        Schema::create('ops_stock_openings', function (Blueprint $table): void {
            $table->string('product_key', 24)->primary();
            $table->integer('quantity');
            $table->string('as_of_date', 10);
            $table->string('set_by', 120);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_stock_openings');
        Schema::dropIfExists('ops_stock_movements');
    }
};
