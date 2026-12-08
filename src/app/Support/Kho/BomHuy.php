<?php

namespace App\Support\Kho;

use App\Models\OpsBomHuyRow;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Các dòng của màn Bắn đơn hoàn, giữ y như tab Bom-Hủy của sheet ĐƠN HÀNG: mỗi lần bắn thêm một dòng ở cuối
 * (bắn trùng cũng thêm, rồi cả các dòng cùng mã bị tô đỏ như công thức Countif của sheet).
 * Thứ tự: các dòng nhập từ sheet đứng trên, đúng số dòng như sheet; các dòng bắn trên web nối tiếp bên dưới.
 * Cột MÃ2 là hai ký tự đầu mã, cột ĐƠN VỊ tra MÃ2 trong tab ĐVVC. Dòng nhập từ sheet giữ nguyên chữ từng ô của sheet,
 * cả ô lỗi (#REF!, #N/A), cột ghi chú E–H và dòng trống ở giữa.
 * Đổi trạng thái mã vận đơn và kiện hoàn vẫn do HoanHang làm.
 */
class BomHuy
{
    /** Tab ĐVVC của sheet: MÃ2 → đơn vị. "25" là hoả tốc như công thức cột ĐƠN VỊ. */
    public const DON_VI = [
        'G8' => 'GHN', 'GY' => 'GHN', 'CY' => 'GHTK', '85' => 'Tiktok J&T', '86' => 'Tiktok J&T',
        'EU' => 'VNPost Tiết Kiệm', 'TT' => 'Tiktok_BestExpress', 'LM' => 'LAZADA', 'SP' => 'SHOPEE EXPRESS',
        'SH' => 'VIETTEL POST', 'NJ' => 'Tiktok_Ninja', '25' => 'HỎA TỐC', '58' => 'HỎA TỐC J&T',
    ];

    /** Sheet hiện #N/A khi MÃ2 không có trong tab ĐVVC. */
    public const KHONG_CO_DON_VI = '#N/A';

    public const SO_DONG_HIEN = 200;

    /** Các cột ghi chú sau ĐƠN VỊ trên sheet: E, F, G, H. */
    public const SO_COT_KHAC = 4;

    private const TIM_TOI_DA = 100;

    public static function donVi(string $ma): string
    {
        return self::DON_VI[Str::upper(mb_substr(trim($ma), 0, 2))] ?? self::KHONG_CO_DON_VI;
    }

    /** Số dòng (kể cả dòng trống chép từ sheet), để đánh số dòng. */
    public static function tong(): int
    {
        return OpsBomHuyRow::query()->count();
    }

    /** Số đơn đã bắn: dòng có mã. */
    public static function soDon(): int
    {
        return OpsBomHuyRow::query()->where('ma_chuan', '!=', '')->count();
    }

    /** Lần bắn đầu tiên của mã này, để báo bắn trùng. @return array{so_dong: int, ngay_gio: string}|null */
    public static function lanDau(string $ma): ?array
    {
        $d = self::theoThuTu(OpsBomHuyRow::query()->where('ma_chuan', VanDonKho::chuanHoa($ma)))->first();

        return $d === null ? null : ['so_dong' => self::soDong($d), 'ngay_gio' => self::ngayGio($d)];
    }

    /** Thêm dòng cho một lần bắn trên web. $luc là 'Y-m-d H:i:s'. */
    public static function ghiLanBan(string $ma, string $luc, string $nguoi): void
    {
        OpsBomHuyRow::query()->create([
            'ma' => trim($ma), 'ma_chuan' => VanDonKho::chuanHoa($ma), 'luc' => $luc, 'gio_hien' => null,
            'ma2' => mb_substr(trim($ma), 0, 2), 'don_vi' => self::donVi($ma), 'nguon' => 'web', 'nguoi' => $nguoi,
        ]);
    }

    /**
     * Dòng để vẽ màn: $soDong dòng cuối theo thứ tự sheet (cũ trên, mới dưới), hoặc các dòng có mã chứa $tim.
     *
     * @return list<array{id: int, so_dong: int, ma: string, ngay_gio: string, ma2: string, don_vi: string, khac: list<string>, trung: bool}>
     */
    public static function dong(int $soDong = self::SO_DONG_HIEN, ?string $tim = null): array
    {
        $tim = VanDonKho::chuanHoa($tim);
        $tatCa = self::tong();

        if ($tim !== '') {
            $dong = self::theoThuTu(OpsBomHuyRow::query()->where('ma_chuan', 'like', '%'.addcslashes($tim, '%_\\').'%'))
                ->limit(self::TIM_TOI_DA)->get();
            $soDau = null;
        } else {
            $dong = self::theoThuTu(OpsBomHuyRow::query(), nguoc: true)->limit(max(1, $soDong))->get()->reverse()->values();
            $soDau = $tatCa - $dong->count() + 3;
        }

        $trung = OpsBomHuyRow::query()->whereIn('ma_chuan', $dong->pluck('ma_chuan')->unique()->reject(fn (string $m): bool => $m === '')->all())
            ->groupBy('ma_chuan')->havingRaw('count(*) > 1')->pluck('ma_chuan')->flip();

        return $dong->map(fn (OpsBomHuyRow $d, int $i): array => [
            'id' => $d->id,
            'so_dong' => $soDau === null ? self::soDong($d) : $soDau + $i,
            'ma' => $d->ma,
            'ngay_gio' => self::ngayGio($d),
            'ma2' => $d->ma2 ?? mb_substr($d->ma, 0, 2),
            'don_vi' => (string) $d->don_vi,
            'khac' => array_pad(array_slice($d->cot_khac ?? [], 0, self::SO_COT_KHAC), self::SO_COT_KHAC, ''),
            'trung' => $trung->has($d->ma_chuan),
        ])->all();
    }

    /**
     * Thứ tự như sheet: dòng nhập từ sheet theo số dòng của sheet, rồi dòng bắn trên web theo thứ tự bắn.
     *
     * @param  Builder<OpsBomHuyRow>  $q
     * @return Builder<OpsBomHuyRow>
     */
    private static function theoThuTu(Builder $q, bool $nguoc = false): Builder
    {
        $chieu = $nguoc ? 'desc' : 'asc';

        return $q->orderByRaw("case when nguon = 'sheet' then 0 else 1 end {$chieu}")
            ->orderBy('dong_sheet', $chieu)->orderBy('id', $chieu);
    }

    /** Số dòng như trên sheet: hai dòng đầu là tiêu đề. */
    private static function soDong(OpsBomHuyRow $d): int
    {
        $sheet = OpsBomHuyRow::query()->where('nguon', 'sheet');

        $truoc = $d->nguon === 'sheet'
            ? $sheet->where(fn (Builder $q) => $q->where('dong_sheet', '<', $d->dong_sheet)
                ->orWhere(fn (Builder $q) => $q->where('dong_sheet', $d->dong_sheet)->where('id', '<=', $d->id)))->count()
            : $sheet->count() + OpsBomHuyRow::query()->where('nguon', '!=', 'sheet')->where('id', '<=', $d->id)->count();

        return $truoc + 2;
    }

    /** Ngày giờ như sheet hiển thị: dòng sheet giữ chữ gốc (12/30/1899 0:00:00, #REF!…), dòng bắn trên web theo kiểu M/d/yyyy H:mm:ss. */
    private static function ngayGio(OpsBomHuyRow $d): string
    {
        return $d->gio_hien ?? ($d->luc === null ? '' : Carbon::parse($d->luc)->format('n/j/Y G:i:s'));
    }

    /**
     * Xoá một dòng bắn nhầm, như xoá dòng trên sheet. Mã không còn dòng nào thì huỷ luôn kiện hoàn của nó (mã vận đơn về trạng thái cũ).
     */
    public static function xoa(int $id): void
    {
        Quyen::yeuCau('hang_hoan');

        $d = OpsBomHuyRow::query()->find($id) ?? throw new LoiNghiepVu('Dòng này không còn.');
        $soDong = self::soDong($d);
        $d->delete();
        NhatKy::ghi('Hàng hoàn', $d->ma, 'Dòng bắn đơn hoàn', 'Dòng '.$soDong.' · '.self::ngayGio($d), 'Đã xoá', '', DongHo::bayGio());

        if ($d->ma_chuan === '' || OpsBomHuyRow::query()->where('ma_chuan', $d->ma_chuan)->exists()) {
            return;
        }

        $kien = collect(KhoTam::lay('kien'))->first(fn (array $k): bool => $k['ma'] === $d->ma_chuan && $k['trang_thai'] === 'cho_kiem');

        if ($kien !== null) {
            HoanHang::boKien($kien['id'], 'Xoá dòng bắn nhầm');
        }
    }

    /**
     * Nhập các dòng tab Bom-Hủy (đọc bằng SheetBomHuy::doc()) đủ và đúng thứ tự như sheet, giữ chữ gốc của từng ô.
     * Dòng đã nhập lần trước (cùng mã, cùng giờ) không thêm lại. Mã có trong danh sách vận đơn của web thì đổi trạng thái
     * như khi bắn trên web (HoanHang::nhapSheetBomHuy()). $ghi = false là xem trước, không lưu gì.
     *
     * @param  list<array{dong: int, ma: string, luc: ?string, gio: string, ma2: ?string, don_vi: string, khac: list<string>}>  $dong
     * @return array{tong: int, them: int, da_co: int, danh_dau: array<string, mixed>}
     */
    public static function nhapSheet(array $dong, bool $ghi = false): array
    {
        Quyen::yeuCau('hang_hoan');

        $khoa = fn (string $ma, ?string $luc, ?string $gio): string => VanDonKho::chuanHoa($ma).'|'.($luc ?? '').'|'.($luc === null ? (string) $gio : '');
        $daCo = OpsBomHuyRow::query()->where('nguon', 'sheet')->get(['ma', 'luc', 'gio_hien'])
            ->countBy(fn (OpsBomHuyRow $d): string => $khoa($d->ma, $d->luc === null ? null : Carbon::parse($d->luc)->format('Y-m-d H:i:s'), $d->gio_hien))
            ->all();
        usort($dong, fn (array $a, array $b): int => $a['dong'] <=> $b['dong']);
        $them = [];

        foreach ($dong as $d) {
            $k = $khoa($d['ma'], $d['luc'], $d['gio']);

            if (($daCo[$k] ?? 0) > 0) {
                $daCo[$k]--;

                continue;
            }

            $them[] = $d;
        }

        $danhDau = HoanHang::nhapSheetBomHuy(array_values(array_filter($dong, fn (array $d): bool => $d['ma'] !== '')), $ghi);

        if ($ghi && $them !== []) {
            $bayGio = now();
            $nguoi = NguoiDung::hienTaiId();

            DB::transaction(function () use ($them, $bayGio, $nguoi): void {
                foreach (array_chunk($them, 500) as $phan) {
                    OpsBomHuyRow::query()->insert(array_map(fn (array $d): array => [
                        'ma' => $d['ma'], 'ma_chuan' => VanDonKho::chuanHoa($d['ma']), 'luc' => $d['luc'],
                        'gio_hien' => mb_substr($d['gio'], 0, 60), 'ma2' => mb_substr($d['ma2'] ?? mb_substr($d['ma'], 0, 2), 0, 20),
                        'don_vi' => mb_substr($d['don_vi'], 0, 60),
                        'cot_khac' => $d['khac'] === [] ? null : json_encode($d['khac'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'nguon' => 'sheet', 'dong_sheet' => $d['dong'], 'nguoi' => $nguoi,
                        'created_at' => $bayGio, 'updated_at' => $bayGio,
                    ], $phan));
                }
            });

            NhatKy::ghi('Hàng hoàn', 'Sheet Bom-Hủy', 'Nhập dòng từ sheet', null, count($them).' dòng', '', DongHo::bayGio());
        }

        return ['tong' => count($dong), 'them' => count($them), 'da_co' => count($dong) - count($them), 'danh_dau' => $danhDau];
    }
}
