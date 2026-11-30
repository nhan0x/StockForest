<?php

namespace App\Filament\Pages;

use App\Support\VaiTro;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use UnitEnum;

class LichSuSua extends Page implements HasTable
{
    use InteractsWithTable;

    private const DOI_TUONG = [
        'Sản phẩm', 'Combo', 'Sổ kho', 'Thống kê ngày', 'Đợt kiểm', 'Đề xuất điều chỉnh', 'Tài khoản',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Báo cáo và quản trị';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Lịch sử sửa';

    protected static ?string $title = 'Lịch sử sửa';

    protected static ?string $slug = 'lich-su';

    public static function canAccess(): bool
    {
        return VaiTro::laAdmin();
    }

    /** Các trang quản trị khác gọi hàm này để thao tác thử hiện ngay trong lịch sử (chỉ lưu session). */
    public static function ghi(string $loai, string $doiTuong, string $truong, string $cu, string $moi, string $lyDo): void
    {
        // Bản mẫu không có đồng hồ nghiệp vụ nên cố định ngày 27/11, chỉ lấy giờ hiện tại.
        $gio = Carbon::now('Asia/Ho_Chi_Minh')->format('H:i:s');

        session()->push('qt_lich_su', [
            "2026-11-27 {$gio}", VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1',
            $loai, $doiTuong, $truong, $cu, $moi, $lyDo,
        ]);
    }

    protected static function dong(): Collection
    {
        // [thời điểm, người, loại đối tượng, đối tượng, trường, giá trị cũ, giá trị mới, lý do]
        $mau = [
            ['2026-11-27 09:40:00', 'Admin', 'Sản phẩm', 'Ủ 10ml', 'Mã Salework', 'GOI_TIM_HATOMUGI', 'FOREST_HAIR_10ML', 'Mã cũ không khớp file Salework'],
            ['2026-11-26 18:54:00', 'NV Kho 1', 'Sổ kho', 'Gội FH 100ml', 'Thêm dòng', 'Chưa có dòng', 'Quà bổ sung −1', 'Đơn không hiện quà'],
            ['2026-11-26 18:54:00', 'NV Kho 1', 'Sổ kho', 'Xả FH 100ml', 'Thêm dòng', 'Chưa có dòng', 'Quà bổ sung −1', 'Đơn không hiện quà'],
            ['2026-11-25 18:30:00', 'NV Kho 2', 'Đợt kiểm', 'Dầu dưỡng Yoneya · khu B', 'Số đếm', '5', '50', 'Gõ thiếu một chữ số'],
            ['2026-11-25 17:50:00', 'Admin', 'Đợt kiểm', 'Đợt kiểm 25/11 · khu A', 'Giờ đếm', 'Chưa ghi', '17:11', 'Bổ sung giờ ghi trên phiếu giấy'],
            ['2026-11-24 08:30:00', 'Admin', 'Tài khoản', 'NV Kho 2', 'Trạng thái', 'Tạm khoá', 'Đang dùng', 'Mở lại để đếm kho'],
            ['2026-11-20 08:30:00', 'Admin', 'Đề xuất điều chỉnh', 'DC-004 · Gội FH 330ml', 'Trạng thái', 'Chờ duyệt', 'Từ chối', 'Đã có dòng Hỏng / bể trong sổ kho'],
            ['2026-11-18 18:05:00', 'Admin', 'Đề xuất điều chỉnh', 'DC-005 · Ủ 30ml', 'Trạng thái', 'Chờ duyệt', 'Đã duyệt', 'Thêm dòng Điều chỉnh +4'],
        ];

        $soDongMau = count($mau);

        return collect($mau)
            ->merge(session('qt_lich_su', []))
            ->values()
            ->mapWithKeys(fn (array $r, int $i): array => [$i + 1 => [
                'moi_them' => $i >= $soDongMau,
                'luc' => $r[0], 'nguoi' => $r[1], 'loai' => $r[2], 'doi_tuong' => $r[3],
                'truong' => $r[4], 'cu' => $r[5], 'moi' => $r[6], 'ly_do' => $r[7],
            ]]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (array $filters, ?string $search, ?string $sortColumn, ?string $sortDirection): array {
                $dong = self::dong();

                foreach (['nguoi', 'loai'] as $cot) {
                    if (filled($giaTri = $filters[$cot]['value'] ?? null)) {
                        $dong = $dong->where($cot, $giaTri);
                    }
                }

                if (filled($search)) {
                    $tim = Str::lower($search);
                    $dong = $dong->filter(fn (array $r): bool => str_contains(
                        Str::lower("{$r['doi_tuong']} {$r['truong']} {$r['cu']} {$r['moi']} {$r['ly_do']}"),
                        $tim,
                    ));
                }

                // Mặc định: thao tác vừa thử nằm trên cùng, sau đó mới nhất trước.
                return (filled($sortColumn)
                    ? $dong->sortBy($sortColumn, SORT_REGULAR, $sortDirection === 'desc')
                    : $dong->sortByDesc(fn (array $r): array => [$r['moi_them'], $r['luc']]))
                    ->all();
            })
            ->searchable()
            ->columns([
                TextColumn::make('luc')->label('Lúc')->sortable()
                    ->formatStateUsing(fn (string $state): string => Carbon::parse($state)->format('d/m H:i')),
                TextColumn::make('nguoi')->label('Người sửa')->badge()->sortable()
                    ->color(fn (string $state): string => $state === 'Admin' ? 'primary' : 'gray'),
                TextColumn::make('doi_tuong')->label('Đối tượng')->weight('medium')->wrap()
                    ->tooltip(fn (array $record): string => $record['loai']),
                TextColumn::make('truong')->label('Nội dung'),
                TextColumn::make('cu')->label('Giá trị cũ')->color('gray')->wrap(),
                TextColumn::make('moi')->label('Giá trị mới')->weight('bold')->wrap()
                    ->icon(Heroicon::OutlinedArrowRight)->iconColor('gray'),
                TextColumn::make('ly_do')->label('Lý do')->wrap(),
            ])
            ->filters([
                SelectFilter::make('nguoi')->label('Người sửa')->options([
                    'Admin' => 'Admin', 'NV Kho 1' => 'NV Kho 1', 'NV Kho 2' => 'NV Kho 2',
                ]),
                SelectFilter::make('loai')->label('Loại đối tượng')
                    ->options(array_combine(self::DOI_TUONG, self::DOI_TUONG)),
            ])
            ->paginated(false);
    }
}
