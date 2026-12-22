<?php

namespace App\Filament\Pages;

use App\Modules\Audit\Infrastructure\Persistence\Trail\AuditEntryRecord;
use App\Modules\SharedKernel\Application\Port\AuditChange;
use App\Modules\SharedKernel\Application\Port\AuditRecord;
use App\Modules\SharedKernel\Application\Port\AuditRecorder;
use App\Modules\SharedKernel\Domain\Value\Reason;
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
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

class LichSuSua extends Page implements HasTable
{
    use InteractsWithTable;

    private const DOI_TUONG = [
        'Kho', 'Sản phẩm', 'Combo', 'Quy tắc quà tặng', 'Thống kê ngày', 'Tài khoản',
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

    /** Ghi vết thay đổi vào bảng `audit_entries` (append-only, chuỗi băm SHA-256). */
    public static function ghi(string $loai, string $doiTuong, string $truong, string $cu, string $moi, string $lyDo): void
    {
        try {
            if (! DbSchema::hasTable('audit_entries')) {
                return;
            }

            $actor = auth()->user()?->name ?: (VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1');
            $module = match ($loai) {
                'Sản phẩm', 'Combo', 'Quy tắc quà tặng' => 'catalog',
                'Tài khoản' => 'identity',
                default => 'operations',
            };

            $reasonObj = null;
            $lyDoTrim = trim($lyDo);
            if ($lyDoTrim !== '') {
                try {
                    $reasonObj = new Reason(mb_strlen($lyDoTrim) < 3 ? str_pad($lyDoTrim, 3, '.') : $lyDoTrim);
                } catch (Throwable) {
                    $reasonObj = null;
                }
            }

            app(AuditRecorder::class)->record(new AuditRecord(
                module: $module,
                action: 'update',
                subjectType: $loai,
                subjectId: Str::limit(Str::slug($doiTuong) ?: 'item', 80, ''),
                subjectLabel: Str::limit($doiTuong, 160, ''),
                changes: [
                    new AuditChange(field: $truong, old: $cu, new: $moi),
                ],
                reason: $reasonObj,
                actorName: Str::limit($actor, 80, ''),
            ));
        } catch (Throwable) {
            // Không làm gián đoạn thao tác nghiệp vụ nếu bảng audit chưa sẵn sàng.
        }
    }

    protected static function dong(): Collection
    {
        try {
            if (! DbSchema::hasTable('audit_entries')) {
                return collect();
            }

            $entries = AuditEntryRecord::query()
                ->orderByDesc('seq')
                ->limit(250)
                ->get();

            $rows = collect();
            $idx = 1;

            foreach ($entries as $entry) {
                $luc = $entry->occurred_at
                    ? Carbon::parse($entry->occurred_at)->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s')
                    : '';
                $changes = is_array($entry->changes) && $entry->changes !== []
                    ? $entry->changes
                    : [['field' => $entry->action, 'old' => '—', 'new' => '—']];

                foreach ($changes as $change) {
                    $rows->put($idx++, [
                        'luc' => $luc,
                        'nguoi' => (string) $entry->actor_name,
                        'loai' => (string) $entry->subject_type,
                        'doi_tuong' => (string) $entry->subject_label,
                        'truong' => (string) ($change['field'] ?? '—'),
                        'cu' => (string) ($change['old'] ?? '—'),
                        'moi' => (string) ($change['new'] ?? '—'),
                        'ly_do' => (string) ($entry->reason ?? ''),
                    ]);
                }
            }

            return $rows;
        } catch (Throwable) {
            return collect();
        }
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

                return (filled($sortColumn)
                    ? $dong->sortBy($sortColumn, SORT_REGULAR, $sortDirection === 'desc')
                    : $dong)
                    ->all();
            })
            ->searchable()
            ->emptyStateHeading('Chưa có lịch sử chỉnh sửa nào')
            ->emptyStateDescription('Mọi thao tác thêm, sửa, xoá sản phẩm, combo và quy tắc quà tặng sẽ tự động lưu vào đây.')
            ->columns([
                TextColumn::make('luc')->label('Lúc')->sortable()
                    ->formatStateUsing(fn (string $state): string => $state !== '' ? Carbon::parse($state)->format('d/m H:i') : '—'),
                TextColumn::make('nguoi')->label('Người sửa')->badge()->sortable()
                    ->color(fn (string $state): string => str_contains(Str::lower($state), 'admin') ? 'primary' : 'gray'),
                TextColumn::make('doi_tuong')->label('Đối tượng')->weight('medium')->wrap()
                    ->tooltip(fn (array $record): string => $record['loai']),
                TextColumn::make('truong')->label('Nội dung'),
                TextColumn::make('cu')->label('Giá trị cũ')->color('gray')->wrap(),
                TextColumn::make('moi')->label('Giá trị mới')->weight('bold')->wrap()
                    ->icon(Heroicon::OutlinedArrowRight)->iconColor('gray'),
                TextColumn::make('ly_do')->label('Lý do')->wrap(),
            ])
            ->filters([
                SelectFilter::make('nguoi')->label('Người sửa')->options(function (): array {
                    $names = self::dong()->pluck('nguoi')->filter()->unique()->values()->all();

                    return array_combine($names, $names) ?: [];
                }),
                SelectFilter::make('loai')->label('Loại đối tượng')
                    ->options(array_combine(self::DOI_TUONG, self::DOI_TUONG)),
            ])
            ->paginated(false);
    }
}
