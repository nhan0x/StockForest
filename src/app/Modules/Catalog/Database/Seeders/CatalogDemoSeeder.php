<?php

namespace App\Modules\Catalog\Database\Seeders;

use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Infrastructure\Persistence\Product\ProductRecord;
use App\Support\DuLieuMau;
use Illuminate\Database\Seeder;

final class CatalogDemoSeeder extends Seeder
{
    public function run(): void
    {
        foreach (DuLieuMau::sanPham() as $key => $item) {
            ProductRecord::query()->updateOrCreate(
                ['key' => $key],
                [
                    'name' => $item['ten'],
                    'short_name' => $item['ngan'],
                    'barcode' => $item['barcode'],
                    'salework_code' => $item['ma_salework'],
                    'in_statistics' => $item['vao_thong_ke'],
                    'deduct_stock' => $item['tru_ton'],
                    'is_active' => true,
                ]
            );
        }

        app(ProductCatalog::class)->invalidateCache();
    }
}
