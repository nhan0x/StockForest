<?php

namespace App\Support;

use App\Modules\Catalog\Infrastructure\Persistence\GiftRule\GiftRuleRecord;
use App\Modules\Catalog\Infrastructure\Persistence\Product\ProductRecord;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Dữ liệu danh mục & quy tắc quà tặng đọc từ PostgreSQL (có fallback mặc định khi chưa seed/test thuần).
 * Các phần nghiệp vụ khác đang được chuyển dần từ dữ liệu mẫu sang DB thật.
 */
class DuLieuMau
{
    /** Danh mục sản phẩm khởi tạo ban đầu để seed DB. */
    public static function sanPhamMacDinh(): array
    {
        $rows = [
            'gy' => ['Gội Yoneya', 'GY', '4528428302217', null, true, true],
            'xy' => ['Xả Yoneya', 'XY', '4528428302224', null, true, true],
            'ku' => ['Kem ủ Yoneya', 'KU', '4580133872935', 'YONEYA_HAIR_MASK', true, true],
            'oil' => ['Dầu dưỡng Yoneya', 'OIL', '4528428302231', 'YONEYA_OIL', true, true],
            'u50' => ['Ủ 50ml', 'U50', '8938557311183', 'FOREST_HAIR_50ML', true, true],
            'u30' => ['Ủ 30ml', 'U30', '8938557311190', 'FOREST_HAIR_30ML', true, true],
            'u10' => ['Ủ 10ml', 'U10', '8938557311206', 'FOREST_HAIR_10ML', true, true],
            'x120' => ['Xịt 120ml', 'X120', '8938553381029', 'XIT_FORESTHAIR_120ML', true, true],
            'x40' => ['Xịt 40ml', 'X40', '8938553381019', 'XIT_FORESTHAIR_40ML', true, true],
            'g330' => ['Gội FH 330ml', 'G330', '8938553381081', 'DAU_GOI_FOREST_HAIR_330ML', true, true],
            'x330' => ['Xả FH 330ml', 'X330', '8938553381098', null, true, true],
            'g100' => ['Gội FH 100ml', 'G100', '123456789123', 'DAU_GOI_FOREST_HAIR_100ML', true, true],
            'x100' => ['Xả FH 100ml', 'X100', '123456789128', 'DAU_XA_FOREST_HAIR_100ML', true, true],
            'mineoki' => ['Mineoki', 'MNK', '8938557311015', null, true, true],
            'coc' => ['Cốc tạo bọt', 'CỐC', '1231231522', null, false, true],
        ];

        return collect($rows)->map(fn (array $r, string $k): array => [
            'khoa' => $k, 'ten' => $r[0], 'ngan' => $r[1], 'barcode' => $r[2],
            'ma_salework' => $r[3], 'vao_thong_ke' => $r[4], 'tru_ton' => $r[5],
        ])->all();
    }

    /** Combo khởi tạo ban đầu để seed DB. */
    public static function comboMacDinh(): array
    {
        return [
            [
                'code' => 'goi-xa',
                'name' => 'Cặp gội xả',
                'components' => [
                    ['product_key' => 'gy', 'quantity' => 1],
                    ['product_key' => 'xy', 'quantity' => 1],
                ],
                'status' => 'Cần xác nhận',
                'note' => 'Cách tách đang dùng khi cộng phiếu kiểm 25/11',
            ],
            [
                'code' => 'xa-oil',
                'name' => 'Xả + Oil',
                'components' => [
                    ['product_key' => 'xy', 'quantity' => 1],
                    ['product_key' => 'oil', 'quantity' => 1],
                ],
                'status' => 'Cần xác nhận',
                'note' => 'Hiểu theo chữ viết tay trên phiếu',
            ],
            [
                'code' => 'ku-oil',
                'name' => 'Kem ủ + Oil',
                'components' => [
                    ['product_key' => 'ku', 'quantity' => 1],
                    ['product_key' => 'oil', 'quantity' => 1],
                ],
                'status' => 'Cần xác nhận',
                'note' => null,
            ],
            [
                'code' => 'combo-3',
                'name' => 'Combo 3 Yoneya',
                'components' => [],
                'status' => 'Chưa xác nhận thành phần',
                'note' => 'Chưa tách được ra sản phẩm lẻ',
            ],
        ];
    }

