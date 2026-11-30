<?php

namespace App\Modules\Catalog\Infrastructure\Contract;

use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Contracts\ProductDto;
use App\Modules\Catalog\Infrastructure\Persistence\Product\ProductRecord;
use App\Modules\SharedKernel\Application\Port\CacheStore;

/**
 * Đọc danh mục sản phẩm qua Redis cache (namespace 'catalog'), tự vô hiệu hoá khi cập nhật.
 * Chỉ lưu mảng thuần (primitive array) vào Redis để tương thích an toàn với Laravel 13 `serializable_classes = false`.
 */
final class CachedProductCatalog implements ProductCatalog
{
    private const NS = 'catalog';

    public function __construct(private readonly CacheStore $cache) {}

    public function allActive(): array
    {
        /** @var array<string, array{key: string, name: string, short_name: string, barcode: ?string, salework_code: ?string, in_statistics: bool, deduct_stock: bool, is_active: bool}> $raw */
        $raw = $this->cache->remember(self::NS, 'products:active', static function (): array {
            $rows = ProductRecord::query()->where('is_active', true)->orderBy('key')->get();
            $out = [];
            foreach ($rows as $row) {
                $out[$row->key] = [
                    'key' => (string) $row->key,
                    'name' => (string) $row->name,
                    'short_name' => (string) $row->short_name,
                    'barcode' => $row->barcode !== null ? (string) $row->barcode : null,
                    'salework_code' => $row->salework_code !== null ? (string) $row->salework_code : null,
                    'in_statistics' => (bool) $row->in_statistics,
                    'deduct_stock' => (bool) $row->deduct_stock,
                    'is_active' => (bool) $row->is_active,
                ];
            }

            return $out;
        });

        $dtos = [];
        foreach ($raw as $key => $row) {
            $dtos[$key] = new ProductDto(
                key: $row['key'],
                name: $row['name'],
                shortName: $row['short_name'],
                barcode: $row['barcode'],
                saleworkCode: $row['salework_code'],
                inStatistics: $row['in_statistics'],
                deductStock: $row['deduct_stock'],
                isActive: $row['is_active'],
            );
        }

        return $dtos;
    }

    public function findByKey(string $key): ?ProductDto
    {
        return $this->allActive()[$key] ?? null;
    }

    public function findBySaleworkCode(string $saleworkCode): ?ProductDto
    {
        foreach ($this->allActive() as $dto) {
            if ($dto->saleworkCode === $saleworkCode) {
                return $dto;
            }
        }

        return null;
    }

    public function invalidateCache(): void
    {
        $this->cache->invalidateNamespace(self::NS);
    }
}
