<?php

namespace Tests\Feature;

use App\Filament\Pages\PhienInDon;
use App\Models\OpsPrintDayState;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\Kho\KhoTam;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MaVanDonPhienTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['name' => 'Admin Test', 'role' => VaiTro::ADMIN, 'is_active' => true]));
        (new CatalogDemoSeeder)->run();

        $homNay = now('Asia/Ho_Chi_Minh')->toDateString();
        $dong = fn (string $ma, string $phien): array => [
            'ma' => $ma, 'ngay' => $homNay, 'don_vi' => 'spx', 'kenh' => 'Shopee',
            'phien' => $phien, 'nguon' => 'skill', 'them_luc' => "{$homNay} 16:07", 'nguoi' => 'bot', 'trang_thai' => 'da_in',
        ];
        KhoTam::dat('van_don', [
            'SPXVN0001' => $dong('SPXVN0001', 'Phiên 1'),
            'SPXVN0002' => $dong('SPXVN0002', 'Phiên 1'),
            'SPXVN0003' => $dong('SPXVN0003', 'Phiên 2'),
        ]);

        OpsPrintDayState::query()->create([
            'business_date' => $homNay,
            'current_session_no' => 3,
            'is_new_day_reset' => true,
            'draft_manual_entries' => [],
            'pending_extra_items' => [],
            'submitted_sessions' => [[
                'so_phien' => 1,
                'ma_phien' => 'P1',
                'so_sp' => 6,
                'theo_san_pham' => ['u50' => ['Shopee' => 6, 'TikTok' => 0]],
                'kiem_tra_qua' => [
                    'trang_thai' => 'cho_kiem_tra',
                    'canh_bao' => [['qua' => 'x40', 'ten_qua' => 'Xịt 40ml', 'hien_co' => 3, 'du_kien' => 6]],
                    'bo_sung' => [['san_pham' => 'x40', 'so_luong' => 1, 'ly_do' => 'Quà không hiện', 'ma_van_don' => 'spxvn0002']],
                    'don_nghi_thieu' => [
                        ['ma_van_don' => 'SPXVN0001', 'ma_don' => 'DON-0001', 'kenh' => 'Shopee', 'san_pham' => 'Ủ 50ml ×1', 'thieu' => 'Xịt 40ml ×1'],
                        ['ma_van_don' => 'SPXVN0002', 'ma_don' => 'DON-0002', 'kenh' => 'Shopee', 'san_pham' => 'Ủ 50ml ×1', 'thieu' => 'Xịt 40ml ×1'],
                    ],
                ],
            ]],
            'confirmed_export_slip' => null,
        ]);
    }

    public function test_chi_lay_ma_cua_dung_phien_va_danh_dau_ma_da_gan_qua(): void
    {
        $ds = PhienInDon::maVanDonPhien(1);

        $this->assertSame(['SPXVN0001', 'SPXVN0002'], array_column($ds, 'ma'), 'Mã chưa gắn quà xếp trước, không lẫn mã Phiên 2');
        $this->assertNull($ds[0]['qua']);
        $this->assertSame('Xịt 40ml ×1', $ds[1]['qua']);
    }

    public function test_hien_danh_sach_don_nghi_thieu_qua_va_danh_dau_don_da_bo_sung(): void
    {
        Livewire::test(PhienInDon::class)
            ->assertSee('1 đơn nghi thiếu quà')
            ->assertSee('1 đã bổ sung')
            ->assertSee('DON-0001')
            ->assertSee('DON-0002')
            ->assertSee('Copy 1 mã đơn');
    }

    public function test_nut_o_day_the_phien_mo_popup_dung_phien(): void
    {
        Livewire::test(PhienInDon::class)
            ->assertSee('Xem mã vận đơn của Phiên 1')
            ->call('mountAction', 'xemMaVanDon', ['soPhien' => 1])
            ->assertActionMounted('xemMaVanDon');
    }

    public function test_noi_dung_popup_hien_ma_chua_gan_va_da_gan_qua(): void
    {
        $html = view('filament.phien-in-don.ma-van-don-phien', [
            'soPhien' => 1,
            'canhBao' => [['ten_qua' => 'Xịt 40ml', 'hien_co' => 3, 'du_kien' => 6]],
            'maVanDon' => PhienInDon::maVanDonPhien(1),
        ])->render();

        foreach (['Còn thiếu quà', 'Xịt 40ml (file 3 / dự kiến 6)', 'SPXVN0001', 'Chưa gắn', 'SPXVN0002', 'Xịt 40ml ×1', '2 mã · 1 đã gắn quà bổ sung · 1 chưa gắn'] as $chuoi) {
            $this->assertStringContainsString($chuoi, $html);
        }
        $this->assertStringNotContainsString('SPXVN0003', $html);
    }

    public function test_popup_tach_ma_theo_don_vi_van_chuyen_moi_ben_co_nut_copy_rieng(): void
    {
        $html = view('filament.phien-in-don.ma-van-don-phien', [
            'soPhien' => 1,
            'canhBao' => [],
            'maVanDon' => [
                ['ma' => 'SPXVN0001', 'kenh' => 'Shopee', 'don_vi' => 'SHOPEE EX', 'qua' => null],
                ['ma' => 'SPXVN0002', 'kenh' => 'Shopee', 'don_vi' => 'SHOPEE EX', 'qua' => null],
                ['ma' => '862000000001', 'kenh' => 'TikTok', 'don_vi' => 'J&T', 'qua' => null],
            ],
        ])->render();

        $this->assertStringContainsString('Copy 2 mã', $html);
        $this->assertStringContainsString('Copy 1 mã', $html);
        $this->assertStringContainsString('J&amp;T', $html);
        // SHOPEE EX (nhiều mã hơn) đứng trước J&T
        $this->assertLessThan(strpos($html, '862000000001'), strpos($html, 'SPXVN0002'));
    }
}
