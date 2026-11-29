<?php

namespace Tests\Feature;

use App\Support\DuLieuMau;
use App\Support\Kho\DanhMuc;
use App\Support\Kho\DeXuat;
use App\Support\Kho\DoiChieuNgay;
use App\Support\Kho\DotKiem;
use App\Support\Kho\HoanHang;
use App\Support\Kho\KhoTam;
use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\NguoiDung;
use App\Support\Kho\PhienIn;
use App\Support\Kho\SoCai;
use App\Support\Kho\VanDonKho;
use Tests\TestCase;

/** Kiểm lớp dữ liệu chung app/Support/Kho: các điều bắt buộc trong SPEC.md (mục "Invariants"). */
class KhoTest extends TestCase
{
    private const DOT = 'DK-2511';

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

    public function test_nop_so_dem_doi_bang_chenh_va_dem_mu(): void
    {
        NguoiDung::chuyen('admin');
        $this->assertSame(-1, DotKiem::bangChenh(self::DOT)['u50']['chenh']);

        // nvkho1 đã nộp khu A: nộp lại, u50 thêm 1.
        NguoiDung::chuyen('nvkho1');
        $man = DotKiem::manHinhDem(self::DOT);
        $so = $man['khu']['A']['nop']['so_dem'];
        $so['u50'] = ['thung' => '', 'le' => (string) ($so['u50']['tong'] + 1)];
        $soDem = array_map(fn (array $s): array => ['thung' => $s['thung'], 'le' => $s['le']], $so);
        DotKiem::nopKhu(self::DOT, 'A', '17:11', $soDem, $man['khu']['A']['nop']['combo']);

        NguoiDung::chuyen('admin');
        $this->assertSame(0, DotKiem::bangChenh(self::DOT)['u50']['chenh']);

        // Màn đếm không bao giờ chứa tồn sổ hay số của người khác.
        NguoiDung::chuyen('nvkho2');
        $json = json_encode(DotKiem::manHinhDem(self::DOT));
        $this->assertStringNotContainsString('ton_so', $json);
        $this->assertStringNotContainsString('chenh', $json);
        $this->assertNull(DotKiem::manHinhDem(self::DOT)['khu']['A']['nop']['so_dem']);
    }

    public function test_yeu_cau_dem_lai_hien_cho_nguoi_duoc_giao_va_doi_dong_chenh(): void
    {
        NguoiDung::chuyen('admin');
        $id = DotKiem::yeuCauDemLai(self::DOT, 'u50', ['A'], 'nvkho1')[0];
        $this->assertSame('dang_dem_lai', DotKiem::bangChenh(self::DOT)['u50']['trang_thai']);

        NguoiDung::chuyen('nvkho2');
        $this->assertCount(0, DotKiem::demLaiCuaToi());

        NguoiDung::chuyen('nvkho1');
        $this->assertCount(1, DotKiem::demLaiCuaToi());
        DotKiem::nopDemLai(self::DOT, $id, '', '62', '17:40');

        NguoiDung::chuyen('admin');
        $this->assertSame(0, DotKiem::bangChenh(self::DOT)['u50']['chenh']);
    }

