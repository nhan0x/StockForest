<?php

namespace App\Support\Kho;

use App\Support\Kho\Mau\DonHangMau;
use Illuminate\Support\Collection;

/**
 * Đối chiếu cuối ngày giữa phiếu skill gửi và file Excel Salework, kèm khoá ngày.
 * Bản phác thảo không đọc file tải lên: "file Excel" là bản chụp dựng sẵn từ phiếu lúc nạp.
 * Ngày đã chốt chặn mọi thao tác thuộc ngày đó, cho cả hai vai.
 */
class DoiChieuNgay
{
    public const KHOP = 'khop';

    public const LECH = 'lech';

    public const SKILL_THIEU = 'skill_thieu';

    public const KHONG_CO_EXCEL = 'khong_co_excel';

    public const CHO_FILE = 'cho_file';

    /** khóa => [nhãn, màu] */
    public const KET_QUA = [
        self::KHOP => ['Khớp', 'success'],
        self::LECH => ['Lệch số lượng', 'danger'],
        self::SKILL_THIEU => ['Bot in đơn gửi thiếu', 'danger'],
        self::KHONG_CO_EXCEL => ['Không có trong Excel', 'danger'],
        self::CHO_FILE => ['Chờ file Excel', 'gray'],
    ];

    public const LY_DO = [
        'doc_sai' => 'Bot in đơn đọc sai số lượng',
        'bo_sot' => 'Bot in đơn bỏ sót phiếu',
        'excel_thieu' => 'File Excel lọc thiếu phiếu',
        'phieu_huy' => 'Phiếu bị huỷ',
        'khac' => 'Khác',
    ];

    /** Hai lý do cho phép "Sửa theo file Excel". */
    public const LY_DO_SUA_DUOC = ['doc_sai', 'bo_sot'];

    public const KICH_BAN = ['lech' => 'Có lệch', 'khop' => 'Khớp'];

    // ---------------------------------------------------------------- khoá ngày

    public static function daKhoa(string $ngay): bool
    {
        return (KhoTam::lay('doi_chieu')[$ngay]['chot'] ?? null) !== null;
    }

    /** @return array{nguoi: string, ten_nguoi: string, luc: string}|null */
    public static function thongTinKhoa(string $ngay): ?array
    {
        $chot = KhoTam::lay('doi_chieu')[$ngay]['chot'] ?? null;

        return $chot === null ? null : $chot + ['ten_nguoi' => NguoiDung::ten($chot['nguoi'])];
    }

    public static function thongBaoKhoa(string $ngay): string
    {
        return 'Ngày '.DongHo::ngayNgan($ngay).' đã chốt. Admin mở khoá trước khi sửa.';
    }

    public static function chanNeuKhoa(string $ngay): void
    {
        if (self::daKhoa($ngay)) {
            throw new LoiNghiepVu(self::thongBaoKhoa($ngay));
        }
    }

    /** Các lần chốt và mở khoá của một ngày, cũ trước. @return list<array<string, mixed>> */
    public static function lichSuKhoa(string $ngay): array
    {
        return array_map(
            fn (array $d): array => $d + ['ten_nguoi' => NguoiDung::ten($d['nguoi'])],
            KhoTam::lay('doi_chieu')[$ngay]['nhat_ky_khoa'] ?? [],
        );
    }

    private static function banGhi(string $ngay): array
    {
        return KhoTam::lay('doi_chieu')[$ngay]
            ?? ['file' => null, 'excel' => [], 'ly_do' => [], 'chot' => null, 'nhat_ky_khoa' => []];
    }

    private static function ghiBanGhi(string $ngay, array $banGhi): void
    {
        $tatCa = KhoTam::lay('doi_chieu');
        $tatCa[$ngay] = $banGhi;
        KhoTam::dat('doi_chieu', $tatCa);
    }

    // ---------------------------------------------------------------- đọc

    /** @return array{ten: string, kich_ban: string, ten_kich_ban: string, luc: string, nguoi: string, ten_nguoi: string}|null */
    public static function file(string $ngay): ?array
    {
        $file = self::banGhi($ngay)['file'];

        return $file === null ? null : $file + [
            'ten_kich_ban' => self::KICH_BAN[$file['kich_ban']],
            'ten_nguoi' => NguoiDung::ten($file['nguoi']),
        ];
    }

    private static function phienSkill(string $ngay): Collection
    {
        return PhienIn::theoNgay($ngay)->where('nguon', 'skill');
    }