    /** Quy tắc quà tặng khởi tạo ban đầu để seed DB. */
    public static function chuongTrinhQuaMacDinh(): array
    {
        return [
            ['chinh' => 'u50',  'so_luong_mua' => 1, 'qua_tang' => [['san_pham' => 'x40', 'so_luong' => 1]],  'giai_doan' => '27–30/11'],
            ['chinh' => 'u30',  'so_luong_mua' => 1, 'qua_tang' => [['san_pham' => 'x40', 'so_luong' => 1]],  'giai_doan' => '27–30/11'],
            ['chinh' => 'g100', 'so_luong_mua' => 1, 'qua_tang' => [['san_pham' => 'x100', 'so_luong' => 1]], 'giai_doan' => '27–30/11'],
            ['chinh' => 'g330', 'so_luong_mua' => 1, 'qua_tang' => [['san_pham' => 'x40', 'so_luong' => 1]],  'giai_doan' => '27–30/11'],
        ];
    }

    /** Danh mục sản phẩm đang hoạt động đọc từ DB `catalog_products`. */
    public static function sanPham(): array
    {
        try {
            if (Schema::hasTable('catalog_products')) {
                $rows = ProductRecord::query()
                    ->where('is_active', true)
                    ->orderBy('created_at')
                    ->orderBy('key')
                    ->get();

                if ($rows->isNotEmpty()) {
                    $macDinh = self::sanPhamMacDinh();
                    $thuTu = array_flip(array_keys($macDinh));

                    return $rows
                        ->sortBy(fn (ProductRecord $r): array => [$thuTu[$r->key] ?? 9999, $r->key])
                        ->mapWithKeys(fn (ProductRecord $r): array => [
                            (string) $r->key => [
                                'khoa' => (string) $r->key,
                                'ten' => (string) $r->name,
                                'ngan' => (string) $r->short_name,
                                'barcode' => $r->barcode !== null ? (string) $r->barcode : null,
                                'ma_salework' => $r->salework_code !== null ? (string) $r->salework_code : null,
                                'vao_thong_ke' => (bool) $r->in_statistics,
                                'tru_ton' => (bool) $r->deduct_stock,
                            ],
                        ])
                        ->all();
                }
            }
        } catch (Throwable) {
            // Fallback khi chạy unit test không khởi tạo DB.
        }

        return self::sanPhamMacDinh();
    }

    public static function ten(string $khoa): string
    {
        return self::sanPham()[$khoa]['ten'] ?? $khoa;
    }

    /** @return array<string, string> khóa => tên, dùng cho ô chọn */
    public static function chonSanPham(): array
    {
        return collect(self::sanPham())->map(fn (array $s): string => $s['ten'])->all();
    }

    /**
     * Quy tắc quà tặng đang áp dụng: mua 'chinh' × so_luong_mua → tặng danh sách 'qua_tang'.
     * Đọc trực tiếp từ bảng `catalog_gift_rules` trong DB.
     */
    public static function chuongTrinhQua(): array
    {
        try {
            if (Schema::hasTable('catalog_gift_rules')) {
                return GiftRuleRecord::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (GiftRuleRecord $row): array => self::chuanHoaQuyTac([
                        'id' => (string) $row->id,
                        'chinh' => (string) $row->main_product_key,
                        'so_luong_mua' => (int) $row->min_buy_qty,
                        'qua_tang' => is_array($row->gift_items) ? $row->gift_items : [],
                        'giai_doan' => (string) $row->campaign_period,
                    ]))
                    ->values()
                    ->all();
            }
        } catch (Throwable) {
            // Fallback khi chạy unit test không khởi tạo DB.
        }

