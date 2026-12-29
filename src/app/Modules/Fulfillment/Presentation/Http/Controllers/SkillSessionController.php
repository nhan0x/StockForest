<?php

namespace App\Modules\Fulfillment\Presentation\Http\Controllers;

use App\Models\OpsPrintDayState;
use App\Modules\Catalog\Infrastructure\Persistence\Combo\ComboRecord;
use App\Modules\Fulfillment\Application\PrintSession\SubmitPrintSessionCommand;
use App\Modules\SharedKernel\Application\Port\CommandBus;
use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;
use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Support\DuLieuMau;
use App\Support\Kho\KhoTam;
use App\Support\Kho\VanDonKho;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class SkillSessionController
{
    private const IDEMPOTENCY_TTL_SECONDS = 86400;

    /** Bản ghi ops_print_day_states của một ngày chưa có phiên nào. */
    private const NEW_DAY_STATE = [
        'current_session_no' => 1,
        'is_new_day_reset' => true,
        'draft_manual_entries' => [],
        'pending_extra_items' => [],
        'submitted_sessions' => [],
        'confirmed_export_slip' => null,
    ];

    private function authorizeRequest(Request $request): ?JsonResponse
    {
        $expectedToken = (string) config('sf.security.skill_api_token', '');
        $provided = (string) $request->bearerToken();

        if ($expectedToken === '' || ! hash_equals($expectedToken, $provided)) {
            return response()->json(['error' => 'unauthorized', 'message' => 'Invalid API token.'], 401);
        }

        return null;
    }

    /** Trả về danh mục sản phẩm, combo và quy tắc quà tặng đang áp dụng cho bot in đơn. */
    public function catalog(Request $request): JsonResponse
    {
        if (($denied = $this->authorizeRequest($request)) !== null) {
            return $denied;
        }

        $combos = Schema::hasTable('catalog_combos')
            ? ComboRecord::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->map(fn (ComboRecord $c): array => [
                'code' => (string) $c->code,
                'name' => (string) $c->name,
                'components' => is_array($c->components) ? $c->components : [],
                'status' => (string) $c->status,
            ])->values()->all()
            : [];

        return response()->json([
            'data' => [
                'products' => array_values(DuLieuMau::sanPham()),
                'combos' => $combos,
                'gift_rules' => DuLieuMau::chuongTrinhQua(),
            ],
        ]);
    }

    /** Nhận 1 phiên in đơn (sản phẩm + tùy chọn mã vận đơn) từ Bot Telegram / Skill. */
    public function store(Request $request, CommandBus $bus): JsonResponse
    {
        if (($denied = $this->authorizeRequest($request)) !== null) {
            return $denied;
        }

        $validated = $request->validate([
            'business_date' => ['required', 'date_format:Y-m-d'],
            'total_orders' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'actor_name' => ['sometimes', 'string', 'max:80'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.channel' => ['required', 'in:Shopee,TikTok,OffPlatform'],
            'lines.*.product_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,23}$/'],
            'lines.*.units' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.slip_code' => ['nullable', 'string', 'max:40'],
            'tracking_codes' => ['sometimes', 'array', 'max:2000'],
            'tracking_codes.*.code' => ['required_with:tracking_codes', 'string', 'max:40'],
            'tracking_codes.*.carrier' => ['required_with:tracking_codes', 'in:spx,jt,best,ghn,hoa-toc,hoa-toc-tiktok,ngoai-san'],
            'tracking_codes.*.channel' => ['sometimes', 'in:Shopee,TikTok,Ngoài sàn'],
            // Tùy chọn: mã đơn của từng mã vận đơn (hiện ở màn Vận đơn)
            'tracking_codes.*.order_code' => ['sometimes', 'nullable', 'string', 'max:60'],
        ]);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));
        $payloadHash = hash('sha256', (string) json_encode($validated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $cacheKey = $idempotencyKey !== '' ? 'sf:idempotency:skill:'.hash('sha256', $idempotencyKey) : null;

        if ($cacheKey !== null) {
            /** @var array{hash: string, data: array<string, mixed>}|null $existing */
            $existing = Cache::get($cacheKey);
            if ($existing !== null) {
                if ($existing['hash'] !== $payloadHash) {
                    return response()->json([
                        'error' => SharedError::IdempotencyConflict->value(),
                        'message' => 'Idempotency-Key đã được dùng cho một payload khác.',
                    ], 422);
                }

                return response()->json(['data' => $existing['data'], 'replayed' => true], 200);
            }
        }

        $actorName = trim((string) ($validated['actor_name'] ?? 'Bot In Đơn Telegram')) ?: 'Bot In Đơn Telegram';

        try {
            $draftData = $this->readOpenSessionDraft($validated['business_date']);
            $mergedLines = array_merge($validated['lines'], $draftData['lines']);
            $combinedOrders = (int) ($validated['total_orders'] ?? 0) + $draftData['orders'];

            $result = $bus->dispatch(new SubmitPrintSessionCommand(
                businessDate: BusinessDate::fromString($validated['business_date']),
                lines: $mergedLines,
                totalOrders: $combinedOrders,
                source: 'skill',
                actorName: $actorName,
            ));

            // Đồng bộ sang bảng ops_print_day_states để hiện ngay trên màn Phiên in đơn
            // (tự gộp luôn phần nhập tay / hàng ngoài file đang mở ở phiên hiện tại nếu có)
            $opsSync = $this->syncToPrintDayState(
                businessDate: $validated['business_date'],
                lines: $validated['lines'],
                totalOrders: (int) ($validated['total_orders'] ?? 0),
                actorName: $actorName,
            );

            // Lưu mã vận đơn (nếu bot gửi kèm) vào ops_warehouse_states để hiện ngay trên màn Vận đơn
            $trackingStats = ['added' => 0, 'skipped' => 0];
            if (! empty($validated['tracking_codes'])) {
                $trackingStats = $this->appendTrackings(
                    businessDate: $validated['business_date'],
                    items: $validated['tracking_codes'],
                    sessionLabel: 'Phiên '.$opsSync['session_no'],
                );
            }

            $enriched = $result + [
                'ops_session_no' => $opsSync['session_no'],
                'ops_session_code' => $opsSync['session_code'],
                'ops_total_units' => $opsSync['total_units'],
                'ops_merged_manual_units' => $opsSync['merged_manual_units'],
                'tracking_added' => $trackingStats['added'],
                'tracking_skipped' => $trackingStats['skipped'],
            ];

            if ($cacheKey !== null) {
                Cache::put($cacheKey, ['hash' => $payloadHash, 'data' => $enriched], self::IDEMPOTENCY_TTL_SECONDS);
            }

            return response()->json(['data' => $enriched], 201);
        } catch (DomainException $e) {
            return response()->json([
                'error' => $e->errorCode->value(),
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Nhận riêng danh sách mã vận đơn (dùng cho đơn hỏa tốc hoặc bổ sung vận đơn).
     *
     * Mã nào kèm `lines` (số SP của đơn đó) thì số đó được cộng vào cột HT của bảng THỐNG KÊ ngày đó,
     * chỉ khi mã vận đơn là mã mới: bot gửi lại cùng mã thì không cộng trùng.
     */
    public function storeTrackings(Request $request): JsonResponse
    {
        if (($denied = $this->authorizeRequest($request)) !== null) {
            return $denied;
        }

        $validated = $request->validate([
            'business_date' => ['required', 'date_format:Y-m-d'],
            'session_label' => ['sometimes', 'string', 'max:40'],
            'tracking_codes' => ['required', 'array', 'min:1', 'max:2000'],
            'tracking_codes.*.code' => ['required', 'string', 'max:40'],
            'tracking_codes.*.carrier' => ['required', 'in:spx,jt,best,ghn,hoa-toc,hoa-toc-tiktok,ngoai-san'],
            'tracking_codes.*.channel' => ['sometimes', 'in:Shopee,TikTok,Ngoài sàn'],
            'tracking_codes.*.order_code' => ['sometimes', 'nullable', 'string', 'max:60'],
            'tracking_codes.*.lines' => ['sometimes', 'array', 'max:50'],
            'tracking_codes.*.lines.*.product_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,23}$/'],
            'tracking_codes.*.lines.*.units' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $stats = DB::transaction(function () use ($validated): array {
            $stats = $this->appendTrackings(
                businessDate: $validated['business_date'],
                items: $validated['tracking_codes'],
                sessionLabel: (string) ($validated['session_label'] ?? 'Hỏa tốc'),
            );
            $hoaToc = $this->addToHoaTocColumn($validated['business_date'], $validated['tracking_codes'], $stats['added_codes']);

            return [
                'added' => $stats['added'],
                'skipped' => $stats['skipped'],
                'ht_units' => $hoaToc['units'],
                'ht_unknown_products' => $hoaToc['unknown'],
            ];
        });

        return response()->json(['data' => $stats], 201);
    }

    /**
     * Cộng số SP của các mã vận đơn vừa thêm vào cột HT (Shopee) hoặc HT TikTok của bảng THỐNG KÊ ngày `$businessDate`.
     *
     * @param  list<array{code: string, carrier?: string, channel?: string, lines?: list<array{product_key: string, units: int}>}>  $items
     * @param  list<string>  $addedCodes  mã vận đơn mới thêm ở lần gửi này
     * @return array{units: int, unknown: array<string, int>}
     */
    private function addToHoaTocColumn(string $businessDate, array $items, array $addedCodes): array
    {
        $chuaCong = array_flip($addedCodes);
        $sanPham = DuLieuMau::sanPham();
        $cong = [];
        $unknown = [];
        $tongCong = 0;

        foreach ($items as $item) {
            $ma = Str::upper(trim((string) $item['code']));
            if (! isset($chuaCong[$ma])) {
                continue;
            }
            unset($chuaCong[$ma]);

            $isTiktok = ($item['carrier'] ?? '') === 'hoa-toc-tiktok'
                || Str::lower((string) ($item['channel'] ?? '')) === 'tiktok';
            $cotKey = $isTiktok ? 'ht_tiktok' : 'ht';

            foreach ($item['lines'] ?? [] as $line) {
                $pk = (string) $line['product_key'];
                $units = (int) $line['units'];
                if (! isset($sanPham[$pk])) {
                    $unknown[$pk] = ($unknown[$pk] ?? 0) + $units;

                    continue;
                }
                $cong[$pk][$cotKey] = ($cong[$pk][$cotKey] ?? 0) + $units;
                $tongCong += $units;
            }
        }

        if ($cong === [] || ! Schema::hasTable('ops_print_day_states')) {
            return ['units' => 0, 'unknown' => $unknown];
        }

        OpsPrintDayState::query()->firstOrCreate(['business_date' => $businessDate], self::NEW_DAY_STATE);
        $state = OpsPrintDayState::query()->where('business_date', $businessDate)->lockForUpdate()->firstOrFail();
        $cot = is_array($state->sheet_extra_columns) ? $state->sheet_extra_columns : [];

        foreach ($cong as $pk => $byCol) {
            foreach ($byCol as $cotKey => $units) {
                $cot[$pk][$cotKey] = (int) ($cot[$pk][$cotKey] ?? 0) + $units;
            }
        }

        $state->update(['sheet_extra_columns' => $cot]);

        return ['units' => $tongCong, 'unknown' => $unknown];
    }

    /**
     * Đọc các dòng nhập tay đang mở (chưa nộp) của ngày làm việc hiện tại để gộp cùng phiên bot gửi.
     *
     * @return array{lines: list<array{channel: string, product_key: string, units: int}>, orders: int}
     */
    private function readOpenSessionDraft(string $businessDate): array
    {
        if (! Schema::hasTable('ops_print_day_states')) {
            return ['lines' => [], 'orders' => 0];
        }

        $state = OpsPrintDayState::query()->where('business_date', $businessDate)->first();
        if ($state === null) {
            return ['lines' => [], 'orders' => 0];
        }

        return $this->extractDraftManualLines(
            is_array($state->draft_manual_entries) ? $state->draft_manual_entries : []
        );
    }

    /**
     * @param  array<string, mixed>  $nhapTay
     * @return array{lines: list<array{channel: string, product_key: string, units: int}>, orders: int}
     */
    private function extractDraftManualLines(array $nhapTay): array
    {
        $lines = [];
        $orders = 0;

        foreach (['Shopee', 'TikTok'] as $kenh) {
            if (! isset($nhapTay[$kenh]) || ! is_array($nhapTay[$kenh])) {
                continue;
            }
            $dong = is_array($nhapTay[$kenh]['dong'] ?? null) ? $nhapTay[$kenh]['dong'] : [];
            $hasItems = false;
            foreach ($dong as $pk => $sl) {
                $units = (int) $sl;
                if ($units <= 0) {
                    continue;
                }
                $hasItems = true;
                $lines[] = [
                    'channel' => $kenh,
                    'product_key' => (string) $pk,
                    'units' => $units,
                ];
            }
            if ($hasItems) {
                $orders += max(0, (int) ($nhapTay[$kenh]['so_don'] ?? 0));
            }
        }

        return ['lines' => $lines, 'orders' => $orders];
    }

    /**
     * @param  list<array{channel: string, product_key: string, units: int, slip_code?: ?string}>  $lines
     * @return array{session_no: int, session_code: string, total_units: int, merged_manual_units: int}
     */
    private function syncToPrintDayState(string $businessDate, array $lines, int $totalOrders, string $actorName): array
    {
        if (! Schema::hasTable('ops_print_day_states')) {
            return ['session_no' => 1, 'session_code' => '', 'total_units' => 0, 'merged_manual_units' => 0];
        }

        $state = OpsPrintDayState::query()->firstOrCreate(['business_date' => $businessDate], self::NEW_DAY_STATE);

        $soPhien = max(1, (int) $state->current_session_no);
        $ngayDm = Carbon::parse($businessDate)->format('dm');
        $maPhien = "{$ngayDm}-P{$soPhien}";
        $luc = Carbon::now('Asia/Ho_Chi_Minh')->format('d/m H:i');

        $draftManual = $this->extractDraftManualLines(
            is_array($state->draft_manual_entries) ? $state->draft_manual_entries : []
        );
        $pendingExtra = is_array($state->pending_extra_items) ? array_values($state->pending_extra_items) : [];
        $mergedManualUnits = array_sum(array_column($draftManual['lines'], 'units'));
        $tongDon = $totalOrders + $draftManual['orders'];
        $allLines = array_merge($lines, $draftManual['lines']);

        $theoSp = [];
        foreach (array_keys(DuLieuMau::sanPham()) as $k) {
            $theoSp[$k] = ['Shopee' => 0, 'TikTok' => 0];
        }

        $byChannel = ['Shopee' => [], 'TikTok' => []];
        foreach ($allLines as $line) {
            $kenh = $line['channel'] === 'Shopee' ? 'Shopee' : 'TikTok';
            $pk = (string) $line['product_key'];
            $units = (int) $line['units'];
            if ($units <= 0) {
                continue;
            }
            if (! isset($theoSp[$pk])) {
                $theoSp[$pk] = ['Shopee' => 0, 'TikTok' => 0];
            }
            $theoSp[$pk][$kenh] += $units;
            $byChannel[$kenh][$pk] = ($byChannel[$kenh][$pk] ?? 0) + $units;
        }

        $dongPhieu = [];
        $phieu = [];
        foreach (['Shopee', 'TikTok'] as $kenh) {
            if ($byChannel[$kenh] === []) {
                continue;
            }
            $ma = $maPhien.'-'.strtoupper($kenh);
            $dongPhieu[$ma] = $byChannel[$kenh];
            $phieu[$ma] = [
                'ma' => $ma,
                'ma_phien' => $maPhien,
                'kenh' => $kenh,
                'gio' => $luc,
                'so_don' => $tongDon,
                'so_sp' => array_sum($byChannel[$kenh]),
                'phien' => "Phiên {$soPhien}",
                'trang_thai' => 'Đã nộp',
            ];
        }

        $soSp = array_sum(array_map('array_sum', $dongPhieu));

        $nguon = $mergedManualUnits > 0 ? 'Bot Telegram + Ghi tay' : 'Bot Telegram';
        $trangThaiQua = $pendingExtra !== [] ? 'da_bo_sung' : 'du_qua';

        $lichSu = is_array($state->submitted_sessions) ? $state->submitted_sessions : [];
        $lichSu[] = [
            'so_phien' => $soPhien,
            'ma_phien' => $maPhien,
            'nguoi_nop' => $actorName,
            'luc_nop' => $luc,
            'nguon' => $nguon,
            'so_don' => $tongDon,
            'so_sp' => $soSp,
            'phieu' => $phieu,
            'dong_phieu' => $dongPhieu,
            'theo_san_pham' => $theoSp,
            'kiem_tra_qua' => [
                'trang_thai' => $trangThaiQua,
                'bo_sung' => $pendingExtra,
            ],
        ];

        $state->update([
            'submitted_sessions' => $lichSu,
            'current_session_no' => $soPhien + 1,
            'draft_manual_entries' => [],
            'pending_extra_items' => [],
        ]);

        return [
            'session_no' => $soPhien,
            'session_code' => $maPhien,
            'total_units' => $soSp,
            'merged_manual_units' => $mergedManualUnits,
        ];
    }

    /**
     * @param  list<array{code: string, carrier: string, channel?: string, order_code?: ?string}>  $items
     * @return array{added: int, skipped: int, added_codes: list<string>}
     */
    private function appendTrackings(string $businessDate, array $items, string $sessionLabel): array
    {
        $luc = $businessDate.' '.Carbon::now('Asia/Ho_Chi_Minh')->format('H:i');

        // Ghi có khoá dòng kho: nhân viên đang bắn hàng hoàn cùng lúc thì không ai ghi đè mất trạng thái mã của ai.
        [$added, $skipped, $addedCodes] = KhoTam::capNhat(function (array &$kho) use ($items, $luc, $businessDate, $sessionLabel): array {
            $vanDon = is_array($kho['van_don'] ?? null) ? $kho['van_don'] : [];
            $added = 0;
            $skipped = 0;
            $addedCodes = [];

            foreach ($items as $item) {
                $ma = Str::upper(trim((string) $item['code']));
                if ($ma === '') {
                    continue;
                }
                if (isset($vanDon[$ma])) {
                    $skipped++;

                    continue;
                }
                $carrier = (string) $item['carrier'];
                $kenh = (string) ($item['channel'] ?? match ($carrier) {
                    'spx', 'hoa-toc' => 'Shopee',
                    'ngoai-san' => 'Ngoài sàn',
                    default => 'TikTok',
                });

                $vanDon[$ma] = [
                    'ma' => $ma,
                    'ngay' => $businessDate,
                    'don_vi' => VanDonKho::donViMaBot($ma, $carrier, $sessionLabel),
                    'kenh' => $kenh,
                    'phien' => $sessionLabel,
                    'nguon' => 'skill',
                    'them_luc' => $luc,
                    'nguoi' => 'bot',
                    'trang_thai' => VanDonKho::DA_IN,
                ];
                if (! empty($item['order_code'])) {
                    $vanDon[$ma]['ma_don'] = trim((string) $item['order_code']);
                }
                $added++;
                $addedCodes[] = $ma;
            }

            if ($added > 0) {
                $kho['van_don'] = $vanDon;
            }

            return [$added, $skipped, $addedCodes];
        });

        return ['added' => $added, 'skipped' => $skipped, 'added_codes' => $addedCodes];
    }
}