    private static function phieuSkill(string $ngay): array
    {
        $phien = self::phienSkill($ngay)->keys()->all();

        return PhienIn::phieu(['ngay' => $ngay])->whereIn('phien', $phien)->all();
    }

    private static function bangNhau(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return $a === $b;
    }

    /** Hợp của phiếu skill gửi và phiếu trong file Excel, ghép theo mã phiếu. */
    public static function phieu(string $ngay): Collection
    {
        $banGhi = self::banGhi($ngay);
        $skill = self::phieuSkill($ngay);
        $excel = $banGhi['excel'];

        return collect(array_keys($skill + $excel))->mapWithKeys(function (string $ma) use ($banGhi, $skill, $excel): array {
            $s = $skill[$ma] ?? null;
            $e = $excel[$ma] ?? null;
            $ketQua = match (true) {
                $banGhi['file'] === null => self::CHO_FILE,
                $s === null => self::SKILL_THIEU,
                $e === null => self::KHONG_CO_EXCEL,
                self::bangNhau($s['dong'], $e['dong']) => self::KHOP,
                default => self::LECH,
            };
            $lyDo = $banGhi['ly_do'][$ma] ?? null;

            return [$ma => [
                'ma' => $ma,
                'phien' => $s['phien'] ?? null,
                'ten_phien' => $s['ten_phien'] ?? null,
                'kenh' => $s['kenh'] ?? $e['kenh'],
                'dong_skill' => $s['dong'] ?? null,
                'dong_excel' => $e['dong'] ?? null,
                'sp_skill' => $s === null ? null : array_sum($s['dong']),
                'sp_excel' => $e === null ? null : array_sum($e['dong']),
                'ket_qua' => $ketQua,
                'ten_ket_qua' => self::KET_QUA[$ketQua][0],
                'mau' => self::KET_QUA[$ketQua][1],
                'da_sua' => $s['da_sua'] ?? false,
                'ly_do' => $lyDo === null ? null : $lyDo + [
                    'ten_loai' => self::LY_DO[$lyDo['loai']],
                    'ten_nguoi' => NguoiDung::ten($lyDo['nguoi']),
                ],
                'can_ly_do' => ! in_array($ketQua, [self::KHOP, self::CHO_FILE], true),
            ]];
        });
    }

    /** Số phiếu không khớp mà chưa ghi lý do. */
    public static function soPhieuChuaXuLy(string $ngay): int
    {
        return self::phieu($ngay)->filter(fn (array $r): bool => $r['can_ly_do'] && $r['ly_do'] === null)->count();
    }

    /** @return array{ma: string, ten: string, mau: string, chua_ly_do: int} */
    public static function trangThai(string $ngay): array
    {
        $con = 0;
        [$ma, $ten, $mau] = match (true) {
            self::daKhoa($ngay) => ['da_chot', 'Đã chốt', 'success'],
            self::phienSkill($ngay)->isEmpty() => ['khong_co_du_lieu', 'Chưa có dữ liệu bot in đơn', 'gray'],
            self::file($ngay) === null => ['cho_file', 'Chờ file Excel', 'warning'],
            default => ($con = self::soPhieuChuaXuLy($ngay)) > 0
                ? ['con_lech', "{$con} phiếu cần lý do", 'danger']
                : ['cho_chot', 'Chờ chốt', 'info'],
        };

        return ['ma' => $ma, 'ten' => $ten, 'mau' => $mau, 'chua_ly_do' => $con];
    }

    /** Mọi thứ màn Đối chiếu cần cho một ngày. */
    public static function ketQua(string $ngay): array
    {
        $phieu = self::phieu($ngay);
        $dem = $phieu->countBy('ket_qua');

        return [
            'ngay' => $ngay,
            'co_du_lieu' => self::phienSkill($ngay)->isNotEmpty(),
            'file' => self::file($ngay),
            'chot' => self::thongTinKhoa($ngay),
            'trang_thai' => self::trangThai($ngay),
            'phieu' => $phieu->all(),
            'dem' => collect([self::KHOP, self::LECH, self::SKILL_THIEU, self::KHONG_CO_EXCEL])
                ->mapWithKeys(fn (string $k): array => [$k => $dem[$k] ?? 0])->all(),
            'chua_ly_do' => self::soPhieuChuaXuLy($ngay),
        ];
    }

