<?php

namespace Tests\Feature;

use App\Filament\Pages\HomNay;
use App\Filament\Pages\VanDon;
use App\Models\User;
use App\Support\BaoCaoTuanExporter;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class XuatExcelVaVanDonTest extends TestCase
{
    use RefreshDatabase;

    public function test_xuat_excel_7_ngay_tao_file_xlsx_hop_le_du_4_sheet(): void
    {
        $this->startSession();

        $file = BaoCaoTuanExporter::export('2026-11-21', '2026-11-27');
        $this->assertSame('StockForest_DonHang_21-11_den_27-11.xlsx', $file['filename']);
        $this->assertNotEmpty($file['binary']);

        $tmp = tempnam(sys_get_temp_dir(), 'sf_test_xlsx_');
        file_put_contents($tmp, $file['binary']);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);

        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $this->assertStringContainsString('Tong hop theo ngay', $workbook);
        $this->assertStringContainsString('Thong ke san pham', $workbook);
        $this->assertStringContainsString('Ma van don', $workbook);
        $this->assertStringContainsString('Hang hoan &amp; Ho so', $workbook);

        $sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('2026-11-26', $sheet1);
        $this->assertStringContainsString('2026-11-27', $sheet1);

        $sheet3 = (string) $zip->getFromName('xl/worksheets/sheet3.xml');
        $this->assertStringContainsString('SPXVN0000001M', $sheet3);

        $zip->close();
        @unlink($tmp);
    }

    public function test_nut_xuat_excel_7_ngay_o_home_tai_duoc_file(): void
    {
        $admin = User::factory()->create(['role' => VaiTro::ADMIN, 'is_active' => true]);
        $this->actingAs($admin);

        Livewire::test(HomNay::class)
            ->assertActionExists('xuatExcelTuan')
            ->callAction('xuatExcelTuan', [
                'tu_ngay' => '2026-11-21',
                'den_ngay' => '2026-11-27',
            ])
            ->assertFileDownloaded('StockForest_DonHang_21-11_den_27-11.xlsx');
    }

    public function test_van_don_xem_duoc_hom_nay_hom_qua_va_7_ngay(): void
    {
        $admin = User::factory()->create(['role' => VaiTro::ADMIN, 'is_active' => true]);
        $this->actingAs($admin);

        $homNayIso = now('Asia/Ho_Chi_Minh')->toDateString();
        $homQuaIso = now('Asia/Ho_Chi_Minh')->subDay()->toDateString();

        $homNay = VanDon::danhSachTheoNgay($homNayIso);
        $homQua = VanDon::danhSachTheoNgay($homQuaIso);
        $bayNgay = VanDon::danhSachTheoNgay('7-ngay');

        $this->assertGreaterThan(0, count($homNay));
        $this->assertGreaterThan(0, count($homQua));
        $this->assertGreaterThanOrEqual(count($homNay) + count($homQua), count($bayNgay));

        Livewire::test(VanDon::class)
            ->assertSee('Hôm nay ('.now('Asia/Ho_Chi_Minh')->format('d/m').')')
            ->callAction('chonNgay', ['ngay' => $homQuaIso])
            ->assertSet('ngay', $homQuaIso)
            ->assertSee('Hôm qua ('.now('Asia/Ho_Chi_Minh')->subDay()->format('d/m').')')
            ->callAction('chonNgay', ['ngay' => '7-ngay'])
            ->assertSet('ngay', '7-ngay');
    }

    public function test_dan_ma_ngoai_san_spx_luu_ngay_vao_shopee_ex_va_kenh_shopee(): void
    {
        $admin = User::factory()->create(['role' => VaiTro::ADMIN, 'is_active' => true]);
        $this->actingAs($admin);

        Livewire::test(VanDon::class)
            ->callAction('danMa', [
                'khoi' => "SPXVN06322441461C\nSPXVN06623140971C",
            ])
            ->assertHasNoActionErrors();

        $ds = VanDon::danhSach();
        $this->assertArrayHasKey('SPXVN06322441461C', $ds);
        $this->assertArrayHasKey('SPXVN06623140971C', $ds);
        $this->assertSame('SHOPEE EX', $ds['SPXVN06322441461C']['don_vi']);
        $this->assertSame('Shopee', $ds['SPXVN06322441461C']['kenh']);
        $this->assertSame('SHOPEE EX', $ds['SPXVN06623140971C']['don_vi']);
        $this->assertSame('Shopee', $ds['SPXVN06623140971C']['kenh']);
    }
}
