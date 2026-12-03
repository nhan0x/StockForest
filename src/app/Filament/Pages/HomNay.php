<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\HomNayHanhTrinh;
use App\Filament\Widgets\HomNaySoLieu;
use App\Support\BaoCaoTuanExporter;
use App\Support\Kho\DongHo;
use App\Support\SheetDonHangData;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HomNay extends Dashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Hôm nay';

    public function getTitle(): string
    {
        return 'Hôm nay · '.Carbon::now('Asia/Ho_Chi_Minh')->format('d/m');
    }

    public function getSubheading(): string
    {
        $homNay = Carbon::now('Asia/Ho_Chi_Minh')->format('d/m/Y');
        $soMa = count(SheetDonHangData::vanDon());
        $ngayMoi = DongHo::ngayNgan(SheetDonHangData::ngayMoiNhat());

        return "{$homNay} · Đã nạp dữ liệu từ sheet ĐƠN HÀNG (đến {$ngayMoi} · ".number_format($soMa).' mã vận đơn)';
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
                        ->default(fn (): string => Carbon::now('Asia/Ho_Chi_Minh')->subDays(6)->toDateString())
                        ->required(),
                    DatePicker::make('den_ngay')
                        ->label('Đến ngày')
                        ->default(fn (): string => Carbon::now('Asia/Ho_Chi_Minh')->toDateString())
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
