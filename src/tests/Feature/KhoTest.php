<?php

namespace Tests\Feature;

use App\Models\OpsWarehouseState;
use App\Support\Kho\DanhMuc;
use App\Support\Kho\DeXuat;
use App\Support\Kho\DoiChieuNgay;
use App\Support\Kho\HoanHang;
use App\Support\Kho\KhoTam;
use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\NguoiDung;
use App\Support\Kho\PhienIn;
use App\Support\Kho\SoCai;
use App\Support\Kho\VanDonKho;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Kiểm lớp dữ liệu chung app/Support/Kho: các điều bắt buộc trong SPEC.md (mục "Invariants"). */
class KhoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->startSession();
        KhoTam::lamLai();
        NguoiDung::chuyen('nvkho1');
    }

    private function phien(string $ma): array
    {
        return array_values(array_filter(SoCai::tho(), fn (array $d): bool => ($d['ref']['loai'] ?? null) === 'phien' && $d['ref']['id'] === $ma));
    }

    public function test_xac_nhan_phien_1_ghi_dung_122_san_pham_va_khong_xac_nhan_hai_lan(): void
    {
        $truoc = SoCai::tonTatCa();
        PhienIn::xacNhan('2711-P1');

        $dong = $this->phien('2711-P1');
        $this->assertSame(-122, array_sum(array_column($dong, 'so_luong')));
        $this->assertSame([SoCai::XUAT_DON], array_unique(array_column($dong, 'loai')));
        $this->assertSame($truoc['u50'] - 37, SoCai::ton('u50'));

        $this->expectException(LoiNghiepVu::class);
        PhienIn::xacNhan('2711-P1');
    }

    public function test_ngay_da_chot_tu_choi_moi_ghi_cho_ca_hai_vai(): void
    {
        $this->assertTrue(DoiChieuNgay::daKhoa('2026-11-26'));
        $dong = ['loai' => SoCai::QUA, 'sp' => 'u50', 'so_luong' => 1, 'tu_khu' => 'A', 'ly_do' => 'Thử', 'ngay' => '2026-11-26'];

        try {
            SoCai::ghi($dong);
            $this->fail('Nhân viên ghi được vào ngày đã chốt.');
        } catch (LoiNghiepVu) {
        }

        NguoiDung::chuyen('admin');

        try {
            SoCai::ghi($dong);
            $this->fail('Admin ghi được mà không có lý do.');
        } catch (LoiNghiepVu) {
        }

        $id = SoCai::ghi($dong, 'Bổ sung quà sót')['dong'][0];
        $this->assertTrue(SoCai::tim($id)['ghi_sau_chot']);

        NguoiDung::chuyen('nvkho1');
        $this->expectException(LoiNghiepVu::class);
        PhienIn::themBoSung('2611-P2', [['sp' => 'u50', 'so_luong' => 1, 'ly_do' => 'qua']]);
    }

    public function test_nhan_vien_khong_chot_va_khong_mo_khoa_ngay(): void
    {
        $this->expectException(LoiNghiepVu::class);
        DoiChieuNgay::moKhoa('2026-11-26', 'Thử mở');
    }

    public function test_ma_dan_vao_duoc_luu_lai(): void
    {
        $truoc = count(VanDonKho::tatCaTho());
        $kq = VanDonKho::luuMaDan("SPXVN0000201M\n8620000000201M", '2711-P1');

        $this->assertCount(2, $kq['da_luu']);
        $this->assertSame($truoc + 2, count(VanDonKho::tatCaTho()));
        $this->assertSame(VanDonKho::DA_IN, VanDonKho::tho('SPXVN0000201M')['trang_thai']);
        $this->assertSame(['SPXVN0000201M'], VanDonKho::luuMaDan('SPXVN0000201M SPXVN0000202M', '2711-P1')['trung']);
    }

    public function test_duyet_doi_ton_hien_tai(): void
    {
        $truoc = SoCai::ton('u50');

        NguoiDung::chuyen('admin2');
        DeXuat::duyet(1);

        $this->assertSame($truoc - 1, SoCai::ton('u50'));
    }

    public function test_khong_tu_duyet_de_xuat_cua_chinh_minh(): void
    {
        NguoiDung::chuyen('admin');
        $this->expectException(LoiNghiepVu::class);
        DeXuat::duyet(3);
    }

    public function test_nhan_vien_khong_thay_de_xuat_dang_cho_cua_nguoi_khac(): void
    {
        $thay = DeXuat::nhinThayDuoc('nvkho1')->pluck('id')->all();
        $this->assertContains(1, $thay);
        $this->assertNotContains(2, $thay);
        $this->assertNotContains(3, $thay);
        $this->assertNotContains(4, $thay);
    }

    public function test_doi_ten_san_pham_hien_o_noi_khac(): void
    {
        NguoiDung::chuyen('admin');
        DanhMuc::sua('u50', ['ten' => 'Ủ 50ml mới'], 'Thử đổi tên');

        $this->assertSame('Ủ 50ml mới', DanhMuc::ten('u50'));
        $this->assertStringContainsString('Ủ 50ml mới', json_encode(SoCai::loc(['sp' => 'u50'])->first(), JSON_UNESCAPED_UNICODE));
    }

    public function test_kiem_hang_hoan_chi_cong_kho_so_chai_dat(): void
    {
        $truoc = SoCai::ton('u50');
        $kq = HoanHang::kiem(['K0015'], [['sp' => 'u50', 'dat' => 1, 'be' => 1], ['sp' => 'oil', 'dat' => 0, 'thieu' => 1]]);

        $this->assertSame(1, $kq['cong_kho']);
        $this->assertSame(2, $kq['khong_cong']);
        $this->assertSame($truoc + 1, SoCai::ton('u50'));
        $this->assertCount(1, $kq['dong_so']);
        $this->assertCount(1, $kq['ho_so']);
        $this->assertSame(VanDonKho::DA_KIEM, VanDonKho::tho(HoanHang::timKien('K0015')['ma'])['trang_thai']);
    }

    public function test_bao_cao_ky_cuoi_bang_ton_hien_tai(): void
    {
        $ky = SoCai::baoCaoKy('2026-11-01', '2026-11-27');

        foreach (SoCai::tonTatCa() as $sp => $ton) {
            $this->assertSame($ton, $ky[$sp]['cuoi'], $sp);
            $this->assertGreaterThanOrEqual(0, $ky[$sp]['dau'], "Tồn đầu tháng âm: {$sp}");
        }
    }

    /** Kho có thể nằm ở bảng ops_warehouse_states (khi đã migrate) hoặc ở session (khi chưa): kiểm cả hai. */
    public function test_kho_luu_khong_co_doi_tuong_php(): void
    {
        PhienIn::xacNhan('2711-P1');
        HoanHang::kiem(['K0015'], [['sp' => 'u50', 'dat' => 1]]);
        VanDonKho::luuMaDan('SPXVN0000201M', '2711-P1');

        $kho = Schema::hasTable('ops_warehouse_states')
            ? OpsWarehouseState::query()->find(KhoTam::KHOA)?->payload
            : session(KhoTam::KHOA);

        $this->assertIsArray($kho);
        array_walk_recursive($kho, fn (mixed $v) => $this->assertFalse(is_object($v)));
        $this->assertSame($kho, json_decode(json_encode($kho), true));
    }
}
