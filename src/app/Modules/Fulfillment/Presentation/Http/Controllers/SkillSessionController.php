<?php

namespace App\Modules\Fulfillment\Presentation\Http\Controllers;

use App\Filament\Pages\PhienInDon;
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
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class SkillSessionController
{
    private const IDEMPOTENCY_TTL_SECONDS = 86400;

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
            'tracking_codes.*.carrier' => ['required_with:tracking_codes', 'in:spx,jt,best,ghn,hoa-toc,ngoai-san'],
            'tracking_codes.*.channel' => ['sometimes', 'in:Shopee,TikTok,Ngoài sàn'],
            // Tùy chọn: mã đơn + sản phẩm của từng đơn để web lọc ra đơn nghi thiếu quà
            'tracking_codes.*.order_code' => ['sometimes', 'nullable', 'string', 'max:60'],
            'tracking_codes.*.items' => ['sometimes', 'array', 'max:50'],
            'tracking_codes.*.items.*.product_key' => ['required_with:tracking_codes.*.items', 'string', 'regex:/^[a-z][a-z0-9_]{0,23}$/'],
            'tracking_codes.*.items.*.units' => ['required_with:tracking_codes.*.items', 'integer', 'min:1', 'max:10000'],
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
            $result = $bus->dispatch(new SubmitPrintSessionCommand(
                businessDate: BusinessDate::fromString($validated['business_date']),
                lines: $validated['lines'],
                totalOrders: (int) ($validated['total_orders'] ?? 0),
                source: 'skill',
                actorName: $actorName,
            ));

            // Đồng bộ sang bảng ops_print_day_states để hiện ngay trên màn Phiên in đơn
            $opsSync = $this->syncToPrintDayState(
                businessDate: $validated['business_date'],
                lines: $validated['lines'],
                totalOrders: (int) ($validated['total_orders'] ?? 0),
                actorName: $actorName,
                donNghiThieu: PhienInDon::donNghiThieuQua($validated['tracking_codes'] ?? []),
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
                'gift_warnings' => $opsSync['gift_warnings'],
                'gift_missing_orders' => $opsSync['gift_missing_orders'],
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

    /** Nhận riêng danh sách mã vận đơn (dùng cho đơn hỏa tốc hoặc bổ sung vận đơn). */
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
            'tracking_codes.*.carrier' => ['required', 'in:spx,jt,best,ghn,hoa-toc,ngoai-san'],
            'tracking_codes.*.channel' => ['sometimes', 'in:Shopee,TikTok,Ngoài sàn'],
        ]);

        $stats = $this->appendTrackings(
            businessDate: $validated['business_date'],
            items: $validated['tracking_codes'],
            sessionLabel: (string) ($validated['session_label'] ?? 'Hỏa tốc'),
        );

        return response()->json(['data' => $stats], 201);
    }

    /**
     * @param  list<array{channel: string, product_key: string, units: int, slip_code?: ?string}>  $lines
     * @param  list<array<string, mixed>>  $donNghiThieu
     * @return array{session_no: int, session_code: string, total_units: int, gift_warnings: list<array<string, mixed>>, gift_missing_orders: list<array<string, mixed>>}
     */
    private function syncToPrintDayState(string $businessDate, array $lines, int $totalOrders, string $actorName, array $donNghiThieu = []): array
    {
        if (! Schema::hasTable('ops_print_day_states')) {
            return ['session_no' => 1, 'session_code' => '', 'total_units' => 0, 'gift_warnings' => [], 'gift_missing_orders' => $donNghiThieu];
        }

        $state = OpsPrintDayState::query()->firstOrCreate(
            ['business_date' => $businessDate],
            [
                'current_session_no' => 1,
                'is_new_day_reset' => true,
                'draft_manual_entries' => [],
                'pending_extra_items' => [],
                'submitted_sessions' => [],
                'confirmed_export_slip' => null,
            ],
        );

        $soPhien = max(1, (int) $state->current_session_no);
        $ngayDm = Carbon::parse($businessDate)->format('dm');
        $maPhien = "{$ngayDm}-P{$soPhien}";
        $luc = Carbon::now('Asia/Ho_Chi_Minh')->format('d/m H:i');

        $theoSp = [];
        foreach (array_keys(DuLieuMau::sanPham()) as $k) {
            $theoSp[$k] = ['Shopee' => 0, 'TikTok' => 0];
        }

        $byChannel = ['Shopee' => [], 'TikTok' => []];
        foreach ($lines as $line) {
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
                'so_don' => $totalOrders,
                'so_sp' => array_sum($byChannel[$kenh]),
                'phien' => "Phiên {$soPhien}",
                'trang_thai' => 'Đã nộp',
            ];
        }

        $soSp = array_sum(array_map('array_sum', $dongPhieu));
        $canhBao = PhienInDon::tinhCanhBaoQua($theoSp, []);

        $lichSu = is_array($state->submitted_sessions) ? $state->submitted_sessions : [];
        $lichSu[] = [
            'so_phien' => $soPhien,
            'ma_phien' => $maPhien,
            'nguoi_nop' => $actorName,
            'luc_nop' => $luc,
            'nguon' => 'Bot Telegram',
            'so_don' => $totalOrders,
            'so_sp' => $soSp,
            'phieu' => $phieu,
            'dong_phieu' => $dongPhieu,
            'theo_san_pham' => $theoSp,
            'kiem_tra_qua' => [
                'trang_thai' => $canhBao === [] && $donNghiThieu === [] ? 'du_qua' : 'cho_kiem_tra',
                'canh_bao' => $canhBao,
                'don_nghi_thieu' => $donNghiThieu,
                'ghi_chu' => '',
                'bo_sung' => [],
            ],
        ];

        $state->update([
            'submitted_sessions' => $lichSu,
            'current_session_no' => $soPhien + 1,
        ]);

        return [
            'session_no' => $soPhien,
            'session_code' => $maPhien,
            'total_units' => $soSp,
            'gift_warnings' => $canhBao,
            'gift_missing_orders' => $donNghiThieu,
        ];
    }

    /**
     * @param  list<array{code: string, carrier: string, channel?: string, order_code?: ?string}>  $items
     * @return array{added: int, skipped: int}
     */
    private function appendTrackings(string $businessDate, array $items, string $sessionLabel): array
    {
        $vanDon = KhoTam::lay('van_don', []);
        if (! is_array($vanDon)) {
            $vanDon = [];
        }

        $luc = $businessDate.' '.Carbon::now('Asia/Ho_Chi_Minh')->format('H:i');
        $added = 0;
        $skipped = 0;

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
                'don_vi' => $carrier,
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
        }

        if ($added > 0) {
            KhoTam::dat('van_don', $vanDon);
        }

        return ['added' => $added, 'skipped' => $skipped];
    }
}
