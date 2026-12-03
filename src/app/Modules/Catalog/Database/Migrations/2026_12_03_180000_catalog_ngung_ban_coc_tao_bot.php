<?php

use App\Modules\Catalog\Contracts\ProductCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ngừng bán Cốc tạo bọt: ẩn khỏi danh mục, giữ bản ghi cho lịch sử cũ. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('catalog_products')) {
            return;
        }

        DB::table('catalog_products')->where('key', 'coc')->update(['is_active' => false, 'updated_at' => now()]);
        app(ProductCatalog::class)->invalidateCache();
    }

    public function down(): void
    {
        if (! Schema::hasTable('catalog_products')) {
            return;
        }

        DB::table('catalog_products')->where('key', 'coc')->update(['is_active' => true, 'updated_at' => now()]);
        app(ProductCatalog::class)->invalidateCache();
    }
};
