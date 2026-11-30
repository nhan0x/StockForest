<?php

namespace App\Modules\Ledger\Infrastructure\Contract;

use App\Modules\Ledger\Contracts\StockQuery;
use App\Modules\SharedKernel\Application\Port\CacheStore;
use Illuminate\Support\Facades\DB;

/**
 * Tồn kho suy diễn từ mốc + tổng dòng sổ (ADR-0004: không lưu bảng số dư),
 * cache trên Redis dưới namespace 'ledger' và tự vô hiệu hoá mỗi lần LedgerWriter ghi.
 */
final class CachedStockQuery implements StockQuery
{
    public function __construct(private readonly CacheStore $cache) {}

    public function currentStockAll(): array
    {
        /** @var array<string, int> */
        return $this->cache->remember(LedgerWriter::CACHE_NS, 'stock:current:all', function (): array {
            $stock = [];

            $latestBaselineId = DB::table('ledger_baselines')
                ->orderByDesc('business_date')
                ->orderByDesc('established_at')
                ->value('id');

            if ($latestBaselineId !== null) {
                $baselineLines = DB::table('ledger_baseline_lines')
                    ->where('baseline_id', $latestBaselineId)
                    ->get();
                foreach ($baselineLines as $line) {
                    $stock[$line->product_key] = (int) $line->units;
                }
            }

            $deltas = DB::table('ledger_entries')
                ->selectRaw('product_key, SUM(signed_units) as total')
                ->where('is_history', false)
                ->where('entry_type', '!=', 'area_transfer')
                ->groupBy('product_key')
                ->get();

            foreach ($deltas as $row) {
                $stock[$row->product_key] = ($stock[$row->product_key] ?? 0) + (int) $row->total;
            }

            return $stock;
        });
    }

    public function currentStock(string $productKey): int
    {
        return $this->currentStockAll()[$productKey] ?? 0;
    }

    public function invalidateCache(): void
    {
        $this->cache->invalidateNamespace(LedgerWriter::CACHE_NS);
    }
}
