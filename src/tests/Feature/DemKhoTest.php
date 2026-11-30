<?php

namespace Tests\Feature;

use App\Filament\Pages\DemKho;
use App\Support\Kho\DotKiem;
use App\Support\Kho\KhoTam;
use App\Support\Kho\NguoiDung;
use Livewire\Livewire;
use Tests\TestCase;

class DemKhoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->startSession();
        KhoTam::lamLai();
        NguoiDung::chuyen('nvkho1');
    }

    public function test_mot_dong_moi_san_pham_va_khong_lo_ton_so(): void
    {
        $html = Livewire::test(DemKho::class)->set('khu', 'E')->assertSee('Khu E')->assertSee('Thùng nguyên')->html();

        $this->assertStringNotContainsString('ton_so', $html);
        $this->assertStringNotContainsString('chênh', mb_strtolower($html));
        $this->assertSame(4, substr_count($html, 'class="dk-row"'));
    }

    public function test_nhap_nop_khu_va_khoa_lai(): void
    {
        Livewire::test(DemKho::class)->set('khu', 'F')
            ->set('so.F.u30.thung', '85x48')->set('so.F.u30.le', '0')->set('gio.F', '17:00')
            ->callAction('nop')
            ->assertHasNoActionErrors()
            ->assertSee('Đã nộp lúc');

        $this->assertSame(4080, DotKiem::tim('DK-2511')['nop']['F'][0]['so_dem']['u30']['tong']);

        // Người khác không thấy số này và không nộp đè được.
        NguoiDung::chuyen('nvkho2');
        $html = Livewire::test(DemKho::class)->set('khu', 'F')->assertSee('NV Kho 1 đã nộp')->html();
        $this->assertStringNotContainsString('4080', $html);
    }

    public function test_ban_nhap_duoc_giu_khi_tai_lai(): void
    {
        Livewire::test(DemKho::class)->set('khu', 'E')->set('so.E.gy.le', '420')->set('gio.E', '16:50');
        Livewire::test(DemKho::class)->assertSet('so.E.gy.le', '420')->assertSet('gio.E', '16:50');
    }

    public function test_thieu_gio_thi_khong_nop(): void
    {
        Livewire::test(DemKho::class)->set('khu', 'E')->set('so.E.gy.le', '420')->callAction('nop');

        $this->assertArrayNotHasKey('E', DotKiem::tim('DK-2511')['nop']);
    }

    public function test_dem_lai_hien_cho_nguoi_duoc_giao(): void
    {
        NguoiDung::chuyen('admin');
        $id = DotKiem::yeuCauDemLai('DK-2511', 'u50', ['A'], 'nvkho1')[0];

        NguoiDung::chuyen('nvkho1');
        Livewire::test(DemKho::class)->assertSee('Đếm lại · Ủ 50ml')
            ->set("demLai.{$id}.thung", '')->set("demLai.{$id}.le", '62')->set("demLai.{$id}.gio", '17:40')
            ->call('nopDemLai', $id)->assertDontSee('Đếm lại · Ủ 50ml');
    }

    public function test_ghi_hang_chuyen_giua_hai_khu_tu_man_dem_kho(): void
    {
        NguoiDung::chuyen('nvkho2');

        Livewire::test(DemKho::class)->set('khu', 'D')
            ->callAction('raVao', ['sp' => 'x40', 'chieu' => 'ra', 'doi_tac' => 'A', 'so' => 10, 'gio' => '16:50'])
            ->assertHasNoActionErrors()
            ->assertSee('Khu D → Khu A');

        $this->assertCount(2, DotKiem::raVao('DK-2511'));
    }

    public function test_hang_ra_ngoai_kho_phai_co_ly_do(): void
    {
        Livewire::test(DemKho::class)->set('khu', 'E')
            ->callAction('raVao', ['sp' => 'gy', 'chieu' => 'ra', 'doi_tac' => 'ngoai', 'so' => 1, 'gio' => '17:00'])
            ->assertHasActionErrors(['ly_do' => 'required']);

        Livewire::test(DemKho::class)->set('khu', 'E')
            ->callAction('raVao', ['sp' => 'gy', 'chieu' => 'ra', 'doi_tac' => 'ngoai', 'ly_do' => 'Quà, mẫu, KOC', 'so' => 1, 'gio' => '17:00'])
            ->assertSee('Khu E → Ngoài kho');
    }
}
