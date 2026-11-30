<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\HomNayHanhTrinh;
use App\Filament\Widgets\HomNaySoLieu;
use App\Support\BaoCaoTuanExporter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HomNay extends Dashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Hôm nay';

    protected static ?string $title = 'Hôm nay · 27/11';

    public function getSubheading(): string
    {
        $soMa = count(\App\Support\SheetDonHangData::vanDon());
        $ngayMoi = \App\Support\Kho\DongHo::ngayNgan(\App\Support\SheetDonHangData::ngayMoiNhat());

        return "27/11 · Đã nạp dữ liệu thật từ sheet ĐƠN HÀNG (đến {$ngayMoi} · ".number_format($soMa).' mã vận đơn)';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('xuatExcelTuan')
                ->label('Xuất Excel (7 ngày)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('primary')
                ->modalHeading('Xuất file Excel tổng hợp Đơn hàng')
                ->modalDescription('File .xlsx gồm 4 sheet đầy đủ cột: Tổng hợp theo ngày, Thống kê sản phẩm, Mã vận đơn và Hàng hoàn & Hồ sơ.')
                ->modalSubmitActionLabel('Tải file Excel (.xlsx)')
                ->schema([
                    DatePicker::make('tu_ngay')
                        ->label('Từ ngày')
                        ->default(BaoCaoTuanExporter::MAC_DINH_TU)
                        ->required(),
                    DatePicker::make('den_ngay')
                        ->label('Đến ngày')
                        ->default(BaoCaoTuanExporter::MAC_DINH_DEN)
                        ->required(),
                ])
                ->action(function (array $data): StreamedResponse {
                    $file = BaoCaoTuanExporter::export($data['tu_ngay'] ?? null, $data['den_ngay'] ?? null);

                    return response()->streamDownload(
                        function () use ($file): void {
                            echo $file['binary'];
                        },
                        $file['filename'],
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                    );
                }),
        ];
    }

    public function getWidgets(): array
    {
        return [
            HomNayHanhTrinh::class,
            HomNaySoLieu::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
