<?php

namespace Tests\Feature;

use App\Filament\Pages\PhienInDon;
use App\Filament\Widgets\BangCampaign;
use App\Models\User;
use App\Modules\Catalog\Infrastructure\Persistence\GiftRule\GiftRuleRecord;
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

    public function test_them_va_sua_quy_tac_nhieu_qua_tang_luu_vao_db(): void
    {
        Livewire::test(BangCampaign::class)
            ->callAction(TestAction::make('themQuyTac')->table(), [
                'giai_doan' => '01–05/12',
                'chinh' => 'u50',
                'so_luong_mua' => 2,
                'qua_tang' => [
                    ['san_pham' => 'g100', 'so_luong' => 1],
                    ['san_pham' => 'x100', 'so_luong' => 1],
                ],
            ])
            ->assertHasNoActionErrors()
            ->assertSee('×2')
            ->assertSee('Gội FH 100ml ×1')
            ->assertSee('Xả FH 100ml ×1');

        // Xoá toàn bộ session để chứng minh dữ liệu đọc từ DB, không phụ thuộc session
        session()->flush();
        $this->actingAs($this->admin);

        $rules = DuLieuMau::chuongTrinhQua();
        $moi = collect($rules)->last();

        $this->assertSame('u50', $moi['chinh']);
        $this->assertSame(2, $moi['so_luong_mua']);
        $this->assertCount(2, $moi['qua_tang']);
        $this->assertSame('g100', $moi['qua_tang'][0]['san_pham']);
        $this->assertSame('x100', $moi['qua_tang'][1]['san_pham']);
        $this->assertDatabaseHas('catalog_gift_rules', [
            'id' => (int) $moi['id'],
            'campaign_period' => '01–05/12',
            'main_product_key' => 'u50',
            'min_buy_qty' => 2,
        ]);

        $recordKey = array_key_last($rules);
        Livewire::test(BangCampaign::class)
            ->callAction(TestAction::make('sua')->table($recordKey), [
                'giai_doan' => '01–05/12',
                'chinh' => 'u50',
                'so_luong_mua' => 3,
                'qua_tang' => [
                    ['san_pham' => 'g100', 'so_luong' => 2],
                    ['san_pham' => 'x100', 'so_luong' => 2],
                ],
            ])
            ->assertHasNoActionErrors();

        $capNhat = collect(DuLieuMau::chuongTrinhQua())->firstWhere('id', $moi['id']);
        $this->assertSame(3, $capNhat['so_luong_mua']);
        $this->assertSame(2, $capNhat['qua_tang'][0]['so_luong']);
        $this->assertSame(2, $capNhat['qua_tang'][1]['so_luong']);
    }

    public function test_xoa_het_quy_tac_khong_bi_quay_ve_mac_dinh(): void
    {
        $rule = GiftRuleRecord::query()->create([
            'campaign_period' => '01–05/12',
            'main_product_key' => 'u50',
            'min_buy_qty' => 1,
            'gift_items' => [['san_pham' => 'x40', 'so_luong' => 1]],
            'sort_order' => 1,
            'is_active' => true,
        ]);

        Livewire::test(BangCampaign::class)
            ->callAction(TestAction::make('xoa')->table(0))
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('catalog_gift_rules', ['id' => $rule->id]);
        $this->assertSame([], DuLieuMau::chuongTrinhQua());
    }

    public function test_tinh_qua_nhieu_san_pham_theo_so_luong_mua(): void
    {
        GiftRuleRecord::query()->create([
            'campaign_period' => '01–05/12',
            'main_product_key' => 'u50',
            'min_buy_qty' => 2,
            'gift_items' => [
                ['san_pham' => 'g100', 'so_luong' => 1],
                ['san_pham' => 'x100', 'so_luong' => 1],
            ],
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $chuaDu = DuLieuMau::tinhQuaTheoQuyTac('u50', 1);
        $this->assertNotNull($chuaDu);
        $this->assertFalse($chuaDu['du_dieu_kien']);
        $this->assertSame([], $chuaDu['danh_sach_qua']);

        $du5 = DuLieuMau::tinhQuaTheoQuyTac('u50', 5);
        $this->assertTrue($du5['du_dieu_kien']);
        $this->assertSame(2, $du5['so_lan']);
        $this->assertSame([
            ['san_pham' => 'g100', 'so_luong' => 2],
            ['san_pham' => 'x100', 'so_luong' => 2],
        ], $du5['danh_sach_qua']);
    }

    public function test_tinh_canh_bao_qua_nhieu_san_pham(): void
    {
        GiftRuleRecord::query()->create([
            'campaign_period' => '01–05/12',
            'main_product_key' => 'u50',
            'min_buy_qty' => 2,
            'gift_items' => [
                ['san_pham' => 'g100', 'so_luong' => 1],
                ['san_pham' => 'x100', 'so_luong' => 1],
            ],
            'sort_order' => 1,
            'is_active' => true,
        ]);

        // Mua 4 Ủ 50ml -> dự kiến 2 Gội FH 100ml + 2 Xả FH 100ml. Trong file có 2 Gội, 1 Xả -> chỉ cảnh báo Xả thiếu 1
        $cb = PhienInDon::tinhCanhBaoQua([
            'u50' => ['Shopee' => 4, 'TikTok' => 0],
            'g100' => ['Shopee' => 2, 'TikTok' => 0],
            'x100' => ['Shopee' => 1, 'TikTok' => 0],
        ]);

        $this->assertCount(1, $cb);
        $this->assertSame('x100', $cb[0]['qua']);
        $this->assertSame(2, $cb[0]['du_kien']);
        $this->assertSame(1, $cb[0]['hien_co']);
        $this->assertSame(1, $cb[0]['thieu']);
    }

    public function test_phien_in_don_hien_thi_nhieu_qua_tang(): void
    {
        GiftRuleRecord::query()->create([
            'campaign_period' => '01–05/12',
            'main_product_key' => 'u50',
            'min_buy_qty' => 2,
            'gift_items' => [
                ['san_pham' => 'g100', 'so_luong' => 1],
                ['san_pham' => 'x100', 'so_luong' => 1],
            ],
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/phien-in-don')
            ->assertOk()
            ->assertSee('Ủ 50ml')
            ->assertSee('×2')
            ->assertSee('Gội FH 100ml')
            ->assertSee('Xả FH 100ml');
    }
}
