<?php

namespace Tests\Feature;

use App\Filament\Pages\PhienInDon;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsReconciliation;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\VaiTro;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PhienInDonTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'name' => 'Admin Test',
            'role' => VaiTro::ADMIN,
            'is_active' => true,
        ]);
        $this->actingAs($this->admin);
        (new CatalogDemoSeeder)->run();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_da_xoa_nut_nhap_tay_khi_skill_loi(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/phien-in-don')
            ->assertOk()
            ->assertDontSee('Nhập tay khi skill lỗi')
            ->assertDontSee('Chế độ demo')
            ->assertSee('Nộp phiên 1')
            ->assertSee('Lịch sử phiên trong ngày');

        Livewire::test(PhienInDon::class)
            ->assertActionDoesNotExist('nhapTay')
            ->assertActionExists(TestAction::make('nopPhien')->table());
    }

    public function test_nhap_thu_cong_truc_tiep_cap_nhat_phien_va_thong_ke(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSee('Phiên 1')
            ->call('capNhatSoLuong', 'u30', 'Shopee', '12')
            ->assertDispatched('phien-in-don-updated');

        $theoSp = PhienInDon::theoSanPhamPhienHienTai();
        $this->assertSame(12, $theoSp['u30']['Shopee']);
        $this->assertSame(24, $theoSp['u30']['TikTok']);
        $this->assertSame(127, collect(PhienInDon::thongTinPhieuPhienHienTai())->sum('so_sp'));
    }

    public function test_nop_phien_luu_lich_su_va_tang_dan_phien_1_2_3(): void
    {
        // Nộp Phiên 1 -> chuyển sang Phiên 2
        Livewire::test(PhienInDon::class)
            ->assertSee('Phiên 1 · 2711-P1')
            ->callAction(TestAction::make('nopPhien')->table())
            ->assertHasNoActionErrors()
            ->assertDispatched('phien-in-don-updated')
            ->assertSee('Phiên 2 · 2711-P2')
            ->assertSee('1 phiên đã nộp');

        $this->assertSame(2, PhienInDon::soPhienHienTai());
        $this->assertCount(1, PhienInDon::lichSuPhien());
        $this->assertSame(1, PhienInDon::lichSuPhien()[0]['so_phien']);
        $this->assertSame(122, PhienInDon::lichSuPhien()[0]['so_sp']);

        // Phiên 2 trống chưa nộp được
        Livewire::test(PhienInDon::class)
            ->callAction(TestAction::make('nopPhien')->table())
            ->assertNotified('Phiên hiện tại chưa có sản phẩm nào để nộp');
        $this->assertSame(2, PhienInDon::soPhienHienTai());

        // Ghi thủ công trực tiếp vào Phiên 2 rồi nộp -> chuyển sang Phiên 3
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '5')
            ->call('capNhatSoLuong', 'x40', 'TikTok', '3');

        Livewire::test(PhienInDon::class)
            ->callAction(TestAction::make('nopPhien')->table())
            ->assertSee('Phiên 3 · 2711-P3')
            ->assertSee('2 phiên đã nộp');

        $this->assertSame(3, PhienInDon::soPhienHienTai());
        $this->assertCount(2, PhienInDon::lichSuPhien());
        $this->assertSame(8, PhienInDon::lichSuPhien()[1]['so_sp']);

        // Widget thống kê chỉ hiển thị phiên đang mở (Phiên 3), đã tắt Phiên 1 & Phiên 2 (chúng nằm trong Lịch sử phiên)
        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSee('Phiên 3')
            ->assertDontSee('Phiên 1')
            ->assertDontSee('Phiên 2');
    }

    public function test_het_ngay_chot_va_qua_ngay_moi_reset_ve_phien_1(): void
    {
        // Nộp Phiên 1 -> đang ở Phiên 2
        Livewire::test(PhienInDon::class)->callAction(TestAction::make('nopPhien')->table());
        $this->assertSame(2, PhienInDon::soPhienHienTai());

        // Chốt ngày cuối ngày (lưu trong DB ops_reconciliations)
        OpsReconciliation::query()->create([
            'business_date' => '27/11',
            'file_name' => 'salework.xlsx',
            'excel_slips' => [],
            'discrepancy_reasons' => [],
            'is_closed' => true,
            'closed_at' => now(),
            'closed_by' => 'Admin Test',
        ]);

        Livewire::test(PhienInDon::class)
            ->assertSee('Đã chốt ngày hôm nay')
            ->assertActionDisabled(TestAction::make('nopPhien')->table())
            ->assertActionVisible(TestAction::make('quaNgayMoi')->table())
            ->callAction(TestAction::make('quaNgayMoi')->table())
            ->assertSee('Phiên 1 · 2711-P1')
            ->assertSee('0 phiên đã nộp');

        $this->assertSame(1, PhienInDon::soPhienHienTai());
        $this->assertCount(0, PhienInDon::lichSuPhien());
        $this->assertFalse(PhienInDon::daChotNgay());
    }

    public function test_tu_dong_reset_ve_phien_1_khi_sang_ngay_moi_tren_lich(): void
    {
        Carbon::setTestNow('2026-11-30 10:00:00');
        Livewire::test(PhienInDon::class)->callAction(TestAction::make('nopPhien')->table());
        $this->assertSame(2, PhienInDon::soPhienHienTai());
        $this->assertCount(1, PhienInDon::lichSuPhien());

        // Qua ngày hôm sau -> tự động reset về Phiên 1
        Carbon::setTestNow('2026-12-01 08:00:00');

        $this->assertSame(1, PhienInDon::soPhienHienTai());
        $this->assertCount(0, PhienInDon::lichSuPhien());
    }

    public function test_canh_bao_nghi_ngo_thieu_qua_va_xu_ly_sau_khi_nop_phien(): void
    {
        // Phiên 1 mẫu: Ủ 50ml (37) + Ủ 30ml (31) + Gội 330ml (9) => dự kiến 77 Xịt 40ml, file chỉ có 10.
        $canhBao = PhienInDon::canhBaoQuaPhienHienTai();
        $this->assertCount(1, $canhBao);
        $this->assertSame('x40', $canhBao[0]['qua']);
        $this->assertSame(77, $canhBao[0]['du_kien']);
        $this->assertSame(10, $canhBao[0]['hien_co']);

        // Giao diện hiện cảnh báo và nút Bù quà ngay
        Livewire::test(PhienInDon::class)
            ->assertSee('Nghi ngờ có đơn không hiện quà · Phiên 1')
            ->assertSee('+ Bù quà ngay')
            // Case chưa kịp kiểm: nộp phiên và gắn cờ Cần kiểm tra quà
            ->callAction(TestAction::make('nopPhien')->table(), [
                'xu_ly_qua' => 'cho_kiem_tra',
                'ghi_chu_qua' => 'Chờ CSKH kiểm lại đơn Shopee',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Cần kiểm tra quà');

        $this->assertSame(1, PhienInDon::soPhienChoKiemQua());

        // Kiểm tra xong: bổ sung 2 chai Xịt 40ml cho Phiên 1 -> tắt cờ cảnh báo
        Livewire::test(PhienInDon::class)
            ->callAction(
                TestAction::make('boSungQuaPhien')->arguments(['soPhien' => 1, 'qua' => 'x40']),
                ['san_pham' => 'x40', 'so_luong' => 2, 'ly_do' => 'Quà không hiện', 'ghi_chu' => '2 đơn Shopee không hiện quà'],
            )
            ->assertHasNoActionErrors()
            ->assertSee('Đã bổ sung quà (+2)');

        $this->assertSame(0, PhienInDon::soPhienChoKiemQua());
        $this->assertCount(1, PhienInDon::quaBoSungTrongNgay());
    }

    public function test_xac_nhan_khong_thieu_qua_tat_co_canh_bao(): void
    {
        Livewire::test(PhienInDon::class)
            ->callAction(TestAction::make('nopPhien')->table(), ['xu_ly_qua' => 'cho_kiem_tra']);

        $this->assertSame(1, PhienInDon::soPhienChoKiemQua());

        Livewire::test(PhienInDon::class)
            ->call('xacNhanKhongThieuQua', 1)
            ->assertSee('Đã kiểm · không thiếu');

        $this->assertSame(0, PhienInDon::soPhienChoKiemQua());
    }
}
