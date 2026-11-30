"""Tự kiểm tra dữ liệu kịch bản: chạy được không cần web, bắt lỗi số liệu trước khi đem đi test giao diện."""
import json
import re

import pytest
from openpyxl import load_workbook

from scenario import day, fixtures

ORDER_FORMAT = {
    "SHOPEE EX": re.compile(r"^SPXVN\d{7}M$"),
    "J&T": re.compile(r"^8[56]\d{11}M$"),
    "BEST": re.compile(r"^TTVN\d{8}M$"),
}


def test_moi_sp_trong_phieu_co_ma_salework():
    for ph in day.PHIEN:
        for p in ph.phieu:
            for sp in p.dong:
                assert day.ma_salework(sp)


def test_so_ma_van_don_bang_so_don_theo_kenh():
    for ph in day.PHIEN:
        ma = day.ma_van_don(ph)
        for kenh in ("Shopee", "TikTok"):
            assert len(ma[kenh]) == ph.so_don(kenh), (ph.ma, kenh)


def test_ma_van_don_dung_dinh_dang_va_khong_trung():
    thay = set()
    for ph in day.PHIEN:
        for kenh, ds in day.ma_van_don(ph).items():
            for ma, hang in ds:
                assert ORDER_FORMAT[day.DON_VI[hang]].match(ma), ma
                assert ma not in thay, ma
                thay.add(ma)
    for m in (day.tien_to_ma("jt", 3), day.tien_to_ma("spx", 2), day.tien_to_ma("best", 1)):
        assert m in thay, f"mã hàng hoàn {m} phải là mã đã in trong ngày"


def test_so_lieu_p1_p2():
    p1 = day.mong_doi_thong_ke(day.P1)
    assert (p1["so_phieu"], p1["so_don"]["tong"], p1["so_ma"]) == (4, 76, 76)
    assert p1["so_don"] == {"Shopee": 23, "TikTok": 53, "tong": 76}
    p2 = day.mong_doi_thong_ke(day.P2)
    assert (p2["so_phieu"], p2["so_don"]["tong"], p2["so_ma"]) == (2, 28, 28)


def test_goi_skill_dung_khuon():
    goi = fixtures.goi_skill_theo_thu_tu()
    assert [(g["ma_phien"], g["kenh"]) for g in goi] == [
        ("3011-P1", "Shopee"), ("3011-P1", "TikTok"), ("3011-P2", "Shopee"), ("3011-P2", "TikTok"),
    ]
    assert re.fullmatch(r"\d{4}-P[1-9]\d?", goi[0]["ma_phien"])
    assert goi[0]["ma_phien"][:4] == day.NGAY[8:10] + day.NGAY[5:7]
    for g in goi:
        json.dumps(g, ensure_ascii=False)
        assert g["phieu"] and g["van_don"]
        for p in g["phieu"]:
            assert re.fullmatch(r"[A-Z0-9]{4,20}", p["ma"])


def test_hang_hoan_tro_vao_ma_da_in():
    da_in = {m for ph in day.PHIEN for ds in day.ma_van_don(ph).values() for m, _ in ds}
    for k in day.HANG_HOAN:
        assert day.tien_to_ma(k["hang"], k["so"]) in da_in


def test_ton_cuoi_ngay_khong_am_va_chuyen_khu_khong_doi_tong():
    ton = day.ton_so_cuoi_ngay()
    assert all(v >= 0 for v in ton.values())
    tong_khu = {}
    for khu, d in day.thuc_dem_theo_khu().items():
        for sp, so in d.items():
            assert so >= 0, (khu, sp)
            tong_khu[sp] = tong_khu.get(sp, 0) + so
    for sp, so in ton.items():
        assert tong_khu[sp] == so + day.chenh_mong_doi().get(sp, 0), sp


def test_so_dem_chi_o_khu_co_trong_phieu():
    for khu, d in day.thuc_dem_theo_khu().items():
        for sp in d:
            assert sp in day.KHU[khu], (khu, sp)


def test_excel_khop_bang_skill_va_lech_co_ba_loai(tmp_path):
    khop = fixtures.ghi_excel_salework(tmp_path / "k.xlsx", "khop")
    lech = fixtures.ghi_excel_salework(tmp_path / "l.xlsx", "lech")

    def doc(p):
        ws = load_workbook(p).active
        rows = list(ws.iter_rows(values_only=True))
        assert list(rows[0]) == fixtures.COT_SALEWORK
        ra = {}
        for r in rows[1:]:
            ma, loai, tt, sp, so = r[0], r[1], r[2], r[3], r[4]
            if loai == day.LOAI_BAN and tt == day.TRANG_THAI_XONG:
                ra.setdefault(ma, {})[sp] = so
        return ra

    skill = {p.ma: {day.ma_salework(s): n for s, n in p.dong.items()} for ph in day.PHIEN for p in ph.phieu}
    assert doc(khop) == skill
    xl = doc(lech)
    assert set(xl) - set(skill) == {day.LECH_THEM_TRONG_EXCEL.ma}
    assert set(skill) - set(xl) == {day.LECH_THIEU_TRONG_EXCEL}
    ma, sp, so = day.LECH_SO_LUONG
    assert xl[ma][day.ma_salework(sp)] == so != skill[ma][day.ma_salework(sp)]


def test_tach_thung():
    assert day.tach_thung(100) == (2, 4)
    assert day.tach_thung(47) == (0, 47)


@pytest.mark.parametrize("sp", list(day.TON_DAU))
def test_chia_khu_cong_lai_bang_tong(sp):
    assert sum(day.chia_khu(sp, day.TON_DAU[sp]).values()) == day.TON_DAU[sp]
