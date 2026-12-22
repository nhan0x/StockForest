<?php

namespace Tests\Feature;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\PhienInDon;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsPrintDayState;
use App\Models\OpsReconciliation;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\Kho\Quyen;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DoiChieuSaleworkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['name' => 'Admin Test', 'role' => VaiTro::ADMIN, 'is_active' => true]));
        (new CatalogDemoSeeder)->run();
    }

    public function test_chi_hien_san_pham_lech_va_ghi_ly_do_ngay_tren_dong(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '8')
            ->call('capNhatSoLuong', 'u30', 'TikTok', '5');

        OpsReconciliation::query()->create([
            'business_date' => DoiChieuSalework::ngayHienTai(),
            'file_name' => 'xuat_nhap.xlsx',
            'excel_slips' => [
                'EX1' => ['kenh' => 'Shopee', 'so_don' => 4, 'dong' => ['u50' => 8]],
                'EX2' => ['kenh' => 'TikTok', 'so_don' => 3, 'dong' => ['u30' => 3]],
            ],
            'discrepancy_reasons' => [],
            'is_closed' => false,
        ]);

        $this->assertSame(['u30'], DoiChieuSalework::sanPhamCanXem()->keys()->all());
        $this->assertSame(2, DoiChieuSalework::sanPhamCanXem()['u30']['chenh']);
        $this->assertSame(1, DoiChieuSalework::soPhieuChuaXuLy());

        $man = Livewire::test(DoiChieuSalework::class)
            ->assertSee('Sản phẩm bị chênh')
            ->assertSee('khớp 1/2 sản phẩm')
            ->assertDontSee('Theo mã phiếu')
            ->assertSee('Chưa ghi');

        $man->callAction('chotNgay')->assertNotified('Chưa chốt được: còn 1 sản phẩm lệch chưa có lý do');
        $man->callTableAction('ghiLyDo', 'u30', ['loai' => 'Khác', 'ghi_chu' => 'đếm lại'])->assertHasNoTableActionErrors();

        $this->assertSame(
            ['u30' => 'Khác (đếm lại)'],
            OpsReconciliation::query()->first()->discrepancy_reasons,
        );
        $this->assertSame(0, DoiChieuSalework::soPhieuChuaXuLy());

        $man->callAction('chotNgay')->assertNotified('Đã chốt ngày '.DoiChieuSalework::ngayHienTai());
        $this->assertTrue(DoiChieuSalework::daChot());
    }

    public function test_cot_ht_hoa_toc_tinh_vao_so_voi_excel_con_thieu_tiktok_ns_la_ngoai_file(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '7')
            ->call('capNhatSoLuong', 'u30', 'Shopee', '1');
        PhienInDon::capNhatCotPhuThuCong('u30', 'ht', 1);
        PhienInDon::capNhatCotPhuThuCong('u50', 'ns', 2);

        OpsReconciliation::query()->create([
            'business_date' => DoiChieuSalework::ngayHienTai(),
            'file_name' => 'xuat_nhap.xlsx',
            'excel_slips' => [
                'EX153086249' => ['kenh' => 'Shopee', 'so_don' => 11, 'dong' => ['u50' => 7, 'u30' => 1]],
                'EX159160164' => ['kenh' => 'Shopee', 'so_don' => 1, 'dong' => ['u30' => 1]],
            ],
            'discrepancy_reasons' => [],
            'is_closed' => false,
        ]);

        $tatCa = DoiChieuSalework::theoSanPham();
        $this->assertSame(['skill' => 2, 'excel' => 2, 'chenh' => 0, 'ngoai_file' => 0, 'tong_xuat' => 2], array_intersect_key($tatCa['u30'], array_flip(['skill', 'excel', 'chenh', 'ngoai_file', 'tong_xuat'])));
        $this->assertSame([['kenh' => 'Shopee', 'skill' => 2, 'excel' => 2]], $tatCa['u30']['theo_kenh']);
        $this->assertSame(['skill' => 7, 'excel' => 7, 'chenh' => 0, 'ngoai_file' => 2, 'tong_xuat' => 9], array_intersect_key($tatCa['u50'], array_flip(['skill', 'excel', 'chenh', 'ngoai_file', 'tong_xuat'])));
        $this->assertSame(0, DoiChieuSalework::soPhieuChuaXuLy());
    }

    public function test_doi_chieu_lai_ngay_hom_qua_voi_file_cua_ngay_do(): void
    {
        $homQua = now('Asia/Ho_Chi_Minh')->subDay();
        $ngayChon = $homQua->format('d/m');

        OpsPrintDayState::query()->create([
            'business_date' => $homQua->toDateString(),
            'current_session_no' => 2,
            'is_new_day_reset' => true,
            'draft_manual_entries' => [],
            'pending_extra_items' => [],
            'submitted_sessions' => [[
                'ma' => $homQua->format('dm').'-P1',
                'dong_phieu' => ['EXQ1' => ['u50' => 6], 'EXQ2' => ['u30' => 4]],
                'phieu' => [
                    'EXQ1' => ['kenh' => 'Shopee', 'so_don' => 3],
                    'EXQ2' => ['kenh' => 'TikTok', 'so_don' => 2],
                ],
            ]],
            'confirmed_export_slip' => null,
        ]);

        OpsReconciliation::query()->create([
            'business_date' => $ngayChon,
            'file_name' => 'xuat_nhap_hom_qua.xlsx',
            'excel_slips' => [
                'EXQ1' => ['kenh' => 'Shopee', 'so_don' => 3, 'dong' => ['u50' => 6]],
                'EXQ2' => ['kenh' => 'TikTok', 'so_don' => 2, 'dong' => ['u30' => 1]],
            ],
            'discrepancy_reasons' => [],
            'is_closed' => false,
        ]);

        // Hôm nay chưa nạp file nên số trên menu và trang Hôm nay không bị ngày cũ kéo theo.
        $this->assertNull(DoiChieuSalework::daNap());
        $this->assertSame(1, DoiChieuSalework::soPhieuChuaXuLy($ngayChon));

        $man = Livewire::test(DoiChieuSalework::class)
            ->set('data.ngay', $ngayChon)
            ->assertSee('Đang đối chiếu ngày cũ '.$ngayChon)
            ->assertSee('xuat_nhap_hom_qua.xlsx · khớp 1/2 sản phẩm')
            ->assertSee('Bot in đơn / nhập tay');

        $man->callTableAction('ghiLyDo', 'u30', ['loai' => 'Phiếu bị huỷ'])->assertHasNoTableActionErrors();
        $this->assertSame(['u30' => 'Phiếu bị huỷ'], OpsReconciliation::query()->where('business_date', $ngayChon)->first()->discrepancy_reasons);

        $man->callAction('chotNgay')->assertNotified('Đã chốt ngày '.$ngayChon);
        $this->assertTrue(DoiChieuSalework::daChot($ngayChon));
        $this->assertFalse(DoiChieuSalework::daChot());
    }

    public function test_ngay_cu_khong_co_phien_bot_thi_khong_so(): void
    {
        $ngay = now('Asia/Ho_Chi_Minh')->subDays(3);
        $ngayChon = $ngay->format('d/m');

        Livewire::test(DoiChieuSalework::class)
            ->set('data.ngay', $ngayChon)
            ->assertSee('Ngày '.$ngayChon.' chưa có dữ liệu bot in đơn hoặc nhập tay')
            ->assertDontSee('Sản phẩm bị chênh');

        // Xem ngày cũ không được tự tạo bản ghi phiên in đơn cho ngày đó.
        $this->assertFalse(OpsPrintDayState::query()->where('business_date', $ngay->toDateString())->exists());
    }

    public function test_nut_xoa_file_doi_chieu_co_chu_va_chi_bam_duoc_khi_da_nap_file(): void
    {
        $homNay = DoiChieuSalework::ngayHienTai();

        Livewire::test(DoiChieuSalework::class)
            ->assertActionVisible('lamLai')
            ->assertActionHasLabel('lamLai', 'Xoá file đối chiếu')
            ->assertActionDisabled('lamLai');

        OpsReconciliation::query()->create([
            'business_date' => $homNay,
            'file_name' => 'xuat_kho.xlsx',
            'excel_slips' => [],
            'uploaded_at_label' => '08/12 10:00',
            'discrepancy_reasons' => [],
            'is_closed' => true,
        ]);

        Livewire::test(DoiChieuSalework::class)
            ->assertActionEnabled('lamLai')
            ->mountAction('lamLai')
            ->assertMountedActionModalSee([
                'Xoá file đối chiếu ngày '.$homNay.'?',
                'xuat_kho.xlsx (nạp lúc 08/12 10:00)',
                'xoá file sẽ bỏ luôn trạng thái chốt',
                'Xoá file',
            ])
            ->callMountedAction()
            ->assertNotified('Đã xoá file đối chiếu ngày '.$homNay);

        $this->assertFalse(OpsReconciliation::query()->where('business_date', $homNay)->exists());

        $homQua = now('Asia/Ho_Chi_Minh')->subDay()->format('d/m');
        Livewire::test(DoiChieuSalework::class)
            ->set('data.ngay', $homQua)
            ->assertActionHasLabel('lamLai', 'Xoá file đối chiếu ngày '.$homQua);
    }

    public function test_nhan_vien_khong_xoa_duoc_file_doi_chieu_khi_ngay_da_chot_va_quyen_dong_bo_auth(): void
    {
        $homNay = DoiChieuSalework::ngayHienTai();
        OpsReconciliation::query()->create([
            'business_date' => $homNay,
            'file_name' => 'da_chot.xlsx',
            'excel_slips' => [],
            'uploaded_at_label' => '10/12 18:00',
            'discrepancy_reasons' => [],
            'is_closed' => true,
        ]);

        $nhanVien = User::factory()->create(['name' => 'NV Thực Tế', 'role' => VaiTro::NHAN_VIEN, 'is_active' => true]);
        $this->actingAs($nhanVien);

        // Nhân viên đăng nhập thật không có quyền Admin trong Quyen::co() và không thấy nút xoá file ngày đã chốt.
        $this->assertFalse(Quyen::co('sua_ho_so'));
        $this->assertFalse(Quyen::co('chot_ngay'));
        $this->assertTrue(Quyen::co('ghi_so'));

        Livewire::test(DoiChieuSalework::class)
            ->assertActionHidden('lamLai')
            ->assertActionHidden('chotNgay');

        $this->assertTrue(OpsReconciliation::query()->where('business_date', $homNay)->exists());
    }
}
