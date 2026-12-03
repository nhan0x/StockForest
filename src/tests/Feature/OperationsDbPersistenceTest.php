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
use Filament\Actions\Testing\TestAction;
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

        Livewire::test(PhienInDon::class)
            ->callAction(TestAction::make('nopPhien')->table(), [
                'xu_ly_qua' => 'khong_thieu',
            ])
            ->assertHasNoActionErrors();

        session()->flush();
        $this->actingAs($this->admin);

        $this->assertSame(2, PhienInDon::soPhienHienTai());
        $this->assertCount(1, PhienInDon::lichSuPhien());
        $this->assertSame(19, PhienInDon::lichSuPhien()[0]['theo_san_pham']['u50']['Shopee']);
        $this->assertDatabaseHas('ops_print_day_states', [
            'business_date' => now()->toDateString(),
            'current_session_no' => 2,
        ]);
    }

    public function test_doi_chieu_salework_luu_db_khong_mat_khi_xoa_session(): void
    {
        OpsReconciliation::query()->create([
            'business_date' => '27/11',
            'file_name' => 'salework-2711.xlsx',
            'uploaded_at_label' => '27/11 18:00',
            'excel_slips' => [
                'EX180465447' => ['kenh' => 'Shopee', 'dong' => ['oil' => 1, 'u50' => 8, 'u30' => 7, 'x40' => 1, 'g330' => 3, 'g100' => 4, 'x100' => 4]],
                'EX116042921' => ['kenh' => 'TikTok', 'dong' => ['u50' => 5, 'u30' => 5, 'u10' => 4, 'x120' => 3, 'x40' => 2, 'g100' => 1, 'x100' => 1]],
                'EX162421284' => ['kenh' => 'TikTok', 'dong' => ['u50' => 24, 'u30' => 19, 'x120' => 3, 'x40' => 7, 'g330' => 6, 'g100' => 7, 'x100' => 7]],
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
            'business_date' => '27/11',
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
