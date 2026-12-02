<?php

namespace Tests\Feature;

use App\Filament\Pages\PhienInDon;
use App\Filament\Widgets\BangCampaign;
use App\Models\User;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BangCampaignTest extends TestCase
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

    public function test_them_va_sua_quy_tac_co_so_luong_mua(): void
    {
        Livewire::test(BangCampaign::class)
            ->callAction(TestAction::make('themQuyTac')->table(), [
                'giai_doan' => '01–05/12',
                'chinh' => 'u50',
                'so_luong_mua' => 2,
                'qua' => 'gy',
                'so_luong' => 1,
            ])
            ->assertHasNoActionErrors()
            ->assertSee('×2');

        $rules = DuLieuMau::chuongTrinhQua();
        $moi = collect($rules)->last();

        $this->assertSame('u50', $moi['chinh']);
        $this->assertSame(2, $moi['so_luong_mua']);
        $this->assertSame('gy', $moi['qua']);
        $this->assertSame(1, $moi['so_luong']);

        $recordKey = array_key_last($rules);
        Livewire::test(BangCampaign::class)
            ->callAction(TestAction::make('sua')->table($recordKey), [
                'giai_doan' => '01–05/12',
                'chinh' => 'u50',
                'so_luong_mua' => 3,
                'qua' => 'gy',
                'so_luong' => 2,
            ])
            ->assertHasNoActionErrors();

        $capNhat = collect(DuLieuMau::chuongTrinhQua())->firstWhere('id', $moi['id']);
        $this->assertSame(3, $capNhat['so_luong_mua']);
        $this->assertSame(2, $capNhat['so_luong']);
    }

    public function test_chuan_hoa_du_lieu_session_cu_khong_co_so_luong_mua(): void
    {
        session()->put('qt_campaign_qua', [
            ['id' => 'legacy-1', 'chinh' => 'u50', 'qua' => 'x40', 'so_luong' => 1, 'giai_doan' => '27–30/11'],
        ]);

        $rules = DuLieuMau::chuongTrinhQua();

        $this->assertSame(1, $rules[0]['so_luong_mua']);
        $this->assertSame(1, $rules[0]['so_luong']);
    }

    public function test_tinh_qua_theo_so_luong_mua(): void
    {
        session()->put('qt_campaign_qua', [
            ['id' => 'r-1', 'chinh' => 'u50', 'so_luong_mua' => 2, 'qua' => 'gy', 'so_luong' => 1, 'giai_doan' => '01–05/12'],
        ]);

        $chuaDu = DuLieuMau::tinhQuaTheoQuyTac('u50', 1);
        $this->assertNotNull($chuaDu);
        $this->assertFalse($chuaDu['du_dieu_kien']);
        $this->assertSame(0, $chuaDu['tong_qua']);

        $du2 = DuLieuMau::tinhQuaTheoQuyTac('u50', 2);
        $this->assertTrue($du2['du_dieu_kien']);
        $this->assertSame(1, $du2['so_lan']);
        $this->assertSame(1, $du2['tong_qua']);

        $du5 = DuLieuMau::tinhQuaTheoQuyTac('u50', 5);
        $this->assertTrue($du5['du_dieu_kien']);
        $this->assertSame(2, $du5['so_lan']);
        $this->assertSame(2, $du5['tong_qua']);
    }

    public function test_tinh_canh_bao_qua_theo_so_luong_mua(): void
    {
        session()->put('qt_campaign_qua', [
            ['id' => 'r-1', 'chinh' => 'u50', 'so_luong_mua' => 2, 'qua' => 'gy', 'so_luong' => 1, 'giai_doan' => '01–05/12'],
        ]);

        // Chỉ mua 1 Ủ 50ml -> chưa đủ ngưỡng 2 -> không cảnh báo thiếu quà
        $cb1 = PhienInDon::tinhCanhBaoQua(['u50' => ['Shopee' => 1, 'TikTok' => 0]]);
        $this->assertSame([], $cb1);

        // Mua 5 Ủ 50ml, trong file có 1 Gội Yoneya -> dự kiến 2, thiếu 1
        $cb5 = PhienInDon::tinhCanhBaoQua([
            'u50' => ['Shopee' => 2, 'TikTok' => 3],
            'gy' => ['Shopee' => 1, 'TikTok' => 0],
        ]);
        $this->assertCount(1, $cb5);
        $this->assertSame('gy', $cb5[0]['qua']);
        $this->assertSame(2, $cb5[0]['du_kien']);
        $this->assertSame(1, $cb5[0]['hien_co']);
        $this->assertSame(1, $cb5[0]['thieu']);
    }

    public function test_phien_in_don_hien_thi_so_luong_mua_trong_bang_qua(): void
    {
        session()->put('qt_campaign_qua', [
            ['id' => 'r-1', 'chinh' => 'u50', 'so_luong_mua' => 2, 'qua' => 'gy', 'so_luong' => 1, 'giai_doan' => '01–05/12'],
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/phien-in-don')
            ->assertOk()
            ->assertSee('Ủ 50ml')
            ->assertSee('×2')
            ->assertSee('Gội Yoneya')
            ->assertSee('×1');
    }

    public function test_them_ngoai_file_tu_dien_qua_theo_so_luong_mua(): void
    {
        session()->put('qt_campaign_qua', [
            ['id' => 'r-1', 'chinh' => 'u50', 'so_luong_mua' => 2, 'qua' => 'gy', 'so_luong' => 1, 'giai_doan' => '01–05/12'],
        ]);

        Livewire::test(PhienInDon::class)
            ->mountAction('themNgoaiFile')
            ->set('mountedActions.0.data.san_pham_chinh', 'u50')
            ->set('mountedActions.0.data.so_luong_mua', 1)
            ->assertSet('mountedActions.0.data.san_pham', null)
            ->assertSet('mountedActions.0.data.so_luong', null)
            ->set('mountedActions.0.data.so_luong_mua', 4)
            ->assertSet('mountedActions.0.data.san_pham', 'gy')
            ->assertSet('mountedActions.0.data.so_luong', '2')
            ->assertSet('mountedActions.0.data.ly_do', 'Quà không hiện')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $pending = PhienInDon::ngoaiFilePending();
        $this->assertCount(1, $pending);
        $this->assertSame('gy', $pending[0]['san_pham']);
        $this->assertSame(2, $pending[0]['so_luong']);
        $this->assertSame('Quà không hiện', $pending[0]['ly_do']);
    }
}
