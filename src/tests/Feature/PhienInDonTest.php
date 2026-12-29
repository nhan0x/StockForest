<?php

namespace Tests\Feature;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\PhienInDon;
use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsPrintDayState;
use App\Models\OpsReconciliation;
use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Support\Kho\QuanKho;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PhienInDonTest extends TestCase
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
        (new CatalogDemoSeeder)->run();
        config()->set('sf.security.skill_api_token', 'test-bot-secret-token');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Giả lập bot in đơn gửi một phiên, đúng luồng thật: số nhân viên đang ghi tay ở phiên đang mở được gộp vào,
     * phiên được nộp và bảng tự sang cặp cột kế tiếp.
     *
     * @param  list<array{0: string, 1: string, 2: int}>  $lines  [kênh, mã sản phẩm, số lượng]
     */
    private function botNopPhien(array $lines = [['Shopee', 'x40', 1]], ?string $ngay = null): void
    {
        $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/sessions', [
                'business_date' => $ngay ?? now('Asia/Ho_Chi_Minh')->toDateString(),
                'total_orders' => 1,
                'lines' => array_map(
                    fn (array $l): array => ['channel' => $l[0], 'product_key' => $l[1], 'units' => $l[2]],
                    $lines,
                ),
            ])
            ->assertCreated();
    }

    public function test_trang_chi_con_bang_thong_ke_va_note_thieu_qua(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/phien-in-don')
            ->assertOk()
            ->assertSee('THỐNG KÊ NGÀY')
            ->assertSee('Note thiếu quà')
            ->assertDontSee('Tạo bảng thống kê ngày mới')
            ->assertDontSee('Nhập tay khi skill lỗi')
            ->assertDontSee('Lịch sử phiên trong ngày')
            ->assertDontSee('Nộp phiên')
            ->assertDontSee('Xác nhận phiếu xuất')
            ->assertDontSee('Thêm quà · hàng ngoài file');

        Livewire::test(PhienInDon::class)
            ->assertActionDoesNotExist('taoBangNgayMoi')
            ->assertActionDoesNotExist('nhapTay')
            ->assertActionDoesNotExist('nopPhien')
            ->assertActionDoesNotExist('xacNhan')
            ->assertActionDoesNotExist('themNgoaiFile')
            ->assertActionDoesNotExist('boSungQuaPhien')
            ->assertActionDoesNotExist('xemMaVanDon');

        foreach (['nopPhienHienTai', 'phieuXuat', 'ngoaiFilePending', 'quaBoSungTrongNgay', 'tomTatSkill', 'maVanDonPhien', 'daNhapTay', 'taoBangNgayMoi', 'resetSangNgayMoi'] as $ham) {
            $this->assertFalse(method_exists(PhienInDon::class, $ham), "{$ham} đã được gỡ khỏi trang Phiên in đơn");
        }
    }

    public function test_nhap_thu_cong_truc_tiep_cap_nhat_phien_va_thong_ke(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSee('Phiên 1')
            ->call('capNhatSoLuong', 'u30', 'Shopee', '12')
            ->call('capNhatSoLuong', 'u30', 'TikTok', '24')
            ->assertDispatched('phien-in-don-updated');

        $theoSp = PhienInDon::theoSanPhamPhienHienTai();
        $this->assertSame(12, $theoSp['u30']['Shopee']);
        $this->assertSame(24, $theoSp['u30']['TikTok']);
        $this->assertSame(36, collect(PhienInDon::thongTinPhieuPhienHienTai())->sum('so_sp'));
    }

    public function test_bot_nop_phien_gop_so_nhap_tay_va_bang_tu_sang_cap_cot_ke_tiep(): void
    {
        // Phiên 1: nhân viên ghi tay, rồi bot gửi phiên (gộp số ghi tay) -> chuyển sang Phiên 2
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '10')
            ->call('capNhatSoLuong', 'x40', 'Shopee', '10');

        $this->botNopPhien([['TikTok', 'u30', 4]]);

        $this->assertSame(2, PhienInDon::soPhienHienTai());
        $this->assertCount(1, PhienInDon::lichSuPhien());
        $this->assertSame(1, PhienInDon::lichSuPhien()[0]['so_phien']);
        $this->assertSame(24, PhienInDon::lichSuPhien()[0]['so_sp']);

        // Phiên 2 tương tự -> chuyển sang Phiên 3
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '5')
            ->call('capNhatSoLuong', 'u30', 'TikTok', '3');

        $this->botNopPhien([['Shopee', 'x40', 1]]);

        $this->assertSame(3, PhienInDon::soPhienHienTai());
        $this->assertCount(2, PhienInDon::lichSuPhien());
        $this->assertSame(9, PhienInDon::lichSuPhien()[1]['so_sp']);

        // Bảng giống sheet: 6 cặp cột phiên. Phiên đang mở (Phiên 3) và các phiên bot đã gửi đều có ô nhập; phiên chưa tới thì không.
        Livewire::test(PhienInDon::class)
            ->assertSee('THỐNG KÊ NGÀY')
            ->assertSee('Phiên 3')
            ->assertSeeHtml('data-cot="p3-Shopee"')
            ->assertSeeHtml('data-cot="p1-Shopee"')
            ->assertSeeHtml('data-cot="p2-TikTok"')
            ->assertDontSeeHtml('data-cot="p4-Shopee"');

        $bang = PhienInDon::bangThongKe();
        $this->assertSame(6, $bang['so_cap']);
        $this->assertSame(3, $bang['phien_hien_tai']);
        $u50 = collect($bang['dong'])->firstWhere('khoa', 'u50');
        $this->assertSame(10, $u50['cap'][1]['shopee']);
        $this->assertSame(5, $u50['cap'][2]['shopee']);
        $this->assertSame(15, $u50['tong']);
    }

    public function test_sua_o_cua_phien_da_gui_nhu_sua_o_cu_trong_sheet(): void
    {
        // Phiên 1: Ủ 50ml 10 Shopee (ghi tay) + Ủ 30ml 4 TikTok (bot). Phiên 2: bot chỉ có TikTok.
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'u50', 'Shopee', '10');
        $this->botNopPhien([['TikTok', 'u30', 4]]);
        $this->botNopPhien([['TikTok', 'g100', 1]]);
        $ngay = now('Asia/Ho_Chi_Minh')->toDateString();
        $p1 = PhienInDon::lichSuPhien()[0]['ma_phien'];
        $p2 = PhienInDon::lichSuPhien()[1]['ma_phien'];
        $this->assertSame(3, PhienInDon::soPhienHienTai());

        // Sửa ô cũ: Phiên 1, Ủ 50ml Shopee 10 -> 7
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '7', '1')
            ->assertDispatched('phien-in-don-updated');

        $phien1 = PhienInDon::lichSuPhien()[0];
        $this->assertSame(7, $phien1['theo_san_pham']['u50']['Shopee']);
        $this->assertSame(['u50' => 7], $phien1['dong_phieu'][$p1.'-SHOPEE']);
        $this->assertSame(7, $phien1['phieu'][$p1.'-SHOPEE']['so_sp']);
        $this->assertSame(11, $phien1['so_sp']);
        $this->assertSame(['san_pham' => 'u50', 'kenh' => 'Shopee', 'tu' => 10, 'thanh' => 7], array_intersect_key(
            $phien1['sua_tay'][0], array_flip(['san_pham', 'kenh', 'tu', 'thanh'])
        ));
        $this->assertSame(7, PhienInDon::theoSanPhamCaNgay()['u50']['tong']);
        $this->assertSame(7, QuanKho::tongPhienInDon($ngay)['u50']);
        $this->assertSame(7, collect(PhienInDon::bangThongKe()['dong'])->firstWhere('khoa', 'u50')['cap'][1]['shopee']);

        // Phiên 2 chưa có phiếu Shopee: gõ số vào ô Shopee thì tạo phiếu Shopee cho phiên đó (đối chiếu Salework thấy ngay).
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'x40', 'Shopee', '3', '2');
        $this->assertSame(['x40' => 3], PhienInDon::duLieuSkill()[$p2.'-SHOPEE']);
        $this->assertSame('Shopee', PhienInDon::thongTinPhieuSkill()[$p2.'-SHOPEE']['kenh']);
        $this->assertSame(3, PhienInDon::thongTinPhieuSkill()[$p2.'-SHOPEE']['so_sp']);

        // Xoá ô (để trống = 0): phiếu TikTok của Phiên 1 hết dòng thì bỏ luôn phiếu.
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'u30', 'TikTok', '', '1');
        $this->assertArrayNotHasKey($p1.'-TIKTOK', PhienInDon::duLieuSkill());
        $this->assertSame(0, PhienInDon::theoSanPhamCaNgay()['u30']['tong']);
        $this->assertArrayNotHasKey('u30', QuanKho::tongPhienInDon($ngay));

        // Ô của phiên đang mở vẫn là phần nhập tay; phiên chưa tới thì không sửa được.
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'g330', 'Shopee', '2', '3')
            ->call('capNhatSoLuong', 'g330', 'Shopee', '9', '5')
            ->assertNotified('Không sửa được Phiên 5');
        $this->assertSame(2, PhienInDon::theoSanPhamPhienHienTai()['g330']['Shopee']);
        $this->assertSame(2, PhienInDon::theoSanPhamCaNgay()['g330']['tong']);

        // Bot gửi phiên tiếp theo: các ô đã sửa vẫn giữ nguyên.
        $this->botNopPhien([['TikTok', 'g100', 1]]);
        $this->assertCount(3, PhienInDon::lichSuPhien());
        $this->assertSame(7, PhienInDon::lichSuPhien()[0]['theo_san_pham']['u50']['Shopee']);
        $this->assertSame(3, PhienInDon::lichSuPhien()[1]['theo_san_pham']['x40']['Shopee']);
    }

    public function test_chot_ngay_thi_bang_khoa_ca_o_phien_dang_mo_lan_o_phien_cu(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'u50', 'Shopee', '5');
        $this->botNopPhien([['TikTok', 'u30', 1]]);
        Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'u30', 'Shopee', '7');

        OpsReconciliation::query()->create([
            'business_date' => DoiChieuSalework::ngayHienTai(),
            'file_name' => 'salework.xlsx',
            'excel_slips' => [],
            'discrepancy_reasons' => [],
            'is_closed' => true,
            'closed_at' => now(),
            'closed_by' => 'Admin Test',
        ]);

        Livewire::test(PhienInDon::class)
            ->assertSee('Đã chốt ngày hôm nay')
            ->assertSee('Sang ngày mới hệ thống tự mở bảng trống')
            ->assertDontSee('Tạo bảng thống kê ngày mới');

        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSee('Đã chốt kiểm · chỉ xem')
            ->assertDontSeeHtml('<input')
            ->call('capNhatSoLuong', 'u50', 'Shopee', '99', '1')
            ->assertNotified('Ngày đã chốt, không thể chỉnh sửa số lượng')
            ->call('capNhatSoLuong', 'u30', 'Shopee', '99', '2');

        $this->assertSame(5, PhienInDon::lichSuPhien()[0]['theo_san_pham']['u50']['Shopee']);
        $this->assertSame(7, PhienInDon::theoSanPhamPhienHienTai()['u30']['Shopee']);
    }

    public function test_tu_dong_reset_ve_phien_1_khi_sang_ngay_moi_tren_lich(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00');

        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '4')
            ->call('capNhatSoLuong', 'x40', 'Shopee', '4');

        $this->botNopPhien();

        $this->assertSame(2, PhienInDon::soPhienHienTai());
        $this->assertCount(1, PhienInDon::lichSuPhien());

        // Bước sang ngày hôm sau (04/12) -> tự động mở ngày mới về Phiên 1
        Carbon::setTestNow('2026-12-04 08:00:00');

        $this->assertSame(1, PhienInDon::soPhienHienTai());
        $this->assertCount(0, PhienInDon::lichSuPhien());
    }

    public function test_khong_con_nhan_biet_thieu_qua_va_khong_con_bo_sung_qua_cho_phien(): void
    {
        // Nhập tay tổng cả phiên: hệ thống không tự suy đoán thiếu quà, không gắn cờ "Cần kiểm tra quà"
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '37')
            ->call('capNhatSoLuong', 'u30', 'TikTok', '31')
            ->call('capNhatSoLuong', 'g330', 'TikTok', '9')
            ->call('capNhatSoLuong', 'x40', 'TikTok', '10');

        $this->botNopPhien();

        Livewire::test(PhienInDon::class)->assertDontSee('Cần kiểm tra quà');

        $this->assertFalse(method_exists(PhienInDon::class, 'canhBaoQuaPhienHienTai'));
        $this->assertFalse(method_exists(PhienInDon::class, 'soPhienChoKiemQua'));
        $this->assertFalse(method_exists(PhienInDon::class, 'tinhCanhBaoQua'));
        $this->assertArrayNotHasKey('canh_bao', PhienInDon::lichSuPhien()[0]['kiem_tra_qua']);
        $this->assertSame('du_qua', PhienInDon::lichSuPhien()[0]['kiem_tra_qua']['trang_thai']);
    }

    public function test_bang_thong_ke_giong_sheet_co_du_cot_va_tong_cong_ca_cot_nhap_tay(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSee('THỐNG KÊ NGÀY '.now('Asia/Ho_Chi_Minh')->format('d/m'))
            ->assertSeeInOrder(['Gội Yoneya', 'Xả Yoneya', 'Kem ủ Yoneya', 'Dầu dưỡng Yoneya', 'Ủ 50ml', 'Ủ 30ml', 'Ủ 10ml', 'Xịt 120ml', 'Xịt 40ml', 'Gội FH 330ml', 'Xả FH 330ml', 'Gội FH 100ml', 'Xả FH 100ml', 'Mineoki'])
            ->assertSeeInOrder(['Shopee', 'Tiktok', 'Thiếu', 'Tiktok', 'NS', 'HT', 'HT TikTok'])
            ->call('capNhatSoLuong', 'u30', 'Shopee', '4')
            ->call('capNhatSoLuong', 'u30', 'TikTok', '3')
            ->call('capNhatCotPhu', 'u30', 'ns', '5')
            ->call('capNhatCotPhu', 'g100', 'ht', '1')
            ->call('capNhatCotPhu', 'g100', 'thieu', '2')
            // Mỗi ô có số hàng / số cột để kéo chuột chọn vùng và chép như Google Sheets: 6 cặp phiên + 5 cột nhập tay, TỔNG là cột 18.
            ->assertSeeHtml('<td class="ts-tong" data-r="5" data-c="18">12</td>')
            ->assertSeeHtml('<td class="ts-tong" data-r="11" data-c="18">3</td>')
            ->assertSeeHtml('data-c="18" @click="chonCot(18)"')
            // Ghi clipboard đúng lúc trình duyệt chép, không phụ thuộc ô chữ ẩn còn hay đã gỡ.
            ->assertSeeHtml('@copy.window="vaoClipboard($event)"')
            ->assertSeeHtml('<td class="ts-name" data-r="5" data-c="0">Ủ 30ml</td>')
            ->assertSee('Chép như Google Sheets');

        $dong = collect(PhienInDon::bangThongKe()['dong'])->keyBy('khoa');
        $this->assertSame(['thieu' => 0, 'tiktok' => 0, 'ns' => 5, 'ht' => 0, 'ht_tiktok' => 0], $dong['u30']['phu']);
        $this->assertSame(12, $dong['u30']['tong'], '4 + 3 + 5 NS, giống TỔNG = sum(B:Q) trong sheet');
        $this->assertSame(3, $dong['g100']['tong']);

        // Ô về 0 là xoá, không giữ số 0 trong dữ liệu
        PhienInDon::capNhatCotPhuThuCong('u30', 'ns', 0);
        $this->assertArrayNotHasKey('u30', PhienInDon::cotPhuNgay());
    }

    public function test_bang_thong_ke_them_cap_cot_khi_qua_6_phien_va_co_the_cuon_ngang(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatSoLuong', 'u50', 'Shopee', (string) $i);
            $this->botNopPhien();
        }

        $bang = PhienInDon::bangThongKe();
        $this->assertSame(7, $bang['phien_hien_tai']);
        $this->assertSame(7, $bang['so_cap'], 'Phiên thứ 7 cần cặp cột thứ 7');

        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSeeHtml('data-cot="p7-Shopee"')
            ->assertSeeHtml('class="ts-scroll"');
    }

    public function test_cot_nhap_tay_tinh_vao_xuat_kho_nhu_cot_tong_cua_sheet(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '10')
            ->call('capNhatCotPhu', 'u50', 'ht', '2')
            ->call('capNhatCotPhu', 'u50', 'ns', '1');

        // TỔNG = Shopee 10 + HT 2 + NS 1: một dòng XUẤT tự động 13 cho Ủ 50ml.
        $this->assertSame(13, QuanKho::tongPhienInDon(now('Asia/Ho_Chi_Minh')->toDateString())['u50']);
    }

    public function test_note_thieu_qua_chi_co_chu_thi_khong_tru_ton_va_khong_vao_thong_ke(): void
    {
        Livewire::test(PhienInDon::class)
            ->assertSee('Note thiếu quà')
            ->assertSee('Chưa có note thiếu quà nào hôm nay')
            ->set('ghiChuNoiDung', '')
            ->call('themGhiChu')
            ->assertHasErrors(['ghiChuNoiDung' => 'required'])
            ->set('ghiChuMa', '862829142656')
            ->set('ghiChuNoiDung', 'Đơn ngày 5/12 mua 3 Ủ 50ml, không hiện Gội + Xả 1')
            ->call('themGhiChu')
            ->assertHasNoErrors()
            ->assertSet('ghiChuMa', '')
            ->assertSet('ghiChuNoiDung', '')
            ->assertSee('862829142656')
            ->assertSee('không hiện Gội + Xả 1');

        $ds = PhienInDon::ghiChuThieuQua();
        $this->assertCount(1, $ds);
        $this->assertSame('862829142656', $ds[0]['ma']);
        $this->assertSame(1, $ds[0]['phien']);

        // Không chọn quà thì không đụng đến thống kê hay xuất kho: máy không đoán quà từ chữ
        $this->assertSame([], PhienInDon::cotPhuNgay());
        $this->assertSame(0, array_sum(array_column(PhienInDon::bangThongKe()['dong'], 'tong')));
        $this->assertSame([], QuanKho::tongPhienInDon(now('Asia/Ho_Chi_Minh')->toDateString()));

        Livewire::test(PhienInDon::class)
            ->call('xoaGhiChu', $ds[0]['id'])
            ->assertDontSee('862829142656');
        $this->assertSame([], PhienInDon::ghiChuThieuQua());
    }

    public function test_note_thieu_qua_gan_dung_phien_tu_nhan_tu_ma_van_don_hoac_chon_tay(): void
    {
        $guiPhien = function (array $maVanDon): void {
            $this->withToken('test-bot-secret-token')
                ->postJson('/api/v1/skill/sessions', [
                    'business_date' => now('Asia/Ho_Chi_Minh')->toDateString(),
                    'total_orders' => 1,
                    'lines' => [['channel' => 'TikTok', 'product_key' => 'u50', 'units' => 1]],
                    'tracking_codes' => $maVanDon,
                ])
                ->assertCreated();
        };
        $guiPhien([['code' => 'SPXVN001', 'carrier' => 'spx', 'channel' => 'Shopee', 'order_code' => 'DON-A1']]);
        $guiPhien([['code' => 'JT002', 'carrier' => 'jt', 'channel' => 'TikTok']]);
        $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/trackings', [
                'business_date' => now('Asia/Ho_Chi_Minh')->toDateString(),
                'tracking_codes' => [['code' => 'HT003', 'carrier' => 'hoa-toc', 'channel' => 'Shopee']],
            ])
            ->assertCreated();

        $this->assertSame([1 => 'Phiên 1', 2 => 'Phiên 2', 3 => 'Phiên 3 (đang mở)'], PhienInDon::luaChonPhienGhiChu());
        $this->assertSame(1, PhienInDon::phienTheoMa(' spxvn001 '));
        $this->assertSame(1, PhienInDon::phienTheoMa('don-a1'));
        $this->assertNull(PhienInDon::phienTheoMa('HT003'), 'mã hoả tốc gửi riêng không thuộc phiên nào');
        $this->assertNull(PhienInDon::phienTheoMa('KHONGCO'));

        // Mặc định: phiên bot vừa in xong gần nhất (Phiên 2), không phải phiên đang mở còn trống.
        $trang = Livewire::test(PhienInDon::class)
            ->assertSet('ghiChuPhien', 2)
            ->assertSee('Phiên 3 (đang mở)')
            // Quét mã vận đơn của Phiên 1 thì ô Phiên tự chọn Phiên 1.
            ->set('ghiChuMa', 'SPXVN001')
            ->assertSet('ghiChuPhien', 1)
            ->assertSet('ghiChuPhienTuNhan', true)
            ->assertSee('Tự nhận từ mã vận đơn')
            ->set('ghiChuNoiDung', 'Thiếu cốc tạo bọt')
            ->call('themGhiChu')
            ->assertHasNoErrors()
            ->assertSet('ghiChuPhien', 2)
            ->assertSet('ghiChuPhienTuNhan', false)
            // Mã không có trong phiên nào thì quay về mặc định.
            ->set('ghiChuMa', 'DON-A1')
            ->assertSet('ghiChuPhien', 1)
            ->set('ghiChuMa', 'KHONGCO')
            ->assertSet('ghiChuPhien', 2)
            ->assertSet('ghiChuPhienTuNhan', false)
            // Chọn tay phiên đang mở.
            ->set('ghiChuPhien', 3)
            ->set('ghiChuNoiDung', 'Thiếu lược')
            ->call('themGhiChu')
            ->assertHasNoErrors()
            // Phiên không có trong ngày thì báo lỗi, không ghi.
            ->set('ghiChuPhien', 9)
            ->set('ghiChuNoiDung', 'Sai phiên')
            ->call('themGhiChu')
            ->assertHasErrors(['ghiChuPhien']);

        $ds = PhienInDon::ghiChuThieuQua();
        $this->assertSame([1, 3], array_column($ds, 'phien'));
        $this->assertSame('SPXVN001', $ds[0]['ma']);

        // Đổi phiên ngay trong danh sách note.
        $trang->call('doiPhienGhiChu', $ds[1]['id'], '2')
            ->call('doiPhienGhiChu', $ds[0]['id'], '9');
        $this->assertSame([1, 2], array_column(PhienInDon::ghiChuThieuQua(), 'phien'));
        $this->assertSame('Thiếu lược', PhienInDon::ghiChuThieuQua()[1]['noi_dung']);
    }

    public function test_tong_san_pham_tat_ca_cac_phien_trong_ngay(): void
    {
        // Phiên 1: Ủ 50ml = 10 Shopee, Xịt 40ml = 10 Shopee
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '10')
            ->call('capNhatSoLuong', 'x40', 'Shopee', '10');
        $this->botNopPhien([['TikTok', 'g100', 1]]);

        // Phiên 2: Ủ 50ml = 7 TikTok, Xịt 40ml = 7 TikTok
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'TikTok', '7')
            ->call('capNhatSoLuong', 'x40', 'TikTok', '7');
        $this->botNopPhien([['TikTok', 'g100', 1]]);

        // Phiên 3 (đang mở): Ủ 50ml = 3 Shopee
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '3');

        $caNgay = PhienInDon::theoSanPhamCaNgay();
        $this->assertSame(13, $caNgay['u50']['Shopee']);
        $this->assertSame(7, $caNgay['u50']['TikTok']);
        $this->assertSame(20, $caNgay['u50']['tong']);
        $this->assertSame(17, $caNgay['x40']['tong']);

        $dong = collect(PhienInDon::bangThongKe()['dong'])->keyBy('khoa');
        $this->assertSame(20, $dong['u50']['tong']);
        $this->assertSame(17, $dong['x40']['tong']);
        $this->assertSame(2, $dong['g100']['tong']);
    }

    public function test_chon_ngay_cu_xem_lai_thong_ke_o_che_do_chi_xem(): void
    {
        $homNay = now();
        $homQua = $homNay->copy()->subDay();

        // Hôm qua: có 1 phiên với Ủ 50ml = 6 Shopee, Xịt 40ml = 4 TikTok.
        $this->travelTo($homQua->copy()->setTime(10, 0));
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '6')
            ->call('capNhatSoLuong', 'x40', 'TikTok', '4');
        $this->botNopPhien([['TikTok', 'g100', 1]], $homQua->toDateString());

        // Hôm nay: phiên đang mở có Ủ 50ml = 2 Shopee.
        $this->travelTo($homNay->copy()->setTime(9, 0));
        Livewire::test(PhienInDonThongKeNgay::class)
            ->call('capNhatSoLuong', 'u50', 'Shopee', '2');

        $ngayCu = $homQua->toDateString();
        $this->assertArrayHasKey($ngayCu, PhienInDon::danhSachNgayXem());
        $this->assertSame(6, PhienInDon::theoSanPhamCaNgay($ngayCu)['u50']['tong']);
        $this->assertSame(4, PhienInDon::theoSanPhamCaNgay($ngayCu)['x40']['tong']);
        $this->assertSame(2, PhienInDon::theoSanPhamCaNgay()['u50']['tong']);

        Livewire::test(PhienInDon::class)
            ->set('ngayXem', $ngayCu)
            ->assertSet('ngayXem', $ngayCu)
            ->assertSee('Phiên in đơn · '.$homQua->format('d/m'))
            ->assertSee('Chỉ xem')
            ->assertSee('THỐNG KÊ NGÀY '.$homQua->format('d/m'))
            ->assertSee('Ngày cũ · chỉ xem')
            // Chọn lại hôm nay thì quay về chế độ làm việc bình thường.
            ->set('ngayXem', '')
            ->assertSet('ngayXem', null)
            ->assertDontSee('Chỉ xem');

        // Bảng thống kê của ngày cũ: có số liệu hôm đó, không có ô nhập, gọi ghi số cũng không đổi gì.
        Livewire::test(PhienInDonThongKeNgay::class, ['ngay' => $ngayCu])
            ->assertSee('THỐNG KÊ NGÀY '.$homQua->format('d/m'))
            ->assertSee('Ngày cũ · chỉ xem')
            ->assertDontSeeHtml('<input')
            ->call('capNhatSoLuong', 'u50', 'Shopee', '99')
            ->call('capNhatCotPhu', 'u50', 'ns', '99');
        $this->assertSame(2, PhienInDon::theoSanPhamCaNgay()['u50']['tong']);
        $this->assertSame([], PhienInDon::cotPhuNgay());
        $this->assertSame(6, collect(PhienInDon::bangThongKe($ngayCu)['dong'])->firstWhere('khoa', 'u50')['cap'][1]['shopee']);

        // Ngày không có trong danh sách thì coi như hôm nay, không tạo bản ghi cho ngày đó.
        $ngayLa = $homNay->copy()->subDays(5)->toDateString();
        Livewire::test(PhienInDon::class)
            ->set('ngayXem', $ngayLa)
            ->assertSet('ngayXem', null)
            ->assertDontSee('Chỉ xem');
        $this->assertFalse(OpsPrintDayState::query()->where('business_date', $ngayLa)->exists());
    }

    private function cotThieu(string $sanPham): int
    {
        return PhienInDon::cotPhuNgay()[$sanPham]['thieu'] ?? 0;
    }

    public function test_note_co_chon_qua_thi_cong_vao_cot_thieu_va_tru_ton_xoa_note_thi_tru_lai(): void
    {
        $homNay = now('Asia/Ho_Chi_Minh')->toDateString();

        $trang = Livewire::test(PhienInDon::class)
            ->assertSee('Quà thiếu')
            ->assertSee('+ Gội + Xả 100ml')
            ->call('chonQua', 'goi-xa-100')
            ->call('chonQua', 'x100')
            ->assertSet('ghiChuQua', ['g100' => 1, 'x100' => 2])
            ->call('botQua', 'x100')
            ->assertSet('ghiChuQua', ['g100' => 1, 'x100' => 1])
            // Đã chọn quà thì không bắt buộc ghi chữ.
            ->call('themGhiChu')
            ->assertHasNoErrors()
            ->assertSet('ghiChuQua', [])
            ->assertDispatched('phien-in-don-updated');

        $note = PhienInDon::ghiChuThieuQua()[0];
        $this->assertSame(['g100' => 1, 'x100' => 1], $note['qua']);
        $this->assertSame('', $note['noi_dung']);
        $this->assertSame(1, $this->cotThieu('g100'));
        $this->assertSame(1, $this->cotThieu('x100'));
        $this->assertSame(1, QuanKho::tongPhienInDon($homNay)['x100']);
        $this->assertSame(1, DoiChieuSalework::theoSanPham()->get('x100')['ngoai_file']);

        $dong = collect(PhienInDon::bangThongKe()['dong'])->keyBy('khoa');
        $this->assertSame(1, $dong['x100']['phu']['thieu']);
        $this->assertSame(1, $dong['x100']['tu_note']);
        $this->assertSame(1, $dong['x100']['tong']);

        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertSeeHtml('title="Trong đó 1 từ note thiếu quà"');

        $trang->call('xoaGhiChu', $note['id']);
        $this->assertSame([], PhienInDon::cotPhuNgay());
        $this->assertSame([], QuanKho::tongPhienInDon($homNay));
    }

    public function test_cot_thieu_bang_so_go_tay_cong_so_tu_note_khong_cong_hai_lan(): void
    {
        $bang = Livewire::test(PhienInDonThongKeNgay::class)->call('capNhatCotPhu', 'x100', 'thieu', '3');
        PhienInDon::themGhiChuThieuQua(null, '', null, ['x100' => 2]);
        $this->assertSame(5, $this->cotThieu('x100'));

        // Gõ số vào ô là số muốn thấy trên ô: phần gõ tay = số đó trừ phần của note.
        $bang->call('capNhatCotPhu', 'x100', 'thieu', '6')->assertReturned(6);
        $this->assertSame(6, $this->cotThieu('x100'));
        $this->assertSame(4, OpsPrintDayState::query()->first()->sheet_extra_columns['x100']['thieu']);

        // Gõ lại đúng số đang hiện thì không đổi gì.
        $bang->call('capNhatCotPhu', 'x100', 'thieu', '6');
        $this->assertSame(6, $this->cotThieu('x100'));

        // Không xuống thấp hơn số của note, và máy báo lý do.
        $bang->call('capNhatCotPhu', 'x100', 'thieu', '')
            ->assertReturned(2)
            ->assertNotified('Ô này có 2 từ note thiếu quà');
        $this->assertSame(2, $this->cotThieu('x100'));
        $this->assertArrayNotHasKey('x100', OpsPrintDayState::query()->first()->sheet_extra_columns);

        // Cột khác không liên quan đến note.
        $bang->call('capNhatCotPhu', 'x100', 'ns', '1')->assertReturned(1);
        $this->assertSame(3, collect(PhienInDon::bangThongKe()['dong'])->firstWhere('khoa', 'x100')['tong']);
    }

    public function test_chon_qua_cho_note_cu_chi_co_chu_roi_bo_qua(): void
    {
        PhienInDon::themGhiChuThieuQua('SPXVN009', 'thiếu X100');
        $id = PhienInDon::ghiChuThieuQua()[0]['id'];

        $trang = Livewire::test(PhienInDon::class)
            ->assertSee('chưa cộng vào bảng')
            ->call('themQuaGhiChu', $id, 'x100')
            ->assertDispatched('phien-in-don-updated')
            ->assertDontSee('chưa cộng vào bảng')
            ->call('themQuaGhiChu', $id, 'x100')
            ->call('themQuaGhiChu', $id, 'u10');
        $this->assertSame(['x100' => 2, 'u10' => 1], PhienInDon::ghiChuThieuQua()[0]['qua']);
        $this->assertSame(2, $this->cotThieu('x100'));

        $trang->call('boQuaGhiChu', $id, 'x100')->call('boQuaGhiChu', $id, 'u10');
        $this->assertSame([], PhienInDon::cotPhuNgay());
        $this->assertArrayNotHasKey('qua', PhienInDon::ghiChuThieuQua()[0]);
        $this->assertSame('thiếu X100', PhienInDon::ghiChuThieuQua()[0]['noi_dung']);

        // Sản phẩm không có trong danh mục hay số sai thì bỏ, số quá lớn thì chặn ở 100.
        PhienInDon::themGhiChuThieuQua(null, 'thử', null, ['khong-co' => 5, 'x40' => -1, 'u30' => 'abc', 'g100' => 9999]);
        $this->assertSame(['g100' => 100], PhienInDon::ghiChuThieuQua()[1]['qua']);
    }

    public function test_ma_da_co_note_thi_nhac_de_khong_ghi_trung(): void
    {
        PhienInDon::themGhiChuThieuQua('SPXVN009', '', null, ['x100' => 1]);

        Livewire::test(PhienInDon::class)
            ->assertDontSee('Mã này đã có note')
            ->set('ghiChuMa', ' spxvn009 ')
            ->assertSee('Mã này đã có note')
            ->assertSee('Xả FH 100ml ×1')
            ->set('ghiChuMa', 'SPXVN010')
            ->assertDontSee('Mã này đã có note');
    }

    public function test_ngay_da_chot_thi_note_khong_con_doi_duoc_so_tren_bang(): void
    {
        PhienInDon::themGhiChuThieuQua(null, '', null, ['x100' => 1]);
        $id = PhienInDon::ghiChuThieuQua()[0]['id'];

        OpsReconciliation::query()->create([
            'business_date' => DoiChieuSalework::ngayHienTai(),
            'file_name' => 'salework.xlsx',
            'excel_slips' => [],
            'discrepancy_reasons' => [],
            'is_closed' => true,
            'closed_at' => now(),
            'closed_by' => 'Admin Test',
        ]);

        Livewire::test(PhienInDon::class)
            ->assertSee('Ngày đã chốt: note chỉ ghi chữ')
            ->assertDontSee('+ Gội + Xả 100ml')
            ->call('themQuaGhiChu', $id, 'x100')
            ->call('boQuaGhiChu', $id, 'x100')
            ->call('xoaGhiChu', $id)
            // Note chỉ có chữ vẫn ghi được, quà gửi kèm bị bỏ.
            ->call('chonQua', 'x100')
            ->set('ghiChuNoiDung', 'khách nhắn sau khi chốt')
            ->call('themGhiChu')
            ->assertHasNoErrors();

        $ds = PhienInDon::ghiChuThieuQua();
        $this->assertCount(2, $ds);
        $this->assertSame(['x100' => 1], $ds[0]['qua']);
        $this->assertArrayNotHasKey('qua', $ds[1]);
        $this->assertSame(1, $this->cotThieu('x100'));
    }

    public function test_hien_badge_hoa_toc_o_dau_bang_khi_cot_ht_co_so(): void
    {
        Livewire::test(PhienInDonThongKeNgay::class)
            ->assertDontSee('Hỏa tốc (HT):')
            ->call('capNhatCotPhu', 'gy', 'ht', '4')
            ->call('capNhatCotPhu', 'xy', 'ht', '2')
            ->assertSee('Hỏa tốc (HT): 6 SP');
    }
}