    /** @return list<array{sp: string, ten_sp: string, skill: ?int, excel: ?int, lech: bool}> */
    public static function chiTietPhieu(string $ngay, string $maPhieu): array
    {
        $r = self::phieu($ngay)[$maPhieu] ?? null;

        if ($r === null) {
            return [];
        }

        $coFile = $r['ket_qua'] !== self::CHO_FILE;

        return collect(array_keys(($r['dong_skill'] ?? []) + ($r['dong_excel'] ?? [])))
            ->map(function (string $sp) use ($r, $coFile): array {
                $skill = $r['dong_skill'][$sp] ?? 0;
                $excel = $r['dong_excel'][$sp] ?? 0;

                return [
                    'sp' => $sp, 'ten_sp' => DanhMuc::ten($sp), 'skill' => $skill,
                    'excel' => $coFile ? $excel : null, 'lech' => $coFile && $skill !== $excel,
                ];
            })
            ->all();
    }

    /**
     * So theo sản phẩm. 'so_kho' cộng các dòng sổ xuất của những phiên trong ngày (gồm hàng bổ sung và dòng đảo),
     * null khi sản phẩm chưa có dòng nào và ngày chưa xác nhận phiên nào.
     */
    public static function theoSanPham(string $ngay): Collection
    {
        $phieu = self::phieu($ngay);
        $coFile = self::file($ngay) !== null;
        $phien = self::phienSkill($ngay);
        $maPhien = $phien->keys()->all();
        $daXacNhan = $phien->contains('trang_thai', PhienIn::DA_XAC_NHAN);
        $boSung = PhienIn::boSung(['ngay' => $ngay]);
        $soKho = [];

        foreach (SoCai::tho() as $d) {
            if (($d['ref']['loai'] ?? null) === 'phien' && in_array($d['ref']['id'], $maPhien, true)) {
                $soKho[$d['sp']] = ($soKho[$d['sp']] ?? 0) - $d['so_luong'];
            }
        }

        return DanhMuc::sanPham()
            ->map(function (array $s, string $sp) use ($phieu, $coFile, $daXacNhan, $boSung, $soKho): array {
                $skill = (int) $phieu->sum(fn (array $r): int => $r['dong_skill'][$sp] ?? 0);
                $excel = $coFile ? (int) $phieu->sum(fn (array $r): int => $r['dong_excel'][$sp] ?? 0) : null;

                return [
                    'sp' => $sp,
                    'ten_sp' => $s['ten'],
                    'skill' => $skill,
                    'excel' => $excel,
                    'chenh' => $coFile ? $skill - $excel : null,
                    'ngoai_file' => (int) $boSung->where('sp', $sp)->sum('so_luong'),
                    'so_kho' => $daXacNhan ? ($soKho[$sp] ?? 0) : null,
                ];
            })
            ->filter(fn (array $r): bool => $r['skill'] > 0 || $r['excel'] > 0 || $r['ngoai_file'] > 0 || $r['so_kho'] > 0)
            ->values();
    }

    /** Chỉ dòng đáng chú ý: có chênh với Excel, hoặc có hàng ngoài file. */
    public static function sanPhamCanXem(string $ngay): Collection
    {
        return self::theoSanPham($ngay)
            ->filter(fn (array $r): bool => (int) $r['chenh'] !== 0 || $r['ngoai_file'] > 0)
            ->values();
    }

    /**
     * Số đơn khớp mã vận đơn theo kênh: bỏ mã khai tay, mã Huỷ, mã In lỗi.
     *
     * @return array{kenh: array<string, array{so_don: int, so_ma: int, chenh: int, khop: bool}>, so_don: int, so_ma: int, khop: bool}
     */
    public static function khopMaDon(string $ngay): array
    {
        $phieu = collect(self::phieuSkill($ngay));
        $phien = self::phienSkill($ngay)->keys()->all();
        $dem = array_fill_keys(PhienIn::KENH, 0);

        foreach (VanDonKho::tatCaTho() as $d) {
            if ($d['ngay'] === $ngay && in_array($d['phien'], $phien, true) && isset($dem[$d['kenh']])
                && $d['nguon'] !== 'khai_tay' && ! in_array($d['trang_thai'], VanDonKho::BI_LOAI, true)) {
                $dem[$d['kenh']]++;
            }
        }

        $kenh = [];

        foreach ($dem as $ten => $soMa) {
            $soDon = (int) $phieu->where('kenh', $ten)->sum('so_don');

            if ($soDon === 0 && $soMa === 0) {
                continue;
            }

            $kenh[$ten] = ['so_don' => $soDon, 'so_ma' => $soMa, 'chenh' => $soMa - $soDon, 'khop' => $soMa === $soDon];
        }

        return [
            'kenh' => $kenh,
            'so_don' => array_sum(array_column($kenh, 'so_don')),
            'so_ma' => array_sum(array_column($kenh, 'so_ma')),
            'khop' => ! in_array(false, array_column($kenh, 'khop'), true),
        ];
    }