        return array_values(array_map(
            fn (array $r, int $idx): array => self::chuanHoaQuyTac($r + ['id' => 'df-'.($idx + 1)]),
            self::chuongTrinhQuaMacDinh(),
            array_keys(self::chuongTrinhQuaMacDinh()),
        ));
    }

    /** Chuẩn hoá 1 quy tắc quà tặng về cấu trúc thống nhất. */
    public static function chuanHoaQuyTac(array $r): array
    {
        $quaTang = [];
        if (! empty($r['qua_tang']) && is_array($r['qua_tang'])) {
            foreach ($r['qua_tang'] as $item) {
                $sp = (string) ($item['san_pham'] ?? '');
                if ($sp === '') {
                    continue;
                }
                $quaTang[] = [
                    'san_pham' => $sp,
                    'so_luong' => max(1, (int) ($item['so_luong'] ?? 1)),
                ];
            }
        }

        if ($quaTang === [] && ! empty($r['qua'])) {
            $quaTang[] = [
                'san_pham' => (string) $r['qua'],
                'so_luong' => max(1, (int) ($r['so_luong'] ?? 1)),
            ];
        }

        $dau = $quaTang[0] ?? ['san_pham' => (string) ($r['qua'] ?? ''), 'so_luong' => 1];

        return array_merge($r, [
            'so_luong_mua' => max(1, (int) ($r['so_luong_mua'] ?? 1)),
            'qua' => $dau['san_pham'],
            'so_luong' => $dau['so_luong'],
            'qua_tang' => $quaTang,
        ]);
    }

    /** Chuỗi mô tả danh sách quà tặng của 1 quy tắc, ví dụ: "Gội FH 100ml ×1 + Xả FH 100ml ×1". */
    public static function moTaQuaTang(array $rule, int $soLan = 1): string
    {
        $soLan = max(1, $soLan);
        $ds = $rule['qua_tang'] ?? [
            ['san_pham' => (string) ($rule['qua'] ?? ''), 'so_luong' => max(1, (int) ($rule['so_luong'] ?? 1))],
        ];

        return collect($ds)
            ->map(fn (array $q): string => self::ten((string) $q['san_pham']).' ×'.(max(1, (int) $q['so_luong']) * $soLan))
            ->implode(' + ');
    }

    /**
     * Tính quà theo quy tắc dựa trên sản phẩm mua và số lượng khách mua.
     *
     * @return array{rule: array<string, mixed>, du_dieu_kien: bool, so_lan: int, tong_qua: int, danh_sach_qua: list<array{san_pham: string, so_luong: int}>}|null
     */
    public static function tinhQuaTheoQuyTac(string $khoaChinh, int $soLuongMua = 1): ?array
    {
        $soLuongMua = max(1, $soLuongMua);
        $rules = collect(self::chuongTrinhQua())
            ->where('chinh', $khoaChinh)
            ->values();

        if ($rules->isEmpty()) {
            return null;
        }

        $dat = $rules
            ->filter(fn (array $r): bool => $soLuongMua >= ($r['so_luong_mua'] ?? 1))
            ->sortByDesc(fn (array $r): int => (int) ($r['so_luong_mua'] ?? 1))
            ->first();

        if ($dat !== null) {
            $nguong = max(1, (int) ($dat['so_luong_mua'] ?? 1));
            $soLan = intdiv($soLuongMua, $nguong);
            $danhSachQua = array_map(
                fn (array $q): array => [
                    'san_pham' => (string) $q['san_pham'],
                    'so_luong' => $soLan * max(1, (int) $q['so_luong']),
                ],
                $dat['qua_tang'] ?? [['san_pham' => $dat['qua'], 'so_luong' => $dat['so_luong']]],
            );

            return [
                'rule' => $dat,
                'du_dieu_kien' => true,
                'so_lan' => $soLan,
                'tong_qua' => $danhSachQua[0]['so_luong'] ?? ($soLan * max(1, (int) $dat['so_luong'])),
                'danh_sach_qua' => $danhSachQua,
            ];
        }

        $thapNhat = $rules
            ->sortBy(fn (array $r): int => (int) ($r['so_luong_mua'] ?? 1))
            ->first();

        return [
            'rule' => $thapNhat,
            'du_dieu_kien' => false,
            'so_lan' => 0,
            'tong_qua' => 0,
            'danh_sach_qua' => [],
        ];
    }

    /** Ngày 27/11: [Salework Shopee, Salework TikTok, TK Shopee, TK TikTok, TK hỏa tốc, sổ kho] */
    public static function ngay2711(): array
    {
        $rows = [
            'gy' => [0, 0, 0, 0, 2, 0],
            'xy' => [0, 0, 0, 0, 0, 0],
            'ku' => [0, 0, 0, 0, 0, 0],
            'oil' => [1, 0, 1, 0, 0, 1],
            'u50' => [8, 29, 8, 29, 0, 37],
            'u30' => [7, 24, 8, 24, 0, 32],
            'u10' => [0, 4, 0, 4, 0, 4],
            'x120' => [0, 6, 0, 6, 0, 6],
            'x40' => [1, 9, 1, 9, 0, 10],
            'g330' => [3, 6, 3, 6, 0, 9],
            'x330' => [0, 0, 0, 0, 0, 0],
            'g100' => [4, 8, 4, 8, 0, 12],
            'x100' => [4, 8, 4, 8, 0, 12],
        ];

        return collect($rows)->map(fn (array $r, string $k): array => [
            'san_pham' => self::ten($k),
            'sw_shopee' => $r[0], 'sw_tiktok' => $r[1], 'sw_tong' => $r[0] + $r[1],
            'tk_shopee' => $r[2], 'tk_tiktok' => $r[3], 'tk_ht' => $r[4], 'tk_tong' => $r[2] + $r[3] + $r[4],
            'so_kho' => $r[5],
        ])->all();
    }

    /** Các lần skill in đơn gửi dữ liệu vào web. Hai kênh cùng mã phiên nên web gộp thành một phiên. */
    public static function lanGuiTuSkill(): array
    {
        return [
            ['ma_phien' => '2711-P1', 'kenh' => 'Shopee', 'nhan_luc' => '27/11 09:30', 'so_phieu' => 1, 'so_don' => 18, 'so_van_don' => 18],
            ['ma_phien' => '2711-P1', 'kenh' => 'TikTok', 'nhan_luc' => '27/11 09:31', 'so_phieu' => 2, 'so_don' => 76, 'so_van_don' => 76],
        ];
    }

    /** Số lượng từng sản phẩm của mỗi phiếu skill gửi (lấy theo file Salework ngày 27/11). */
    public static function dongPhieu(): array
    {
        return [
            'EX180465447' => ['oil' => 1, 'u50' => 8, 'u30' => 7, 'x40' => 1, 'g330' => 3, 'g100' => 4, 'x100' => 4],
            'EX116042921' => ['u50' => 5, 'u30' => 5, 'u10' => 4, 'x120' => 3, 'x40' => 2, 'g100' => 1, 'x100' => 1],
            'EX162421284' => ['u50' => 24, 'u30' => 19, 'x120' => 3, 'x40' => 7, 'g330' => 6, 'g100' => 7, 'x100' => 7],
        ];
    }

    /**
     * Bản phác thảo KHÔNG đọc file được tải lên. Hai kết quả dựng sẵn để xem giao diện:
     * "khop" = file trùng dữ liệu skill gửi; "lech" = dựng đủ 3 loại lỗi.
     *
     * @return array<string, array{kenh: string, dong: array<string, int>}>
     */
    public static function excelDungSan(string $kichBan): array
    {
        $kenh = collect(self::phieuSalework())->map(fn (array $r): string => $r['kenh']);
        $phieu = collect(self::dongPhieu())
            ->map(fn (array $dong, string $ma): array => ['kenh' => $kenh[$ma], 'dong' => $dong])
            ->all();

        if ($kichBan !== 'lech') {
            return $phieu;
        }

        $phieu['EX180465447']['dong']['u30'] = 8;
        unset($phieu['EX116042921']);
        $phieu['EXMINHHOA01'] = ['kenh' => 'TikTok', 'dong' => ['u50' => 2, 'u30' => 1]];

        return $phieu;
    }

    public static function phieuSalework(): array
    {
        return [
            'EX180465447' => ['ma' => 'EX180465447', 'ma_phien' => '2711-P1', 'kenh' => 'Shopee', 'gio' => '27/11 08:57', 'so_don' => 18, 'so_sp' => 28, 'phien' => 'Phiên 1', 'trang_thai' => 'Hoàn thành'],
            'EX116042921' => ['ma' => 'EX116042921', 'ma_phien' => '2711-P1', 'kenh' => 'TikTok', 'gio' => '27/11 09:01', 'so_don' => 20, 'so_sp' => 21, 'phien' => 'Phiên 1', 'trang_thai' => 'Hoàn thành'],
            'EX162421284' => ['ma' => 'EX162421284', 'ma_phien' => '2711-P1', 'kenh' => 'TikTok', 'gio' => '27/11 09:01', 'so_don' => 56, 'so_sp' => 73, 'phien' => 'Phiên 1', 'trang_thai' => 'Hoàn thành'],
        ];
    }

    /** 94 mã giả: 18 Shopee Express, 71 J&T, 5 BEST */
    public static function vanDon(): array
    {
        $out = [];
        foreach ([['SHOPEE EX', 'SPXVN0000', 18, 'Shopee'], ['J&T', '8620000000', 71, 'TikTok'], ['BEST', 'TTVN00000', 5, 'TikTok']] as [$dv, $tien_to, $so, $kenh]) {
            for ($i = 1; $i <= $so; $i++) {
                $ma = $tien_to.str_pad((string) $i, 3, '0', STR_PAD_LEFT).'M';
                $out[$ma] = [
                    'ma' => $ma, 'don_vi' => $dv, 'kenh' => $kenh, 'phien' => 'Phiên 1',
                    'gio_them' => '27/11 '.sprintf('09:%02d', 5 + ($i % 50)),
                    'trang_thai' => 'Đã in nhãn',
                ];
            }
        }

        return $out;
    }

    public static function soKho(): array
    {
        $rows = [
            [1, '27/11', '10:10', 'Xuất đơn', 'u50', -37, 'A', null, 'Phiên 1', 'NV Kho 1'],
            [2, '27/11', '10:10', 'Xuất đơn', 'u30', -32, 'A', null, 'Phiên 1', 'NV Kho 1'],
            [3, '27/11', '10:10', 'Xuất đơn', 'g100', -12, 'A', null, 'Phiên 1', 'NV Kho 1'],
            [4, '26/11', '18:54', 'Quà bổ sung', 'g100', -1, 'A', null, 'Đơn không hiện quà', 'NV Kho 1'],
            [5, '26/11', '18:54', 'Quà bổ sung', 'x100', -1, 'A', null, 'Đơn không hiện quà', 'NV Kho 1'],
            [6, '26/11', '18:28', 'Hàng hoàn', 'oil', 1, null, 'A', 'Hàng trả đạt', 'NV Kho 2'],
            [7, '26/11', '18:27', 'Hàng hoàn', 'u50', 8, null, 'A', 'Hàng trả đạt', 'NV Kho 2'],
            [8, '25/11', '15:00', 'Chuyển khu', 'u50', 10, 'D', 'A', 'Châm hàng lên kệ', 'NV Kho 2'],
            [9, '17/11', '18:40', 'Gửi kho Shopee', 'g100', -392, 'D', null, 'Gửi kho sàn', 'NV Kho 1'],
            [10, '05/11', '17:30', 'Mẫu / KOC / live', 'u30', -2, 'A', null, 'Phòng live', 'NV Kho 1'],
            [11, '19/11', '18:10', 'Hỏng / bể', 'g330', -2, 'A', null, 'Chảy', 'NV Kho 2'],
            [12, '20/11', '09:00', 'Nhập hàng', 'g330', 2000, null, 'D', 'Nhập kho', 'NV Kho 1'],
        ];

        return collect($rows)->mapWithKeys(fn (array $r): array => [$r[0] => [
            'ngay' => $r[1], 'gio' => $r[2], 'loai' => $r[3], 'san_pham' => self::ten($r[4]), 'so_luong' => $r[5],
            'tu_khu' => $r[6], 'den_khu' => $r[7], 'ly_do' => $r[8], 'nguoi' => $r[9],
        ]])->all();
    }

    /** Tồn sổ mốc cuối ngày 25/11 theo từng sản phẩm */
    public static function tonMoc2511(): array
    {
        return [
            'u10' => 1488,
            'u30' => 4326,
            'u50' => 1970,
            'x40' => 1544,
            'x120' => 1018,
            'g330' => 1914,
            'x330' => 0,
            'g100' => 2744,
            'x100' => 1505,
            'gy' => 468,
            'xy' => 567,
            'ku' => 11995,
            'oil' => 964,
        ];
    }

    /** Thứ tự sản phẩm theo phiếu giấy của từng khu */
    public static function khu(): array
    {
        return [
            'A' => ['ten' => 'Khu A', 'mo_ta' => 'Hàng lẻ và combo đóng sẵn', 'san_pham' => ['g330', 'x330', 'g100', 'x100', 'u50', 'u30', 'u10', 'x120', 'x40', 'gy', 'xy', 'ku', 'oil']],
            'B' => ['ten' => 'Khu B', 'mo_ta' => 'Hàng đang đóng, chưa xử lý xong', 'san_pham' => ['gy', 'xy', 'oil']],
            'C' => ['ten' => 'Khu C', 'mo_ta' => 'Hàng quấn xốp, niêm phong', 'san_pham' => ['u10', 'u30', 'u50', 'x40', 'x120', 'x100']],
            'D' => ['ten' => 'Khu D · tầng 1', 'mo_ta' => 'Hàng dự trữ', 'san_pham' => ['u10', 'u50', 'x40', 'x120', 'g100', 'x100', 'g330', 'oil', 'ku']],
            'E' => ['ten' => 'Khu E · tầng 5', 'mo_ta' => 'Hàng dự trữ', 'san_pham' => ['gy', 'xy', 'ku', 'x100']],
            'F' => ['ten' => 'Khu F · tầng 6', 'mo_ta' => 'Dầu ủ 30ml', 'san_pham' => ['u30']],
        ];
    }

    /** Tổng cột TỔNG của bảng thống kê theo ngày */
    public static function xuatTheoNgay(): array
    {
        return ['18/11' => 307, '19/11' => 293, '20/11' => 382, '21/11' => 263, '23/11' => 526, '25/11' => 565, '26/11' => 339, '27/11' => 125];
    }
}
