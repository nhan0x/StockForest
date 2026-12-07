<?php

namespace Tests\Feature;

use App\Filament\Pages\DoiChieuSalework;
use App\Models\OpsReconciliation;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\SaleworkExcelReader;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/** File Salework có mã sản phẩm chưa ghép (ví dụ quà Cốc tạo bọt) vẫn phải so được phần còn lại. */
class SaleworkMaChuaGhepTest extends TestCase
{
    use RefreshDatabase;

    private const TIEU_DE = ['Mã phiếu', 'Loại', 'Trạng thái', 'Sản phẩm', 'Số lượng', 'Mô tả', 'Người xử lý'];

    /** @var list<string> */
    private array $tepTam = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['name' => 'Admin Test', 'role' => VaiTro::ADMIN, 'is_active' => true]));
        (new CatalogDemoSeeder)->run();
    }

    protected function tearDown(): void
    {
        foreach ($this->tepTam as $tep) {
            @unlink($tep);
        }

        parent::tearDown();
    }

    public function test_bo_qua_dong_ma_chua_ghep_va_van_doc_phan_con_lai(): void
    {
        $tep = $this->taoExcel([
            ['EX1', 'Xuất bán hàng', 'HOÀN THÀNH', 'FOREST_HAIR_50ML', '3', 'Xuất kho tự động cho 2 đơn hàng', 'sw/SHOPEE'],
            ['EX2', 'Xuất bán hàng', 'HOÀN THÀNH', 'QUATANG_COC_TAO_BOT', '1', 'Xuất kho tự động cho 7 đơn hàng', 'sw/TIKTOK'],
            ['EX2', 'Xuất bán hàng', 'HOÀN THÀNH', 'FOREST_HAIR_30ML', '2', 'Xuất kho tự động cho 7 đơn hàng', 'sw/TIKTOK'],
            ['EX3', 'Xuất bán hàng', 'HOÀN THÀNH', 'YONEYA_COC_TAO_BOT', '1', 'Xuất kho tự động cho 36 đơn hàng', 'sw/SHOPEE'],
            ['EX4', 'Xuất bán hàng', 'HOÀN THÀNH', 'QUATANG_COC_TAO_BOT', '2', 'Xuất kho tự động cho 1 đơn hàng', 'sw/TIKTOK'],
        ]);

        $boDoc = new SaleworkExcelReader;
        $phieu = $boDoc->read($tep);

        $this->assertSame(['EX1', 'EX2'], array_keys($phieu));
        $this->assertSame(['u50' => 3], $phieu['EX1']['dong']);
        $this->assertSame(['u30' => 2], $phieu['EX2']['dong']);
        $this->assertSame('TikTok', $phieu['EX2']['kenh']);
        $this->assertSame([
            'QUATANG_COC_TAO_BOT' => ['so_luong' => 3, 'phieu' => ['EX2', 'EX4']],
            'YONEYA_COC_TAO_BOT' => ['so_luong' => 1, 'phieu' => ['EX3']],
        ], $boDoc->maChuaGhep());
    }

    public function test_file_chi_co_ma_chua_ghep_thi_bao_ro_ma_nao(): void
    {
        $tep = $this->taoExcel([
            ['EX9', 'Xuất bán hàng', 'HOÀN THÀNH', 'QUATANG_COC_TAO_BOT', '1', '', 'sw/TIKTOK'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('File chỉ có mã sản phẩm chưa ghép với danh mục StockForest: QUATANG_COC_TAO_BOT.');

        (new SaleworkExcelReader)->read($tep);
    }

    public function test_tai_file_co_ma_chua_ghep_van_so_duoc_va_hien_canh_bao(): void
    {
        $tep = $this->taoExcel([
            ['EX1', 'Xuất bán hàng', 'HOÀN THÀNH', 'FOREST_HAIR_50ML', '3', 'Xuất kho tự động cho 2 đơn hàng', 'sw/SHOPEE'],
            ['EX2', 'Xuất bán hàng', 'HOÀN THÀNH', 'QUATANG_COC_TAO_BOT', '1', 'Xuất kho tự động cho 7 đơn hàng', 'sw/TIKTOK'],
        ]);

        Livewire::test(DoiChieuSalework::class)
            ->set('data.file', UploadedFile::fake()->createWithContent('xuat_nhap (1).xlsx', (string) file_get_contents($tep)))
            ->call('soSanh')
            ->assertNotified('Đã so sánh 1 mã phiếu, bỏ qua 1 mã sản phẩm chưa ghép');

        $dong = OpsReconciliation::query()->sole();
        $this->assertSame('xuat_nhap (1).xlsx', $dong->file_name);
        $this->assertSame(['EX1'], array_keys($dong->excel_slips));
        $this->assertSame(['QUATANG_COC_TAO_BOT' => ['so_luong' => 1, 'phieu' => ['EX2']]], $dong->unmapped_lines);

        Livewire::test(DoiChieuSalework::class)
            ->assertSee('1 mã sản phẩm trong file chưa ghép, không được đưa vào so sánh')
            ->assertSee('QUATANG_COC_TAO_BOT: 1 (phiếu EX2)')
            ->assertSee('Sản phẩm bị chênh');
    }

    public function test_file_khong_co_ma_chua_ghep_thi_khong_hien_canh_bao(): void
    {
        OpsReconciliation::query()->create([
            'business_date' => DoiChieuSalework::ngayHienTai(),
            'file_name' => 'xuat_nhap.xlsx',
            'excel_slips' => ['EX1' => ['kenh' => 'Shopee', 'so_don' => 2, 'dong' => ['u50' => 3]]],
            'discrepancy_reasons' => [],
            'is_closed' => false,
        ]);

        $this->assertSame([], DoiChieuSalework::chuaGhep());

        Livewire::test(DoiChieuSalework::class)
            ->assertDontSee('chưa ghép, không được đưa vào so sánh');
    }

    /** Tạo file .xlsx tối giản giống bản xuất của Salework (chuỗi nội tuyến, một trang tính). */
    private function taoExcel(array $dongDuLieu): string
    {
        $tep = tempnam(sys_get_temp_dir(), 'salework').'.xlsx';
        $this->tepTam[] = $tep;

        $hang = '';
        foreach (array_merge([self::TIEU_DE], $dongDuLieu) as $i => $dong) {
            $o = '';
            foreach (array_values($dong) as $j => $giaTri) {
                $o .= '<c r="'.chr(65 + $j).($i + 1).'" t="inlineStr"><is><t>'.htmlspecialchars((string) $giaTri, ENT_XML1).'</t></is></c>';
            }
            $hang .= '<row r="'.($i + 1).'">'.$o.'</row>';
        }

        $zip = new ZipArchive;
        $zip->open($tep, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$hang.'</sheetData></worksheet>');
        $zip->close();

        return $tep;
    }
}
