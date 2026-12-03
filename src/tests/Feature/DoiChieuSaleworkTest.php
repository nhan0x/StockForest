<?php

namespace Tests\Feature;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsReconciliation;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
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
}
