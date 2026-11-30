<?php

namespace App\Support\Kho;

use App\Support\Kho\Mau\DonHangMau;
use App\Support\Kho\Mau\LichSuMau;
use Illuminate\Support\Collection;

/**
 * Phiên in đơn: phiếu do skill in đơn gửi, xác nhận phiếu xuất, hàng bổ sung, phiếu xuất nháp.
 * Mọi dòng sổ của một phiên mang ngày của phiên.
 */
class PhienIn
{
    public const CHO_XAC_NHAN = 'cho_xac_nhan';

    public const DA_XAC_NHAN = 'da_xac_nhan';

    /** Phiên lập từ file cho ngày đã nằm trong tồn mốc: chỉ để xem thống kê. */
    public const THONG_KE = 'thong_ke';

    public const TRANG_THAI = [
        self::CHO_XAC_NHAN => ['Chờ xác nhận', 'warning'],
        self::DA_XAC_NHAN => ['Đã xác nhận', 'success'],
        self::THONG_KE => ['Chỉ thống kê', 'gray'],
    ];

    public const NGUON = ['skill' => 'Skill gửi', 'file' => 'Từ file'];

    public const KENH = ['Shopee', 'TikTok'];

    /** khóa lý do => [nhãn, loại dòng sổ] */
    public const LY_DO_BO_SUNG = [
        'qua' => ['Quà không hiện', SoCai::QUA],
        'bu' => ['Bù hàng', SoCai::BU_HANG],
        'hoa_toc' => ['Đơn hỏa tốc', SoCai::XUAT_DON],
        'ngoai_san' => ['Đơn ngoài sàn', SoCai::XUAT_DON],
    ];

    /** Lý do có mã khai tay => đơn vị của mã. */
    public const DON_VI_THEO_LY_DO = ['hoa_toc' => 'hoa-toc', 'ngoai_san' => 'ngoai-san'];

    /** @return array<string, string> khóa => nhãn */
    public static function chonLyDoBoSung(): array
    {
        return array_map(fn (array $l): string => $l[0], self::LY_DO_BO_SUNG);
    }

