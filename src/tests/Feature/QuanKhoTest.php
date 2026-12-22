<?php

namespace Tests\Feature;

use App\Filament\Pages\NhapXuatKho;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsQuanKhoGuiVn;
use App\Models\OpsQuanKhoImport;
use App\Models\OpsQuanKhoMaster;
use App\Models\OpsQuanKhoRow;
use App\Models\User;
use App\Modules\Catalog\Contracts\ProductCatalog;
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
            'sua_tay' => false,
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

    public function test_sua_so_dong_phien_in_don_tren_luoi_thanh_so_tay_xoa_thi_lay_lai_tong(): void
    {
        $this->daNhapSheet();
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '10')
            ->call('capNhatSoLuong', 'u50', 'TikTok', '3')
            ->call('capNhatCotPhu', 'u50', 'ht', '2');
        $id = 'tu-dong:2026-12-10:u50';

        $this->actingAs($this->nhanVien);
        $trang = Livewire::test(NhapXuatKho::class)
            ->assertSeeHtml("suaDongTuDong', '{$id}'")
            ->call('suaDongTuDong', $id, 'so_luong', '12')
            ->assertReturned(['loi' => false]);

        $xuat = QuanKho::dong(QuanKho::XUAT);
        $this->assertCount(1, $xuat, 'Số sửa tay thay cho dòng tự động, không thêm dòng');
        $this->assertSame([12, 'web', true, '2026-12-10 23:59:00', 'Phiên in đơn 10/12', 'NV Kho 1'],
            [$xuat[0]['so_luong'], $xuat[0]['nguon'], $xuat[0]['sua_tay'], $xuat[0]['luc'], $xuat[0]['ghi_chu'], $xuat[0]['nguoi']]);
        $this->assertSame(88, QuanKho::bangMaster()[0]['ton'], '100 − 12');
        $trang->assertSeeHtml('class="tu-dong sua-tay"');

        // Phiên in đơn đổi sau cũng không đè số đã sửa tay.
        $this->actingAs($this->admin);
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'u50', 'Shopee', '20');
        $this->assertSame(12, QuanKho::dong(QuanKho::XUAT)[0]['so_luong']);

        // Nhân viên khác vẫn sửa được số (như sửa Phiên in đơn), nhưng không đổi barcode.
        $suaTay = OpsQuanKhoRow::query()->whereNotNull('auto_key')->sole();
        $this->actingAs(User::factory()->create(['name' => 'NV Kho 2', 'role' => VaiTro::NHAN_VIEN, 'is_active' => true]));
        $trang = Livewire::test(NhapXuatKho::class)
            ->call('suaDong', $suaTay->id, 'so_luong', '11')->assertReturned(['loi' => false])
            ->call('suaDong', $suaTay->id, 'barcode', self::U30)->assertReturned(['loi' => true])
            ->call('suaDongTuDong', $id, 'so_luong', '9')->assertReturned(['loi' => true])
            ->assertNotified('Dòng này vừa đổi: tải lại trang rồi sửa lại.');
        $this->assertSame([11, self::U50], [$suaTay->fresh()->quantity, $suaTay->fresh()->barcode]);

        // Bỏ số sửa tay: lấy lại TỔNG mới của Phiên in đơn (20 + 3 + 2).
        $trang->call('xoaDong', $suaTay->id)->assertReturned(['loi' => false])->assertNotified('Đã lấy lại TỔNG của Phiên in đơn');
        $this->assertSame([25, 'tu_dong'], [QuanKho::dong(QuanKho::XUAT)[0]['so_luong'], QuanKho::dong(QuanKho::XUAT)[0]['nguon']]);

        // Dòng tự động chỉ sửa số lượng; số không hợp lệ thì báo lỗi.
        $trang->call('suaDongTuDong', $id, 'ghi_chu', 'x')->assertReturned(['loi' => true])
            ->call('suaDongTuDong', $id, 'so_luong', 'mười')->assertReturned(['loi' => true]);
        $this->assertSame(0, OpsQuanKhoRow::query()->whereNotNull('auto_key')->count());
    }

    public function test_master_go_so_ton_nhap_tay_xuat_moi_thi_them_dong_chenh_lech(): void
    {
        $this->daNhapSheet();
        $this->actingAs($this->nhanVien);
        $u50 = OpsQuanKhoMaster::query()->where('barcode', self::U50)->sole();
        $so = fn (): array => array_intersect_key(QuanKho::bangMaster()[0], array_flip(['nhap_tay', 'xuat', 'ton']));

        $trang = Livewire::test(NhapXuatKho::class)->set('tab', 'master')
            ->assertSeeHtml('data-testid="ton-'.self::U50.'" value="100"')
            ->call('suaMaster', $u50->id, 'ton', '90')
            ->assertReturned(['loi' => false])
            ->assertSeeHtml('data-testid="ton-'.self::U50.'" value="90"');
        $this->assertSame(['nhap_tay' => 90, 'xuat' => 0, 'ton' => 90], $so());
        $dong = OpsQuanKhoRow::query()->where('source', 'web')->sole();
        $this->assertSame(['nhap', self::U50, -10, 'Sửa Tồn ở Master: 100 → 90', 'NV Kho 1'],
            [$dong->tab, $dong->barcode, $dong->quantity, $dong->note, $dong->created_by]);

        $trang->call('suaMaster', $u50->id, 'xuat', '5')->assertReturned(['loi' => false]);
        $this->assertSame(['nhap_tay' => 90, 'xuat' => 5, 'ton' => 85], $so());
        $this->assertSame(5, OpsQuanKhoRow::query()->where('tab', 'xuat')->sole()->quantity);

        $trang->call('suaMaster', $u50->id, 'nhap_tay', '120')->assertReturned(['loi' => false])
            ->call('suaMaster', $u50->id, 'ton', '115')->assertReturned(['loi' => false]);
        $this->assertSame(['nhap_tay' => 120, 'xuat' => 5, 'ton' => 115], $so());
        $this->assertSame(3, OpsQuanKhoRow::query()->where('source', 'web')->count(), 'Gõ lại đúng số đang có thì không thêm dòng');

        $trang->call('suaMaster', $u50->id, 'chua_nhan', '3')->assertReturned(['loi' => true])->assertNotified('Ô này không sửa được.')
            ->call('suaMaster', $u50->id, 'ton', 'trăm')->assertReturned(['loi' => true]);

        // Dòng không có barcode, hoặc barcode trùng dòng trên: không biết ghi chênh lệch cho hàng nào.
        $this->actingAs($this->admin);
        $khongMa = QuanKho::themMaster('', 'Hàng chưa có mã');
        $trung = QuanKho::themMaster(self::U50, 'Ủ 50ml dòng trùng');
        Livewire::test(NhapXuatKho::class)->set('tab', 'master')
            ->call('suaMaster', $khongMa, 'ton', '5')->assertReturned(['loi' => true])
            ->assertNotified('Dòng Master này chưa có barcode: thêm barcode trước rồi mới sửa số.')
            ->call('suaMaster', $trung, 'ton', '5')->assertReturned(['loi' => true])
            ->assertNotified('Barcode này thuộc dòng Master "Dầu Ủ 50ml Mới": sửa số ở dòng đó.')
            ->toggle('hienCotAn')
            ->assertSeeHtml('data-testid="nhap_tay-'.self::U50.'" value="120"')
            ->assertSeeHtml('<span data-testid="chua_nhan-'.self::U50.'">0</span>');
        $this->assertSame(3, OpsQuanKhoRow::query()->where('source', 'web')->count());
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

    public function test_master_sua_o_ghi_chu_theo_quyen_va_gui_vn_tu_sheet_van_vao_ton(): void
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

        // Dòng Gui VN chép từ sheet (không hiện trên web) vẫn vào tồn như cột G của sheet: chưa check là "chưa nhận".
        $gui = OpsQuanKhoGuiVn::query()->create(['position' => 1, 'barcode' => self::U50, 'name' => 'Dầu Ủ 50ml Mới', 'quantity' => 24, 'checked' => false, 'source' => 'sheet']);
        $this->assertSame(['chua_nhan' => 24, 'nhap_tu_dong' => 0, 'ton' => 100], array_intersect_key(QuanKho::bangMaster()[0], array_flip(['chua_nhan', 'nhap_tu_dong', 'ton'])));

        $gui->update(['checked' => true]);
        $this->assertSame(['chua_nhan' => 0, 'nhap_tu_dong' => 24, 'ton' => 124], array_intersect_key(QuanKho::bangMaster()[0], array_flip(['chua_nhan', 'nhap_tu_dong', 'ton'])));
    }

    public function test_trang_co_thanh_3_tab_o_day_khong_co_gui_vn_va_cot_an_cua_master(): void
    {
        $this->daNhapSheet();

        Livewire::withQueryParams(['tab' => 'gui-vn'])->test(NhapXuatKho::class)
            ->assertSet('tab', 'xuat')
            ->assertSeeHtml('data-testid="tab-xuat"')
            ->assertSeeHtml('data-testid="tab-master"')
            ->assertDontSeeHtml('data-testid="tab-gui-vn"')
            ->assertSeeHtml('data-testid="nut-toan-man-hinh"')
            ->assertSeeHtml('data-testid="thu-phong"')
            ->assertSee('Tên hàng XUẤT')
            ->assertSeeHtml('data-testid="o-ban-barcode"')
            ->set('tab', 'master')
            ->assertSee('MA HANG SALEWORK')
            ->assertSeeHtml('x-on:keydown.enter.prevent="xuong($el, $event)"')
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

    public function test_chi_tiet_cong_thuc_ton_va_chot_kiem_ke_theo_moc_hom_qua_hoac_hien_tai_dong_bo_phong_reset(): void
    {
        $this->daNhapSheet();
        // Hôm nay 10/12: xuất Phiên in đơn 15, nhập tay 9 -> Tồn hiện tại = 100 + 9 - 15 = 94.
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'u50', 'Shopee', '15');
        QuanKho::themDong(QuanKho::NHAP, self::U50, '9', 'Hàng hoàn đạt');

        $u50 = OpsQuanKhoMaster::query()->where('barcode', self::U50)->sole();
        $ct = QuanKho::chiTietTon($u50->id);
        $this->assertSame(100, $ct['ton_cuoi_hom_qua']);
        $this->assertSame(9, $ct['tong_nhap_hom_nay']);
        $this->assertSame(15, $ct['tong_xuat_hom_nay']);
        $this->assertSame(94, $ct['ton_hien_tai']);

        // Mở modal truy vết trên giao diện Master và chốt tồn cuối hôm qua (09/12) về 90 (kèm đồng bộ Phong reset).
        $this->actingAs($this->nhanVien);
        $trang = Livewire::test(NhapXuatKho::class)
            ->set('tab', 'master')
            ->call('moChiTietTon', $u50->id)
            ->assertSeeHtml('data-testid="modal-chi-tiet-ton"')
            ->assertSee('Tồn cuối 09/12')
            ->call('chotTonMaster', $u50->id, '90', 'hom_qua', true, 'Đếm kệ tối 09/12')
            ->assertReturned(['loi' => false]);

        $this->assertSame('09/12 90', $u50->fresh()->reset_note, 'Phong reset tự đồng bộ khớp số tồn đã chốt');
        $this->assertSame(90, QuanKho::bangMaster('2026-12-09 23:59:59')[0]['ton']);
        $this->assertSame(84, QuanKho::bangMaster()[0]['ton'], '90 + 9 nhập hôm nay − 15 xuất hôm nay = 84');

        $dongChot = OpsQuanKhoRow::query()->where('note', 'like', 'Chốt kiểm kê%')->sole();
        $this->assertSame(['nhap', -10, '2026-12-09 23:59:59', 'NV Kho 1'], [$dongChot->tab, $dongChot->quantity, $dongChot->occurred_at, $dongChot->created_by]);

        // Chốt theo mốc ngay lúc này (10/12) về 80 -> ghi chênh -4 ở hôm nay và Phong reset thành 10/12 80.
        $trang->call('chotTonMaster', $u50->id, '80', 'hien_tai', true, '')
            ->assertReturned(['loi' => false]);
        $this->assertSame('10/12 80', $u50->fresh()->reset_note);
        $this->assertSame(80, QuanKho::bangMaster()[0]['ton']);

        // Sang tab Nhập thấy nhãn Điều chỉnh tồn rõ ràng trên dòng chốt kiểm kê.
        $trang->set('tab', 'nhap')->assertSeeHtml('data-testid="nhan-dieu-chinh"');
    }

    public function test_san_pham_moi_trong_catalog_tu_dong_tru_ton_master_va_chan_quet_nham_barcode_vao_o_so_luong(): void
    {
        $this->daNhapSheet();
        $maMoi = '8938559999991';
        DB::table('catalog_products')->insert([
            'key' => 'spmoi',
            'name' => 'Serum Forest Mới',
            'short_name' => 'SRM',
            'barcode' => $maMoi,
            'salework_code' => 'SERUM_MOI',
            'in_statistics' => true,
            'deduct_stock' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(ProductCatalog::class)->invalidateCache();

        OpsQuanKhoMaster::query()->create(['position' => 3, 'barcode' => $maMoi, 'name' => 'Serum Forest Mới', 'source' => 'web']);
        QuanKho::themDong(QuanKho::NHAP, $maMoi, '50', 'Nhập lô đầu');

        // Nhập số hợp lệ 6 ở Phiên in đơn -> tự động sinh dòng XUẤT đúng barcode mới và trừ tồn Master còn 44.
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'spmoi', 'Shopee', '6');
        $masterMoi = collect(QuanKho::bangMaster())->firstWhere('barcode', $maMoi);
        $this->assertSame(44, $masterMoi['ton']);

        // Giả lập quét nhầm barcode 13 chữ số vào ô số lượng của Phiên in đơn -> từ chối, giữ nguyên 6, không ép thành 100.000.
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'spmoi', 'Shopee', $maMoi)
            ->assertNotified('Số lượng vượt quá giới hạn cho phép (tối đa 100.000)');
        $this->assertSame(44, collect(QuanKho::bangMaster())->firstWhere('barcode', $maMoi)['ton']);
    }
}
