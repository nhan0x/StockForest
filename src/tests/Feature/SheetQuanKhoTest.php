<?php

namespace Tests\Feature;

use App\Filament\Pages\NhapXuatKho;
use App\Models\OpsQuanKhoGuiVn;
use App\Models\OpsQuanKhoImport;
use App\Models\OpsQuanKhoMaster;
use App\Models\OpsQuanKhoRow;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\Kho\KieuXlsx;
use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\QuanKho;
use App\Support\Kho\SheetQuanKho;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class SheetQuanKhoTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tepTam = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 08:30', 'Asia/Ho_Chi_Minh'));
        (new CatalogDemoSeeder)->run();
        $this->actingAs(User::factory()->create(['name' => 'Admin Test', 'role' => VaiTro::ADMIN, 'is_active' => true]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        array_map(fn (string $t) => @unlink($t), $this->tepTam);
        parent::tearDown();
    }

    /**
     * File .xlsx giống sheet QUẢN KHO tải từ Google Sheets: tab XUẤT, Nhập, Master, Gui VN (ô công thức đã thành số).
     * Ô là Cell thì giữ kiểu riêng của ô đó (ô tô màu).
     */
    private function fileSheet(array $xuat, array $nhap, array $master, array $guiVn, bool $coMaster = true, bool $coGuiVn = true): string
    {
        $duongDan = tempnam(sys_get_temp_dir(), 'qk_').'.xlsx';
        $this->tepTam[] = $duongDan;
        $viet = new Writer;
        $viet->openToFile($duongDan);
        $hang = fn (array $o): Row => new Row(array_map(fn (mixed $v): Cell => $v instanceof Cell ? $v : Cell::fromValue($v), $o));

        $viet->getCurrentSheet()->setName('XUẤT');
        $viet->addRow(Row::fromValues(['Barcode', 'Tên hàng XUẤT', "Số lượng \nXUẤT kho", "\nNgày giờ \nhiển thị tự động\n", 'Ghi chú', 'Barcode', 'Tên hàng']));
        array_map(fn (array $d) => $viet->addRow($hang($d)), $xuat);

        $viet->addNewSheetAndMakeItCurrent()->setName('Nhập');
        $viet->addRow(Row::fromValues(['Barcode', 'Tên hàng NHẬP', "Số lượng \nNHẬP KHO", "\nNgày giờ \nhiển thị tự động\n", 'Ghi chú']));
        array_map(fn (array $d) => $viet->addRow($hang($d)), $nhap);

        if ($coMaster) {
            $viet->addNewSheetAndMakeItCurrent()->setName('Master');
            $viet->addRow(Row::fromValues([' ', 'Tên hàng', 'Chưa nhận', 'Nhập tay', 'Nhap tu dong', 'Xuất', '08/12/2026', "Phong reset\n", 'Kiểm kê', 'MA HANG SALEWORK']));
            array_map(fn (array $d) => $viet->addRow($hang($d)), $master);
        }

        if ($coGuiVn) {
            $viet->addNewSheetAndMakeItCurrent()->setName('Gui VN');
            $viet->addRow(Row::fromValues([' ', 'TÊN HÀNG', 'SL', "Kí hiệu \nthùng\nNote", "Check\nChỉ Check khi\nsố lượng đúng", "Khong duoc\nXoa", 'HÀNG CHƯA NHẬN', "Ghi chú \nsố lượng \nthực tế"]));
            array_map(fn (array $d) => $viet->addRow($hang($d)), $guiVn);
        }

        $viet->close();

        return $duongDan;
    }

    /**
     * Ủ 30ml: Nhập 280 + 20 (+ một dòng trống số), Xuất 70 + 45 + 5 → tồn 180.
     * Cột tóc (tên có khoảng trắng cuối như sheet): Nhập 2, Gui VN đã check 70, Xuất 28 → 44.
     * Ủ 50ml: Nhập 10, Gui VN chưa check 5 (chưa nhận) → 10. Gội Bioliss không có trên Master: có dòng, không tên, không tồn.
     */
    private function fileMau(array $themXuat = []): string
    {
        $vang = (new Style)->setBackgroundColor('FFFF00');
        $nenMaster = (new Style)->setBackgroundColor('FFF2CC')->setFontBold();

        return $this->fileSheet(
            xuat: [
                [8938557311190, 'Dầu Ủ 30ml Mới', 70, '06/12/2026 18:05:00', ''],
                [8938557311190, 'Dầu Ủ 30ml Mới', Cell::fromValue(45, $vang), '07/12/2026 18:14:57', ''],
                [8938557311190, 'Dầu Ủ 30ml Mới', 5, '07/12/2026 18:18:53', 'ĐƠN KO HIỆN QUÀ'],
                [1234567891234, 'Cột tóc Yoneya ', 28, '18/08/2025 18:38:57', ''],
                ...$themXuat,
            ],
            nhap: [
                [8938557311190, 'Dầu Ủ 30ml Mới', 280, '01/12/2026 09:00:00', 'NHẬP HÀNG'],
                [8938557311190, 'Dầu Ủ 30ml Mới', 20, '04/12/2026 08:00:00', 'hàng trả'],
                [1234567891234, 'Cột tóc Yoneya ', 2, '11/09/2025 09:55:07', 'HÀNG TRẢ'],
                [4971710398564, '', 76, '02/12/2026 10:00:00', ''],
                [8938557311183, 'Dầu Ủ 50ml Mới', 10, '03/12/2026 10:00:00', ''],
                [8938557311190, 'Dầu Ủ 30ml Mới', '', '03/12/2026 10:00:00', ''],
            ],
            master: [
                [8938557311190, 'Dầu Ủ 30ml Mới', 0, 300, 0, 120, Cell::fromValue(180, $nenMaster), '3/12 200', "4/12 190\n7/12 180", 'FOREST_HAIR_30ML'],
                [1234567891234, 'Cột tóc Yoneya ', 0, 2, 70, 28, 44, '', '', 'YONEYA_COT_TOC'],
                [8938557311183, 'Dầu Ủ 50ml Mới', 5, 10, 0, 0, 10, '', '', 'FOREST_HAIR_50ML'],
            ],
            guiVn: [
                [1234567891234, 'Cột tóc Yoneya ', 70, 'T1', true, 70, 0, ''],
                [8938557311183, 'Dầu Ủ 50ml Mới', 5, 'T2', false, '', 5, 'thiếu 1'],
            ],
        );
    }

    public function test_doc_du_4_tab_giu_mau_o_va_ton_web_tinh_lai_khop_cot_master(): void
    {
        $duLieu = SheetQuanKho::doc($this->fileMau());

        $this->assertCount(4, $duLieu['xuat']);
        $this->assertCount(6, $duLieu['nhap']);
        $this->assertCount(3, $duLieu['master']);
        $this->assertCount(2, $duLieu['gui_vn']);
        $this->assertSame('2026-12-07', $duLieu['ngay_cuoi_xuat']);
        $this->assertSame('2026-12-07 18:18:53', $duLieu['xuat'][2]['luc']);
        $this->assertSame('ĐƠN KO HIỆN QUÀ', $duLieu['xuat'][2]['ghi_chu']);
        $this->assertNull($duLieu['nhap'][5]['so_luong'], 'Dòng trống số lượng vẫn giữ như sheet');
        $this->assertSame("4/12 190\n7/12 180", $duLieu['master'][0]['kiem_ke']);
        $this->assertSame('Cột tóc Yoneya ', $duLieu['master'][1]['ten']);
        $this->assertTrue($duLieu['gui_vn'][0]['da_check']);
        $this->assertFalse($duLieu['gui_vn'][1]['da_check']);

        // Ô tô vàng ở XUẤT và ô tô màu ở Master giữ như sheet; chỉ ô khác kiểu chung của tab mới lưu kiểu riêng.
        $this->assertSame('FFFF00', $duLieu['xuat'][1]['kieu']['C']['nen']);
        $this->assertSame([1], array_keys(array_filter($duLieu['xuat'], fn (array $d): bool => ($d['kieu']['C']['nen'] ?? null) === 'FFFF00')));
        $this->assertArrayNotHasKey('nen', $duLieu['kieu']['xuat']['dong']['C'] ?? []);
        $this->assertSame('FFF2CC', $duLieu['master'][0]['kieu']['G']['nen']);
        $this->assertTrue($duLieu['master'][0]['kieu']['G']['dam']);

        $kh = SheetQuanKho::xemTruoc($duLieu, SheetQuanKho::ngayChotMacDinh($duLieu));
        $this->assertSame('2026-12-07', $kh['ngay_chot']);
        $this->assertSame([180, 44, 10], array_column($kh['san_pham'], 'ton_tinh'));
        $this->assertSame([true, true, true], array_column($kh['san_pham'], 'khop'));
    }

    public function test_nhap_vao_web_lan_hai_thay_dong_sheet_giu_dong_go_tren_web(): void
    {
        SheetQuanKho::nhap(SheetQuanKho::doc($this->fileMau()), '2026-12-07', 'QUẢN KHO.xlsx', 'Admin Test');

        $this->assertSame(4, OpsQuanKhoRow::query()->where('tab', 'xuat')->count());
        $this->assertSame(6, OpsQuanKhoRow::query()->where('tab', 'nhap')->count());
        $this->assertSame(3, OpsQuanKhoMaster::query()->count());
        $this->assertSame(2, OpsQuanKhoGuiVn::query()->count());
        $this->assertSame([180, 44, 10], array_column(QuanKho::bangMaster(), 'ton'));
        $this->assertSame(5, QuanKho::bangMaster()[2]['chua_nhan']);
        $this->assertSame('2026-12-07', QuanKho::lanNhapCuoi()->cutoff_date);

        // Thủ kho bắn thêm một Ủ 30ml trên web, rồi admin nhập bản sheet mới có thêm một dòng XUẤT 08/12.
        QuanKho::themDong(QuanKho::NHAP, '8938557311190', '', 'web');
        $this->assertSame(181, QuanKho::bangMaster()[0]['ton']);

        $moi = SheetQuanKho::doc($this->fileMau([[8938557311190, 'Dầu Ủ 30ml Mới', 30, '08/12/2026 18:00:00', '']]));
        $kq = SheetQuanKho::nhap($moi, SheetQuanKho::ngayChotMacDinh($moi), 'QUẢN KHO mới.xlsx', 'Admin Test');

        $this->assertSame(['xuat' => 5, 'nhap' => 6, 'master' => 3, 'gui_vn' => 2, 'ngay_chot' => '2026-12-08', 'da_xoa_web' => 0], $kq);
        $this->assertSame(5, OpsQuanKhoRow::query()->where('tab', 'xuat')->count(), 'Dòng sheet cũ được thay, không nhân đôi');
        $this->assertSame(151, QuanKho::bangMaster()[0]['ton'], '180 − 30 + 1 dòng web');
        $this->assertSame(2, OpsQuanKhoImport::query()->count());
        $this->assertSame('2026-12-08', QuanKho::lanNhapCuoi()->cutoff_date);

        // Dòng sheet đứng trước theo số dòng sheet, dòng web theo sau.
        $dong = QuanKho::dong(QuanKho::NHAP);
        $this->assertSame([2, 3, 4, 5, 6, 7, 8], array_column($dong, 'so_dong'));
        $this->assertSame('web', $dong[6]['nguon']);
        $this->assertSame('', $dong[3]['ten'], 'Barcode không có trên Master thì tên trống như VLOOKUP');
    }

    public function test_xoa_dong_go_tren_web_toi_het_ngay_chot_khi_chon(): void
    {
        OpsQuanKhoRow::query()->create([
            'tab' => 'xuat', 'barcode' => '8938557311190', 'quantity' => 3, 'occurred_at' => '2026-12-07 10:00:00',
            'source' => 'web', 'created_by' => 'NV Kho 1',
        ]);
        QuanKho::themDong(QuanKho::XUAT, '8938557311190', '2', 'gửi kho Shopee');

        $duLieu = SheetQuanKho::doc($this->fileMau());
        $this->assertSame(1, SheetQuanKho::xemTruoc($duLieu, '2026-12-07')['web_truoc_chot']);

        $kq = SheetQuanKho::nhap($duLieu, '2026-12-07', 'QUẢN KHO.xlsx', 'Admin Test', xoaWebTruocChot: true);

        $this->assertSame(1, $kq['da_xoa_web']);
        $this->assertSame(['2026-12-08 08:30:00'], OpsQuanKhoRow::query()->where('source', 'web')->pluck('occurred_at')->all());
    }

    public function test_file_thieu_tab_hoac_ngay_chot_tuong_lai_bao_loi(): void
    {
        try {
            SheetQuanKho::doc($this->fileSheet([], [], [], [], coMaster: false));
            $this->fail('Thiếu tab Master phải báo lỗi');
        } catch (LoiNghiepVu $e) {
            $this->assertStringContainsString('không có tab Master', $e->getMessage());
        }

        $this->expectException(LoiNghiepVu::class);
        SheetQuanKho::xemTruoc(SheetQuanKho::doc($this->fileMau()), '2026-12-09');
    }

    public function test_kieu_o_thanh_css_chi_nhan_gia_tri_dung_dang(): void
    {
        $this->assertSame(
            "background:#FFF2CC;color:#FF0000;font-size:21.33px;font-family:'Arial',Arial,sans-serif;font-weight:700;text-align:right;vertical-align:middle",
            KieuXlsx::css(['nen' => 'FFF2CC', 'mau' => 'FF0000', 'co' => 16, 'phong' => 'Arial', 'dam' => true, 'can' => 'right', 'can_doc' => 'center']),
        );
        $this->assertSame(
            "font-size:13.33px;font-family:'Libre Barcode 39',Arial,sans-serif;font-weight:400;vertical-align:bottom",
            KieuXlsx::css(['phong' => 'Libre Barcode 39', 'nen' => 'red;x:1', 'can' => 'evil']),
        );
        $this->assertSame("font-size:13.33px;font-family:'Times New Romanx',serif;font-weight:400;vertical-align:bottom", KieuXlsx::css(['phong' => "Times New Roman'};x"]));
    }

    public function test_nut_nhap_tu_sheet_xem_truoc_roi_nhap_va_xem_3_tab(): void
    {
        $tep = UploadedFile::fake()->createWithContent('QUẢN KHO.xlsx', (string) file_get_contents($this->fileMau()));

        Livewire::test(NhapXuatKho::class)
            ->assertActionVisible('nhapSheet')
            ->mountAction('nhapSheet')
            ->set('mountedActions.0.data.file', $tep)
            ->assertMountedActionModalSee('Sẽ chép y tab XUẤT, Nhập, Master')
            ->assertMountedActionModalSee('Tồn tính cả hàng ở tab Gui VN (2 dòng)')
            ->assertMountedActionModalSee('Khớp')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Đã nhập sheet QUẢN KHO')
            ->assertSee('ĐƠN KO HIỆN QUÀ')
            ->assertSee('07/12/2026 18:18:53')
            ->set('tab', 'master')
            ->assertSee('FOREST_HAIR_30ML')
            ->assertSeeHtml('data-testid="ton-8938557311190" value="180"')
            ->assertDontSeeHtml('data-testid="tab-gui-vn"');
    }

    public function test_file_khong_co_tab_gui_vn_van_nhap_duoc_va_xoa_gui_vn_cu(): void
    {
        SheetQuanKho::nhap(SheetQuanKho::doc($this->fileMau()), '2026-12-07', 'QUẢN KHO.xlsx', 'Admin Test');
        $this->assertSame(2, OpsQuanKhoGuiVn::query()->count());

        $khongGuiVn = $this->fileSheet(
            xuat: [[8938557311190, '', 70, '06/12/2026 18:05:00', '']],
            nhap: [[8938557311190, '', 280, '01/12/2026 09:00:00', ''], [1234567891234, '', 2, '11/09/2025 09:55:07', '']],
            master: [[8938557311190, 'Dầu Ủ 30ml Mới', 0, 280, 0, 70, 210, '', '', ''], [1234567891234, 'Cột tóc Yoneya ', 0, 2, 0, 0, 2, '', '', '']],
            guiVn: [],
            coGuiVn: false,
        );
        $duLieu = SheetQuanKho::doc($khongGuiVn);

        $this->assertSame([], $duLieu['gui_vn']);
        $this->assertSame([true, true], array_column(SheetQuanKho::xemTruoc($duLieu, '2026-12-07')['san_pham'], 'khop'));

        // Số sửa tay của dòng Phiên in đơn: ngày tới hết ngày chốt bỏ luôn (giờ lấy từ sheet), ngày sau giữ; không tính là "dòng web".
        foreach (['2026-12-06', '2026-12-09'] as $ngay) {
            OpsQuanKhoRow::query()->create([
                'tab' => 'xuat', 'barcode' => '8938557311190', 'quantity' => 9, 'occurred_at' => "{$ngay} 23:59:00",
                'note' => 'Phiên in đơn', 'source' => 'web', 'auto_key' => "{$ngay}:u30", 'created_by' => 'Admin Test',
            ]);
        }
        $this->assertSame(0, SheetQuanKho::xemTruoc($duLieu, '2026-12-07')['web_truoc_chot']);

        $kq = SheetQuanKho::nhap($duLieu, '2026-12-07', 'QUẢN KHO mới.xlsx', 'Admin Test');

        $this->assertSame(['2026-12-09:u30'], OpsQuanKhoRow::query()->whereNotNull('auto_key')->pluck('auto_key')->all());
        $this->assertSame(0, $kq['da_xoa_web']);
        $this->assertSame(0, $kq['gui_vn']);
        $this->assertSame(0, OpsQuanKhoGuiVn::query()->count(), 'Gui VN luôn đúng bằng file: file không có tab này thì không còn dòng nào');
        $this->assertSame([201, 2], array_column(QuanKho::bangMaster(), 'ton'), 'Dầu Ủ 30ml: 280 − 70 − 9 sửa tay ngày 09/12');
    }

    public function test_nhan_vien_khong_thay_nut_nhap_sheet(): void
    {
        $this->actingAs(User::factory()->create(['role' => VaiTro::NHAN_VIEN, 'is_active' => true]));

        Livewire::test(NhapXuatKho::class)->assertActionHidden('nhapSheet');
    }

    public function test_lenh_artisan_xem_truoc_roi_ghi(): void
    {
        $tep = $this->fileMau();

        $this->artisan('sf:kho:nhap-sheet', ['nguon' => $tep])
            ->expectsOutputToContain('Mới xem trước, chưa ghi gì')
            ->assertSuccessful();
        $this->assertSame(0, OpsQuanKhoRow::query()->count());

        $this->artisan('sf:kho:nhap-sheet', ['nguon' => $tep, '--ghi' => true])
            ->expectsOutputToContain('Đã nhập: XUẤT 4 dòng, Nhập 6 dòng, Master 3 dòng.')
            ->assertSuccessful();
        $this->assertSame([180, 44, 10], array_column(QuanKho::bangMaster(), 'ton'));
    }
}
