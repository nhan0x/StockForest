<?php

namespace App\Support;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\PhienInDon;
use App\Filament\Pages\VanDon;
use App\Models\OpsPrintDayState;
use App\Support\Kho\DanhMuc;
use App\Support\Kho\DongHo;
use App\Support\Kho\HoanHang;
use App\Support\Kho\Mau\DonHangMau;
use App\Support\Kho\Mau\LichSuMau;
use App\Support\Kho\VanDonKho;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Xuất file Excel (.xlsx) tổng hợp Đơn hàng theo khoảng ngày (mặc định 7 ngày gần nhất)
 * với đầy đủ các sheet và cột thay thế Google Sheet ĐƠN HÀNG.
 */
class BaoCaoTuanExporter
{
    public const MAC_DINH_TU = '2026-11-21';

    public const MAC_DINH_DEN = DongHo::HOM_NAY; // 2026-11-27

    /** @return array{filename: string, binary: string} */
    public static function export(?string $tuNgay = null, ?string $denNgay = null): array
    {
        $homNay = Carbon::now('Asia/Ho_Chi_Minh')->toDateString();
        $tu = $tuNgay ?: Carbon::now('Asia/Ho_Chi_Minh')->subDays(6)->toDateString();
        $den = $denNgay ?: $homNay;

        if ($tu > $den) {
            [$tu, $den] = [$den, $tu];
        }

        $ngayList = self::danhSachNgay($tu, $den);
        $vanDonRows = self::duLieuVanDon($tu, $den);
        $sanPhamRows = self::duLieuSanPham($ngayList);
        $tongHopRows = self::duLieuTongHop($ngayList, $vanDonRows, $sanPhamRows);
        $hoanRows = self::duLieuHangHoan($tu, $den);

        $writer = (new SimpleXlsxWriter)
            ->addSheet(
                'Tong hop theo ngay',
                [
                    'Ngày',
                    'Tổng mã vận đơn',
                    'SHOPEE EX',
                    'J&T',
                    'BEST',
                    'GHN',
                    'Hoả tốc / Ngoài sàn / Khác',
                    'Tổng SP xuất',
                    'Quà / Ngoài file',
                    'Trạng thái ngày',
                ],
                $tongHopRows,
            )
            ->addSheet(
                'Thong ke san pham',
                [
                    'Ngày',
                    'Mã SP',
                    'Tên sản phẩm',
                    'Shopee',
                    'TikTok',
                    'Quà / Ngoài file',
                    'Tổng xuất',
                ],
                $sanPhamRows,
            )
            ->addSheet(
                'Ma van don',
                [
                    'Ngày',
                    'Mã vận đơn',
                    'Đơn vị vận chuyển',
                    'Kênh',
                    'Phiên',
                    'Nguồn',
                    'Giờ thêm',
                    'Người ghi',
                    'Trạng thái',
                ],
                $vanDonRows,
            )
            ->addSheet(
                'Hang hoan & Ho so',
                [
                    'Phân loại',
                    'Mã kiện / Hồ sơ',
                    'Mã vận đơn / Tham chiếu',
                    'ĐVVC / Sàn',
                    'Ngày ghi nhận',
                    'Trạng thái',
                    'Đạt',
                    'Lỗi / Thiếu',
                    'Ghi chú',
                ],
                $hoanRows,
            );

        $tenTu = Carbon::parse($tu)->format('d-m');
        $tenDen = Carbon::parse($den)->format('d-m');

        return [
            'filename' => "StockForest_DonHang_{$tenTu}_den_{$tenDen}.xlsx",
            'binary' => $writer->toBinary(),
        ];
    }

    /** @return list<string> */
    private static function danhSachNgay(string $tu, string $den): array
    {
        $ds = [];
        $cur = Carbon::parse($tu);
        $end = Carbon::parse($den);

        while ($cur->lte($end)) {
            $ds[] = $cur->toDateString();
            $cur->addDay();
        }

        return $ds;
    }

