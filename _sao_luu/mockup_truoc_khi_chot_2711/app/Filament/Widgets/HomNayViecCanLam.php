<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\BangChenhTon;
use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\DuyetDieuChinh;
use App\Filament\Pages\PhienInDon;
use App\Support\VaiTro;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class HomNayViecCanLam extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    /**
     * Danh sách việc theo vai trò đang xem. Nhân viên không được thấy đường dẫn tới màn chỉ dành cho Admin.
     *
     * @return array<string, array{viec: string, chi_tiet: string, man: string, trang_thai: string, url: string}>
     */
    protected static function viec(): array
    {
        $daXacNhan = PhienInDon::phieuXuat() !== null;
        $daNap = DoiChieuSalework::daNap() !== null;
        $chuaXuLy = $daNap ? DoiChieuSalework::soPhieuChuaXuLy() : 0;
        $daChotNgay = DoiChieuSalework::daChot();

        $dong = fn (string $viec, string $chiTiet, string $man, string $trangThai, string $duongDan): array => [
            'viec' => $viec, 'chi_tiet' => $chiTiet, 'man' => $man,
            'trang_thai' => $trangThai, 'url' => url($duongDan),
        ];

        if (VaiTro::laAdmin()) {
            $daChot = BangChenhTon::daChot();
            $choDuyet = (int) DuyetDieuChinh::getNavigationBadge();

            return [
                'doi_chieu' => $dong(
                    'Chốt đối chiếu 27/11',
                    match (true) {
                        ! $daNap => 'Chờ nạp file Excel Salework cuối ngày',
                        $daChotNgay => 'Ngày đã chốt',
                        $chuaXuLy > 0 => "Còn {$chuaXuLy} phiếu lệch chưa có lý do",
                        default => 'Đã đủ lý do, có thể chốt',
                    },
                    'Đối chiếu Salework',
                    match (true) {
                        ! $daNap => 'Đang chờ',
                        $daChotNgay => 'Đã xong',
                        $chuaXuLy > 0 => 'Cần xử lý',
                        default => 'Chờ chốt',
                    },
                    '/admin/doi-chieu-salework',
                ),
                'phien_in' => $dong(
                    'Phiếu xuất Phiên 1',
                    $daXacNhan ? 'Phiếu xuất đã được xác nhận' : 'Chưa xác nhận nên chưa trừ tồn',
                    'Phiên in đơn',
                    $daXacNhan ? 'Đã xong' : 'Đang chờ',
                    '/admin/phien-in-don',
                ),
                'bang_chenh' => $dong(
                    'Bảng chênh đợt 25/11',
                    $daChot ? 'Đợt đã chốt' : 'So tồn sổ với thực đếm, yêu cầu đếm lại nếu cần',
                    'Bảng chênh tồn',
                    $daChot ? 'Đã xong' : 'Cần xử lý',
                    '/admin/bang-chenh',
                ),
                'duyet' => $dong(
                    'Duyệt điều chỉnh tồn',
                    $choDuyet > 0 ? "{$choDuyet} đề xuất đang chờ · tồn chỉ đổi sau khi Admin duyệt" : 'Không còn đề xuất chờ duyệt',
                    'Duyệt điều chỉnh tồn',
                    $choDuyet > 0 ? 'Cần xử lý' : 'Đã xong',
                    '/admin/duyet-dieu-chinh',
                ),
            ];
        }

        return [
            'phien_in' => $dong(
                'Xác nhận phiếu xuất',
                $daXacNhan ? 'Phiếu xuất đã được xác nhận' : 'Thêm hàng ngoài file (nếu có) rồi xác nhận',
                'Phiên in đơn',
                $daXacNhan ? 'Đã xong' : 'Cần xử lý',
                '/admin/phien-in-don',
            ),
            'doi_chieu' => $dong(
                'Đối chiếu cuối ngày',
                match (true) {
                    ! $daNap => 'Xuất file từ Salework rồi nạp vào để so',
                    $chuaXuLy > 0 => "Còn {$chuaXuLy} phiếu lệch chưa có lý do",
                    default => $daChotNgay ? 'Ngày đã chốt' : 'Đã ghi đủ lý do, chờ Admin chốt',
                },
                'Đối chiếu Salework',
                ! $daNap || $chuaXuLy > 0 ? 'Cần xử lý' : 'Đã xong',
                '/admin/doi-chieu-salework',
            ),
            'dem_kho' => $dong(
                'Đếm kho',
                'Đếm mù: không hiện tồn sổ và số của người khác',
                'Đếm kho theo khu',
                'Cần xử lý',
                '/admin/dem-kho',
            ),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Việc cần làm')
            ->records(fn (): array => self::viec())
            ->columns([
                TextColumn::make('viec')->label('Việc')->weight('medium')
                    ->tooltip(fn (array $record): string => $record['chi_tiet'])
                    ->wrap(),
                TextColumn::make('trang_thai')->label('Trạng thái')->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Đã xong' => 'success', 'Cần xử lý' => 'danger', default => 'warning',
                    }),
            ])
            ->recordUrl(fn (array $record): string => $record['url'])
            ->recordActions([
                Action::make('mo')
                    ->label('Mở')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedArrowRight)
                    ->url(fn (array $record): string => $record['url']),
            ])
            ->paginated(false);
    }
}
