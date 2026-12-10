<?php

namespace Tests\Feature;

use App\Filament\Pages\DoiChieuSalework;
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

    public function test_doi_chieu_tong_xuat_co_so_ngay_va_cong_cot_nhap_tay_cua_bang_thong_ke(): void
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

        // Không còn bước xác nhận phiếu xuất: tổng xuất có số ngay.
        $this->assertSame(13, DoiChieuSalework::theoSanPham()->sum(fn (array $r): int => (int) $r['tong_xuat']));

        // Cột Thiếu / Tiktok / NS nhập tay là hàng ngoài file; cột HT (hoả tốc, có phiếu trong Excel) cộng vào số so với file.
        // Cả hai đều vào tổng xuất của sản phẩm đó.
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatCotPhu', 'u50', 'ns', '2')
            ->call('capNhatCotPhu', 'u50', 'ht', '1');

        $u50 = DoiChieuSalework::theoSanPham()->get('u50');
        $this->assertSame(2, $u50['ngoai_file']);
        $this->assertSame(9, $u50['skill']);
        $this->assertSame(1, $u50['chenh']);
        $this->assertSame(11, $u50['tong_xuat']);
        $this->assertSame(16, DoiChieuSalework::theoSanPham()->sum(fn (array $r): int => (int) $r['tong_xuat']));

        // Nhân viên không thấy nút chốt ngày.
        Livewire::test(DoiChieuSalework::class)->assertActionHidden('chotNgay');
    }

    public function test_van_don_khong_con_ma_hoa_toc_ngoai_san_khai_tay_tu_phieu_xuat(): void
    {
        $this->dangNhap(VaiTro::NHAN_VIEN);

        Livewire::test(VanDon::class)
            ->set('donVi', 'hoa-toc')
            ->assertSee('Chưa có mã vận đơn nào')
            ->assertDontSee('Hàng ngoài file')
            ->assertDontSee('Xác nhận phiếu xuất');

        $this->assertFalse(method_exists(VanDon::class, 'loiMaKhaiTay'));
    }
}
