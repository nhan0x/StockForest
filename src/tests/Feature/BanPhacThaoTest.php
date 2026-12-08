<?php

namespace Tests\Feature;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\PhienInDon;
use App\Filament\Pages\VanDon;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsReconciliation;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Kiểm nhanh: mọi màn mở được đúng quyền, đối chiếu cơ bản và mã hoả tốc / ngoài sàn khai tay. */
class BanPhacThaoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new CatalogDemoSeeder)->run();
    }

    private function dangNhap(string $vaiTro): User
    {
        $user = User::factory()->create(['role' => $vaiTro, 'is_active' => true]);
        $this->actingAs($user);

        return $user;
    }

    private const CHUNG = ['', '/phien-in-don', '/van-don', '/doi-chieu-salework', '/hang-hoan'];

    private const CHI_ADMIN = ['/san-pham', '/tai-khoan', '/lich-su', '/bao-cao-thang'];

    public static function trang(): array
    {
        $out = [];
        foreach (self::CHUNG as $t) {
            $out["chung {$t}"] = [$t, 200];
        }
        foreach (self::CHI_ADMIN as $t) {
            $out["chỉ admin {$t}"] = [$t, 403];
        }

        return $out;
    }

    #[DataProvider('trang')]
    public function test_quyen_theo_vai_tro(string $duongDan, int $maCuaNhanVien): void
    {
        $this->dangNhap(VaiTro::ADMIN);
        $this->get("/admin{$duongDan}")->assertOk();

        $this->dangNhap(VaiTro::NHAN_VIEN);
        $this->get("/admin{$duongDan}")->assertStatus($maCuaNhanVien);
    }

    public function test_doi_chieu_chua_co_file_thi_khong_so_va_khong_chot_duoc(): void
    {
        $this->dangNhap(VaiTro::ADMIN);

        Livewire::test(DoiChieuSalework::class)
            ->assertSee('Chưa có file để so')
            ->assertDontSee('Sản phẩm bị chênh')
            ->assertActionDisabled('chotNgay')
            ->call('soSanh')
            ->assertHasErrors(['data.file']);

        $this->assertNull(DoiChieuSalework::daNap());
    }

    public function test_doi_chieu_tong_xuat_chi_co_so_sau_khi_xac_nhan_phieu_xuat(): void
    {
        $this->dangNhap(VaiTro::NHAN_VIEN);

        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '8')
            ->call('capNhatSoLuong', 'u30', 'TikTok', '5');

        OpsReconciliation::query()->create([
            'business_date' => DoiChieuSalework::ngayHienTai(),
            'file_name' => 'xuat_nhap.xlsx',
            'excel_slips' => [
                'EX1' => ['kenh' => 'Shopee', 'so_don' => 4, 'dong' => ['u50' => 8]],
                'EX2' => ['kenh' => 'TikTok', 'so_don' => 3, 'dong' => ['u30' => 5]],
            ],
            'discrepancy_reasons' => [],
            'is_closed' => false,
        ]);

        $this->assertSame(['Chưa xác nhận'], DoiChieuSalework::theoSanPham()->pluck('tong_xuat')->unique()->values()->all());

        Livewire::test(PhienInDon::class)
            ->callAction('xacNhan')
            ->assertHasNoActionErrors();

        $this->assertSame(13, DoiChieuSalework::theoSanPham()->sum(fn (array $r): int => (int) $r['tong_xuat']));

        // Nhân viên không thấy nút chốt ngày.
        Livewire::test(DoiChieuSalework::class)->assertActionHidden('chotNgay');
    }

    public function test_ma_hoa_toc_va_ngoai_san_khai_tay_hien_o_van_don(): void
    {
        $this->dangNhap(VaiTro::NHAN_VIEN);
        $dong = fn (string $lyDo, ?string $ma): array => ['san_pham' => 'u30', 'so_luong' => 1, 'ly_do' => $lyDo, 'ma_van_don' => $ma];

        Livewire::test(VanDon::class)->set('donVi', 'hoa-toc')->assertSee('Chưa có mã vận đơn nào')->assertSee('Hàng ngoài file');

        Livewire::test(PhienInDon::class)
            ->callAction('xacNhan', ['ngoai_file' => [
                $dong('Đơn hỏa tốc', ' hoatoc01 '),
                $dong('Đơn hỏa tốc', 'HOATOC01'),
                $dong('Đơn ngoài sàn', 'NGOAISAN01'),
                $dong('Đơn ngoài sàn', null),
                $dong('Quà không hiện', 'SPXVN0000001M'),
                $dong('Bù hàng', 'BUHANG01'),
            ]])
            ->assertHasNoActionErrors();

        $ds = collect(VanDon::danhSach());
        // Chỉ hai dòng hoả tốc / ngoài sàn có mã sinh mã vận đơn; quà và bù hàng dùng lại mã của đơn.
        $this->assertSame(['HOATOC01', 'NGOAISAN01'], $ds->keys()->sort()->values()->all());
        $this->assertSame(['HOATOC01'], $ds->where('don_vi', 'Giao hàng nhanh · Hoả tốc')->pluck('ma')->all());
        $this->assertSame(['NGOAISAN01'], $ds->where('don_vi', 'Đơn ngoài sàn')->pluck('ma')->all());
        $this->assertSame(['HOATOC01'], VanDon::phanTich('hoatoc01')['trung']);

        Livewire::test(VanDon::class)->set('donVi', 'hoa-toc')->assertSee('HOATOC01')->assertDontSee('NGOAISAN01');
        Livewire::test(VanDon::class)->set('donVi', 'ngoai-san')->assertSee('NGOAISAN01')->assertDontSee('HOATOC01');
    }

    public function test_ma_khai_tay_sai_thi_khong_cho_xac_nhan(): void
    {
        $this->dangNhap(VaiTro::NHAN_VIEN);
        $dong = fn (string $lyDo, string $ma): array => ['san_pham' => 'u30', 'so_luong' => 1, 'ly_do' => $lyDo, 'ma_van_don' => $ma];
        $truongHop = [
            'trùng mã của phiên' => [$dong('Đơn hỏa tốc', 'spxvn0000001m')],
            'hai mã một ô' => [$dong('Đơn ngoài sàn', 'AA01, AA02')],
            'vừa hoả tốc vừa ngoài sàn' => [$dong('Đơn hỏa tốc', 'AA01'), $dong('Đơn ngoài sàn', 'aa01')],
        ];

        foreach ($truongHop as $ten => $cacDong) {
            Livewire::test(PhienInDon::class)->callAction('xacNhan', ['ngoai_file' => $cacDong])->assertHasActionErrors();
            $this->assertNull(PhienInDon::phieuXuat(), $ten);
        }
    }
}