    // ---------------------------------------------------------------- thao tác

    public static function lyDoKhongNapFile(string $ngay): ?string
    {
        return match (true) {
            ! Quyen::co('doi_chieu') => 'Bạn không có quyền nạp file.',
            self::daKhoa($ngay) => self::thongBaoKhoa($ngay),
            self::phienSkill($ngay)->isEmpty() => 'Ngày này bot in đơn chưa gửi dữ liệu.',
            default => null,
        };
    }

    /** Nạp file (kết quả dựng sẵn). Nạp lại thì lý do cũ không còn giá trị. */
    public static function napFile(string $ngay, string $kichBan, string $tenFile = 'xuat_nhap.xlsx'): array
    {
        Quyen::yeuCau('doi_chieu');

        if (($loi = self::lyDoKhongNapFile($ngay)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        if (! isset(self::KICH_BAN[$kichBan])) {
            throw new LoiNghiepVu('Chọn kết quả mẫu.');
        }

        $luc = DongHo::bayGio();
        $banGhi = self::banGhi($ngay);
        $cu = $banGhi['file'];
        $banGhi['file'] = ['ten' => $tenFile, 'kich_ban' => $kichBan, 'luc' => $luc, 'nguoi' => NguoiDung::hienTaiId()];
        $banGhi['excel'] = DonHangMau::excelDungSan($ngay, $kichBan, self::phieuSkill($ngay));
        $banGhi['ly_do'] = [];
        self::ghiBanGhi($ngay, $banGhi);

        NhatKy::ghi('Đối chiếu', 'Ngày '.DongHo::ngayNgan($ngay), 'File Excel', $cu['ten'] ?? null, "{$tenFile} · mẫu ".self::KICH_BAN[$kichBan], '', $luc);

        return self::ketQua($ngay);
    }

    public static function lyDoKhongGhiLyDo(string $ngay, string $maPhieu): ?string
    {
        $r = self::phieu($ngay)[$maPhieu] ?? null;

        return match (true) {
            ! Quyen::co('doi_chieu') => 'Bạn không có quyền ghi lý do.',
            self::daKhoa($ngay) => self::thongBaoKhoa($ngay),
            $r === null || ! $r['can_ly_do'] => 'Phiếu này không cần ghi lý do.',
            default => null,
        };
    }

    /** Ghi hoặc sửa lý do lệch. 'loai' nhận khóa hoặc nhãn. */
    public static function ghiLyDo(string $ngay, string $maPhieu, string $loai, ?string $ghiChu = null): void
    {
        Quyen::yeuCau('doi_chieu');

        if (($loi = self::lyDoKhongGhiLyDo($ngay, $maPhieu)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        $khoa = isset(self::LY_DO[$loai]) ? $loai : array_search($loai, self::LY_DO, true);

        if ($khoa === false) {
            throw new LoiNghiepVu('Chọn lý do.');
        }

        $luc = DongHo::bayGio();
        $banGhi = self::banGhi($ngay);
        $cu = $banGhi['ly_do'][$maPhieu] ?? null;
        $ghiChu = trim((string) $ghiChu);
        $banGhi['ly_do'][$maPhieu] = ['loai' => $khoa, 'ghi_chu' => $ghiChu, 'nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc];
        self::ghiBanGhi($ngay, $banGhi);

        NhatKy::ghi('Đối chiếu', 'Ngày '.DongHo::ngayNgan($ngay)." · {$maPhieu}", 'Lý do lệch', $cu === null ? null : self::LY_DO[$cu['loai']], self::LY_DO[$khoa], $ghiChu, $luc);
    }

    public static function lyDoKhongSuaTheoExcel(string $ngay, string $maPhieu): ?string
    {
        $r = self::phieu($ngay)[$maPhieu] ?? null;

        return match (true) {
            ! Quyen::co('sua_theo_excel') => 'Chỉ Admin được sửa phiếu theo file Excel.',
            self::daKhoa($ngay) => self::thongBaoKhoa($ngay),
            $r === null || ! in_array($r['ket_qua'], [self::LECH, self::SKILL_THIEU], true) => 'Phiếu này không sửa theo file Excel được.',
            ! in_array($r['ly_do']['loai'] ?? null, self::LY_DO_SUA_DUOC, true) => 'Ghi lý do "Bot in đơn đọc sai số lượng" hoặc "Bot in đơn bỏ sót phiếu" trước.',
            default => null,
        };
    }

    /**
     * Thay số của phiếu (hoặc thêm phiếu bị sót) theo file Excel; phiên đã xác nhận thì ghi thêm dòng sổ.
     *
     * @param  ?string  $maPhienNhan  phiên nhận phiếu bị sót, mặc định phiên mới nhất trong ngày
     * @return array{dong_so: list<string>}
     */
    public static function suaTheoExcel(string $ngay, string $maPhieu, string $lyDo, ?string $maPhienNhan = null): array
    {
        Quyen::yeuCau('sua_theo_excel');

        if (($loi = self::lyDoKhongSuaTheoExcel($ngay, $maPhieu)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        if (trim($lyDo) === '') {
            throw new LoiNghiepVu('Nhập lý do sửa.');
        }

        $r = self::phieu($ngay)[$maPhieu];
        $excel = self::banGhi($ngay)['excel'][$maPhieu];
        $maPhien = $r['phien'] ?? $maPhienNhan ?? self::phienSkill($ngay)->keys()->last();

        if (! self::phienSkill($ngay)->has($maPhien)) {
            throw new LoiNghiepVu('Phiên nhận phiếu không thuộc ngày này.');
        }

        $luc = DongHo::bayGio();
        $dongSo = PhienIn::ghiDePhieu([
            'ma' => $maPhieu, 'phien' => $maPhien, 'kenh' => $r['kenh'],
            'so_don' => $excel['so_don'], 'dong' => $excel['dong'],
        ], trim($lyDo), $luc);

        $moTa = fn (?array $dong): ?string => $dong === null
            ? null
            : collect($dong)->map(fn (int $so, string $sp): string => DanhMuc::ten($sp)." {$so}")->implode(', ');
        NhatKy::ghi('Phiên in đơn', "Phiếu {$maPhieu}", 'Sửa theo file Excel', $moTa($r['dong_skill']), $moTa($excel['dong']), trim($lyDo), $luc);

        return ['dong_so' => $dongSo];
    }

    public static function lyDoKhongChot(string $ngay): ?string
    {
        return match (true) {
            ! Quyen::co('chot_ngay') => 'Chỉ Admin được chốt ngày.',
            self::daKhoa($ngay) => 'Ngày này đã chốt.',
            self::phienSkill($ngay)->isEmpty() => 'Ngày này bot in đơn chưa gửi dữ liệu.',
            self::file($ngay) === null => 'Nạp file Excel và so sánh trước.',
            ($con = self::soPhieuChuaXuLy($ngay)) > 0 => "Còn {$con} phiếu không khớp chưa có lý do.",
            self::phienSkill($ngay)->contains('trang_thai', PhienIn::CHO_XAC_NHAN) => 'Còn phiên chưa xác nhận phiếu xuất.',
            default => null,
        };
    }

    public static function chot(string $ngay): void
    {
        Quyen::yeuCau('chot_ngay');

        if (($loi = self::lyDoKhongChot($ngay)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        $luc = DongHo::bayGio();
        $banGhi = self::banGhi($ngay);
        $banGhi['chot'] = ['nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc];
        $banGhi['nhat_ky_khoa'][] = ['loai' => 'chot', 'nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc, 'ly_do' => ''];
        self::ghiBanGhi($ngay, $banGhi);

        NhatKy::ghi('Đối chiếu', 'Ngày '.DongHo::ngayNgan($ngay), 'Khoá ngày', 'Chưa chốt', 'Đã chốt', '', $luc);
    }

    public static function moKhoa(string $ngay, string $lyDo): void
    {
        Quyen::yeuCau('mo_khoa_ngay');

        if (! self::daKhoa($ngay)) {
            throw new LoiNghiepVu('Ngày này chưa chốt.');
        }

        if (trim($lyDo) === '') {
            throw new LoiNghiepVu('Nhập lý do mở khoá.');
        }

        $luc = DongHo::bayGio();
        $banGhi = self::banGhi($ngay);
        $banGhi['chot'] = null;
        $banGhi['nhat_ky_khoa'][] = ['loai' => 'mo_khoa', 'nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc, 'ly_do' => trim($lyDo)];
        self::ghiBanGhi($ngay, $banGhi);

        NhatKy::ghi('Đối chiếu', 'Ngày '.DongHo::ngayNgan($ngay), 'Khoá ngày', 'Đã chốt', 'Đã mở khoá', trim($lyDo), $luc);
    }
}
