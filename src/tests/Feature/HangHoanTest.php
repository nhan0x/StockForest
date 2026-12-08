<?php

namespace Tests\Feature;

use App\Filament\Pages\HangHoan;
use App\Filament\Widgets\HangHoanSoLieu;
use App\Models\OpsWarehouseState;
use App\Support\Kho\DongHo;
use App\Support\Kho\HoanHang;
use App\Support\Kho\KhoTam;
use App\Support\Kho\NguoiDung;
use App\Support\Kho\SoCai;
use App\Support\Kho\VanDonKho;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class HangHoanTest extends TestCase
{
    // Có bảng ops_warehouse_states như trên máy chủ, để chạy đúng đường ghi có khoá dòng của KhoTam::capNhat().
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startSession();
        KhoTam::lamLai();
        NguoiDung::chuyen('nvkho1');
    }

    public function test_ba_tab_hien_du_lieu_mau(): void
    {
        // Tab đầu chỉ hiện mã in hôm nay (theo lịch thật), nên tự thêm một mã cho hôm nay thay vì dựa vào ngày mẫu 27/11.
        $homNay = DongHo::homNay();
        VanDonKho::themMa([VanDonKho::banGhiMoi('8620000000999M', $homNay, null, 'jt', 'TikTok', 'dan', $homNay.' 09:00')]);

        Livewire::test(HangHoan::class)->assertOk()->assertSee('Bắn mã vận đơn vào đây')->assertSee('ĐƠN TRÙNG LẶP SẼ BỊ TÔ ĐỎ');
        Livewire::test(HangHoan::class)->set('tab', 'ban-giao')->assertSee('Chưa bàn giao')->assertSee('8620000000999M');
        Livewire::test(HangHoan::class)->set('tab', 'kien-ve')->assertSee('Kiểm hàng')->assertSee('XZ-90412');
        Livewire::test(HangHoan::class)->set('tab', 'ho-so')->assertSee('HS-004')->assertSee('Quá hạn');
    }

    public function test_quet_ban_giao_chuyen_trang_thai_ma(): void
    {
        Livewire::test(HangHoan::class)->set('tab', 'ban-giao')
            ->callAction('quetBanGiao', ['khoi' => "8620000000001M\n8620000000002M\nKHONGCO123"])
            ->assertHasNoActionErrors();

        $this->assertSame(VanDonKho::DA_BAN_GIAO, VanDonKho::tho('8620000000001M')['trang_thai']);
        $this->assertSame(91, HoanHang::tienDoBanGiao('2026-11-27')['con_lai']);
    }

    public function test_kiem_hang_tu_dong_cua_kien_chi_cong_chai_dat(): void
    {
        $truoc = SoCai::ton('u50');

        Livewire::test(HangHoan::class)->set('tab', 'kien-ve')
            ->callTableAction('kiem', 'K0015', [
                'kien' => ['K0015'], 'khu' => 'A',
                'dong' => [['sp' => 'u50', 'dat' => 1, 'be' => 1, 'da_dung' => 0, 'trao' => 0, 'thieu' => 0, 'kien' => null]],
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame($truoc + 1, SoCai::ton('u50'));
        $this->assertSame('da_kiem', HoanHang::timKien('K0015')['trang_thai']);
    }

    public function test_nhan_vien_khong_sua_ho_so_admin_thi_duoc(): void
    {
        Livewire::test(HangHoan::class)->set('tab', 'ho-so')->assertTableActionHidden('chuyen', 'HS-004')->assertActionHidden('taoHoSo');

        NguoiDung::chuyen('admin');
        Livewire::test(HangHoan::class)->set('tab', 'ho-so')
            ->assertTableActionVisible('chuyen', 'HS-004')
            ->callTableAction('chuyen', 'HS-004', ['trang_thai' => 'dang_khieu_nai', 'ghi_chu' => ''])
            ->assertHasNoTableActionErrors();

        $this->assertSame('dang_khieu_nai', HoanHang::timHoSo('HS-004')['trang_thai']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Thêm một mã in hôm nay (lịch thật), tuỳ chọn đã bàn giao. */
    private function themMaHomNay(string $ma, string $donVi = 'jt', bool $daBanGiao = false): void
    {
        $homNay = DongHo::homNay();
        VanDonKho::themMa([VanDonKho::banGhiMoi($ma, $homNay, null, $donVi, 'TikTok', 'dan', $homNay.' 09:00')]);

        if ($daBanGiao) {
            VanDonKho::doiTrangThai([$ma], VanDonKho::DA_BAN_GIAO, 'Quét bàn giao', $homNay.' 10:00');
        }
    }

    public function test_ban_ma_tu_nhan_biet_huy_va_bom_theo_trang_thai_van_don(): void
    {
        Carbon::setTestNow('2026-12-08 14:45:19');
        $this->themMaHomNay('862700000001');
        $this->themMaHomNay('862700000002', daBanGiao: true);

        $huy = HoanHang::banMa('862700000001');
        $bom = HoanHang::banMa(' 862700000002 ');

        $this->assertSame(['moi', 'huy', false], [$huy['ket_qua'], $huy['loai'], $huy['loi']]);
        $this->assertSame(['moi', 'bom'], [$bom['ket_qua'], $bom['loai']]);
        $this->assertSame(VanDonKho::HUY, VanDonKho::tho('862700000001')['trang_thai']);
        $this->assertSame(VanDonKho::DA_NHAN_HOAN, VanDonKho::tho('862700000002')['trang_thai']);

        // Giờ thật có giây như cột "Ngày giờ xử lý" của sheet, và kiện vào hàng chờ kiểm.
        $kien = HoanHang::timKien($huy['kien']);
        $this->assertSame('2026-12-08 14:45:19', $kien['ban_luc']);
        $this->assertSame('cho_kiem', $kien['trang_thai']);
        $this->assertSame('86', $huy['ma2']);

        // Ghi thẳng vào dòng kho trong DB (đường có khoá dòng), không qua session.
        $this->assertArrayHasKey($huy['kien'], OpsWarehouseState::query()->find(KhoTam::KHOA)->payload['kien']);
    }

    public function test_ban_trung_khong_tao_kien_moi_va_to_do(): void
    {
        $this->themMaHomNay('862700000003');
        $soKienTruoc = count(KhoTam::lay('kien'));

        $lan1 = HoanHang::banMa('862700000003');
        $lan2 = HoanHang::banMa('862700000003');

        $this->assertSame('trung', $lan2['ket_qua']);
        $this->assertTrue($lan2['loi']);
        $this->assertSame($lan1['kien'], $lan2['kien']);
        $this->assertStringContainsString('Đã bắn lúc', $lan2['thong_diep']);
        $this->assertCount($soKienTruoc + 1, KhoTam::lay('kien'));

        $dong = HoanHang::dongBan(DongHo::homNay(), DongHo::homNay())->firstWhere('ma', '862700000003');
        $this->assertSame(1, $dong['so_lan_trung']);
        $this->assertSame(['hom_nay' => 1, 'trung_hom_nay' => 1], array_intersect_key(HoanHang::demBan(DongHo::homNay()), ['hom_nay' => 0, 'trung_hom_nay' => 0]));
    }

    public function test_ban_ma_sai_khong_luu_ma_ngoai_danh_sach_van_nhan(): void
    {
        $soKienTruoc = count(KhoTam::lay('kien'));

        $sai = HoanHang::banMa('ABC');
        $this->assertSame(['sai', true], [$sai['ket_qua'], $sai['loi']]);
        $this->assertCount($soKienTruoc, KhoTam::lay('kien'));

        // Mã GHN trên sheet không có chữ số (MÃ2 = GY) vẫn phải nhận.
        $ghn = HoanHang::banMa('GYMNGRBB');
        $this->assertSame(['moi', 'ghn', 'chua_ro', false], [$ghn['ket_qua'], $ghn['don_vi'], $ghn['loai'], $ghn['khop_don']]);
        $this->assertSame('GY', $ghn['ma2']);
        $this->assertCount($soKienTruoc + 1, KhoTam::lay('kien'));
    }

    public function test_ban_kien_dang_hoan_thi_nhan_kien_co_san(): void
    {
        $this->themMaHomNay('862700000004', daBanGiao: true);
        $id = HoanHang::baoDangHoan('862700000004', 'khach_tra');

        $kq = HoanHang::banMa('862700000004');

        $this->assertSame(['nhan_cho_ve', $id, 'khach_tra'], [$kq['ket_qua'], $kq['kien'], $kq['loai']]);
        $this->assertSame('cho_kiem', HoanHang::timKien($id)['trang_thai']);
        $this->assertSame(VanDonKho::DA_NHAN_HOAN, VanDonKho::tho('862700000004')['trang_thai']);
    }

    public function test_man_ban_don_hoan_bat_ma_va_hien_trong_bang(): void
    {
        $this->themMaHomNay('SPXVN066399990001', 'spx', daBanGiao: true);

        $man = Livewire::test(HangHoan::class)->set('loaiBan', 'bom');
        $man->call('banMa', 'SPXVN066399990001')->assertReturned(['loi' => false]);
        $man->call('banMa', 'spxvn066399990001')->assertReturned(['loi' => true]);

        $man->assertSee('SPXVN066399990001')
            ->assertSee('Bắn trùng 1 lần')
            ->assertDispatched(HangHoanSoLieu::SU_KIEN_LAM_MOI)
            ->assertSee('sf-dong-trung', escape: false)
            ->assertSeeHtml('data-testid="so-don-da-ban">1<');
        $this->assertSame('Trùng', $man->get('lanBan')[0]['ten_ket_qua']);

        // Bắn nhầm thì huỷ dòng ngay trên bảng.
        $id = HoanHang::dongBan()->firstWhere('ma', 'SPXVN066399990001')['id'];
        $man->callTableAction('bo', $id, ['ly_do' => 'Bắn nhầm'])->assertHasNoTableActionErrors();
        $this->assertSame('bo', HoanHang::timKien($id)['trang_thai']);
        $this->assertSame(VanDonKho::DA_BAN_GIAO, VanDonKho::tho('SPXVN066399990001')['trang_thai']);
    }

    public function test_dan_nhieu_ma_tu_nhan_biet(): void
    {
        $this->themMaHomNay('862700000005');
        $this->themMaHomNay('862700000006', daBanGiao: true);

        Livewire::test(HangHoan::class)
            ->callAction('quetKienVe', ['loai' => HoanHang::TU_NHAN_BIET, 'khoi' => "862700000005\n862700000006"])
            ->assertHasNoActionErrors();

        $loai = HoanHang::dongBan(DongHo::homNay(), DongHo::homNay())->pluck('loai', 'ma')->all();
        $this->assertSame('huy', $loai['862700000005']);
        $this->assertSame('bom', $loai['862700000006']);
    }
}