    /** @return list<list<int|string>> */
    private static function duLieuVanDon(string $tu, string $den): array
    {
        $rows = [];
        $daCo = [];

        // 1. Mã vận đơn thật đã import từ file Google Sheet ĐƠN HÀNG (ưu tiên) + dữ liệu đa ngày.
        $nguonVanDon = array_replace(VanDonKho::tatCaTho(), SheetDonHangData::vanDon());
        foreach ($nguonVanDon as $ma => $d) {
            $ngay = (string) ($d['ngay'] ?? '');
            if ($ngay < $tu || $ngay > $den) {
                continue;
            }
            $daCo[$ma] = true;
            $rows[] = [
                $ngay,
                $ma,
                DanhMuc::tenDonVi($d['don_vi']),
                (string) ($d['kenh'] ?? '—'),
                (string) ($d['phien'] ?? '—'),
                VanDonKho::NGUON[$d['nguon'] ?? 'skill'] ?? 'Bot in đơn gửi',
                (string) ($d['them_luc'] ?? ''),
                (string) ($d['nguoi'] ?? ''),
                VanDonKho::TRANG_THAI[$d['trang_thai'] ?? VanDonKho::DA_IN][0] ?? 'Đã in',
            ];
        }

        // 2. Mã hoả tốc / ngoài sàn khai tay trong ngày hôm nay (27/11) nếu có.
        if ($tu <= DongHo::HOM_NAY && $den >= DongHo::HOM_NAY) {
            foreach (VanDon::danhSach() as $ma => $d) {
                if (isset($daCo[$ma])) {
                    continue;
                }
                $rows[] = [
                    DongHo::HOM_NAY,
                    $ma,
                    (string) ($d['don_vi'] ?? ''),
                    (string) ($d['kenh'] ?? '—'),
                    (string) ($d['phien'] ?? 'Phiên 1'),
                    'Khai tay',
                    (string) ($d['gio_them'] ?? ''),
                    VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1',
                    (string) ($d['trang_thai'] ?? 'Khai tay'),
                ];
            }
        }

        usort($rows, fn (array $a, array $b): int => [$b[0], $b[6], $a[1]] <=> [$a[0], $a[6], $b[1]]);

        return $rows;
    }

