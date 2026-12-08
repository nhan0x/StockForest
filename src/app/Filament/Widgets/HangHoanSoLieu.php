<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\HangHoan;
use App\Support\Kho\DongHo;
use App\Support\Kho\HoanHang;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class HangHoanSoLieu extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    /** Trang Hàng hoàn phát sự kiện này sau mỗi lần bắn mã hoặc thao tác, để bốn ô số liệu đổi theo ngay. */
    public const SU_KIEN_LAM_MOI = 'hang-hoan-da-doi';

    /** @var array<string, string> */
    protected $listeners = [self::SU_KIEN_LAM_MOI => '$refresh'];

    protected int|array|null $columns = ['default' => 2, 'xl' => 4];

    protected function getStats(): array
    {
        $tien = HoanHang::tienDoBanGiao(DongHo::homNay());
        $kien = HoanHang::demKien();
        $so = HoanHang::oSoLieu();
        $url = fn (string $tab): string => HangHoan::getUrl(['tab' => $tab]);

        return [
            Stat::make('Chưa bàn giao', (string) $tien['con_lai'])
                ->description("Đã giao {$tien['da_ban_giao']}/{$tien['tong_in']}")
                ->color($tien['con_lai'] > 0 ? 'warning' : 'success')
                ->url($url('ban-giao')),
            Stat::make('Đang về kho', (string) $kien['cho_ve'])
                ->description('Chờ nhận')
                ->color('gray')
                ->url($url('kien-ve')),
            Stat::make('Chờ kiểm', (string) $kien['cho_kiem'])
                ->description("Về hôm nay {$so['kien_ve_hom_nay']}")
                ->color($kien['cho_kiem'] > 0 ? 'warning' : 'success')
                ->url($url('kien-ve')),
            Stat::make('Hồ sơ cần xử lý', (string) $so['ho_so_can_xu_ly'])
                ->description($so['ho_so_qua_han'] > 0 ? "Quá hạn {$so['ho_so_qua_han']}" : ($so['ho_so_sap_han'] > 0 ? "Sắp hết hạn {$so['ho_so_sap_han']}" : 'Đúng hạn'))
                ->color($so['ho_so_qua_han'] > 0 ? 'danger' : ($so['ho_so_sap_han'] > 0 ? 'warning' : 'success'))
                ->url($url('ho-so')),
        ];
    }
}
