<?php

namespace App\Support\Kho;

use Illuminate\Support\Carbon;

/**
 * Đồng hồ mẫu: hôm nay luôn là 27/11/2026. Giờ lấy theo giờ thật ở Việt Nam nhưng không bao giờ
 * sớm hơn sự kiện mới nhất trong ngày. Mọi mốc thời gian được lưu dạng 'Y-m-d H:i'.
 */
class DongHo
{
    public const HOM_NAY = '2026-11-27';

    public const THANG = '2026-11';

    /** Tồn sổ cuối ngày 25/11 là mốc của sổ kho. */
    public const NGAY_MOC = '2026-11-25';

    public const MOC = '2026-11-25 23:59';

    /** Sự kiện mẫu mới nhất của ngày 27/11 (skill gửi phần TikTok của phiên 1). */
    public const GIO_MAU_CUOI = '09:31';

    public static function homNay(): string
    {
        return Carbon::now('Asia/Ho_Chi_Minh')->toDateString();
    }

    public static function gioBayGio(): string
    {
        $thuc = Carbon::now('Asia/Ho_Chi_Minh')->format('H:i');
        $cuoi = (string) KhoTam::lay('gio_cuoi', self::GIO_MAU_CUOI);
        $keTiep = $cuoi >= '23:59'
            ? '23:59'
            : Carbon::createFromFormat('H:i', $cuoi, 'Asia/Ho_Chi_Minh')->addMinute()->format('H:i');

        return max($thuc, $keTiep);
    }

    /** 'Y-m-d H:i'. Một thao tác nên gọi một lần rồi dùng chung cho mọi bản ghi của nó. */
    public static function bayGio(): string
    {
        return self::HOM_NAY.' '.self::gioBayGio();
    }

    /** Giờ thật ở Việt Nam 'Y-m-d H:i:s', cho việc bắn mã: phải đúng ngày giờ như cột "Ngày giờ xử lý" của sheet. */
    public static function thuc(): string
    {
        return Carbon::now('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s');
    }

    /** Đẩy đồng hồ tới sự kiện vừa ghi. */
    public static function ghiNhan(string $luc): void
    {
        $gio = substr($luc, 11, 5);

        if (str_starts_with($luc, self::HOM_NAY) && $gio > (string) KhoTam::lay('gio_cuoi', self::GIO_MAU_CUOI)) {
            KhoTam::dat('gio_cuoi', $gio);
        }
    }

    /** '2026-11-27' => '27/11' */
    public static function ngayNgan(?string $ngay): string
    {
        return blank($ngay) ? '' : substr($ngay, 8, 2).'/'.substr($ngay, 5, 2);
    }

    /** '2026-11-27' => '27/11/2026' */
    public static function ngayDu(?string $ngay): string
    {
        return blank($ngay) ? '' : self::ngayNgan($ngay).'/'.substr($ngay, 0, 4);
    }

    /** '2026-11-27 09:30' => '27/11 09:30' */
    public static function gon(?string $luc): string
    {
        return blank($luc) ? '' : trim(self::ngayNgan($luc).' '.substr($luc, 11, 5));
    }
}
