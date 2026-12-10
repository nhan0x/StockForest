<?php

namespace Tests\Feature;

use App\Filament\Pages\HomNay;
use App\Filament\Pages\VanDon;
use App\Models\User;
use App\Support\BaoCaoTuanExporter;
use App\Support\Kho\KhoTam;
use App\Support\Kho\VanDonKho;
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

        // Dữ liệu sheet đóng gói chỉ tới ngày xuất file, nên tự thêm mã cho hôm nay và hôm qua để test không phụ thuộc ngày chạy.
        VanDonKho::themMa([
            VanDonKho::banGhiMoi('SPXVN0812TEST01', $homNayIso, null, 'spx', 'Shopee', 'dan', $homNayIso.' 09:00'),
            VanDonKho::banGhiMoi('SPXVN0712TEST01', $homQuaIso, null, 'spx', 'Shopee', 'dan', $homQuaIso.' 09:00'),
        ]);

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

    public function test_dan_ma_don_san_mac_dinh_tu_nhan_spx_vao_shopee_ex_va_kenh_shopee(): void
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

    public function test_so_tren_tab_doi_ngay_khi_chon_ngay_va_khi_dan_ma(): void
    {
        $admin = User::factory()->create(['role' => VaiTro::ADMIN, 'is_active' => true]);
        $this->actingAs($admin);

        $homNay = now('Asia/Ho_Chi_Minh')->toDateString();
        $soHomNay = count(VanDon::danhSachTheoNgay($homNay));
        $soTatCa = count(VanDon::danhSachTheoNgay('tat-ca'));
        $this->assertNotSame($soHomNay, $soTatCa);

        $man = Livewire::test(VanDon::class);
        $this->assertSame($soHomNay, $this->soTrenTab($man->html(), 'Tất cả'));

        // Chọn mốc ngày khác: số trên tab phải đổi ngay trong cùng lần cập nhật, không chờ bấm tab.
        $man->callAction('chonNgay', ['ngay' => 'tat-ca']);
        $this->assertSame($soTatCa, $this->soTrenTab($man->html(), 'Tất cả'));

        // Quay về hôm nay rồi dán mã: tab SHOPEE EX tăng ngay.
        $man->callAction('chonNgay', ['ngay' => $homNay]);
        $spxTruoc = $this->soTrenTab($man->html(), 'SHOPEE EX');
        $man->callAction('danMa', ['khoi' => "SPXVN06322441461C\nSPXVN06623140971C"]);
        $this->assertSame($spxTruoc + 2, $this->soTrenTab($man->html(), 'SHOPEE EX'));
    }

    public function test_dan_ma_chon_loai_hoa_toc_hoac_ngoai_san_thi_vao_dung_tab(): void
    {
        $admin = User::factory()->create(['role' => VaiTro::ADMIN, 'is_active' => true]);
        $this->actingAs($admin);

        $man = Livewire::test(VanDon::class)
            ->assertDontSee('Giao hàng nhanh · Hoả tốc');
        $truoc = fn (string $tab): int => $this->soTrenTab($man->html(), $tab);
        [$spx, $hoaToc, $ngoaiSan] = [$truoc('SHOPEE EX'), $truoc('Hoả tốc'), $truoc('Đơn ngoài sàn')];

        // Đơn hoả tốc, ngoài sàn đi nhiều hãng: nhận mọi mã hợp lệ, kể cả mã SPXVN.
        $man->callAction('danMa', ['loai' => 'hoa-toc', 'khoi' => "SPXVN0HT1012001\nAHAMOVE-77812\nX"])
            ->assertHasNoActionErrors()
            ->callAction('danMa', ['loai' => 'ngoai-san', 'khoi' => "SPXVN0NS1012001\nGHTK123456789"])
            ->assertHasNoActionErrors();

        $this->assertSame($spx, $truoc('SHOPEE EX'));
        $this->assertSame($hoaToc + 2, $truoc('Hoả tốc'));
        $this->assertSame($ngoaiSan + 2, $truoc('Đơn ngoài sàn'));

        $ds = VanDon::danhSach();
        $this->assertArrayNotHasKey('X', $ds, 'mã quá ngắn bị báo sai định dạng');
        $this->assertSame(['Hoả tốc', 'Shopee', 'Hỏa tốc'], [$ds['AHAMOVE-77812']['don_vi'], $ds['AHAMOVE-77812']['kenh'], $ds['AHAMOVE-77812']['phien']]);
        $this->assertSame('Hoả tốc', $ds['SPXVN0HT1012001']['don_vi']);
        $this->assertSame(['Đơn ngoài sàn', 'Ngoài sàn'], [$ds['SPXVN0NS1012001']['don_vi'], $ds['SPXVN0NS1012001']['kenh']]);
        $this->assertSame('Đơn ngoài sàn', $ds['GHTK123456789']['don_vi']);

        // Bấm tab Hoả tốc chỉ thấy mã hoả tốc.
        $man->set('donVi', 'hoa-toc')
            ->assertSee('AHAMOVE-77812')
            ->assertSee('SPXVN0HT1012001')
            ->assertDontSee('SPXVN0NS1012001');
    }

    public function test_ma_bot_gui_vao_dung_tab_hoa_toc_va_ghn_ke_ca_ma_cu_da_luu(): void
    {
        config()->set('sf.security.skill_api_token', 'test-bot-secret-token');
        $homNay = now('Asia/Ho_Chi_Minh')->toDateString();

        // Mã cũ bot đã gửi trước bản sửa: hoả tốc và GHN đều nằm ở SHOPEE EX.
        KhoTam::capNhat(function (array &$kho) use ($homNay): void {
            $cu = fn (string $ma, string $phien, string $nguon = 'skill'): array => [
                'ma' => $ma, 'ngay' => $homNay, 'don_vi' => 'spx', 'kenh' => 'Shopee', 'phien' => $phien,
                'nguon' => $nguon, 'them_luc' => $homNay.' 08:00', 'nguoi' => 'bot', 'trang_thai' => VanDonKho::DA_IN,
            ];
            $kho['van_don']['SPXVN0CU1012001'] = $cu('SPXVN0CU1012001', 'Hỏa tốc');
            $kho['van_don']['GYCU1012'] = $cu('GYCU1012', 'Phiên 1');
            $kho['van_don']['SPXVN0CU1012002'] = $cu('SPXVN0CU1012002', 'Phiên 1');
            $kho['van_don']['SPXVN0CU1012003'] = $cu('SPXVN0CU1012003', 'Hỏa tốc', 'dan');
        });

        (require database_path('migrations/2026_12_10_090000_move_bot_tracking_codes_to_their_carrier_tab.php'))->up();
        $donVi = fn (string $ma): ?string => KhoTam::lay('van_don', [])[$ma]['don_vi'] ?? null;
        $this->assertSame('hoa-toc', $donVi('SPXVN0CU1012001'));
        $this->assertSame('ghn', $donVi('GYCU1012'));
        $this->assertSame('spx', $donVi('SPXVN0CU1012002'));
        $this->assertSame('spx', $donVi('SPXVN0CU1012003'), 'mã dán tay giữ nguyên');

        // Mã mới: bot vẫn gửi hãng SHOPEE EX cho mã hoả tốc và mã GHN của Shopee.
        $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/trackings', [
                'business_date' => $homNay,
                'session_label' => 'Hỏa tốc',
                'tracking_codes' => [['code' => 'SPXVN0HT1012009', 'carrier' => 'spx', 'channel' => 'Shopee']],
            ])
            ->assertCreated();
        $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/sessions', [
                'business_date' => $homNay,
                'total_orders' => 3,
                'lines' => [['channel' => 'Shopee', 'product_key' => 'u50', 'units' => 3]],
                'tracking_codes' => [
                    ['code' => 'SPXVN0P11012009', 'carrier' => 'spx', 'channel' => 'Shopee'],
                    ['code' => 'GYMNGR1012', 'carrier' => 'spx', 'channel' => 'Shopee'],
                    ['code' => '861012345678', 'carrier' => 'jt', 'channel' => 'TikTok'],
                ],
            ])
            ->assertCreated();

        $this->assertSame('hoa-toc', $donVi('SPXVN0HT1012009'));
        $this->assertSame('spx', $donVi('SPXVN0P11012009'));
        $this->assertSame('ghn', $donVi('GYMNGR1012'));
        $this->assertSame('jt', $donVi('861012345678'));
        $this->assertSame('Shopee', KhoTam::lay('van_don', [])['GYMNGR1012']['kenh']);
    }

    /** Số trong badge của tab có nhãn `$nhan`. */
    private function soTrenTab(string $html, string $nhan): int
    {
        $mau = '/<span class="fi-tabs-item-label">\s*'.preg_quote(e($nhan), '/').'\s*<\/span>\s*<span\s+class="fi-badge[^"]*"[^>]*>\s*'
            .'<span class="fi-badge-label-ctn">\s*<span class="fi-badge-label">\s*(\d+)/u';

        $this->assertMatchesRegularExpression($mau, $html, "Không thấy số trên tab {$nhan}");
        preg_match($mau, $html, $khop);

        return (int) $khop[1];
    }
}
