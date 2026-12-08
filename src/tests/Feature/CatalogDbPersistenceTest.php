<?php

namespace Tests\Feature;

use App\Filament\Pages\LichSuSua;
use App\Filament\Pages\SanPhamVaCombo;
use App\Filament\Widgets\BangCombo;
use App\Models\User;
use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Catalog\Infrastructure\Persistence\Combo\ComboRecord;
use App\Modules\Catalog\Infrastructure\Persistence\GiftRule\GiftRuleRecord;
use App\Modules\Catalog\Infrastructure\Persistence\Product\ProductRecord;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogDbPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'name' => 'Admin StockForest',
            'role' => VaiTro::ADMIN,
            'is_active' => true,
        ]);
        $this->actingAs($this->admin);
        (new CatalogDemoSeeder)->run();
    }

    public function test_sua_san_pham_luu_db_ghi_lich_su_va_khong_bi_seeder_ghi_de(): void
    {
        Livewire::test(SanPhamVaCombo::class)
            ->callAction(TestAction::make('sua')->table('gy'), [
                'ten' => 'Gội Yoneya Bản Mới',
                'ngan' => 'GY',
                'barcode' => '4528428302217',
                'ma_salework' => 'YONEYA_SHAMPOO',
                'vao_thong_ke' => true,
                'tru_ton' => true,
                'ly_do' => 'Cập nhật mã Salework chính thức',
            ])
            ->assertHasNoActionErrors();

        // Chạy lại seeder (giống khi container restart/deploy) -> KHÔNG được ghi đè
        (new CatalogDemoSeeder)->run();

        $this->assertDatabaseHas('catalog_products', [
            'key' => 'gy',
            'name' => 'Gội Yoneya Bản Mới',
            'salework_code' => 'YONEYA_SHAMPOO',
        ]);
        $this->assertSame('Gội Yoneya Bản Mới', DuLieuMau::ten('gy'));

        // Kiểm tra lịch sử sửa đã lưu vào bảng audit_entries và hiển thị sau khi xoá session
        session()->flush();
        $this->actingAs($this->admin);

        $this->assertDatabaseHas('audit_entries', [
            'subject_type' => 'Sản phẩm',
            'subject_label' => 'Gội Yoneya',
        ]);

        Livewire::test(LichSuSua::class)
            ->assertSee('Gội Yoneya')
            ->assertSee('YONEYA_SHAMPOO');
    }

    public function test_them_sua_xoa_combo_luu_vao_db(): void
    {
        Livewire::test(BangCombo::class)
            ->callAction(TestAction::make('themCombo')->table(), [
                'ten' => '2 Ủ 50ML TẶNG GỘI XẢ 100ML',
                'trang_thai' => 'Đã xác nhận',
                'components' => [
                    ['product_key' => 'u50', 'quantity' => 2],
                    ['product_key' => 'g100', 'quantity' => 1],
                    ['product_key' => 'x100', 'quantity' => 1],
                ],
                'ghi_chu' => 'Combo chiến dịch tháng 12',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('2 Ủ 50ML TẶNG GỘI XẢ 100ML')
            ->assertSee('2 × Ủ 50ml');

        $this->assertDatabaseHas('catalog_combos', [
            'name' => '2 Ủ 50ML TẶNG GỘI XẢ 100ML',
            'status' => 'Đã xác nhận',
        ]);

        // Chạy lại seeder -> không ghi đè hay nhân đôi combo
        $countBefore = ComboRecord::query()->count();
        (new CatalogDemoSeeder)->run();
        $this->assertSame($countBefore, ComboRecord::query()->count());
    }

    public function test_seeder_khong_ghi_de_quy_tac_qua_tang_da_chinh(): void
    {
        $first = GiftRuleRecord::query()->firstOrFail();
        $first->update(['campaign_period' => '01–15/12', 'min_buy_qty' => 2]);

        (new CatalogDemoSeeder)->run();

        $this->assertDatabaseHas('catalog_gift_rules', [
            'id' => $first->id,
            'campaign_period' => '01–15/12',
            'min_buy_qty' => 2,
        ]);
        $this->assertSame(4, GiftRuleRecord::query()->count());
        $this->assertGreaterThanOrEqual(14, ProductRecord::query()->count());
    }

    public function test_xoa_san_pham_an_khoi_danh_muc_va_chan_khi_dang_dung(): void
    {
        Livewire::test(SanPhamVaCombo::class)
            ->callAction(TestAction::make('xoa')->table('u50'), ['ly_do' => 'Hết bán'])
            ->assertNotified('Chưa xoá được: sản phẩm đang có trong quy tắc quà 27–30/11');
        $this->assertArrayHasKey('u50', DuLieuMau::sanPham());

        ProductRecord::query()->create(['key' => 'coc', 'name' => 'Cốc tạo bọt', 'short_name' => 'CỐC', 'barcode' => '1231231522', 'salework_code' => 'YONEYA_COC_TAO_BOT', 'in_statistics' => false, 'deduct_stock' => true, 'is_active' => true]);
        app(ProductCatalog::class)->invalidateCache();

        Livewire::test(SanPhamVaCombo::class)
            ->callAction(TestAction::make('xoa')->table('coc'), ['ly_do' => 'Hết bán'])
            ->assertNotified('Đã xoá sản phẩm');

        $this->assertArrayNotHasKey('coc', DuLieuMau::sanPham());
        $this->assertDatabaseHas('catalog_products', ['key' => 'coc', 'is_active' => false, 'salework_code' => null]);
        $this->assertDatabaseHas('audit_entries', ['subject_label' => 'Cốc tạo bọt']);
    }
}