    /** Nhận cả khóa lẫn nhãn, trả khóa hoặc null. */
    public static function khoaLyDo(?string $lyDo): ?string
    {
        foreach (self::LY_DO_BO_SUNG as $khoa => [$nhan]) {
            if ($lyDo === $khoa || $lyDo === $nhan) {
                return $khoa;
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- đọc

    /** @return array<string, string> ngày => '27/11/2026', mới nhất trước, cho bộ chọn ngày */
    public static function ngayChon(): array
    {
        return collect(KhoTam::lay('phien'))->pluck('ngay')
            ->push(DongHo::HOM_NAY, DongHo::NGAY_MOC)
            ->unique()->sortDesc()
            ->mapWithKeys(fn (string $n): array => [$n => DongHo::ngayDu($n)])
            ->all();
    }

    /** Các phiên của một ngày, khóa là mã phiên, theo số thứ tự. */
    public static function theoNgay(string $ngay): Collection
    {
        return collect(KhoTam::lay('phien'))
            ->where('ngay', $ngay)
            ->sortBy('so_tt')
            ->map(fn (array $p): array => self::lamGiau($p));
    }

    public static function tim(string $maPhien): ?array
    {
        $p = KhoTam::lay('phien')[$maPhien] ?? null;

        return $p === null ? null : self::lamGiau($p);
    }

    private static function lamGiau(array $p): array
    {
        $phieu = collect(KhoTam::lay('phieu'))->where('phien', $p['ma']);
        $maVanDon = array_filter(
            VanDonKho::tatCaTho(),
            // Phiên lập từ file không có mã riêng: đếm mã đã bắn trong ngày đó.
            fn (array $d): bool => $p['nguon'] === 'file'
                ? $d['ngay'] === $p['ngay'] && $d['nguon'] !== 'khai_tay'
                : $d['phien'] === $p['ma'] && $d['nguon'] !== 'khai_tay',
        );

        return array_merge($p, [
            'ten' => 'Phiên '.$p['so_tt'],
            'ten_nguon' => self::NGUON[$p['nguon']],
            'ten_trang_thai' => self::TRANG_THAI[$p['trang_thai']][0],
            'mau' => self::TRANG_THAI[$p['trang_thai']][1],
            'nhan_luc' => $p['lan_gui'][0]['luc'] ?? null,
            'xac_nhan' => $p['xac_nhan'] === null ? null : $p['xac_nhan'] + ['ten_nguoi' => NguoiDung::ten($p['xac_nhan']['nguoi'])],
            'so_phieu' => $phieu->count(),
            'so_don' => $phieu->sum('so_don'),
            'so_sp' => $phieu->sum(fn (array $s): int => array_sum($s['dong'])),
            'so_van_don' => count($maVanDon),
            'so_bo_sung' => (int) collect(KhoTam::lay('bo_sung'))->where('phien', $p['ma'])->where('trang_thai', 'da_ghi')->sum('so_luong'),
        ]);
    }

    /** @param array{ngay?: ?string, phien?: ?string} $loc */
    public static function phieu(array $loc = []): Collection
    {
        $phien = KhoTam::lay('phien');

        return collect(KhoTam::lay('phieu'))
            ->filter(fn (array $s): bool => (blank($loc['phien'] ?? null) || $s['phien'] === $loc['phien'])
                && (blank($loc['ngay'] ?? null) || $phien[$s['phien']]['ngay'] === $loc['ngay']))
            ->map(function (array $s) use ($phien): array {
                $p = $phien[$s['phien']];
                $nhan = collect($p['lan_gui'])->firstWhere('kenh', $s['kenh']);

                return $s + [
                    'ngay' => $p['ngay'],
                    'ten_phien' => 'Phiên '.$p['so_tt'],
                    'so_sp' => array_sum($s['dong']),
                    'nhan_luc' => $nhan['luc'] ?? null,
                    'da_sua' => $s['ban_cu'] !== [],
                ];
            })
            ->sortBy(fn (array $s): array => [$s['ngay'], $phien[$s['phien']]['so_tt']]);
    }

    /** @return list<array{sp: string, ten_sp: string, so_luong: int}> */
    public static function dongPhieu(string $maPhieu): array
    {
        return self::thanhDong(KhoTam::lay('phieu')[$maPhieu]['dong'] ?? []);
    }

    /** Tổng theo sản phẩm của mọi phiếu trong phiên, theo thứ tự danh mục. @return array<string, int> */
    public static function tomTat(string $maPhien): array
    {
        $tong = [];

        foreach (collect(KhoTam::lay('phieu'))->where('phien', $maPhien) as $s) {
            foreach ($s['dong'] as $sp => $so) {
                $tong[$sp] = ($tong[$sp] ?? 0) + $so;
            }
        }

        return array_replace(array_intersect_key(array_fill_keys(array_keys(KhoTam::lay('san_pham')), 0), $tong), $tong);
    }

    /** Các dòng sẽ trừ kho khi xác nhận. @return list<array{sp: string, ten_sp: string, so_luong: int, tru_ton: bool}> */
    public static function xemTruocXacNhan(string $maPhien): array
    {
        return array_map(
            fn (array $d): array => $d + ['tru_ton' => DanhMuc::tim($d['sp'])['tru_ton'] ?? true],
            self::thanhDong(self::tomTat($maPhien)),
        );
    }

    private static function thanhDong(array $theoSp): array
    {
        return collect($theoSp)
            ->map(fn (int $so, string $sp): array => ['sp' => $sp, 'ten_sp' => DanhMuc::ten($sp), 'so_luong' => $so])
            ->values()
            ->all();
    }

    /** Hàng bổ sung (ngoài file). @param array{ngay?: ?string, phien?: ?string, ca_huy?: bool} $loc */
    public static function boSung(array $loc = []): Collection
    {
        return collect(KhoTam::lay('bo_sung'))
            ->filter(fn (array $b): bool => (blank($loc['ngay'] ?? null) || $b['ngay'] === $loc['ngay'])
                && (blank($loc['phien'] ?? null) || $b['phien'] === $loc['phien'])
                && (($loc['ca_huy'] ?? false) || $b['trang_thai'] === 'da_ghi'))
            ->map(fn (array $b): array => $b + [
                'ten_phien' => 'Phiên '.(KhoTam::lay('phien')[$b['phien']]['so_tt'] ?? '?'),
                'ten_sp' => DanhMuc::ten($b['sp']),
                'ly_do' => self::LY_DO_BO_SUNG[$b['ly_do_key']][0],
                'loai_so' => self::LY_DO_BO_SUNG[$b['ly_do_key']][1],
                'ten_nguoi' => NguoiDung::ten($b['nguoi']),
                'ten_trang_thai' => $b['trang_thai'] === 'da_ghi' ? 'Đã ghi' : 'Đã huỷ',
            ]);
    }

    /** @return array<string, string> phiên đã xác nhận của ngày chưa chốt, để chọn khi thêm hàng bổ sung */
    public static function phienNhanBoSung(string $ngay): array
    {
        return self::theoNgay($ngay)
            ->filter(fn (array $p): bool => self::lyDoKhongBoSung($p['ma']) === null)
            ->map(fn (array $p): string => "{$p['ten']} · {$p['ma']}")
            ->all();
    }

    // ---------------------------------------------------------------- điều kiện

    public static function lyDoKhongXacNhan(string $maPhien): ?string
    {
        $p = KhoTam::lay('phien')[$maPhien] ?? null;

        return match (true) {
            $p === null => 'Không có phiên này.',
            ! Quyen::co('xac_nhan_xuat') => 'Bạn không có quyền xác nhận phiếu xuất.',
            DoiChieuNgay::daKhoa($p['ngay']) => DoiChieuNgay::thongBaoKhoa($p['ngay']),
            $p['trang_thai'] === self::THONG_KE => 'Phiên lập từ file chỉ để xem thống kê.',
            $p['trang_thai'] === self::DA_XAC_NHAN => 'Phiên này đã xác nhận.',
            default => null,
        };
    }

    public static function lyDoKhongBoSung(string $maPhien): ?string
    {
        $p = KhoTam::lay('phien')[$maPhien] ?? null;

        return match (true) {
            $p === null => 'Không có phiên này.',
            ! Quyen::co('xac_nhan_xuat') => 'Bạn không có quyền thêm hàng bổ sung.',
            DoiChieuNgay::daKhoa($p['ngay']) => DoiChieuNgay::thongBaoKhoa($p['ngay']),
            $p['trang_thai'] !== self::DA_XAC_NHAN => 'Xác nhận phiếu xuất trước.',
            default => null,
        };
    }

    public static function lyDoKhongHuy(string $maPhien): ?string
    {
        $p = KhoTam::lay('phien')[$maPhien] ?? null;

        return match (true) {
            $p === null => 'Không có phiên này.',
            ! Quyen::co('huy_xac_nhan') => 'Chỉ Admin được huỷ xác nhận.',
            DoiChieuNgay::daKhoa($p['ngay']) => DoiChieuNgay::thongBaoKhoa($p['ngay']),
            $p['trang_thai'] !== self::DA_XAC_NHAN => 'Phiên này chưa xác nhận.',
            default => null,
        };
    }

    private static function chan(?string $loi): void
    {
        if ($loi !== null) {
            throw new LoiNghiepVu($loi);
        }
    }

    // ---------------------------------------------------------------- xác nhận, bổ sung, huỷ

    /**
     * @param  array<array{sp?: ?string, so_luong?: mixed, ly_do?: ?string, ma_van_don?: ?string}>  $cacDong
     * @return array<int|string, string> số thứ tự dòng => lỗi đầu tiên của dòng đó, rỗng nếu hợp lệ
     */
    public static function loiBoSung(array $cacDong): array
    {
        $loi = [];

        foreach ($cacDong as $i => $d) {
            $sp = DanhMuc::tim((string) ($d['sp'] ?? ''));
            $so = filter_var($d['so_luong'] ?? null, FILTER_VALIDATE_INT);
            $lyDo = $d['ly_do'] ?? $d['ly_do_key'] ?? null;

            $thongBao = match (true) {
                $sp === null || ! $sp['dang_dung'] => 'Chọn sản phẩm đang dùng.',
                $so === false || $so < 1 || $so > 10000 => 'Số lượng là số nguyên từ 1 đến 10.000.',
                self::khoaLyDo($lyDo) === null => 'Chọn lý do.',
                default => VanDonKho::loiMaKhaiTay($d['ma_van_don'] ?? null, $lyDo, $cacDong),
            };

            if ($thongBao !== null) {
                $loi[$i] = $thongBao;
            }
        }

        return $loi;
    }

    private static function kiemBoSung(array $cacDong): void
    {
        if (($loi = self::loiBoSung($cacDong)) !== []) {
            throw new LoiNghiepVu(reset($loi));
        }
    }

    /**
     * Xác nhận phiếu xuất của một phiên: trừ kho khu A, kèm hàng ngoài file nếu có.
     *
     * @return array{so_sp: int, so_bo_sung: int, ma_moi: int, dong_so: list<string>}
     */
    public static function xacNhan(string $maPhien, array $boSung = []): array
    {
        Quyen::yeuCau('xac_nhan_xuat');
        self::chan(self::lyDoKhongXacNhan($maPhien));
        self::kiemBoSung($boSung);

        $phien = KhoTam::lay('phien')[$maPhien];
        $luc = DongHo::bayGio();
        $dongSo = [];
        $soSp = 0;

        foreach (self::xemTruocXacNhan($maPhien) as $d) {
            if (! $d['tru_ton'] || $d['so_luong'] === 0) {
                continue;
            }

            $dongSo[] = self::dongXuat($phien, SoCai::XUAT_DON, $d['sp'], -$d['so_luong'], "Phiên {$maPhien}", $luc);
            $soSp += $d['so_luong'];
        }

        KhoTam::dat("phien.{$maPhien}.trang_thai", self::DA_XAC_NHAN);
        KhoTam::dat("phien.{$maPhien}.xac_nhan", ['nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc]);
        NhatKy::ghi('Phiên in đơn', "Phiên {$maPhien}", 'Phiếu xuất', 'Chờ xác nhận', "Đã xác nhận · {$soSp} sản phẩm", '', $luc);

        $them = self::ghiBoSung($phien, $boSung, $luc);

        return [
            'so_sp' => $soSp,
            'so_bo_sung' => $them['so_bo_sung'],
            'ma_moi' => $them['ma_moi'],
            'dong_so' => [...$dongSo, ...$them['dong_so']],
        ];
    }

    /** Thêm hàng bổ sung sau khi đã xác nhận (hoả tốc, ngoài sàn, quà, bù hàng). */
    public static function themBoSung(string $maPhien, array $cacDong): array
    {
        Quyen::yeuCau('xac_nhan_xuat');
        self::chan(self::lyDoKhongBoSung($maPhien));

        if ($cacDong === []) {
            throw new LoiNghiepVu('Nhập ít nhất một dòng hàng bổ sung.');
        }

        self::kiemBoSung($cacDong);

        return self::ghiBoSung(KhoTam::lay('phien')[$maPhien], $cacDong, DongHo::bayGio());
    }

    /** @return array{so_bo_sung: int, ma_moi: int, dong_so: list<string>} */
    private static function ghiBoSung(array $phien, array $cacDong, string $luc): array
    {
        $ra = ['so_bo_sung' => 0, 'ma_moi' => 0, 'dong_so' => []];

        foreach ($cacDong as $d) {
            $khoa = self::khoaLyDo($d['ly_do'] ?? $d['ly_do_key'] ?? null);
            [$nhan, $loai] = self::LY_DO_BO_SUNG[$khoa];
            $ma = VanDonKho::chuanHoa($d['ma_van_don'] ?? null) ?: null;
            $so = (int) $d['so_luong'];
            $id = sprintf('BS%03d', KhoTam::soMoi('bo_sung'));

            $tatCa = KhoTam::lay('bo_sung');
            $tatCa[$id] = [
                'id' => $id, 'phien' => $phien['ma'], 'ngay' => $phien['ngay'], 'sp' => $d['sp'], 'so_luong' => $so,
                'ly_do_key' => $khoa, 'ma_van_don' => $ma, 'trang_thai' => 'da_ghi',
                'nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc,
            ];
            KhoTam::dat('bo_sung', $tatCa);
            $ra['so_bo_sung'] += $so;

            if (DanhMuc::tim($d['sp'])['tru_ton']) {
                $ra['dong_so'][] = self::dongXuat($phien, $loai, $d['sp'], -$so, $nhan.($ma ? " · {$ma}" : ''), $luc, ['bo_sung' => $id]);
            }

            $donVi = self::DON_VI_THEO_LY_DO[$khoa] ?? null;

            // Một đơn nhiều sản phẩm được khai nhiều dòng cùng mã: chỉ thêm mã một lần.
            if ($donVi !== null && $ma !== null) {
                $daCo = VanDonKho::tho($ma);

                if ($daCo === null) {
                    VanDonKho::themMa([VanDonKho::banGhiMoi(
                        $ma, $phien['ngay'], $phien['ma'], $donVi, DanhMuc::DON_VI[$donVi]['kenh'] ?? '—', 'khai_tay', $luc,
                    )]);
                    $ra['ma_moi']++;
                } elseif ($daCo['trang_thai'] === VanDonKho::HUY) {
                    VanDonKho::doiTrangThai([$ma], VanDonKho::DA_IN, 'Khai lại', $luc);
                    $ra['ma_moi']++;
                }
            }

            NhatKy::ghi('Phiên in đơn', "Phiên {$phien['ma']} · ".DanhMuc::ten($d['sp']), 'Hàng bổ sung', null, "{$nhan} {$so}".($ma ? " · {$ma}" : ''), '', $luc);
        }

        return $ra;
    }

    private static function dongXuat(array $phien, string $loai, string $sp, int $so, string $lyDo, string $luc, array $refThem = []): string
    {
        return SoCai::themDong([
            'ngay' => $phien['ngay'], 'loai' => $loai, 'sp' => $sp, 'so_luong' => $so,
            'tu_khu' => 'A', 'ly_do' => $lyDo,
            'ref' => ['loai' => 'phien', 'id' => $phien['ma']] + $refThem,
        ], null, $luc);
    }

    /** Chỉ Admin: ghi dòng đảo cho mọi dòng sổ của phiên, không xoá gì. @return int số dòng đảo */
    public static function huyXacNhan(string $maPhien, string $lyDo): int
    {
        Quyen::yeuCau('huy_xac_nhan');
        self::chan(self::lyDoKhongHuy($maPhien));

        if (trim($lyDo) === '') {
            throw new LoiNghiepVu('Nhập lý do huỷ xác nhận.');
        }

        $luc = DongHo::bayGio();
        $cuaPhien = array_filter(
            SoCai::tho(),
            fn (array $d): bool => ($d['ref']['loai'] ?? null) === 'phien' && $d['ref']['id'] === $maPhien,
        );
        $daDao = array_column(array_filter($cuaPhien, fn (array $d): bool => $d['dao']), 'dong_goc');
        $conHieuLuc = array_filter($cuaPhien, fn (array $d): bool => ! $d['dao'] && ! in_array($d['id'], $daDao, true));

        foreach ($conHieuLuc as $d) {
            SoCai::themDong([
                'ngay' => $d['ngay'], 'loai' => $d['loai'], 'sp' => $d['sp'], 'so_luong' => -$d['so_luong'],
                'tu_khu' => $d['tu_khu'], 'den_khu' => $d['den_khu'],
                'ly_do' => 'Huỷ xác nhận: '.trim($lyDo),
                'ref' => $d['ref'], 'dong_goc' => $d['id'], 'dao' => true,
            ], null, $luc);
        }

        $boSung = KhoTam::lay('bo_sung');
        $maKhaiTay = [];

        foreach ($boSung as $id => $b) {
            if ($b['phien'] === $maPhien && $b['trang_thai'] === 'da_ghi') {
                $boSung[$id]['trang_thai'] = 'huy';

                if (isset(self::DON_VI_THEO_LY_DO[$b['ly_do_key']]) && $b['ma_van_don'] !== null
                    && (VanDonKho::tho($b['ma_van_don'])['trang_thai'] ?? null) === VanDonKho::DA_IN) {
                    $maKhaiTay[] = $b['ma_van_don'];
                }
            }
        }

        KhoTam::dat('bo_sung', $boSung);
        VanDonKho::doiTrangThai($maKhaiTay, VanDonKho::HUY, 'Huỷ xác nhận phiếu xuất', $luc);
        KhoTam::dat("phien.{$maPhien}.trang_thai", self::CHO_XAC_NHAN);
        KhoTam::dat("phien.{$maPhien}.xac_nhan", null);
        NhatKy::ghi('Phiên in đơn', "Phiên {$maPhien}", 'Phiếu xuất', 'Đã xác nhận', 'Huỷ xác nhận · '.count($conHieuLuc).' dòng đảo', trim($lyDo), $luc);

        return count($conHieuLuc);
    }

    // ---------------------------------------------------------------- skill gửi

    /** Hai gói minh hoạ (Shopee rồi TikTok) mà skill sẽ gửi cho phiên 2 ngày 27/11. */
    public static function payloadMauP2(): array
    {
        return DonHangMau::payloadP2(DongHo::gioBayGio());
    }

    public static function daGuiMauP2(): bool
    {
        return isset(KhoTam::lay('phien')[DonHangMau::MA_P2]);
    }

    public static function lyDoKhongGuiMauP2(): ?string
    {
        return match (true) {
            self::daGuiMauP2() => 'Đã giả lập phiên 2 rồi.',
            ! Quyen::co('nhan_phien') => 'Bạn không có quyền nhận phiên.',
            DoiChieuNgay::daKhoa(DongHo::HOM_NAY) => DoiChieuNgay::thongBaoKhoa(DongHo::HOM_NAY),
            default => null,
        };
    }

    /** "Giả lập skill gửi phiên mới": chỉ làm được một lần. @return list<array<string, mixed>> kết quả từng gói */
    public static function guiMauP2(): array
    {
        Quyen::yeuCau('nhan_phien');
        self::chan(self::lyDoKhongGuiMauP2());

        return array_map(fn (array $goi): array => self::nhanTuSkill($goi), self::payloadMauP2());
    }

    /**
     * Nhận một lần gửi của skill. Cùng mã phiên thì gộp; mã phiếu hoặc mã vận đơn đã có thì từ chối cả gói.
     *
     * @param  array{ma_phien?: string, ngay?: string, kenh?: string, phieu?: list<array>, van_don?: list<array>}  $goi
     * @return array{ma_phien: string, kenh: string, so_phieu: int, so_don: int, so_van_don: int}
     */
    public static function nhanTuSkill(array $goi): array
    {
        Quyen::yeuCau('nhan_phien');

        $maPhien = (string) ($goi['ma_phien'] ?? '');
        $ngay = (string) ($goi['ngay'] ?? '');
        $kenh = (string) ($goi['kenh'] ?? '');

        if (preg_match('/\A(\d{4})-P([1-9]\d?)\z/', $maPhien, $khop) !== 1
            || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $ngay) !== 1
            || $khop[1] !== substr($ngay, 8, 2).substr($ngay, 5, 2)) {
            throw new LoiNghiepVu('Mã phiên hoặc ngày không hợp lệ.');
        }

        if ($ngay <= DongHo::NGAY_MOC || $ngay > DongHo::HOM_NAY) {
            throw new LoiNghiepVu('Chỉ nhận phiên từ sau ngày 25/11 đến hôm nay.');
        }

        DoiChieuNgay::chanNeuKhoa($ngay);

        if (! in_array($kenh, self::KENH, true)) {
            throw new LoiNghiepVu('Kênh phải là Shopee hoặc TikTok.');
        }

        $phien = KhoTam::lay('phien')[$maPhien] ?? null;

        if ($phien !== null && $phien['trang_thai'] !== self::CHO_XAC_NHAN) {
            throw new LoiNghiepVu("Phiên {$maPhien} đã xác nhận. Skill phải gửi phiên mới.");
        }

        if (empty($goi['phieu'])) {
            throw new LoiNghiepVu('Gói gửi không có phiếu nào.');
        }

        $luc = DongHo::bayGio();
        $phieuCo = KhoTam::lay('phieu');
        $phieuMoi = [];

        foreach ($goi['phieu'] as $s) {
            $ma = trim((string) ($s['ma'] ?? ''));
            $soDon = (int) ($s['so_don'] ?? 0);

            if (preg_match('/\A[A-Z0-9]{4,20}\z/', $ma) !== 1 || $soDon < 1 || empty($s['dong'])) {
                throw new LoiNghiepVu('Có phiếu thiếu mã, số đơn hoặc dòng hàng.');
            }

            if (isset($phieuCo[$ma]) || isset($phieuMoi[$ma])) {
                throw new LoiNghiepVu("Phiếu {$ma} đã có, không nhận lần hai.");
            }

            $dong = [];

            foreach ($s['dong'] as $maSalework => $so) {
                $sp = DanhMuc::theoMaSalework((string) $maSalework)
                    ?? throw new LoiNghiepVu("Mã Salework {$maSalework} chưa gán cho sản phẩm nào.");

                if ((int) $so < 1) {
                    throw new LoiNghiepVu("Phiếu {$ma} có dòng số lượng không hợp lệ.");
                }

                $dong[$sp] = ($dong[$sp] ?? 0) + (int) $so;
            }

            $phieuMoi[$ma] = [
                'ma' => $ma, 'phien' => $maPhien, 'kenh' => $kenh, 'gio' => substr((string) ($s['gio'] ?? substr($luc, 11)), 0, 5),
                'so_don' => $soDon, 'dong' => $dong, 'ban_cu' => [],
            ];
        }

        $daCo = VanDonKho::tatCaTho();
        $vanDon = [];

        foreach ($goi['van_don'] ?? [] as $v) {
            $ma = VanDonKho::chuanHoa($v['ma'] ?? null);
            $donVi = DanhMuc::donViTheoTen($v['don_vi'] ?? null)
                ?? throw new LoiNghiepVu('Đơn vị vận chuyển không hợp lệ: '.($v['don_vi'] ?? ''));

            if ($ma === '' || isset($daCo[$ma]) || isset($vanDon[$ma])) {
                throw new LoiNghiepVu("Mã vận đơn {$ma} đã có hoặc không hợp lệ.");
            }

            $vanDon[$ma] = VanDonKho::banGhiMoi($ma, $ngay, $maPhien, $donVi, $kenh, 'skill', $luc);
        }

        $soDon = array_sum(array_column($phieuMoi, 'so_don'));
        $lanGui = ['kenh' => $kenh, 'luc' => $luc, 'so_phieu' => count($phieuMoi), 'so_don' => $soDon, 'so_van_don' => count($vanDon)];

        $tatCaPhien = KhoTam::lay('phien');
        $tatCaPhien[$maPhien] = $phien ?? [
            'ma' => $maPhien, 'ngay' => $ngay, 'so_tt' => (int) $khop[2], 'nguon' => 'skill',
            'trang_thai' => self::CHO_XAC_NHAN, 'xac_nhan' => null, 'lan_gui' => [],
        ];
        $tatCaPhien[$maPhien]['lan_gui'][] = $lanGui;
        KhoTam::dat('phien', $tatCaPhien);
        KhoTam::dat('phieu', $phieuCo + $phieuMoi);
        VanDonKho::themMa(array_values($vanDon));
        NhatKy::ghi('Phiên in đơn', "Phiên {$maPhien}", "Skill gửi {$kenh}", null, count($phieuMoi)." phiếu · {$soDon} đơn · ".count($vanDon).' mã', '', $luc);

        return ['ma_phien' => $maPhien] + array_diff_key($lanGui, ['luc' => true]);
    }

    // ---------------------------------------------------------------- lập từ file

    /** "Không chạy skill? Lập từ file". Bản phác thảo dựng sẵn từ sổ kho mẫu của một ngày đã nằm trong tồn mốc. */
    public static function lyDoKhongLapTuFile(string $ngay): ?string
    {
        return match (true) {
            ! Quyen::co('nhan_phien') => 'Bạn không có quyền lập phiên.',
            self::theoNgay($ngay)->isNotEmpty() => 'Ngày này đã có phiên.',
            DoiChieuNgay::daKhoa($ngay) => DoiChieuNgay::thongBaoKhoa($ngay),
            LichSuMau::xuatTrongNgay($ngay) === [] => 'Bản phác thảo không có file mẫu cho ngày này.',
            default => null,
        };
    }

    public static function lapTuFile(string $ngay): string
    {
        Quyen::yeuCau('nhan_phien');
        self::chan(self::lyDoKhongLapTuFile($ngay));

        $luc = DongHo::bayGio();
        $ddmm = substr($ngay, 8, 2).substr($ngay, 5, 2);
        $maPhien = "{$ddmm}-F1";
        $xuat = LichSuMau::xuatTrongNgay($ngay);
        $don = ['Shopee' => 0, 'TikTok' => 0];

        foreach (VanDonKho::tatCaTho() as $d) {
            if ($d['ngay'] === $ngay && isset($don[$d['kenh']])) {
                $don[$d['kenh']]++;
            }
        }

        $tyLeShopee = $don['Shopee'] / max(1, array_sum($don));
        $dong = ['Shopee' => [], 'TikTok' => []];

        foreach ($xuat as $sp => $so) {
            $shopee = (int) floor($so * $tyLeShopee);

            foreach (['Shopee' => $shopee, 'TikTok' => $so - $shopee] as $kenh => $phan) {
                if ($phan > 0) {
                    $dong[$kenh][$sp] = $phan;
                }
            }
        }

        $phieu = KhoTam::lay('phieu');

        foreach (self::KENH as $kenh) {
            $ma = "FILE{$ddmm}".mb_substr($kenh, 0, 1);
            $phieu[$ma] = [
                'ma' => $ma, 'phien' => $maPhien, 'kenh' => $kenh, 'gio' => '17:00',
                'so_don' => $don[$kenh], 'dong' => $dong[$kenh], 'ban_cu' => [],
            ];
        }

        KhoTam::dat('phieu', $phieu);
        KhoTam::dat("phien.{$maPhien}", [
            'ma' => $maPhien, 'ngay' => $ngay, 'so_tt' => 1, 'nguon' => 'file',
            'trang_thai' => self::THONG_KE, 'xac_nhan' => null, 'lan_gui' => [],
        ]);
        NhatKy::ghi('Phiên in đơn', "Phiên {$maPhien}", 'Lập từ file', null, 'Thống kê ngày '.DongHo::ngayNgan($ngay), '', $luc);

        return $maPhien;
    }

    // ---------------------------------------------------------------- phiếu xuất nháp

    public static function phieuNhap(bool $chiConCho = false): Collection
    {
        return collect(KhoTam::lay('phieu_nhap'))
            ->when($chiConCho, fn (Collection $c): Collection => $c->where('trang_thai', 'nhap'))
            ->map(fn (array $n): array => $n + [
                'ten' => 'Phiếu nháp '.DongHo::gon($n['luc']),
                'dong_chi_tiet' => self::thanhDong($n['dong']),
                'tom_tat' => collect(self::thanhDong($n['dong']))->map(fn (array $d): string => "{$d['ten_sp']} × {$d['so_luong']}")->implode(', '),
                'ly_do' => self::LY_DO_BO_SUNG[$n['ly_do_key']][0],
                'ten_nguoi' => NguoiDung::ten($n['nguoi']),
                'ten_trang_thai' => ['nhap' => 'Nháp', 'da_xac_nhan' => 'Đã xác nhận', 'huy' => 'Đã huỷ'][$n['trang_thai']],
            ]);
    }

    private static function phieuNhapConCho(string $id): array
    {
        $n = KhoTam::lay('phieu_nhap')[$id] ?? throw new LoiNghiepVu('Không có phiếu nháp này.');

        if ($n['trang_thai'] !== 'nhap') {
            throw new LoiNghiepVu('Phiếu này đã xử lý.');
        }

        return $n;
    }

    /** Xác nhận phiếu nháp: trừ kho với ngày hôm nay (tồn sổ đã chụp của đợt kiểm không đổi). @return list<string> */
    public static function xacNhanPhieuNhap(string $id): array
    {
        Quyen::yeuCau('xac_nhan_xuat');
        $n = self::phieuNhapConCho($id);
        DoiChieuNgay::chanNeuKhoa(DongHo::HOM_NAY);

        $luc = DongHo::bayGio();
        [$nhan, $loai] = self::LY_DO_BO_SUNG[$n['ly_do_key']];
        $dongSo = [];

        foreach ($n['dong'] as $sp => $so) {
            if (DanhMuc::tim($sp)['tru_ton']) {
                $dongSo[] = SoCai::themDong([
                    'loai' => $loai, 'sp' => $sp, 'so_luong' => -$so, 'tu_khu' => 'A',
                    'ly_do' => 'Phiếu nháp '.DongHo::gon($n['luc'])." · {$nhan}",
                    'ref' => ['loai' => 'nhap', 'id' => $id],
                ], null, $luc);
            }
        }

        self::dongPhieuNhap($id, 'da_xac_nhan', 'Đã xác nhận', '', $luc);

        return $dongSo;
    }

    public static function huyPhieuNhap(string $id, string $lyDo): void
    {
        Quyen::yeuCau('xac_nhan_xuat');
        $n = self::phieuNhapConCho($id);
        DoiChieuNgay::chanNeuKhoa($n['ngay']);

        if (trim($lyDo) === '') {
            throw new LoiNghiepVu('Nhập lý do huỷ phiếu.');
        }

        self::dongPhieuNhap($id, 'huy', 'Đã huỷ', trim($lyDo), DongHo::bayGio());
    }

    private static function dongPhieuNhap(string $id, string $trangThai, string $nhan, string $lyDo, string $luc): void
    {
        $tatCa = KhoTam::lay('phieu_nhap');
        $tatCa[$id]['trang_thai'] = $trangThai;
        $tatCa[$id]['xu_ly'] = ['nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc, 'ly_do' => $lyDo];
        KhoTam::dat('phieu_nhap', $tatCa);
        NhatKy::ghi('Phiên in đơn', 'Phiếu nháp '.DongHo::gon($tatCa[$id]['luc']), 'Trạng thái', 'Nháp', $nhan, $lyDo, $luc);
    }

    // ---------------------------------------------------------------- sửa phiếu (dùng bởi đối chiếu)

    /**
     * Thay dòng hàng của một phiếu (hoặc thêm phiếu skill bỏ sót), giữ số cũ trong 'ban_cu'.
     * Phiên đã xác nhận thì ghi thêm dòng sổ điều chỉnh. Dùng nội bộ: quyền và ngày chốt do nơi gọi kiểm.
     *
     * @param  array{ma: string, phien: string, kenh: string, so_don: int, dong: array<string, int>}  $moi
     * @return list<string> mã các dòng sổ đã thêm
     */
    public static function ghiDePhieu(array $moi, string $lyDo, string $luc): array
    {
        $phien = KhoTam::lay('phien')[$moi['phien']];
        $tatCa = KhoTam::lay('phieu');
        $cu = $tatCa[$moi['ma']] ?? null;
        $dongCu = $cu['dong'] ?? [];

        $tatCa[$moi['ma']] = [
            'ma' => $moi['ma'], 'phien' => $moi['phien'], 'kenh' => $moi['kenh'],
            'gio' => $cu['gio'] ?? substr($luc, 11, 5),
            'so_don' => $cu['so_don'] ?? $moi['so_don'],
            'dong' => $moi['dong'],
            'ban_cu' => [...($cu['ban_cu'] ?? []), [
                'luc' => $luc, 'nguoi' => NguoiDung::hienTaiId(), 'dong' => $dongCu, 'ly_do' => $lyDo, 'them_moi' => $cu === null,
            ]],
        ];
        KhoTam::dat('phieu', $tatCa);

        $dongSo = [];

        if ($phien['trang_thai'] !== self::DA_XAC_NHAN) {
            return $dongSo;
        }

        foreach (array_keys($dongCu + $moi['dong']) as $sp) {
            $lech = ($moi['dong'][$sp] ?? 0) - ($dongCu[$sp] ?? 0);

            if ($lech !== 0 && DanhMuc::tim($sp)['tru_ton']) {
                $dongSo[] = self::dongXuat($phien, SoCai::XUAT_DON, $sp, -$lech, "Sửa theo file Excel · {$moi['ma']}", $luc);
            }
        }

        return $dongSo;
    }

    // ---------------------------------------------------------------- thống kê ngày

    /**
     * Thống kê ngày: cột theo phiên và kênh, tính từ dòng phiếu; HT, NS tính vào tổng, quà và bù hàng tách riêng.
     *
     * @return array{cot: list<array{khoa: string, phien: string, ten_phien: string, kenh: string}>,
     *     dong: array<string, array>, tong: array}
     */
    public static function thongKeNgay(string $ngay): array
    {
        $phieu = self::phieu(['ngay' => $ngay]);
        $cot = [];

        foreach (self::theoNgay($ngay) as $maPhien => $p) {
            foreach (self::KENH as $kenh) {
                if ($phieu->where('phien', $maPhien)->where('kenh', $kenh)->isNotEmpty()) {
                    $cot[] = ['khoa' => "{$maPhien}|{$kenh}", 'phien' => $maPhien, 'ten_phien' => $p['ten'], 'kenh' => $kenh];
                }
            }
        }

        $boSung = self::boSung(['ngay' => $ngay]);
        $dong = [];

        foreach (DanhMuc::sanPham() as $sp => $s) {
            $theoCot = [];

            foreach ($cot as $c) {
                $theoCot[$c['khoa']] = (int) $phieu->where('phien', $c['phien'])->where('kenh', $c['kenh'])
                    ->sum(fn (array $r): int => $r['dong'][$sp] ?? 0);
            }

            $cuaSp = $boSung->where('sp', $sp);
            $ht = (int) $cuaSp->where('ly_do_key', 'hoa_toc')->sum('so_luong');
            $ns = (int) $cuaSp->where('ly_do_key', 'ngoai_san')->sum('so_luong');
            $them = (int) $cuaSp->whereIn('ly_do_key', ['qua', 'bu'])->sum('so_luong');
            $tong = array_sum($theoCot) + $ht + $ns;

            if (! $s['vao_thong_ke'] || (! $s['dang_dung'] && $tong + $them === 0)) {
                continue;
            }

            $dong[$sp] = [
                'sp' => $sp, 'ten_sp' => $s['ten'], 'theo_cot' => $theoCot,
                'ht' => $ht, 'ns' => $ns, 'tong' => $tong, 'bo_sung' => $them,
            ];
        }

        $tongCot = [];

        foreach ($cot as $c) {
            $tongCot[$c['khoa']] = array_sum(array_map(fn (array $d): int => $d['theo_cot'][$c['khoa']], $dong));
        }

        return [
            'cot' => $cot,
            'dong' => $dong,
            'tong' => [
                'theo_cot' => $tongCot,
                'ht' => array_sum(array_column($dong, 'ht')),
                'ns' => array_sum(array_column($dong, 'ns')),
                'tong' => array_sum(array_column($dong, 'tong')),
                'bo_sung' => array_sum(array_column($dong, 'bo_sung')),
            ],
        ];
    }
}