    public function test_duyet_doi_ton_hien_tai_nhung_khong_doi_ton_so_da_chup(): void
    {
        $snapshot = DotKiem::tim(self::DOT)['ton_so'];
        $truoc = SoCai::ton('u50');

        NguoiDung::chuyen('admin2');
        DeXuat::duyet(1);

        $this->assertSame($truoc - 1, SoCai::ton('u50'));
        $this->assertSame($snapshot, DotKiem::tim(self::DOT)['ton_so']);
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
        $this->assertSame('Ủ 50ml mới', DotKiem::bangChenh(self::DOT)['u50']['ten_sp']);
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

    public function test_khong_co_doi_tuong_php_trong_session(): void
    {
        PhienIn::xacNhan('2711-P1');
        HoanHang::kiem(['K0015'], [['sp' => 'u50', 'dat' => 1]]);
        VanDonKho::luuMaDan('SPXVN0000201M', '2711-P1');

        $this->assertNotNull(KhoTam::tatCa());
        $dongCuoi = session(KhoTam::KHOA);
        array_walk_recursive($dongCuoi, fn (mixed $v) => $this->assertFalse(is_object($v)));
        $this->assertSame($dongCuoi, json_decode(json_encode($dongCuoi), true));
    }

    public function test_chuyen_khu_khi_dem_ghi_hai_dau_va_bu_dung_cho_khu_da_dem_truoc(): void
    {
        NguoiDung::chuyen('admin');
        $truoc = DotKiem::bangChenh(self::DOT)['x40']['chenh'];

        // 10 chai Xịt 40ml từ khu D sang khu A lúc 16:50: D đã đếm lúc 16:40 (còn tính), A đếm lúc 17:11 (đã tính).
        NguoiDung::chuyen('nvkho2');
        $id = DotKiem::ghiRaVao(self::DOT, 'D', 'x40', -10, '16:50', null, 'A');

        $luot = DotKiem::luotRaVao(self::DOT);
        $this->assertCount(1, $luot);
        $this->assertSame(['D', 'A', 10, true], [$luot[0]['tu'], $luot[0]['den'], $luot[0]['so'], $luot[0]['hai_dau']]);
        $this->assertCount(2, DotKiem::raVao(self::DOT));

        NguoiDung::chuyen('admin');
        $this->assertSame($truoc - 10, DotKiem::bangChenh(self::DOT)['x40']['chenh']);

        // Bỏ một lượt thì bỏ cả hai đầu.
        NguoiDung::chuyen('nvkho2');
        DotKiem::boRaVao(self::DOT, $id);
        $this->assertCount(0, DotKiem::raVao(self::DOT));
    }

    public function test_hang_ra_khoi_kho_can_ly_do_va_chi_co_mot_dau(): void
    {
        $this->expectException(LoiNghiepVu::class);

        try {
            DotKiem::ghiRaVao(self::DOT, 'A', 'u50', -2, '17:20');
        } finally {
            DotKiem::ghiRaVao(self::DOT, 'A', 'u50', -2, '17:20', null, null, 'Quà, mẫu, KOC');
            $this->assertCount(1, DotKiem::raVao(self::DOT));
            $this->assertNull(DotKiem::luotRaVao(self::DOT)[0]['den']);
        }
    }

    public function test_chuyen_khu_sai_bi_tu_choi(): void
    {
        foreach ([['A', 'u30', 'A'], ['A', 'u30', 'B'], ['A', 'u30', 'Z']] as [$khu, $sp, $kia]) {
            try {
                DotKiem::ghiRaVao(self::DOT, $khu, $sp, -1, '17:20', null, $kia);
                $this->fail("Chuyển {$khu} → {$kia} lẽ ra bị từ chối.");
            } catch (LoiNghiepVu) {
            }
        }

        $this->assertCount(0, DotKiem::raVao(self::DOT));
    }

    /** Nộp nốt khu E, F bằng số trên phiếu giấy 25/11. */
    private function nopKhuEvaF(): void
    {
        $kiem = DuLieuMau::kiem2511();

        foreach (['E' => 'nvkho1', 'F' => 'nvkho2'] as $khu => $nguoi) {
            NguoiDung::chuyen($nguoi);
            $so = [];

            foreach (DotKiem::tim(self::DOT)['khu'][$khu] as $sp) {
                $so[$sp] = ['thung' => '', 'le' => (string) $kiem[$sp]['khu'][$khu]];
            }

            DotKiem::nopKhu(self::DOT, $khu, '17:00', $so);
        }
    }

    public function test_nop_not_khu_e_va_f_thi_so_thuc_dem_trung_phieu_giay(): void
    {
        NguoiDung::chuyen('admin');
        $truoc = DotKiem::bangChenh(self::DOT);
        $this->assertNull($truoc['u30']['chenh']);
        $this->assertSame('dang_dem', $truoc['u30']['trang_thai']);

        $this->nopKhuEvaF();

        NguoiDung::chuyen('admin');

        foreach (DuLieuMau::kiem2511() as $sp => $r) {
            $b = DotKiem::bangChenh(self::DOT)[$sp];
            $this->assertSame($r['thuc_dem'], $b['thuc_dem'], $sp);
            $this->assertSame($r['chenh'], $b['chenh'], $sp);
        }
    }

    public function test_hai_viec_con_vuong_cua_dot_kiem_25_11(): void
    {
        $dk = DotKiem::dieuKienChot(self::DOT);
        $this->assertFalse($dk['khu']['dat']);
        $this->assertFalse($dk['phieu']['dat']);
        $this->assertFalse($dk['chuyen']['dat']);

        $this->nopKhuEvaF();
        $snapshot = DotKiem::tim(self::DOT)['ton_so'];
        NguoiDung::chuyen('nvkho1');
        $nhom = SoCai::chuyenThieuDau()[0]['nhom'];
        SoCai::ghiDauConLai($nhom, null);
        PhienIn::huyPhieuNhap('PN001', 'Không dùng nữa');

        $this->assertSame($snapshot, DotKiem::tim(self::DOT)['ton_so']);
        NguoiDung::chuyen('admin');
        DotKiem::chot(self::DOT);
        $this->assertSame(DotKiem::DA_CHOT, DotKiem::tim(self::DOT)['trang_thai']);
    }
}
