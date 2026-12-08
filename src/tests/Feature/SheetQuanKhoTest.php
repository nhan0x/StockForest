<?php

namespace Tests\Feature;

use App\Filament\Pages\NhapXuatKho;
use App\Models\OpsStockMovement;
use App\Models\OpsStockSheetRow;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Catalog\Infrastructure\Persistence\Product\ProductRecord;
use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\NhapXuatTon;
use App\Support\Kho\SheetQuanKho;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class SheetQuanKhoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var list<string> */
    private array $tepTam = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 08:30', 'Asia/Ho_Chi_Minh'));
        (new CatalogDemoSeeder)->run();
        // Sản phẩm đã ngưng bán, barcode trong danh mục khác barcode trên sheet.
        ProductRecord::query()->create([
            'key' => 'coc', 'name' => 'Cốc tạo bọt', 'short_name' => 'COC', 'barcode' => '999000111',
            'in_statistics' => true, 'deduct_stock' => true, 'is_active' => false,
        ]);

        $this->admin = User::factory()->create(['name' => 'Admin Test', 'role' => VaiTro::ADMIN, 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        array_map(fn (string $t) => @unlink($t), $this->tepTam);
        parent::tearDown();
    }

    /** File .xlsx giống sheet QUẢN KHO tải từ Google Sheets (Master, Nhập, XUẤT; tab XUẤT đứng đầu như sheet thật). */
    private function fileSheet(array $master, array $nhap, array $xuat, bool $coMaster = true): string
    {
        $duongDan = tempnam(sys_get_temp_dir(), 'qk_').'.xlsx';
        $this->tepTam[] = $duongDan;
        $viet = new Writer;
        $viet->openToFile($duongDan);

        $viet->getCurrentSheet()->setName('XUẤT');
        $viet->addRow(Row::fromValues(['Barcode', 'Tên hàng XUẤT', "Số lượng \nXUẤT kho", "\nNgày giờ \nhiển thị tự động", 'Ghi chú', 'Barcode', 'Tên hàng']));
        foreach ($xuat as $d) {
            $viet->addRow(Row::fromValues($d));
        }

        $viet->addNewSheetAndMakeItCurrent()->setName('Nhập');
        $viet->addRow(Row::fromValues(['Barcode', 'Tên hàng NHẬP', "Số lượng \nNHẬP KHO", "\nNgày giờ \nhiển thị tự động", 'Ghi chú']));
        foreach ($nhap as $d) {
            $viet->addRow(Row::fromValues($d));
        }

        if ($coMaster) {
            $viet->addNewSheetAndMakeItCurrent()->setName('Master');
            $viet->addRow(Row::fromValues([' ', 'Tên hàng', 'Chưa nhận', 'Nhập tay', 'Nhap tu dong', 'Xuất', '08/12/2026', "Phong reset\n", 'Kiểm kê', 'MA HANG SALEWORK']));
            foreach ($master as $d) {
                $viet->addRow(Row::fromValues($d));
            }
        }

        $viet->addNewSheetAndMakeItCurrent()->setName('Gui VN');
        $viet->addRow(Row::fromValues(['', 'TÊN HÀNG', 'SL']));
        $viet->close();

        return $duongDan;
    }

    private function fileMau(): string
    {
        return $this->fileSheet(
            master: [
                [8938557311190, 'Dầu Ủ 30ml Mới', 0, 300, 0, 120, 180, '', '7/12 180', 'FOREST_HAIR_30ML'],
                [1234567891234, 'Cột tóc Yoneya', 0, 2, 70, 28, 44, '', '', 'YONEYA_COT_TOC'],
                [1231231522, 'Cốc tạo bọt YONEYA', 0, 784, 0, 354, 430, '', '', 'YONEYA_COC_TAO_BOT'],
                ['', '', 0, 0, 0, 0, '', '', '', ''],
            ],
            nhap: [
                [8938557311190, 'Dầu Ủ 30ml Mới', 280, '01/12/2026 09:00:00', 'NHẬP HÀNG'],
                [8938557311190, 'Dầu Ủ 30ml Mới', 20, '08/12/2026 08:00:00', 'hàng trả'],
                [1234567891234, 'Cột tóc Yoneya', 2, '11/09/2025 09:55:07', 'HÀNG TRẢ'],
                [4971710398564, 'Gội Bioliss', 76, '02/12/2026 10:00:00', ''],
                [8938557311190, 'Dầu Ủ 30ml Mới', '', '03/12/2026 10:00:00', ''],
            ],
            xuat: [
                [8938557311190, 'Dầu Ủ 30ml Mới', 70, '06/12/2026 18:05:00', ''],
                [8938557311190, 'Dầu Ủ 30ml Mới', 45, '07/12/2026 18:14:57', ''],
                [8938557311190, 'Dầu Ủ 30ml Mới', 5, '07/12/2026 18:18:53', 'ĐƠN KO HIỆN QUÀ'],
                [1234567891234, 'Cột tóc Yoneya', 28, '18/08/2025 18:38:57', ''],
                [1231231522, 'Cốc tạo bọt YONEYA', 0, '25/08/2026 18:12:37', ''],
            ],
        );
    }

    public function test_doc_sheet_tinh_so_ban_dau_tru_nguoc_dong_tu_ngay_do(): void
    {
        $duLieu = SheetQuanKho::doc($this->fileMau());

        $this->assertCount(3, $duLieu['master']);
        $this->assertSame(['dong' => 2, 'barcode' => '8938557311190', 'ten' => 'Dầu Ủ 30ml Mới', 'ton' => 180, 'ma_salework' => 'FOREST_HAIR_30ML'], $duLieu['master'][0]);
        $this->assertCount(4, $duLieu['nhap']);
        $this->assertCount(4, $duLieu['xuat']);
        $this->assertSame([6], $duLieu['bo_qua']['nhap'], 'Dòng thiếu số lượng bị bỏ.');
        $this->assertSame([6], $duLieu['bo_qua']['xuat'], 'Dòng số lượng 0 bị bỏ.');
        $this->assertSame('2026-12-07 18:14:57', $duLieu['xuat'][1]['luc']);

        $kh = SheetQuanKho::xemTruoc($duLieu, '2026-12-08', themSanPham: true);
        $sp = collect($kh['san_pham'])->keyBy('barcode');

        // Dòng Nhập ngày 08/12 (+20) đã có trong tồn Master nên số ban đầu đầu ngày 08/12 là 180 − 20.
        $this->assertSame(['ton_sheet' => 180, 'sau_ngay' => 20, 'so_ban_dau' => 160, 'khoa' => 'u30', 'trang_thai' => 'khop'],
            collect($sp['8938557311190'])->only(['ton_sheet', 'sau_ngay', 'so_ban_dau', 'khoa', 'trang_thai'])->all());
        $this->assertSame('them_moi', $sp['1234567891234']['trang_thai']);
        $this->assertSame('da_ngung', $sp['1231231522']['trang_thai'], 'Trùng tên sản phẩm đã ngưng thì không thêm lại.');
        $this->assertSame(['4971710398564' => 'Gội Bioliss'], $kh['ma_la']);
        $this->assertSame(1, $kh['tu_ngay_nhap']);

        // Lùi ngày tính: trừ thêm 2 dòng XUẤT ngày 07/12.
        $kh7 = SheetQuanKho::xemTruoc($duLieu, '2026-12-07', themSanPham: false);
        $this->assertSame(180 - 20 + 45 + 5, collect($kh7['san_pham'])->firstWhere('barcode', '8938557311190')['so_ban_dau']);
        $this->assertSame('bo_qua', collect($kh7['san_pham'])->firstWhere('barcode', '1234567891234')['trang_thai']);
    }

    public function test_nhap_dat_so_ban_dau_them_san_pham_va_chep_lich_su_nhap_lai_thi_thay(): void
    {
        $duLieu = SheetQuanKho::doc($this->fileMau());
        $kq = SheetQuanKho::nhap($duLieu, '2026-12-08', themSanPham: true, nguoi: 'Admin Test');

        $this->assertSame(2, $kq['da_dat']);
        $this->assertSame(1, $kq['da_them']);

        $moi = ProductRecord::query()->where('barcode', '1234567891234')->first();
        $this->assertSame('Cột tóc Yoneya', $moi->name);
        $this->assertSame('YONEYA_COT_TOC', $moi->salework_code);
        $this->assertTrue($moi->is_active);
        $this->assertFalse(ProductRecord::query()->find('coc')->is_active, 'Sản phẩm đã ngưng vẫn ngưng.');

        $ton = NhapXuatTon::bangTon('2026-12-08');
        $this->assertSame(160, $ton['u30']['ban_dau']);
        $this->assertSame(44, $ton[$moi->key]['ton']);
        $this->assertSame('2026-12-08', $ton['u30']['tu_ngay']);

        $this->assertSame(8, OpsStockSheetRow::query()->count());
        $ngay7 = SheetQuanKho::lichSu('xuat', '2026-12-07');
        $this->assertSame([45, 5], $ngay7->pluck('so')->all());
        $this->assertSame('ĐƠN KO HIỆN QUÀ', $ngay7[1]['ghi_chu']);
        $this->assertSame('u30', OpsStockSheetRow::query()->where('barcode', '8938557311190')->value('product_key'));

        // Nhập lại: lịch sử thay bằng bản mới, không nhân đôi; sản phẩm đã thêm thì khớp, không thêm lần nữa.
        $lai = SheetQuanKho::nhap($duLieu, '2026-12-08', themSanPham: true, nguoi: 'Admin Test');
        $this->assertSame(0, $lai['da_them']);
        $this->assertSame(8, OpsStockSheetRow::query()->count());
        $this->assertSame(1, ProductRecord::query()->where('barcode', '1234567891234')->count());
    }

    public function test_bao_dong_web_ghi_truoc_ngay_tinh_va_file_thieu_tab(): void
    {
        NhapXuatTon::datSoBanDau('2026-12-01', ['u30' => 500], null);
        NhapXuatTon::ghi(NhapXuatTon::NHAP, '2026-12-05', 'hang_moi_ve', [['san_pham' => 'u30', 'so_luong' => 10]]);

        $kh = SheetQuanKho::xemTruoc(SheetQuanKho::doc($this->fileMau()), '2026-12-08', themSanPham: true);
        $this->assertSame(1, $kh['web_truoc_ngay']);

        try {
            SheetQuanKho::doc($this->fileSheet([], [], [], coMaster: false));
            $this->fail('Thiếu tab Master phải báo lỗi.');
        } catch (LoiNghiepVu $e) {
            $this->assertStringContainsString('không có tab Master', $e->getMessage());
        }
    }

    public function test_nut_nhap_tu_sheet_xem_truoc_roi_nhap_va_xem_lich_su_theo_ngay(): void
    {
        $tep = UploadedFile::fake()->createWithContent('QUẢN KHO.xlsx', (string) file_get_contents($this->fileMau()));

        Livewire::test(NhapXuatKho::class)
            ->set('tab', 'ton')
            ->assertActionVisible('nhapSheet')
            ->mountAction('nhapSheet')
            ->set('mountedActions.0.data.file', $tep)
            ->assertMountedActionModalSee('Sẽ đặt số ban đầu cho 2 sản phẩm')
            ->assertMountedActionModalSee('Sẽ thêm vào danh mục')
            ->assertMountedActionModalSee('Đã ngưng bán, bỏ qua')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Đã nhập sheet QUẢN KHO: số ban đầu cho 2 sản phẩm')
            ->assertSee('160')
            ->set('tab', 'xuat')
            ->set('ngay', '2026-12-07')
            ->assertSee('Sheet QUẢN KHO cũ · tab XUẤT · 07/12/2026')
            ->assertSee('ĐƠN KO HIỆN QUÀ');

        $this->assertSame(160, NhapXuatTon::soBanDau()['u30']['so']);
    }

    public function test_nhan_vien_khong_thay_nut_nhap_sheet(): void
    {
        $this->actingAs(User::factory()->create(['role' => VaiTro::NHAN_VIEN, 'is_active' => true]));

        Livewire::test(NhapXuatKho::class)->set('tab', 'ton')->assertActionHidden('nhapSheet');
    }

    public function test_lenh_artisan_xem_truoc_roi_ghi(): void
    {
        $tep = $this->fileMau();

        $this->artisan('sf:kho:nhap-sheet', ['nguon' => $tep])
            ->expectsOutputToContain('Mới xem trước, chưa ghi gì')
            ->assertSuccessful();
        $this->assertSame(0, OpsStockSheetRow::query()->count());

        $this->artisan('sf:kho:nhap-sheet', ['nguon' => $tep, '--tu-ngay' => '2026-12-08', '--ghi' => true])
            ->expectsOutputToContain('Đã nhập: số ban đầu cho 2 sản phẩm')
            ->assertSuccessful();
        $this->assertSame(160, NhapXuatTon::soBanDau()['u30']['so']);
        $this->assertSame(0, OpsStockMovement::query()->count(), 'Lịch sử sheet không thành dòng nhập / xuất của web.');
    }
}
