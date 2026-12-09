<?php

namespace Tests\Feature;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\PhienInDon;
use App\Filament\Pages\TaiKhoanVaQuyen;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsReconciliation;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\Kho\HoanHang;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OperationsDbPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'name' => 'Admin StockForest',
            'email' => 'admin@stockforest.vn',
            'role' => VaiTro::ADMIN,
            'is_active' => true,
        ]);
        $this->actingAs($this->admin);
        (new CatalogDemoSeeder)->run();
    }

    public function test_phien_in_don_luu_db_khong_mat_khi_xoa_session(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '19');

        // Bot in đơn gửi phiên: số nhập tay được gộp vào, phiên được nộp và chuyển sang Phiên 2.
        config()->set('sf.security.skill_api_token', 'test-bot-secret-token');
        $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/sessions', [
                'business_date' => now('Asia/Ho_Chi_Minh')->toDateString(),
                'total_orders' => 1,
                'lines' => [['channel' => 'TikTok', 'product_key' => 'x40', 'units' => 1]],
            ])
            ->assertCreated();

        session()->flush();
        $this->actingAs($this->admin);

        $this->assertSame(2, PhienInDon::soPhienHienTai());
        $this->assertCount(1, PhienInDon::lichSuPhien());
        $this->assertSame(19, PhienInDon::lichSuPhien()[0]['theo_san_pham']['u50']['Shopee']);
        $this->assertSame(1, PhienInDon::lichSuPhien()[0]['theo_san_pham']['x40']['TikTok']);
        $this->assertDatabaseHas('ops_print_day_states', [
            'business_date' => now()->toDateString(),
            'current_session_no' => 2,
        ]);
    }

    public function test_doi_chieu_salework_luu_db_khong_mat_khi_xoa_session(): void
    {
        $ngayHomNay = DoiChieuSalework::ngayHienTai();

        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '8');
        $maPhieu = PhienInDon::maPhienHienTai().'-SHOPEE';

        OpsReconciliation::query()->create([
            'business_date' => $ngayHomNay,
            'file_name' => 'salework-hom-nay.xlsx',
            'uploaded_at_label' => $ngayHomNay.' 18:00',
            'excel_slips' => [
                $maPhieu => ['kenh' => 'Shopee', 'dong' => ['u50' => 8]],
            ],
            'discrepancy_reasons' => [],
            'is_closed' => false,
        ]);

        Livewire::test(DoiChieuSalework::class)
            ->callAction('chotNgay')
            ->assertHasNoActionErrors();

        session()->flush();
        $this->actingAs($this->admin);

        $this->assertTrue(DoiChieuSalework::daChot());
        $this->assertDatabaseHas('ops_reconciliations', [
            'business_date' => $ngayHomNay,
            'is_closed' => true,
        ]);
    }

    public function test_hang_hoan_va_kho_tam_luu_vao_db(): void
    {
        HoanHang::quetKienVe('SPXVN9999001M', 'bom');

        session()->flush();
        $this->actingAs($this->admin);

        $this->assertDatabaseHas('ops_warehouse_states', [
            'state_key' => 'sf',
        ]);
        $tim = HoanHang::kien(['tim' => 'SPXVN9999001M']);
        $this->assertCount(1, $tim);
        $this->assertSame('SPXVN9999001M', $tim->first()['ma']);
    }

    public function test_tai_khoan_va_quyen_tao_user_that_trong_db(): void
    {
        Livewire::test(TaiKhoanVaQuyen::class)
            ->callAction('themTaiKhoan', [
                'ten' => 'NV Kho 3',
                'email' => 'nvkho3@stockforest.vn',
                'password' => 'MatKhauAnToan123',
                'role' => VaiTro::NHAN_VIEN,
            ])
            ->assertHasNoActionErrors()
            ->assertSee('NV Kho 3');

        session()->flush();
        $this->actingAs($this->admin);

        $this->assertDatabaseHas('users', [
            'name' => 'NV Kho 3',
            'email' => 'nvkho3@stockforest.vn',
            'role' => VaiTro::NHAN_VIEN,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('audit_entries', [
            'subject_type' => 'Tài khoản',
            'subject_label' => 'NV Kho 3',
        ]);
    }
}
