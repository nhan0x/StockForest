<?php

namespace Tests\Feature;

use App\Filament\Pages\NhapXuatKho;
use App\Models\OpsPrintDayState;
use App\Models\OpsStockMovement;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\NhapXuatTon;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class NhapXuatTonTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $nhanVien;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 15:00', 'Asia/Ho_Chi_Minh'));
        (new CatalogDemoSeeder)->run();

        $this->admin = User::factory()->create(['name' => 'Admin Test', 'role' => VaiTro::ADMIN, 'is_active' => true]);
        $this->nhanVien = User::factory()->create(['name' => 'Chị HR', 'role' => VaiTro::NHAN_VIEN, 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Một ngày phiên in đơn: các phiên đã nộp (theo sản phẩm Shopee/TikTok, quà bổ sung) và hàng ngoài file đang chờ. */
    private function phienNgay(string $ngay, array $theoSp, array $boSung = [], array $choXacNhan = []): void
    {
        OpsPrintDayState::query()->create([
            'business_date' => $ngay,
            'current_session_no' => 2,
            'is_new_day_reset' => true,
            'draft_manual_entries' => [],
            'pending_extra_items' => $choXacNhan,
            'submitted_sessions' => [[
                'so_phien' => 1,
                'ma_phien' => Carbon::parse($ngay)->format('dm').'-P1',
                'theo_san_pham' => $theoSp,
                'kiem_tra_qua' => ['trang_thai' => 'da_bo_sung', 'bo_sung' => $boSung],
            ]],
            'confirmed_export_slip' => null,
        ]);
    }

    public function test_xuat_lay_tu_thong_ke_phien_in_don_cong_qua_ngoai_file_va_xuat_khac(): void
    {
        $this->phienNgay(
            '2026-12-07',
            ['u30' => ['Shopee' => 12, 'TikTok' => 8], 'x40' => ['Shopee' => 3, 'TikTok' => 0]],
            [['san_pham' => 'x40', 'so_luong' => 2, 'ly_do' => 'Quà không hiện']],
            [['san_pham' => 'x40', 'so_luong' => 1, 'ly_do' => 'Bù hàng']],
        );
        NhapXuatTon::ghi(NhapXuatTon::XUAT, '2026-12-07', 'gui_shopee', [['san_pham' => 'u30', 'so_luong' => '50']], 'Gửi kho Shopee đợt 1');

        $xuat = NhapXuatTon::bangXuat('2026-12-07');

        $this->assertSame(['shopee' => 12, 'tiktok' => 8, 'thong_ke' => 20, 'ngoai_file' => 0, 'xuat_khac' => 50, 'tong' => 70],
            collect($xuat['u30'])->only(['shopee', 'tiktok', 'thong_ke', 'ngoai_file', 'xuat_khac', 'tong'])->all());
        $this->assertSame(3, $xuat['x40']['thong_ke']);
        $this->assertSame(3, $xuat['x40']['ngoai_file']);
        $this->assertSame(6, $xuat['x40']['tong']);
        $this->assertArrayNotHasKey('gy', $xuat->all(), 'Sản phẩm không xuất thì không hiện.');
    }

    public function test_ton_bang_so_ban_dau_tru_xuat_cong_nhap_tu_ngay_cua_so_ban_dau(): void
    {
        NhapXuatTon::datSoBanDau('2026-12-05', ['u30' => '100', 'u50' => '40'], null);

        $this->phienNgay('2026-12-04', ['u30' => ['Shopee' => 99, 'TikTok' => 0]]); // trước số ban đầu: không tính
        $this->phienNgay('2026-12-05', ['u30' => ['Shopee' => 6, 'TikTok' => 4]]);
        $this->phienNgay('2026-12-07', ['u30' => ['Shopee' => 5, 'TikTok' => 0]], [['san_pham' => 'u30', 'so_luong' => 1, 'ly_do' => 'Bù hàng']]);
        NhapXuatTon::ghi(NhapXuatTon::NHAP, '2026-12-06', 'hang_moi_ve', [['san_pham' => 'u30', 'so_luong' => 20]]);
        NhapXuatTon::ghi(NhapXuatTon::NHAP, '2026-12-07', 'bom_huy_hoan', [['san_pham' => 'u30', 'so_luong' => 2], ['san_pham' => 'u50', 'so_luong' => 1]]);
        NhapXuatTon::ghi(NhapXuatTon::XUAT, '2026-12-06', 'mau', [['san_pham' => 'u30', 'so_luong' => 3]]);

        $homNay = NhapXuatTon::bangTon('2026-12-07');
        $this->assertSame(100, $homNay['u30']['ban_dau']);
        $this->assertSame(22, $homNay['u30']['nhap']);
        $this->assertSame(10 + 3 + 5 + 1, $homNay['u30']['xuat']);
        $this->assertSame(100 - 19 + 22, $homNay['u30']['ton']);
        $this->assertSame(2, $homNay['u30']['nhap_ngay']);
        $this->assertSame(6, $homNay['u30']['xuat_ngay']);
        $this->assertSame(41, $homNay['u50']['ton']);

        $this->assertSame(90, NhapXuatTon::bangTon('2026-12-05')['u30']['ton']);
        $this->assertSame(107, NhapXuatTon::bangTon('2026-12-06')['u30']['ton']);

        $truocDo = NhapXuatTon::bangTon('2026-12-04')['u30'];
        $this->assertFalse($truocDo['co_ban_dau']);
        $this->assertNull($truocDo['ton']);

        $chuaCo = $homNay['gy'];
        $this->assertFalse($chuaCo['co_ban_dau']);
        $this->assertNull($chuaCo['ton']);
    }

    public function test_khong_ghi_duoc_ngay_tuong_lai_ngay_truoc_so_ban_dau_hoac_so_luong_sai(): void
    {
        NhapXuatTon::datSoBanDau('2026-12-05', ['u30' => 100], null);

        $loi = function (callable $lam): string {
            try {
                $lam();
            } catch (LoiNghiepVu $e) {
                return $e->getMessage();
            }

            $this->fail('Phải bị từ chối.');
        };

        $this->assertStringContainsString('tương lai', $loi(fn () => NhapXuatTon::ghi('nhap', '2026-12-08', 'hang_moi_ve', [['san_pham' => 'u30', 'so_luong' => 1]])));
        $this->assertStringContainsString('đã nằm trong số ban đầu', $loi(fn () => NhapXuatTon::ghi('nhap', '2026-12-04', 'hang_moi_ve', [['san_pham' => 'u30', 'so_luong' => 1]])));
        $this->assertStringContainsString('số nguyên', $loi(fn () => NhapXuatTon::ghi('nhap', '2026-12-07', 'hang_moi_ve', [['san_pham' => 'u30', 'so_luong' => 0]])));
        $this->assertStringContainsString('Chọn loại', $loi(fn () => NhapXuatTon::ghi('nhap', '2026-12-07', 'gui_shopee', [['san_pham' => 'u30', 'so_luong' => 1]])));
        $this->assertStringContainsString('ít nhất một dòng', $loi(fn () => NhapXuatTon::ghi('nhap', '2026-12-07', 'hang_moi_ve', [['san_pham' => null, 'so_luong' => null]])));
        $this->assertSame(0, OpsStockMovement::query()->count());
    }

    public function test_xoa_mem_chi_nguoi_ghi_hoac_admin_va_khong_con_tinh_vao_ton(): void
    {
        NhapXuatTon::datSoBanDau('2026-12-07', ['u30' => 10], null);

        $this->actingAs($this->nhanVien);
        NhapXuatTon::ghi(NhapXuatTon::NHAP, '2026-12-07', 'hang_moi_ve', [['san_pham' => 'u30', 'so_luong' => 5]]);
        $cuaHr = NhapXuatTon::phieu(NhapXuatTon::NHAP, '2026-12-07')->first();
        $this->assertSame('Chị HR', $cuaHr['nguoi']);
        $this->assertSame(15, NhapXuatTon::bangTon('2026-12-07')['u30']['ton']);

        $this->actingAs($this->admin);
        NhapXuatTon::ghi(NhapXuatTon::NHAP, '2026-12-07', 'hang_moi_ve', [['san_pham' => 'u30', 'so_luong' => 7]]);
        $cuaAdmin = NhapXuatTon::phieu(NhapXuatTon::NHAP, '2026-12-07')->first();

        $this->actingAs($this->nhanVien);
        $this->assertFalse(NhapXuatTon::coTheXoa($cuaAdmin));
        $this->assertTrue(NhapXuatTon::coTheXoa($cuaHr));

        try {
            NhapXuatTon::xoa($cuaAdmin['id'], 'thử');
            $this->fail('Nhân viên không xoá được dòng người khác ghi.');
        } catch (LoiNghiepVu) {
        }

        NhapXuatTon::xoa($cuaHr['id'], 'ghi nhầm');

        $this->assertSame(17, NhapXuatTon::bangTon('2026-12-07')['u30']['ton']);
        $this->assertCount(1, NhapXuatTon::phieu(NhapXuatTon::NHAP, '2026-12-07'));
        $daXoa = OpsStockMovement::withTrashed()->find($cuaHr['id']);
        $this->assertNotNull($daXoa->deleted_at);
        $this->assertSame('ghi nhầm', $daXoa->delete_reason);
        $this->assertSame('Chị HR', $daXoa->deleted_by);
    }

    public function test_so_ban_dau_chi_admin_dat_va_sua_phai_co_ly_do(): void
    {
        $this->actingAs($this->nhanVien);

        try {
            NhapXuatTon::datSoBanDau('2026-12-07', ['u30' => 10], null);
            $this->fail('Nhân viên không đặt được số ban đầu.');
        } catch (LoiNghiepVu) {
        }

        $this->actingAs($this->admin);
        $this->assertSame(2, NhapXuatTon::datSoBanDau('2026-12-07', ['u30' => 10, 'u50' => '0', 'gy' => ''], null));
        $this->assertSame(0, NhapXuatTon::datSoBanDau('2026-12-07', ['u30' => 10], null), 'Không đổi thì không ghi.');

        try {
            NhapXuatTon::datSoBanDau('2026-12-07', ['u30' => 12], '');
            $this->fail('Sửa số đã có phải có lý do.');
        } catch (LoiNghiepVu $e) {
            $this->assertStringContainsString('lý do', $e->getMessage());
        }

        $this->assertSame(1, NhapXuatTon::datSoBanDau('2026-12-07', ['u30' => 12], 'đếm lại'));
        $this->assertSame(['so' => 12, 'tu_ngay' => '2026-12-07'], collect(NhapXuatTon::soBanDau()['u30'])->only(['so', 'tu_ngay'])->all());
    }

    public function test_trang_mo_duoc_cho_ca_admin_va_nhan_vien(): void
    {
        $this->get('/admin/nhap-xuat-ton')->assertOk()->assertSee('Nhập · Xuất · Tồn kho');
        $this->get('/admin/nhap-xuat-ton?tab=xuat')->assertOk()->assertSee('Xuất khác (ghi tay)');
        $this->get('/admin/nhap-xuat-ton?tab=ton')->assertOk()->assertSee('Tồn hiện tại')
            ->assertDontSee('chưa có số ban đầu', escape: false);

        $this->actingAs($this->nhanVien)->get('/admin/nhap-xuat-ton')->assertOk();
    }

    public function test_ghi_nhap_tren_trang_roi_xem_ton(): void
    {
        NhapXuatTon::datSoBanDau('2026-12-07', ['x40' => 100], null);
        $this->phienNgay('2026-12-07', ['x40' => ['Shopee' => 4, 'TikTok' => 6]]);

        Livewire::test(NhapXuatKho::class)
            ->assertSee('Chưa có hàng nhập ngày này')
            ->callAction('ghiNhap', data: [
                'ngay' => '2026-12-07',
                'loai' => 'bom_huy_hoan',
                'dong' => [['san_pham' => 'x40', 'so_luong' => '3']],
                'ghi_chu' => 'Kiện hoàn J&T',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Kiện hoàn J&T')
            ->assertSee('Bom · Huỷ · Hoàn')
            ->set('tab', 'xuat')
            ->assertSee('Theo thống kê')
            ->assertActionVisible('ghiXuatKhac')
            ->set('tab', 'ton')
            ->assertActionVisible('datSoBanDau')
            ->assertSee('93');

        $this->assertSame(93, NhapXuatTon::bangTon('2026-12-07')['x40']['ton']);
    }

    public function test_nhan_vien_khong_thay_nut_dat_so_ban_dau(): void
    {
        $this->actingAs($this->nhanVien);

        Livewire::test(NhapXuatKho::class, ['tab' => 'ton'])
            ->set('tab', 'ton')
            ->assertActionHidden('datSoBanDau');
    }
}
