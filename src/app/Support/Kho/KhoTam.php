<?php

namespace App\Support\Kho;

use App\Models\OpsWarehouseState;
use App\Support\Kho\Mau\DanhMucMau;
use App\Support\Kho\Mau\DieuChinhMau;
use App\Support\Kho\Mau\DonHangMau;
use App\Support\Kho\Mau\HoanHangMau;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Kho lưu trạng thái nghiệp vụ (Hàng hoàn, Vận đơn, Sổ cái, Nhật ký) trong DB bảng `ops_warehouse_states`.
 * Fallback về session chỉ khi chạy unit test không khởi tạo bảng DB.
 */
class KhoTam
{
    public const KHOA = 'sf';

    public const PHIEN_BAN = 2;

    /**
     * Bản kho đã đọc trong request này. Kho là một khối JSON lớn (mọi mã vận đơn bot gửi đều nằm trong đó),
     * nên đọc lại từ DB cho từng dòng bảng làm trang chậm hàng giây. Mọi lần ghi đều cập nhật bản này.
     * PHP-FPM tự xoá nó sau mỗi request; test xoá bằng quenBanDoc().
     *
     * @var array<string, mixed>|null
     */
    private static ?array $banDoc = null;

    /** @return array<string, mixed> toàn bộ kho, tự nạp dữ liệu khởi tạo ở lần đọc đầu */
    public static function tatCa(): array
    {
        return self::$banDoc ??= self::docMoi();
    }

    /** Bỏ bản đã đọc để lần sau đọc lại từ DB hoặc session. */
    public static function quenBanDoc(): void
    {
        self::$banDoc = null;
    }

    /** @return array<string, mixed> đọc thẳng DB (hoặc session), không qua bản đã đọc */
    private static function docMoi(): array
    {
        if (self::coBangDb()) {
            $row = OpsWarehouseState::query()->find(self::KHOA);

            if ($row !== null && is_array($row->payload) && ($row->payload['v'] ?? null) === self::PHIEN_BAN) {
                return $row->payload;
            }

            $kho = self::taoMau();
            OpsWarehouseState::query()->updateOrCreate(
                ['state_key' => self::KHOA],
                ['version' => self::PHIEN_BAN, 'payload' => $kho],
            );

            return $kho;
        }

        $kho = session(self::KHOA);

        if (! is_array($kho) || ($kho['v'] ?? null) !== self::PHIEN_BAN) {
            $kho = self::taoMau();
            session()->put(self::KHOA, $kho);
        }

        return $kho;
    }

    public static function lay(string $duongDan, mixed $macDinh = null): mixed
    {
        return data_get(self::tatCa(), $duongDan, $macDinh);
    }

    /** Đường dẫn chỉ được ghép từ khóa nội bộ (không chứa dấu chấm do người dùng nhập). */
    public static function dat(string $duongDan, mixed $giaTri): void
    {
        // Đọc mới trước khi ghi để không đè mất phần người khác vừa ghi từ lúc request này bắt đầu.
        $kho = self::docMoi();
        data_set($kho, $duongDan, $giaTri);

        if (self::coBangDb()) {
            OpsWarehouseState::query()->updateOrCreate(
                ['state_key' => self::KHOA],
                ['version' => self::PHIEN_BAN, 'payload' => $kho],
            );
        } else {
            session()->put(self::KHOA, $kho);
        }

        self::$banDoc = $kho;
    }

    /**
     * Đọc kho một lần, sửa trong bộ nhớ rồi ghi một lần. Dòng kho bị khoá trong lúc làm để hai người
     * bắn mã cùng lúc không ghi đè lên nhau. Lỗi trong $viec thì không ghi gì.
     *
     * @template T
     *
     * @param  Closure(array<string, mixed>&): T  $viec  nhận kho theo tham chiếu
     * @return T
     */
    public static function capNhat(Closure $viec): mixed
    {
        if (! self::coBangDb()) {
            $kho = self::docMoi();
            $ketQua = $viec($kho);
            session()->put(self::KHOA, $kho);
            self::$banDoc = $kho;

            return $ketQua;
        }

        $moi = null;
        $ketQua = DB::transaction(function () use ($viec, &$moi): mixed {
            self::docMoi(); // tạo dòng dữ liệu khởi tạo nếu chưa có

            $dong = OpsWarehouseState::query()->lockForUpdate()->findOrFail(self::KHOA);
            $kho = $dong->payload;
            $ketQua = $viec($kho);
            $dong->forceFill(['version' => self::PHIEN_BAN, 'payload' => $kho])->save();
            $moi = $kho;

            return $ketQua;
        });
        self::$banDoc = $moi;

        return $ketQua;
    }

    /** Số thứ tự tiếp theo của một loại bản ghi. */
    public static function soMoi(string $loai): int
    {
        $so = (int) self::lay("stt.{$loai}", 0) + 1;
        self::dat("stt.{$loai}", $so);

        return $so;
    }

    /** Khôi phục trạng thái kho về dữ liệu khởi tạo ban đầu. */
    public static function lamLai(): void
    {
        self::$banDoc = null;

        if (self::coBangDb()) {
            OpsWarehouseState::query()->whereKey(self::KHOA)->delete();
        }

        session()->forget([self::KHOA]);
    }

    private static function coBangDb(): bool
    {
        try {
            return Schema::hasTable('ops_warehouse_states');
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private static function taoMau(): array
    {
        $hoan = HoanHangMau::tatCa();

        return [
            'v' => self::PHIEN_BAN,
            'gio_cuoi' => DongHo::GIO_MAU_CUOI,
            'nguoi_dung' => DanhMucMau::nguoiDung(),
            'san_pham' => DanhMucMau::sanPham(),
            'combo' => DanhMucMau::combo(),
            'khu' => DanhMucMau::khu(),
            'phien' => DonHangMau::phien(),
            'phieu' => DonHangMau::phieu(),
            'bo_sung' => DonHangMau::boSung(),
            'phieu_nhap' => DonHangMau::phieuNhap(),
            'doi_chieu' => DonHangMau::doiChieu(),
            'van_don' => [],
            'so_cai' => [],
            'de_xuat' => DieuChinhMau::deXuat(),
            'kien' => $hoan['kien'],
            'phieu_kiem' => $hoan['phieu_kiem'],
            'ho_so' => $hoan['ho_so'],
            'nhat_ky' => [],
            'stt' => [
                'so_cai' => 0,
                'de_xuat' => count(DieuChinhMau::deXuat()),
                'bo_sung' => count(DonHangMau::boSung()),
                'phieu_nhap' => count(DonHangMau::phieuNhap()),
                'kien' => count($hoan['kien']),
                'phieu_kiem' => count($hoan['phieu_kiem']),
                'ho_so' => count($hoan['ho_so']),
            ],
        ];
    }
}
