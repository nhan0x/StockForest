<?php

namespace App\Modules\Catalog\Database\Seeders;

use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Infrastructure\Persistence\Combo\ComboRecord;
use App\Modules\Catalog\Infrastructure\Persistence\GiftRule\GiftRuleRecord;
use App\Modules\Catalog\Infrastructure\Persistence\Product\ProductRecord;
use App\Support\DuLieuMau;
use Illuminate\Database\Seeder;

final class CatalogDemoSeeder extends Seeder
{
    public function run(): void
    {
        self::seedProductsIfMissing();
        self::seedCombosIfEmpty();
        self::seedGiftRulesIfEmpty();
    }

    /** Chỉ thêm sản phẩm chưa có, KHÔNG ghi đè các sản phẩm admin đã sửa. */
    public static function seedProductsIfMissing(): void
    {
        foreach (DuLieuMau::sanPhamMacDinh() as $key => $item) {
            ProductRecord::query()->firstOrCreate(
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

    /** Chỉ seed combo mặc định khi bảng đang trống. */
    public static function seedCombosIfEmpty(): void
    {
        if (ComboRecord::query()->exists()) {
            return;
        }

        foreach (DuLieuMau::comboMacDinh() as $index => $combo) {
            ComboRecord::query()->create([
                'code' => $combo['code'],
                'name' => $combo['name'],
                'components' => $combo['components'],
                'status' => $combo['status'],
                'note' => $combo['note'],
                'sort_order' => $index + 1,
                'is_active' => true,
            ]);
        }
    }

    /** Chỉ seed quy tắc quà tặng mặc định khi bảng đang trống. */
    public static function seedGiftRulesIfEmpty(): void
    {
        if (GiftRuleRecord::query()->exists()) {
            return;
        }

        foreach (DuLieuMau::chuongTrinhQuaMacDinh() as $index => $rule) {
            GiftRuleRecord::query()->create([
                'campaign_period' => $rule['giai_doan'],
                'main_product_key' => $rule['chinh'],
                'min_buy_qty' => $rule['so_luong_mua'],
                'gift_items' => $rule['qua_tang'],
                'sort_order' => $index + 1,
                'is_active' => true,
            ]);
        }
    }
}
