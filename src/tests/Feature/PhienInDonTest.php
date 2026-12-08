<?php

namespace Tests\Feature;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\PhienInDon;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsPrintDayState;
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
            ->assertSee('Lịch sử phiên trong ngày')
            ->assertSee('Nộp phiên 1');

        Livewire::test(PhienInDon::class)
            ->assertActionDoesNotExist('nhapTay')
            ->assertActionExists(TestAction::make('nopPhien')->table());
    }

    public function test_nhap_thu_cong_truc_tiep_cap_nhat_phien_va_thong_ke(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSee('Phiên 1')
            ->call('capNhatSoLuong', 'u30', 'Shopee', '12')
            ->call('capNhatSoLuong', 'u30', 'TikTok', '24')
            ->assertDispatched('phien-in-don-updated');

        $theoSp = PhienInDon::theoSanPhamPhienHienTai();
        $this->assertSame(12, $theoSp['u30']['Shopee']);
        $this->assertSame(24, $theoSp['u30']['TikTok']);
        $this->assertSame(36, collect(PhienInDon::thongTinPhieuPhienHienTai())->sum('so_sp'));
    }

    public function test_nop_phien_luu_lich_su_va_tang_dan_phien_1_2_3(): void
    {
        $maP1 = PhienInDon::maPhienHienTai();

        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '10')
            ->call('capNhatSoLuong', 'x40', 'Shopee', '10');

        // Nộp Phiên 1 -> chuyển sang Phiên 2
        Livewire::test(PhienInDon::class)
            ->assertSee("Phiên 1 · {$maP1}")
            ->callAction(TestAction::make('nopPhien')->table())
            ->assertHasNoActionErrors()
            ->assertSee('Phiên 2')
            ->assertSee('1 phiên đã nộp');

        $this->assertSame(2, PhienInDon::soPhienHienTai());
        $this->assertCount(1, PhienInDon::lichSuPhien());
        $this->assertSame(1, PhienInDon::lichSuPhien()[0]['so_phien']);
        $this->assertSame(20, PhienInDon::lichSuPhien()[0]['so_sp']);

        // Nhập tay số liệu cho Phiên 2 và nộp -> chuyển sang Phiên 3
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '5')
            ->call('capNhatSoLuong', 'u30', 'TikTok', '3');

        Livewire::test(PhienInDon::class)
            ->callAction(TestAction::make('nopPhien')->table())
            ->assertHasNoActionErrors()
            ->assertSee('Phiên 3')
            ->assertSee('2 phiên đã nộp');

        $this->assertSame(3, PhienInDon::soPhienHienTai());
        $this->assertCount(2, PhienInDon::lichSuPhien());
        $this->assertSame(8, PhienInDon::lichSuPhien()[1]['so_sp']);

        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSee('Phiên 3')
            ->assertDontSee('Phiên 1')
            ->assertDontSee('Phiên 2');
    }

    public function test_het_ngay_chot_va_qua_ngay_moi_reset_ve_phien_1(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '5')
            ->call('capNhatSoLuong', 'x40', 'Shopee', '5');

        Livewire::test(PhienInDon::class)->callAction(TestAction::make('nopPhien')->table());
        $this->assertSame(2, PhienInDon::soPhienHienTai());

        OpsReconciliation::query()->create([
            'business_date' => DoiChieuSalework::ngayHienTai(),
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
            ->assertSee('0 phiên đã nộp');

        $this->assertSame(1, PhienInDon::soPhienHienTai());
        $this->assertCount(0, PhienInDon::lichSuPhien());
        $this->assertFalse(PhienInDon::daChotNgay());
    }

    public function test_tu_dong_reset_ve_phien_1_khi_sang_ngay_moi_tren_lich(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00');

        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '4')
            ->call('capNhatSoLuong', 'x40', 'Shopee', '4');

        Livewire::test(PhienInDon::class)
            ->callAction(TestAction::make('nopPhien')->table());

        $this->assertSame(2, PhienInDon::soPhienHienTai());
        $this->assertCount(1, PhienInDon::lichSuPhien());

        // Bước sang ngày hôm sau (04/12) -> tự động mở ngày mới về Phiên 1
        Carbon::setTestNow('2026-12-04 08:00:00');

        $this->assertSame(1, PhienInDon::soPhienHienTai());
        $this->assertCount(0, PhienInDon::lichSuPhien());
    }

    public function test_nhap_tay_tong_phien_khong_bao_canh_bao_thieu_qua_ao_va_bo_sung_qua_sau_van_chay(): void
    {
        // Nhập tay tổng cả phiên (không có chi tiết từng đơn) -> không tự suy đoán/báo thiếu quà theo tổng phiên
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '37')
            ->call('capNhatSoLuong', 'u30', 'TikTok', '31')
            ->call('capNhatSoLuong', 'g330', 'TikTok', '9')
            ->call('capNhatSoLuong', 'x40', 'TikTok', '10');

        $this->assertSame([], PhienInDon::canhBaoQuaPhienHienTai());

        Livewire::test(PhienInDon::class)
            ->assertDontSee('Nghi ngờ có đơn không hiện quà')
            ->callAction(TestAction::make('nopPhien')->table())
            ->assertHasNoActionErrors()
            ->assertDontSee('Cần kiểm tra quà');

        $this->assertSame(0, PhienInDon::soPhienChoKiemQua());

        // Nhân viên vẫn có thể bổ sung quà thủ công cho phiên đã nộp nếu cần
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

    public function test_xac_nhan_khong_thieu_qua_tat_co_canh_bao_tren_phien_co_don_nghi_thieu(): void
    {
        $homNay = now('Asia/Ho_Chi_Minh')->toDateString();
        OpsPrintDayState::query()->updateOrCreate(
            ['business_date' => $homNay],
            [
                'current_session_no' => 2,
                'is_new_day_reset' => true,
                'draft_manual_entries' => [],
                'pending_extra_items' => [],
                'submitted_sessions' => [[
                    'so_phien' => 1,
                    'ma_phien' => 'P1',
                    'so_sp' => 2,
                    'theo_san_pham' => ['u50' => ['Shopee' => 2, 'TikTok' => 0]],
                    'kiem_tra_qua' => [
                        'trang_thai' => 'cho_kiem_tra',
                        'canh_bao' => [],
                        'don_nghi_thieu' => [[
                            'ma_van_don' => 'SPXVN0001',
                            'ma_don' => 'DON-0001',
                            'kenh' => 'Shopee',
                            'san_pham' => 'Ủ 50ml ×2',
                            'thieu' => 'Gội FH 100ml ×1, Xả FH 100ml ×1',
                        ]],
                        'bo_sung' => [],
                    ],
                ]],
                'confirmed_export_slip' => null,
            ],
        );

        $this->assertSame(1, PhienInDon::soPhienChoKiemQua());

        Livewire::test(PhienInDon::class)
            ->call('xacNhanKhongThieuQua', 1)
            ->assertSee('Đã kiểm · không thiếu');

        $this->assertSame(0, PhienInDon::soPhienChoKiemQua());
    }

    public function test_tong_san_pham_tat_ca_cac_phien_trong_ngay(): void
    {
        // Phiên 1: Ủ 50ml = 10 Shopee, Xịt 40ml = 10 Shopee
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '10')
            ->call('capNhatSoLuong', 'x40', 'Shopee', '10');
        Livewire::test(PhienInDon::class)
            ->callAction(TestAction::make('nopPhien')->table());

        // Phiên 2: Ủ 50ml = 7 TikTok, Xịt 40ml = 7 TikTok
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'TikTok', '7')
            ->call('capNhatSoLuong', 'x40', 'TikTok', '7');
        Livewire::test(PhienInDon::class)
            ->callAction(TestAction::make('nopPhien')->table());

        // Phiên 3 (đang mở): Ủ 50ml = 3 Shopee
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '3');

        $caNgay = PhienInDon::theoSanPhamCaNgay();
        $this->assertSame(13, $caNgay['u50']['Shopee']);
        $this->assertSame(7, $caNgay['u50']['TikTok']);
        $this->assertSame(20, $caNgay['u50']['tong']);
        $this->assertSame(17, $caNgay['x40']['tong']);

        Livewire::test(PhienInDon::class)
            ->assertSee('Tổng sản phẩm · 3 phiên')
            ->assertSee('37');

        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSee('Tổng 3 phiên')
            ->assertSee('20')
            ->assertSee('37');
    }

    public function test_chon_ngay_cu_xem_lai_thong_ke_o_che_do_chi_xem(): void
    {
        $homNay = now();
        $homQua = $homNay->copy()->subDay();

        // Hôm qua: nộp 1 phiên có Ủ 50ml = 6 Shopee, Xịt 40ml = 4 TikTok.
        $this->travelTo($homQua->copy()->setTime(10, 0));
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '6')
            ->call('capNhatSoLuong', 'x40', 'TikTok', '4');
        Livewire::test(PhienInDon::class)
            ->callAction(TestAction::make('nopPhien')->table());

        // Hôm nay: phiên đang mở có Ủ 50ml = 2 Shopee.
        $this->travelTo($homNay->copy()->setTime(9, 0));
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '2');

        $ngayCu = $homQua->toDateString();
        $this->assertArrayHasKey($ngayCu, PhienInDon::danhSachNgayXem());
        $this->assertSame(6, PhienInDon::theoSanPhamCaNgay($ngayCu)['u50']['tong']);
        $this->assertSame(4, PhienInDon::theoSanPhamCaNgay($ngayCu)['x40']['tong']);
        $this->assertSame(2, PhienInDon::theoSanPhamCaNgay()['u50']['tong']);

        Livewire::test(PhienInDon::class)
            ->set('ngayXem', $ngayCu)
            ->assertSet('ngayXem', $ngayCu)
            ->assertSee('Phiên in đơn · '.$homQua->format('d/m'))
            ->assertSee('Chỉ xem')
            ->assertSee('Tổng sản phẩm · 1 phiên')
            ->assertSee('Ngày này chưa xác nhận phiếu xuất')
            ->assertDontSee('Bổ sung quà cho Phiên')
            ->assertActionHidden('xacNhan')
            ->assertActionHidden('themNgoaiFile')
            ->assertDontSeeLivewire(PhienInDonThongKeNgay::class)
            // Chọn lại hôm nay thì quay về chế độ làm việc bình thường.
            ->set('ngayXem', '')
            ->assertSet('ngayXem', null)
            ->assertDontSee('Chỉ xem')
            ->assertActionVisible('themNgoaiFile');

        Livewire::test(PhienInDon::class)->assertSeeLivewire(PhienInDonThongKeNgay::class);

        // Ngày không có trong danh sách thì coi như hôm nay, không tạo bản ghi cho ngày đó.
        $ngayLa = $homNay->copy()->subDays(5)->toDateString();
        Livewire::test(PhienInDon::class)
            ->set('ngayXem', $ngayLa)
            ->assertSet('ngayXem', null)
            ->assertDontSee('Chỉ xem');
        $this->assertFalse(OpsPrintDayState::query()->where('business_date', $ngayLa)->exists());
    }
}
