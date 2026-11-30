"""Sinh tệp dữ liệu giả cho ngày 30/11/2026: gói JSON của skill in đơn và file Excel Salework."""
from __future__ import annotations

import json
from datetime import datetime
from pathlib import Path

from openpyxl import Workbook

from . import day

COT_SALEWORK = ["Mã phiếu", "Loại", "Trạng thái", "Sản phẩm", "Số lượng", "Người xử lý", "Ngày cập nhật", "Mô tả"]
NGUOI_XU_LY = {"Shopee": "SHOPEE - Kho Hà Nội", "TikTok": "TIKTOK - Kho Hà Nội"}


def goi_skill(phien: day.Phien, kenh: str) -> dict:
    """Đúng khuôn gói mà skill gửi vào web (xem SPEC, quyết định 7)."""
    ma = day.ma_van_don(phien)[kenh]
    return {
        "ma_phien": phien.ma,
        "ngay": day.NGAY,
        "kenh": kenh,
        "gio_gui": phien.gio_gui,
        "phieu": [
            {
                "ma": p.ma,
                "gio": p.gio,
                "so_don": p.so_don,
                "dong": {day.ma_salework(sp): so for sp, so in p.dong.items()},
            }
            for p in phien.phieu_kenh(kenh)
        ],
        "van_don": [{"ma": m, "don_vi": day.DON_VI[hang]} for m, hang in ma],
    }


def goi_skill_theo_thu_tu() -> list[dict]:
    """Thứ tự skill gửi trong ngày: P1 Shopee, P1 TikTok, P2 Shopee, P2 TikTok."""
    return [goi_skill(ph, kenh) for ph in day.PHIEN for kenh in ("Shopee", "TikTok")]


def _ma_don(p: day.Phieu) -> list[str]:
    tien_to = "SPN" if p.kenh == "Shopee" else "TTK"
    return [f"{tien_to}{day.DDMM}-{p.ma[-3:]}-{i:03d}" for i in range(1, p.so_don + 1)]


def _gio(p: day.Phieu) -> datetime:
    gio, phut = (int(x) for x in p.gio.split(":"))
    return datetime(2026, 11, 30, gio, phut)


def ghi_excel_salework(duong_dan: Path, kich_ban: str) -> Path:
    """File giống mẫu xuất của Salework: mỗi dòng là một sản phẩm trong một phiếu.

    Ngoài các phiếu 'Xuất bán hàng' còn có một phiếu 'Nhập hàng hoàn' và một phiếu chưa HOÀN THÀNH để chắc
    chắn app lọc đúng (chỉ cộng phiếu xuất bán đã hoàn thành).
    """
    wb = Workbook()
    ws = wb.active
    ws.title = "Phiếu kho"
    ws.append(COT_SALEWORK)

    def them(p: day.Phieu, loai: str, trang_thai: str) -> None:
        mo_ta = f"{p.so_don} đơn: " + ", ".join(_ma_don(p))
        for sp, so in p.dong.items():
            ws.append([p.ma, loai, trang_thai, day.ma_salework(sp), so, NGUOI_XU_LY[p.kenh], _gio(p), mo_ta])

    for p in day.phieu_excel(kich_ban):
        them(p, day.LOAI_BAN, day.TRANG_THAI_XONG)

    them(day.PHIEU_HOAN_TRONG_EXCEL, "Nhập hàng hoàn", day.TRANG_THAI_XONG)
    them(day.PHIEU_DANG_XU_LY, day.LOAI_BAN, "ĐANG XỬ LÝ")

    duong_dan.parent.mkdir(parents=True, exist_ok=True)
    wb.save(duong_dan)
    return duong_dan


def ghi_tat_ca(thu_muc: Path) -> list[Path]:
    thu_muc.mkdir(parents=True, exist_ok=True)
    ra: list[Path] = []
    for i, goi in enumerate(goi_skill_theo_thu_tu(), start=1):
        f = thu_muc / f"skill_{i}_{goi['ma_phien']}_{goi['kenh'].lower()}.json"
        f.write_text(json.dumps(goi, ensure_ascii=False, indent=2), encoding="utf-8")
        ra.append(f)
    for kb in ("khop", "lech"):
        ra.append(ghi_excel_salework(thu_muc / f"salework_{day.NGAY}_{kb}.xlsx", kb))
    return ra
