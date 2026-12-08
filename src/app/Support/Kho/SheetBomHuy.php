<?php

namespace App\Support\Kho;

use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Đọc file CSV tải từ tab Bom-Hủy của sheet ĐƠN HÀNG (Google Sheets: Tệp → Tải xuống → .csv khi đang mở tab Bom-Hủy).
 *
 * Dòng đầu tab là "Số đơn hàng đã bắn", dòng tiêu đề có MÃ ĐƠN HÀNG, NGÀY GIỜ XỬ LÝ, MÃ2 và ĐƠN VỊ; sau đó là các cột ghi chú (E–H).
 * Giờ trên sheet hiển thị dạng M/d/yyyy H:mm:ss; chữ gốc của mọi ô được giữ để màn web hiện y như sheet.
 */
class SheetBomHuy
{
    /** Số dòng đầu được dò tìm dòng tiêu đề. */
    private const DONG_TIM_TIEU_DE = 10;

    /**
     * Mọi dòng sau dòng tiêu đề tới dòng cuối có chữ, kể cả dòng trống ở giữa, để số dòng khớp sheet. luc là 'Y-m-d H:i:s' hoặc null;
     * gio, ma2, don_vi và khac (các cột sau ĐƠN VỊ) là chữ gốc trên sheet; ma2 null nếu file không có cột MÃ2.
     *
     * @return list<array{dong: int, ma: string, luc: ?string, gio: string, ma2: ?string, don_vi: string, khac: list<string>}>
     *
     * @throws LoiNghiepVu khi không mở được file hoặc không thấy cột MÃ ĐƠN HÀNG và NGÀY GIỜ XỬ LÝ
     */
    public static function doc(string $duongDan): array
    {
        $noiDung = @file_get_contents($duongDan);

        if ($noiDung === false) {
            throw new LoiNghiepVu('Không đọc được file đã tải lên.');
        }

        $noiDung = preg_replace('/\A\xEF\xBB\xBF/', '', $noiDung);
        $dongDau = strtok($noiDung, "\n") ?: '';
        $phanCach = substr_count($dongDau, ';') > substr_count($dongDau, ',') ? ';' : ',';

        $tep = fopen('php://temp', 'r+');
        fwrite($tep, $noiDung);
        rewind($tep);

        $cot = null;
        $ra = [];
        $so = 0;
        $coChu = 0; // số phần tử của $ra tới dòng cuối có chữ

        while (($o = fgetcsv($tep, null, $phanCach, '"', '')) !== false) {
            $so++;

            if ($cot === null) {
                $cot = $so <= self::DONG_TIM_TIEU_DE ? self::cotTieuDe($o) : throw self::loiTieuDe();

                continue;
            }

            $o = array_map(fn ($o1): string => trim((string) $o1), $o);
            $khac = array_slice($o, $cot['sau']);

            while ($khac !== [] && end($khac) === '') {
                array_pop($khac);
            }

            $gio = $o[$cot['luc']] ?? '';
            $ra[] = [
                'dong' => $so, 'ma' => self::boSoMu($o[$cot['ma']] ?? ''), 'luc' => self::gio($gio), 'gio' => $gio,
                'ma2' => $cot['ma2'] === null ? null : ($o[$cot['ma2']] ?? ''),
                'don_vi' => $cot['don_vi'] === null ? '' : ($o[$cot['don_vi']] ?? ''), 'khac' => $khac,
            ];

            if (implode('', $o) !== '') {
                $coChu = count($ra);
            }
        }

        fclose($tep);

        return $cot === null ? throw self::loiTieuDe() : array_slice($ra, 0, $coChu);
    }

    /** @return array{ma: int, luc: int, ma2: ?int, don_vi: ?int, sau: int}|null vị trí cột nếu đây là dòng tiêu đề; sau là cột ghi chú đầu tiên */
    private static function cotTieuDe(array $o): ?array
    {
        $ma = $luc = $ma2 = $donVi = null;

        foreach ($o as $i => $o1) {
            $chu = Str::lower(Str::ascii(trim((string) $o1)));
            $ma ??= str_contains($chu, 'ma don hang') ? $i : null;
            $luc ??= str_contains($chu, 'ngay gio') ? $i : null;
            $ma2 ??= $chu === 'ma2' ? $i : null;
            $donVi ??= $chu === 'don vi' ? $i : null;
        }

        return $ma === null || $luc === null ? null : [
            'ma' => $ma, 'luc' => $luc, 'ma2' => $ma2, 'don_vi' => $donVi, 'sau' => max($ma, $luc, $ma2 ?? 0, $donVi ?? 0) + 1,
        ];
    }

    private static function loiTieuDe(): LoiNghiepVu
    {
        return new LoiNghiepVu('Không thấy cột MÃ ĐƠN HÀNG và NGÀY GIỜ XỬ LÝ. Hãy tải đúng tab Bom-Hủy dạng .csv.');
    }

    /**
     * Mã toàn số bị sheet đổi sang số mũ (8.59342523112E+11) được viết lại đủ chữ số nếu còn đủ.
     * Thiếu chữ số (8.59343E+11) thì giữ nguyên để bị báo sai.
     */
    private static function boSoMu(string $ma): string
    {
        if (preg_match('/\A(\d+)(?:\.(\d+))?E\+?(\d+)\z/i', $ma, $m) !== 1) {
            return $ma;
        }

        $le = $m[2] ?? '';

        return strlen($le) === (int) $m[3] ? ltrim($m[1].$le, '0') : $ma;
    }

    /** Giờ bắn trên sheet thành 'Y-m-d H:i:s'; trống, 0 hoặc lỗi công thức thành null. */
    public static function gio(string $o): ?string
    {
        $o = trim($o);

        if (is_numeric($o)) {
            $so = (float) $o;

            // Số ngày kiểu Excel/Sheets, tính từ 30/12/1899 (tới năm 9999). Tính theo UTC: múi giờ Việt Nam năm 1899 lệch +7:06:30, làm sai 6 phút 30 giây.
            return $so < 20000 || $so >= 2958466 ? null : Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')->addSeconds((int) round($so * 86400))->format('Y-m-d H:i:s');
        }

        if (preg_match('/\A(\d{1,2})\/(\d{1,2})\/(\d{4})(?:[ T]+(\d{1,2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?)?\z/', $o, $m) === 1) {
            // Sheet hiển thị tháng trước (M/d/yyyy); số đầu lớn hơn 12 thì chắc chắn là ngày.
            [$thang, $ngay] = (int) $m[1] > 12 ? [(int) $m[2], (int) $m[1]] : [(int) $m[1], (int) $m[2]];

            return self::ghepGio((int) $m[3], $thang, $ngay, (int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0));
        }

        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/', $o, $m) === 1) {
            return self::ghepGio((int) $m[1], (int) $m[2], (int) $m[3], (int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0));
        }

        return null;
    }

    private static function ghepGio(int $nam, int $thang, int $ngay, int $gio, int $phut, int $giay): ?string
    {
        // Ô giờ bằng 0 trên sheet hiện thành 12/30/1899 0:00:00, nghĩa là chưa có giờ.
        if ($nam < 2000 || ! checkdate($thang, $ngay, $nam) || $gio > 23 || $phut > 59 || $giay > 59) {
            return null;
        }

        return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $nam, $thang, $ngay, $gio, $phut, $giay);
    }
}
