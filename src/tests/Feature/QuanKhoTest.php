<?php

namespace Tests\Feature;

use App\Filament\Pages\NhapXuatKho;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsQuanKhoGuiVn;
use App\Models\OpsQuanKhoImport;
use App\Models\OpsQuanKhoMaster;
use App\Models\OpsQuanKhoRow;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\Kho\QuanKho;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class QuanKhoTest extends TestCase
{
    use RefreshDatabase;

    private const U50 = '8938557311183';

    private const U30 = '8938557311190';

    private User $admin;

    private User $nhanVien;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00', 'Asia/Ho_Chi_Minh'));
        (new CatalogDemoSeeder)->run();
        $this->admin = User::factory()->create(['name' => 'Admin Test', 'role' => VaiTro::ADMIN, 'is_active' => true]);
        $this->nhanVien = User::factory()->create(['name' => 'NV Kho 1', 'role' => VaiTro::NHAN_VIEN, 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Master như sheet sau lần nhập có ngày chốt 08/12: Ủ 50ml nhập 100, Ủ 30ml nhập 40. */
    private function daNhapSheet(): void
    {
        foreach ([[self::U50, 'Dầu Ủ 50ml Mới'], [self::U30, 'Dầu Ủ 30ml Mới']] as $i => [$ma, $ten]) {
            OpsQuanKhoMaster::query()->create(['position' => $i + 1, 'barcode' => $ma, 'name' => $ten, 'source' => 'sheet']);
        }

        foreach ([[self::U50, 100, 2], [self::U30, 40, 3]] as [$ma, $so, $dong]) {
            OpsQuanKhoRow::query()->create([
                'tab' => 'nhap', 'barcode' => $ma, 'quantity' => $so, 'occurred_at' => '2026-12-01 09:00:00',
                'source' => 'sheet', 'sheet_row' => $dong,
            ]);
        }

        OpsQuanKhoImport::query()->create(['file_name' => 'QUẢN KHO.xlsx', 'cutoff_date' => '2026-12-08', 'counts' => [], 'imported_by' => 'Admin Test']);
    }

    public function test_xuat_tu_dong_bang_tong_phien_in_don_moi_ngay_sau_ngay_chot(): void
    {
        $this->daNhapSheet();

        // 08/12 (ngày chốt, sheet đã có) và 10/12 (hôm nay) đều có số trên Phiên in đơn.
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00', 'Asia/Ho_Chi_Minh'));
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'u30', 'Shopee', '4');
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00', 'Asia/Ho_Chi_Minh'));
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '10')
            ->call('capNhatSoLuong', 'u50', 'TikTok', '3')
            ->call('capNhatCotPhu', 'u50', 'ht', '2');

        $xuat = QuanKho::dong(QuanKho::XUAT);

        $this->assertCount(1, $xuat, 'Ngày chốt 08/12 trở về trước lấy từ sheet, không thêm dòng tự động');
        $this->assertSame([
            'so_dong' => 2, 'id' => 'tu-dong:2026-12-10:u50', 'barcode' => self::U50, 'ten' => 'Dầu Ủ 50ml Mới', 'so_luong' => 15,
            'luc' => '2026-12-10 23:59:00', 'ghi_chu' => 'Phiên in đơn 10/12', 'nguon' => 'tu_dong', 'nguoi' => null, 'kieu' => [],
        ], $xuat[0]);
        $this->assertSame(85, QuanKho::bangMaster()[0]['ton'], 'Ủ 50ml: 100 − 15');
        $this->assertSame(40, QuanKho::bangMaster()[1]['ton']);

        // Sửa số ở Phiên in đơn thì dòng XUẤT đổi theo.
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'u50', 'Shopee', '1');
        $this->assertSame(6, QuanKho::dong(QuanKho::XUAT)[0]['so_luong']);

        // Chưa nhập sheet lần nào thì lấy mọi ngày.
        OpsQuanKhoImport::query()->delete();
        $this->assertSame(['tu-dong:2026-12-08:u30', 'tu-dong:2026-12-10:u50'], array_column(QuanKho::dong(QuanKho::XUAT), 'id'));
    }

    public function test_ban_barcode_o_tab_nhap_mac_dinh_1_sua_va_xoa_tren_luoi(): void
    {
        $this->daNhapSheet();
        $this->actingAs($this->nhanVien);

        $trang = Livewire::test(NhapXuatKho::class)
            ->set('tab', 'nhap')
            ->call('themDong', self::U50, '', 'HÀNG TRẢ')
            ->assertReturned(['loi' => false])
            ->assertSee('HÀNG TRẢ')
            ->assertSee('10/12/2026 09:00:00');

        $dong = OpsQuanKhoRow::query()->where('source', 'web')->sole();
        $this->assertSame(['nhap', self::U50, 1, 'NV Kho 1'], [$dong->tab, $dong->barcode, $dong->quantity, $dong->created_by]);
        $this->assertSame(101, QuanKho::bangMaster()[0]['ton']);

        $trang->call('suaDong', $dong->id, 'so_luong', '-3')->assertReturned(['loi' => false]);
        $this->assertSame(-3, $dong->fresh()->quantity, 'Được ghi số âm như sheet (PHONG -4)');

        $trang->call('suaDong', $dong->id, 'so_luong', 'ba')
            ->assertReturned(['loi' => true])
            ->assertNotified('Số lượng phải là số nguyên (được âm để trừ bớt).');

        $dongSheet = OpsQuanKhoRow::query()->where('source', 'sheet')->first();
        $trang->call('suaDong', $dongSheet->id, 'so_luong', '1')
            ->assertReturned(['loi' => true])
            ->assertNotified('Dòng chép từ sheet chỉ admin sửa được.');
        $this->assertSame(100, $dongSheet->fresh()->quantity);

        $trang->call('xoaDong', $dong->id)->assertReturned(['loi' => false]);
        $this->assertNull($dong->fresh());

        // XUẤT bắt buộc có số lượng.
        $trang->set('tab', 'xuat')->call('themDong', self::U50, '', '')
            ->assertReturned(['loi' => true])
            ->assertNotified('Nhập số lượng.');
    }

    public function test_nguoi_khac_khong_sua_duoc_dong_web_cua_minh_admin_thi_duoc(): void
    {
        $this->actingAs($this->nhanVien);
        $id = QuanKho::themDong(QuanKho::XUAT, self::U30, '5', 'mẫu KOC');

        $this->actingAs(User::factory()->create(['name' => 'NV Kho 2', 'role' => VaiTro::NHAN_VIEN, 'is_active' => true]));
        Livewire::test(NhapXuatKho::class)->call('suaDong', $id, 'so_luong', '6')->assertReturned(['loi' => true]);

        $this->actingAs($this->admin);
        Livewire::test(NhapXuatKho::class)->call('suaDong', $id, 'so_luong', '6')->assertReturned(['loi' => false]);
        $this->assertSame(6, OpsQuanKhoRow::query()->find($id)->quantity);
    }

    public function test_master_sua_o_ghi_chu_va_gui_vn_check_thi_chuyen_sang_nhap_tu_dong(): void
    {
        $this->daNhapSheet();
        $this->actingAs($this->nhanVien);
        $master = OpsQuanKhoMaster::query()->where('barcode', self::U50)->sole();

        Livewire::test(NhapXuatKho::class)
            ->set('tab', 'master')
            ->call('suaMaster', $master->id, 'kiem_ke', "7/12 11855\n10/12 100")
            ->assertReturned(['loi' => false])
            ->call('suaMaster', $master->id, 'barcode', '123')
            ->assertReturned(['loi' => true])
            ->assertNotified('Chỉ admin sửa được barcode và tên hàng ở Master.');
        $this->assertSame("7/12 11855\n10/12 100", $master->fresh()->check_note);
        $this->assertSame(self::U50, $master->fresh()->barcode);

        // Gửi 24 Ủ 50ml từ VN: tên tự lấy theo barcode ở Master; chưa check là "chưa nhận", chưa vào tồn.
        $trang = Livewire::test(NhapXuatKho::class)->set('tab', 'gui-vn')
            ->call('themGuiVn', self::U50, '', '24', 'T3')
            ->assertReturned(['loi' => false])
            ->assertSee('Dầu Ủ 50ml Mới');
        $gui = OpsQuanKhoGuiVn::query()->sole();
        $this->assertSame(['chua_nhan' => 24, 'nhap_tu_dong' => 0, 'ton' => 100], array_intersect_key(QuanKho::bangMaster()[0], array_flip(['chua_nhan', 'nhap_tu_dong', 'ton'])));

        $trang->call('suaGuiVn', $gui->id, 'check', true)->assertReturned(['loi' => false]);
        $this->assertSame(['chua_nhan' => 0, 'nhap_tu_dong' => 24, 'ton' => 124], array_intersect_key(QuanKho::bangMaster()[0], array_flip(['chua_nhan', 'nhap_tu_dong', 'ton'])));

        // Nhân viên không xoá được dòng Gui VN.
        $trang->call('xoaGuiVn', $gui->id)->assertReturned(['loi' => true]);
        $this->assertNotNull($gui->fresh());
    }

    public function test_trang_co_thanh_4_tab_o_day_va_cot_an_cua_master(): void
    {
        $this->daNhapSheet();

        Livewire::withQueryParams(['tab' => 'khong-co'])->test(NhapXuatKho::class)
            ->assertSet('tab', 'xuat')
            ->assertSeeHtml('data-testid="tab-xuat"')
            ->assertSeeHtml('data-testid="tab-gui-vn"')
            ->assertSee('Tên hàng XUẤT')
            ->assertSeeHtml('data-testid="o-ban-barcode"')
            ->set('tab', 'master')
            ->assertSee('MA HANG SALEWORK')
            ->assertSee('10/12/2026')
            ->assertDontSee('Nhap tu dong')
            ->toggle('hienCotAn')
            ->assertSee('Nhap tu dong')
            ->set('tim', 'ủ 30')
            ->assertSee('Dầu Ủ 30ml Mới')
            ->assertDontSee('Dầu Ủ 50ml Mới');
    }

    public function test_chuyen_phieu_ghi_tay_cua_trang_cu_thanh_dong_web(): void
    {
        $bayGio = now();
        DB::table('ops_stock_movements')->insert([
            ['business_date' => '2026-12-09', 'direction' => 'nhap', 'kind' => 'hang_moi_ve', 'product_key' => 'u50', 'quantity' => 12,
                'note' => 'xe sáng', 'created_by' => 'NV Kho 1', 'deleted_at' => null, 'created_at' => '2026-12-09 02:15:00', 'updated_at' => $bayGio],
            ['business_date' => '2026-12-09', 'direction' => 'xuat', 'kind' => 'gui_shopee', 'product_key' => 'u30', 'quantity' => 5,
                'note' => null, 'created_by' => 'NV Kho 1', 'deleted_at' => null, 'created_at' => '2026-12-09 03:00:00', 'updated_at' => $bayGio],
            ['business_date' => '2026-12-09', 'direction' => 'xuat', 'kind' => 'hong', 'product_key' => 'u30', 'quantity' => 1,
                'note' => null, 'created_by' => 'NV Kho 1', 'deleted_at' => $bayGio, 'created_at' => $bayGio, 'updated_at' => $bayGio],
        ]);
        foreach (['ops_quan_kho_imports', 'ops_quan_kho_gui_vn', 'ops_quan_kho_master', 'ops_quan_kho_rows'] as $bang) {
            Schema::drop($bang);
        }

        (require database_path('migrations/2026_12_10_100000_create_ops_quan_kho_tables.php'))->up();

        $this->assertSame([
            ['nhap', self::U50, 12, 'Hàng mới về · xe sáng', 'web'],
            ['xuat', self::U30, 5, 'Gửi kho Shopee', 'web'],
        ], OpsQuanKhoRow::query()->orderBy('id')->get()->map(fn ($r) => [$r->tab, $r->barcode, $r->quantity, $r->note, $r->source])->all());
        $this->assertSame('2026-12-09 ', substr((string) OpsQuanKhoRow::query()->first()->occurred_at, 0, 11));
    }
}
