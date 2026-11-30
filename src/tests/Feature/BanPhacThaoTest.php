<?php

namespace Tests\Feature;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\DuyetDieuChinh;
use App\Filament\Pages\PhienInDon;
use App\Filament\Pages\SoKho;
use App\Filament\Pages\VanDon;
use App\Support\DeXuatMau;
use App\Support\VaiTro;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Kiểm nhanh bản phác thảo: mọi màn mở được, đúng quyền, và luồng đề xuất → duyệt chạy thông. */
class BanPhacThaoTest extends TestCase
{
    private const CHUNG = ['', '/phien-in-don', '/van-don', '/doi-chieu-salework', '/hang-hoan', '/so-kho', '/dem-kho'];

    private const CHI_ADMIN = ['/bang-chenh', '/duyet-dieu-chinh', '/san-pham', '/tai-khoan', '/lich-su', '/bao-cao-thang'];

    public static function trang(): array
    {
        $out = [];
        foreach (self::CHUNG as $t) {
            $out["chung {$t}"] = [$t, 200];
        }
        foreach (self::CHI_ADMIN as $t) {
            $out["chỉ admin {$t}"] = [$t, 403];
        }

        return $out;
    }

    #[DataProvider('trang')]
    public function test_quyen_theo_vai_tro(string $duongDan, int $maCuaNhanVien): void
    {
        $this->withSession(['vai_tro' => VaiTro::ADMIN])->get("/admin{$duongDan}")->assertOk();
        $this->withSession(['vai_tro' => VaiTro::NHAN_VIEN])->get("/admin{$duongDan}")->assertStatus($maCuaNhanVien);
    }

    public function test_nhan_vien_de_xuat_admin_duyet_so_kho_cap_nhat(): void
    {
        session(['vai_tro' => VaiTro::NHAN_VIEN]);
        Livewire::test(SoKho::class)
            ->callAction('deXuatDieuChinh', ['san_pham' => 'u30', 'khu' => 'A', 'chieu' => 'giam', 'so_luong' => 1, 'ly_do' => 'Thử luồng đề xuất'])
            ->assertHasNoActionErrors()
            ->assertSee('Thử luồng đề xuất');

        $moi = DeXuatMau::tatCa()->last();
        $this->assertSame([-1, 'NV Kho 1', DeXuatMau::CHO_DUYET], [$moi['so_luong'], $moi['nguoi'], $moi['trang_thai']]);

        session(['vai_tro' => VaiTro::ADMIN]);
        Livewire::test(DuyetDieuChinh::class)
            ->assertSee('Thử luồng đề xuất')
            ->callTableAction('duyet', $moi['id'])
            ->assertHasNoTableActionErrors();

        $this->assertSame(DeXuatMau::DA_DUYET, DeXuatMau::tatCa()[$moi['id']]['trang_thai']);
        $this->assertTrue(DeXuatMau::tatCa()->contains('ma', $moi['ma']));
        Livewire::test(SoKho::class)->assertSee('Thử luồng đề xuất');
    }

    public function test_nhan_vien_khong_thay_muc_chenh_cua_dot_kiem_trong_so_kho(): void
    {
        session(['vai_tro' => VaiTro::NHAN_VIEN]);
        Livewire::test(SoKho::class)->assertDontSee('Đếm thiếu 1 so với sổ')->assertDontSee('Đếm dư 2 so với sổ');

        session(['vai_tro' => VaiTro::ADMIN]);
        Livewire::test(SoKho::class)->assertSee('Đếm thiếu 1 so với sổ');
    }

    public function test_doi_chieu_chua_co_file_thi_khong_so_va_khong_chot_duoc(): void
    {
        session(['vai_tro' => VaiTro::ADMIN]);

        Livewire::test(DoiChieuSalework::class)
            ->assertSee('Chưa có file để so')
            ->assertSee('Chờ file Excel')
            ->assertDontSee('Sản phẩm bị chênh')
            ->assertActionDisabled('chotNgay')
            ->call('soSanh')
            ->assertHasErrors(['data.file']);

        $this->assertNull(DoiChieuSalework::daNap());
    }

    public function test_doi_chieu_file_co_lech_phai_ghi_du_ly_do_moi_chot(): void
    {
        session(['vai_tro' => VaiTro::ADMIN]);

        $man = $this->napFile('lech')
            ->assertSee('Sản phẩm bị chênh')
            ->assertDontSee('Chưa có file để so');

        $this->assertSame([
            'EX180465447' => DoiChieuSalework::LECH_SO_LUONG,
            'EX116042921' => DoiChieuSalework::KHONG_CO_TRONG_EXCEL,
            'EX162421284' => DoiChieuSalework::KHOP,
            'EXMINHHOA01' => DoiChieuSalework::SKILL_THIEU,
        ], DoiChieuSalework::phieu()->map(fn (array $r): string => $r['ket_qua'])->all());

        $man->callAction('chotNgay')->assertNotified('Chưa chốt được: còn 3 phiếu không khớp chưa có lý do');

        foreach (['EX180465447', 'EX116042921', 'EXMINHHOA01'] as $ma) {
            $man->callTableAction('ghiLyDo', $ma, ['loai' => 'Khác'])->assertHasNoTableActionErrors();
        }

        $man->callAction('chotNgay')->assertNotified('Đã chốt ngày 27/11 (bản mẫu)')->assertSee('Ngày 27/11 đã chốt');
        $this->assertTrue(DoiChieuSalework::daChot());
    }

