<?php

namespace Tests\Feature;

use App\Filament\Pages\HangHoan;
use App\Support\Kho\DongHo;
use App\Support\Kho\HoanHang;
use App\Support\Kho\KhoTam;
use App\Support\Kho\NguoiDung;
use App\Support\Kho\SoCai;
use App\Support\Kho\VanDonKho;
use Livewire\Livewire;
use Tests\TestCase;

class HangHoanTest extends TestCase
{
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

        Livewire::test(HangHoan::class)->assertOk()->assertSee('Chưa bàn giao')->assertSee('8620000000999M');
        Livewire::test(HangHoan::class)->set('tab', 'kien-ve')->assertSee('Kiểm hàng')->assertSee('XZ-90412');
        Livewire::test(HangHoan::class)->set('tab', 'ho-so')->assertSee('HS-004')->assertSee('Quá hạn');
    }

    public function test_quet_ban_giao_chuyen_trang_thai_ma(): void
    {
        Livewire::test(HangHoan::class)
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
}
