<?php

namespace Tests\Feature;

use App\Filament\Pages\PhienInDon;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\User;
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

    public function test_het_ngay_chot_kiem_va_qua_ngay_moi_reset_ve_phien_1(): void
    {
        // Nộp Phiên 1 -> đang ở Phiên 2
        Livewire::test(PhienInDon::class)->callAction(TestAction::make('nopPhien')->table());
        $this->assertSame(2, PhienInDon::soPhienHienTai());

        // Chốt kiểm cuối ngày
        session()->put('qt_kiem.da_chot', true);

        Livewire::test(PhienInDon::class)
            ->assertSee('Đã chốt kiểm ngày hôm nay')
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
}