    public function test_doi_chieu_file_khop_het_thi_chot_duoc_ngay(): void
    {
        session(['vai_tro' => VaiTro::ADMIN]);

        $man = $this->napFile('khop');
        $this->assertSame(0, DoiChieuSalework::soPhieuChuaXuLy());
        $this->assertSame(122, DoiChieuSalework::theoSanPham()->sum('excel'));
        $this->assertSame(0, DoiChieuSalework::theoSanPham()->sum('chenh'));

        $man->assertDontSee('Sản phẩm bị chênh');
        $man->callAction('chotNgay')->assertNotified('Đã chốt ngày 27/11 (bản mẫu)');
    }

    public function test_doi_chieu_so_kho_chi_co_so_sau_khi_xac_nhan_phieu_xuat(): void
    {
        session(['vai_tro' => VaiTro::NHAN_VIEN]);
        $this->napFile('khop');
        $this->assertSame(['Chưa xác nhận'], DoiChieuSalework::theoSanPham()->pluck('so_kho')->unique()->values()->all());

        Livewire::test(PhienInDon::class)
            ->assertSee('2711-P1')
            ->callAction('xacNhan')
            ->assertHasNoActionErrors();

        $this->assertSame(122, DoiChieuSalework::theoSanPham()->sum(fn (array $r): int => (int) $r['so_kho']));
        Livewire::test(DoiChieuSalework::class)->assertActionHidden('chotNgay');
    }

    public function test_ma_hoa_toc_va_ngoai_san_khai_tay_hien_o_van_don(): void
    {
        session(['vai_tro' => VaiTro::NHAN_VIEN]);
        $dong = fn (string $lyDo, ?string $ma): array => ['san_pham' => 'u30', 'so_luong' => 1, 'ly_do' => $lyDo, 'ma_van_don' => $ma];

        Livewire::test(PhienInDon::class)
            ->callAction('xacNhan', ['ngoai_file' => [
                $dong('Đơn hỏa tốc', ' hoatoc01 '),
                $dong('Đơn hỏa tốc', 'HOATOC01'),
                $dong('Đơn ngoài sàn', 'NGOAISAN01'),
                $dong('Đơn ngoài sàn', null),
                $dong('Quà không hiện', 'SPXVN0000001M'),
                $dong('Bù hàng', 'BUHANG01'),
            ]])
            ->assertHasNoActionErrors();

        $ds = collect(VanDon::danhSach());
        $this->assertCount(96, $ds);
        $this->assertSame(['HOATOC01'], $ds->where('don_vi', 'Giao hàng nhanh · Hoả tốc')->pluck('ma')->all());
        $this->assertSame(['NGOAISAN01'], $ds->where('don_vi', 'Đơn ngoài sàn')->pluck('ma')->all());
        $this->assertSame('SHOPEE EX', $ds['SPXVN0000001M']['don_vi']);
        $this->assertSame(['HOATOC01'], VanDon::phanTich('hoatoc01')['trung']);

        Livewire::test(VanDon::class)->set('donVi', 'hoa-toc')->assertSee('HOATOC01')->assertDontSee('NGOAISAN01');
        Livewire::test(VanDon::class)->set('donVi', 'ngoai-san')->assertSee('NGOAISAN01')->assertDontSee('HOATOC01');

        Livewire::test(PhienInDon::class)->callAction('lamLai');
        $this->assertCount(94, VanDon::danhSach());
        Livewire::test(VanDon::class)->set('donVi', 'hoa-toc')->assertSee('Chưa có mã vận đơn nào')->assertSee('Hàng ngoài file');
    }

    public function test_ma_khai_tay_sai_thi_khong_cho_xac_nhan(): void
    {
        session(['vai_tro' => VaiTro::NHAN_VIEN]);
        $dong = fn (string $lyDo, string $ma): array => ['san_pham' => 'u30', 'so_luong' => 1, 'ly_do' => $lyDo, 'ma_van_don' => $ma];
        $truongHop = [
            'trùng mã của phiên' => [$dong('Đơn hỏa tốc', 'spxvn0000001m')],
            'hai mã một ô' => [$dong('Đơn ngoài sàn', 'AA01, AA02')],
            'vừa hoả tốc vừa ngoài sàn' => [$dong('Đơn hỏa tốc', 'AA01'), $dong('Đơn ngoài sàn', 'aa01')],
        ];

        foreach ($truongHop as $ten => $cacDong) {
            Livewire::test(PhienInDon::class)->callAction('xacNhan', ['ngoai_file' => $cacDong])->assertHasActionErrors();
            $this->assertNull(PhienInDon::phieuXuat(), $ten);
        }
    }

    private function napFile(string $kichBan): Testable
    {
        $file = UploadedFile::fake()->create('xuat_nhap.xlsx', 10, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        return Livewire::test(DoiChieuSalework::class)
            ->fillForm(['ngay' => '27/11', 'file' => $file, 'kich_ban' => $kichBan])
            ->call('soSanh')
            ->assertHasNoFormErrors();
    }

    public function test_khong_tu_duyet_de_xuat_cua_minh(): void
    {
        session(['vai_tro' => VaiTro::ADMIN]);
        Livewire::test(DuyetDieuChinh::class)->assertTableActionDisabled('duyet', 3);
    }
}
