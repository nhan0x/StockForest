<?php

namespace App\Filament\Widgets;

use App\Support\VaiTro;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class MaTranQuyen extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return VaiTro::laAdmin();
    }

    protected static function dong(): array
    {
        // [nhóm, chức năng, quyền Admin, quyền Nhân viên]
        $rows = [
            ['Đơn hàng', 'Xem thống kê ngày và mã vận đơn', 'Được', 'Được'],
            ['Đơn hàng', 'Nạp file Excel đối chiếu, dán mã vận đơn', 'Được', 'Được'],
            ['Đơn hàng', 'Ghi lý do khi đối chiếu lệch', 'Được', 'Được'],
            ['Đơn hàng', 'Duyệt đối chiếu và chốt ngày', 'Được', 'Không'],
            ['Hàng hoàn', 'Quét bàn giao, nhận kiện về, kiểm hàng', 'Được', 'Được'],
            ['Hàng hoàn', 'Tạo và sửa hồ sơ trả hàng', 'Được', 'Không'],
            ['Quản trị', 'Sửa sản phẩm và combo', 'Được', 'Không'],
            ['Quản trị', 'Quản lý tài khoản', 'Được', 'Không'],
            ['Quản trị', 'Xem lịch sử sửa và báo cáo tháng', 'Được', 'Không'],
        ];

        return collect($rows)->mapWithKeys(fn (array $r, int $i): array => [$i + 1 => [
            'nhom' => $r[0], 'chuc_nang' => $r[1], 'admin' => $r[2], 'nhan_vien' => $r[3],
        ]])->all();
    }

    public function table(Table $table): Table
    {
        $mau = fn (string $state): string => match ($state) {
            'Không' => 'gray',
            'Chỉ đề xuất' => 'warning',
            default => 'success',
        };

        return $table
            ->heading('Ma trận quyền')
            ->description('Đề xuất, chờ bạn xác nhận')
            ->records(fn (): array => self::dong())
            ->columns([
                TextColumn::make('chuc_nang')->label('Chức năng')->weight('medium')->wrap(),
                TextColumn::make('admin')->label('Admin')->badge()->color($mau)->alignCenter(),
                TextColumn::make('nhan_vien')->label('Nhân viên')->badge()->color($mau)->alignCenter(),
            ])
            ->paginated(false);
    }
}