    /**
     * @param  list<string>  $ngayList
     * @return list<list<int|string>>
     */
    private static function duLieuSanPham(array $ngayList): array
    {
        $rows = [];
        $sanPham = DuLieuMau::sanPham();
        $sheetThongKe = SheetDonHangData::thongKeNgay();
        $lichSuXuat = LichSuMau::xuatTheoNgay();

        // Ngày 26/11 dự phòng từ DonHangMau::phieu() + boSung()
        $xuat26 = [];
        $boSung26 = [];
        $phienMau = DonHangMau::phien();
        foreach (DonHangMau::phieu() as $p) {
            if (($phienMau[$p['phien']]['ngay'] ?? null) !== '2026-11-26') {
                continue;
            }
            $kenh = $p['kenh'];
            foreach ($p['dong'] as $sp => $sl) {
                $xuat26[$sp][$kenh] = ($xuat26[$sp][$kenh] ?? 0) + $sl;
            }
        }
        foreach (DonHangMau::boSung() as $b) {
            if (($b['ngay'] ?? null) === '2026-11-26') {
                $boSung26[$b['sp']] = ($boSung26[$b['sp']] ?? 0) + (int) $b['so_luong'];
            }
        }

        // Ngày 27/11 từ PhienInDon (phiên đã nộp + phiên hiện tại + các cột Thiếu/Tiktok/NS/HT của bảng thống kê)
        $xuat27 = [];
        foreach (PhienInDon::lichSuPhien() as $item) {
            foreach ($item['theo_san_pham'] ?? [] as $sp => $so) {
                $xuat27[$sp]['Shopee'] = ($xuat27[$sp]['Shopee'] ?? 0) + (int) ($so['Shopee'] ?? 0);
                $xuat27[$sp]['TikTok'] = ($xuat27[$sp]['TikTok'] ?? 0) + (int) ($so['TikTok'] ?? 0);
            }
        }
        foreach (PhienInDon::theoSanPhamPhienHienTai() as $sp => $so) {
            $xuat27[$sp]['Shopee'] = ($xuat27[$sp]['Shopee'] ?? 0) + (int) ($so['Shopee'] ?? 0);
            $xuat27[$sp]['TikTok'] = ($xuat27[$sp]['TikTok'] ?? 0) + (int) ($so['TikTok'] ?? 0);
        }

        $boSung27 = [];
        foreach (PhienInDon::cotPhuNgay() as $khoa => $cot) {
            $boSung27[(string) $khoa] = array_sum($cot);
        }

        $coBangPhienDb = Schema::hasTable('ops_print_day_states');
        $ngayCoDb = $coBangPhienDb
            ? OpsPrintDayState::query()->whereIn('business_date', $ngayList)->pluck('business_date')->flip()
            : collect();
        $homNayThuc = DongHo::homNay();

        foreach ($ngayList as $ngay) {
            if ($ngayCoDb->has($ngay) || $ngay === $homNayThuc) {
                $theoSp = PhienInDon::theoSanPhamCaNgay($ngay === $homNayThuc ? null : $ngay);
                $cotPhu = PhienInDon::cotPhuNgay($ngay === $homNayThuc ? null : $ngay);
                $coSoThuc = false;

                foreach ($sanPham as $khoa => $info) {
                    $sh = (int) ($theoSp[$khoa]['Shopee'] ?? 0);
                    $tt = (int) ($theoSp[$khoa]['TikTok'] ?? 0);
                    $nf = (int) array_sum($cotPhu[$khoa] ?? []);
                    if ($sh + $tt + $nf === 0) {
                        continue;
                    }
                    $coSoThuc = true;
                    $rows[] = [$ngay, $khoa, $info['ten'], $sh, $tt, $nf, $sh + $tt + $nf];
                }

                if ($coSoThuc || $ngay !== DongHo::HOM_NAY) {
                    continue;
                }
            }

            if ($ngay === DongHo::HOM_NAY) {
                foreach ($sanPham as $khoa => $info) {
                    $sh = (int) ($xuat27[$khoa]['Shopee'] ?? 0);
                    $tt = (int) ($xuat27[$khoa]['TikTok'] ?? 0);
                    $nf = (int) ($boSung27[$khoa] ?? 0);
                    if ($sh + $tt + $nf === 0) {
                        continue;
                    }
                    $rows[] = [$ngay, $khoa, $info['ten'], $sh, $tt, $nf, $sh + $tt + $nf];
                }
            } elseif (isset($sheetThongKe[$ngay]['san_pham'])) {
                foreach ($sheetThongKe[$ngay]['san_pham'] as $khoa => $so) {
                    $sh = (int) ($so['Shopee'] ?? 0);
                    $tt = (int) ($so['TikTok'] ?? 0);
                    $nf = (int) ($so['NS'] ?? 0) + (int) ($so['HT'] ?? 0);
                    $tong = (int) ($so['tong'] ?? ($sh + $tt + $nf));
                    if ($tong === 0) {
                        continue;
                    }
                    $rows[] = [$ngay, $khoa, $sanPham[$khoa]['ten'] ?? $khoa, $sh, $tt, $nf, $tong];
                }
            } elseif ($ngay === '2026-11-26') {
                foreach ($sanPham as $khoa => $info) {
                    $sh = (int) ($xuat26[$khoa]['Shopee'] ?? 0);
                    $tt = (int) ($xuat26[$khoa]['TikTok'] ?? 0);
                    $nf = (int) ($boSung26[$khoa] ?? 0);
                    if ($sh + $tt + $nf === 0) {
                        continue;
                    }
                    $rows[] = [$ngay, $khoa, $info['ten'], $sh, $tt, $nf, $sh + $tt + $nf];
                }
            } elseif (isset($lichSuXuat[$ngay])) {
                foreach ($lichSuXuat[$ngay] as $khoa => $tong) {
                    $sh = (int) round($tong * 0.25);
                    $tt = $tong - $sh;
                    $rows[] = [$ngay, $khoa, $sanPham[$khoa]['ten'] ?? $khoa, $sh, $tt, 0, $tong];
                }
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $ngayList
     * @param  list<list<int|string>>  $vanDonRows
     * @param  list<list<int|string>>  $sanPhamRows
     * @return list<list<int|string>>
     */
    private static function duLieuTongHop(array $ngayList, array $vanDonRows, array $sanPhamRows): array
    {
        $vdTheoNgay = [];
        foreach ($vanDonRows as $r) {
            $ngay = $r[0];
            $dv = $r[2];
            $vdTheoNgay[$ngay]['tong'] = ($vdTheoNgay[$ngay]['tong'] ?? 0) + 1;
            $key = match ($dv) {
                'SHOPEE EX' => 'spx',
                'J&T' => 'jt',
                'BEST' => 'best',
                'GHN' => 'ghn',
                default => 'khac',
            };
            $vdTheoNgay[$ngay][$key] = ($vdTheoNgay[$ngay][$key] ?? 0) + 1;
        }

        $spTheoNgay = [];
        foreach ($sanPhamRows as $r) {
            $ngay = $r[0];
            $spTheoNgay[$ngay]['tong'] = ($spTheoNgay[$ngay]['tong'] ?? 0) + (int) $r[6];
            $spTheoNgay[$ngay]['nf'] = ($spTheoNgay[$ngay]['nf'] ?? 0) + (int) $r[5];
        }

        $rows = [];
        $homNayThuc = DongHo::homNay();
        foreach ($ngayList as $ngay) {
            $v = $vdTheoNgay[$ngay] ?? [];
            $s = $spTheoNgay[$ngay] ?? [];
            $trangThai = match (true) {
                $ngay === $homNayThuc => DoiChieuSalework::daChot() ? 'Đã chốt ngày' : 'Đang mở',
                $ngay === DongHo::HOM_NAY => DoiChieuSalework::daChot('27/11') ? 'Đã chốt ngày' : 'Đang mở',
                $ngay > $homNayThuc => 'Chưa tới',
                default => 'Đã chốt ngày',
            };

            $rows[] = [
                $ngay,
                (int) ($v['tong'] ?? 0),
                (int) ($v['spx'] ?? 0),
                (int) ($v['jt'] ?? 0),
                (int) ($v['best'] ?? 0),
                (int) ($v['ghn'] ?? 0),
                (int) ($v['khac'] ?? 0),
                (int) ($s['tong'] ?? 0),
                (int) ($s['nf'] ?? 0),
                $trangThai,
            ];
        }

        return $rows;
    }

    /** @return list<list<int|string>> */
    private static function duLieuHangHoan(string $tu, string $den): array
    {
        $rows = [];

        foreach (HoanHang::kien() as $k) {
            $ngay = substr((string) ($k['nhan_luc'] ?? $k['tao_luc'] ?? ''), 0, 10);
            if ($ngay !== '' && ($ngay < $tu || $ngay > $den)) {
                continue;
            }
            $rows[] = [
                'Kiện hoàn',
                (string) $k['id'],
                (string) ($k['ma'] ?? ''),
                (string) ($k['ten_don_vi'] ?? ''),
                (string) ($k['nhan_luc'] ?? $k['tao_luc'] ?? ''),
                (string) ($k['ten_trang_thai'] ?? ''),
                (int) ($k['tong_dat'] ?? 0),
                (int) ($k['tong_khong_dat'] ?? 0),
                (string) ($k['ghi_chu'] ?? ''),
            ];
        }

        foreach (HoanHang::hoSo() as $h) {
            $ngay = substr((string) ($h['mo_luc'] ?? ''), 0, 10);
            if ($ngay !== '' && ($ngay < $tu || $ngay > $den)) {
                continue;
            }
            $rows[] = [
                'Hồ sơ trả hàng',
                (string) $h['id'],
                (string) ($h['ma_tham_chieu'] ?? ''),
                trim(($h['san'] ?? '').' · '.($h['shop'] ?? ''), ' ·'),
                (string) ($h['mo_luc'] ?? ''),
                (string) ($h['ten_trang_thai'] ?? ''),
                0,
                0,
                (string) ($h['ghi_chu'] ?? ''),
            ];
        }

        // Bổ sung dữ liệu Bom-Hủy & CASE TRẢ HÀNG HOÀN TIỀN thật từ Google Sheet mới nhất.
        foreach (SheetDonHangData::bomHuy() as $b) {
            $ngay = (string) ($b['ngay'] ?? '');
            if ($ngay !== '' && ($ngay < $tu || $ngay > $den)) {
                continue;
            }
            $rows[] = [
                'Bom-Hủy (Sheet)',
                'BH',
                (string) ($b['ma'] ?? ''),
                DanhMuc::tenDonVi((string) ($b['don_vi'] ?? 'khac')),
                (string) ($b['luc'] ?? $ngay),
                'Bom / Huỷ',
                0,
                0,
                '',
            ];
        }

        foreach (SheetDonHangData::hoSo() as $h) {
            $ngay = (string) ($h['ngay'] ?? '');
            if ($ngay !== '' && ($ngay < $tu || $ngay > $den)) {
                continue;
            }
            $rows[] = [
                'Case trả hàng (Sheet)',
                'CASE',
                (string) ($h['ma'] ?? ''),
                trim(($h['san'] ?? '').' · '.($h['shop'] ?? ''), ' ·'),
                $ngay,
                (string) ($h['trang_thai_goc'] ?: 'Đang xử lý'),
                0,
                0,
                trim(($h['san_pham'] ?? '').' · '.($h['tinh_trang'] ?? '').' · '.($h['ly_do'] ?? ''), ' ·'),
            ];
        }

        return $rows;
    }
}
