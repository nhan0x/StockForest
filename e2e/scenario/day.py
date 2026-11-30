"""Kịch bản một ngày làm việc hoàn chỉnh của StockForest (toàn bộ số liệu là dữ liệu BỊA, cố định).

Dòng thời gian (ngày nghiệp vụ 30/11/2026, thứ Hai):
  08:30  Mở web, tồn đầu ngày đã có, chưa có phiên nào.
  08:45  Skill in đơn Shopee + TikTok gửi phiên P1 (4 phiếu, 76 đơn, 76 mã vận đơn).
  09:20  Kho xác nhận phiếu xuất P1, thêm hàng bổ sung (quà không hiện, bù hàng, hoả tốc).
  14:10  Skill gửi phiên P2 (2 phiếu, 28 đơn, 28 mã).
  16:30  Quét bàn giao các mã cho hãng vận chuyển; có kiện hoàn về (bom/huỷ/khách trả).
  17:40  Nạp file Excel Salework để đối chiếu; xử lý 3 loại lệch; chốt ngày.
  18:30  Mở đợt kiểm, nhân viên đếm mù theo khu A-F, nộp, đếm lại, đề xuất điều chỉnh, duyệt, chốt đợt.

Module này không phụ thuộc vào web: chỉ mô tả dữ liệu và kết quả mong đợi (để test tự kiểm tra
và để các bước E2E so sánh).
"""
from __future__ import annotations

from dataclasses import dataclass, field

NGAY = "2026-11-30"
NGAY_VN = "30/11/2026"
NGAY_NGAN = "30/11"
DDMM = "3011"

# khóa sản phẩm -> (tên hiển thị, tên ngắn, mã Salework hoặc None)
SAN_PHAM: dict[str, tuple[str, str, str | None]] = {
    "gy": ("Gội Yoneya", "GY", None),
    "xy": ("Xả Yoneya", "XY", None),
    "ku": ("Kem ủ Yoneya", "KU", "YONEYA_HAIR_MASK"),
    "oil": ("Dầu dưỡng Yoneya", "OIL", "YONEYA_OIL"),
    "u50": ("Ủ 50ml", "U50", "FOREST_HAIR_50ML"),
    "u30": ("Ủ 30ml", "U30", "FOREST_HAIR_30ML"),
    "u10": ("Ủ 10ml", "U10", "FOREST_HAIR_10ML"),
    "x120": ("Xịt 120ml", "X120", "XIT_FORESTHAIR_120ML"),
    "x40": ("Xịt 40ml", "X40", "XIT_FORESTHAIR_40ML"),
    "g330": ("Gội FH 330ml", "G330", "DAU_GOI_FOREST_HAIR_330ML"),
    "x330": ("Xả FH 330ml", "X330", None),
    "g100": ("Gội FH 100ml", "G100", "DAU_GOI_FOREST_HAIR_100ML"),
    "x100": ("Xả FH 100ml", "X100", "DAU_XA_FOREST_HAIR_100ML"),
    "mineoki": ("Mineoki", "MNK", None),
}


def ten(khoa: str) -> str:
    return SAN_PHAM[khoa][0]


def ma_salework(khoa: str) -> str:
    ma = SAN_PHAM[khoa][2]
    if ma is None:
        raise KeyError(f"Sản phẩm {khoa} chưa có mã Salework")
    return ma


# Tồn đầu ngày 30/11 (sổ kho, trước khi có phiên nào). Số bịa.
TON_DAU: dict[str, int] = {
    "gy": 312, "xy": 340, "ku": 2150, "oil": 716, "u50": 1260, "u30": 2480, "u10": 640, "x120": 530,
    "x40": 930, "g330": 1104, "x330": 0, "g100": 1830, "x100": 1020, "mineoki": 96,
}

# Các khu và thứ tự sản phẩm trên phiếu đếm (khớp danh mục hiện tại).
KHU: dict[str, list[str]] = {
    "A": ["g330", "x330", "g100", "x100", "u50", "u30", "u10", "x120", "x40", "gy", "xy", "ku", "oil", "mineoki"],
    "B": ["gy", "xy", "oil"],
    "C": ["u10", "u30", "u50", "x40", "x120", "x100"],
    "D": ["u10", "u50", "x40", "x120", "g100", "x100", "g330", "oil", "ku"],
    "E": ["gy", "xy", "ku", "x100"],
    "F": ["u30"],
}

DON_VI = {"spx": "SHOPEE EX", "jt": "J&T", "best": "BEST"}


@dataclass(frozen=True)
class Phieu:
    ma: str
    kenh: str  # Shopee | TikTok
    gio: str  # HH:MM
    so_don: int
    dong: dict[str, int]  # khóa sản phẩm -> số lượng

    @property
    def tong(self) -> int:
        return sum(self.dong.values())


@dataclass(frozen=True)
class Phien:
    ma: str
    gio_gui: str  # giờ skill gửi
    phieu: tuple[Phieu, ...]
    # số mã vận đơn của từng hãng theo kênh: {"Shopee": {"spx": n}, "TikTok": {"jt": n, "best": m}}
    hang: dict[str, dict[str, int]]

    def phieu_kenh(self, kenh: str) -> list[Phieu]:
        return [p for p in self.phieu if p.kenh == kenh]

    def so_don(self, kenh: str | None = None) -> int:
        return sum(p.so_don for p in self.phieu if kenh in (None, p.kenh))

    def tong_sp(self) -> dict[str, int]:
        ra: dict[str, int] = {}
        for p in self.phieu:
            for sp, so in p.dong.items():
                ra[sp] = ra.get(sp, 0) + so
        return ra


P1 = Phien(
    ma=f"{DDMM}-P1",
    gio_gui="08:45",
    phieu=(
        Phieu("EX301100101", "Shopee", "08:41", 14, {"oil": 1, "u50": 6, "u30": 5, "x40": 2, "g330": 3, "g100": 2, "x100": 2}),
        Phieu("EX301100102", "Shopee", "08:41", 9, {"u50": 4, "u30": 3, "u10": 1, "x120": 1, "g100": 3, "x100": 3}),
        Phieu("EX301100201", "TikTok", "08:43", 31, {"oil": 2, "u50": 14, "u30": 12, "u10": 3, "x120": 4, "x40": 7, "g330": 6, "g100": 5, "x100": 5}),
        Phieu("EX301100202", "TikTok", "08:43", 22, {"u50": 9, "u30": 10, "u10": 2, "x120": 2, "x40": 4, "g330": 5, "g100": 4, "x100": 3}),
    ),
    hang={"Shopee": {"spx": 23}, "TikTok": {"jt": 41, "best": 12}},
)

P2 = Phien(
    ma=f"{DDMM}-P2",
    gio_gui="14:10",
    phieu=(
        Phieu("EX301100301", "Shopee", "14:05", 11, {"u50": 5, "u30": 4, "x40": 2, "g330": 2, "g100": 2, "x100": 1}),
        Phieu("EX301100401", "TikTok", "14:08", 17, {"oil": 1, "u50": 7, "u30": 8, "u10": 1, "x120": 2, "x40": 3, "g330": 4, "g100": 3, "x100": 2}),
    ),
    hang={"Shopee": {"spx": 11}, "TikTok": {"jt": 13, "best": 4}},
)

PHIEN = (P1, P2)


def tien_to_ma(hang: str, so: int) -> str:
    """Mã vận đơn bịa, đúng định dạng của từng hãng. 'so' là số thứ tự trong ngày của hãng."""
    if hang == "spx":
        return f"SPXVN30{so:05d}M"  # SPXVN + 7 số
    if hang == "jt":
        return f"8530{so:09d}M"  # 85 + 11 số
    if hang == "best":
        return f"TTVN30{so:06d}M"  # TTVN + 8 số
    raise ValueError(hang)


def ma_van_don(phien: Phien) -> dict[str, list[tuple[str, str]]]:
    """kênh -> [(mã, hãng)] theo thứ tự. Số thứ tự nối tiếp giữa các phiên để mã không trùng."""
    dem = {"spx": 0, "jt": 0, "best": 0}
    for truoc in PHIEN:
        if truoc.ma == phien.ma:
            break
        for kenh_hang in truoc.hang.values():
            for hang, so in kenh_hang.items():
                dem[hang] += so
    ra: dict[str, list[tuple[str, str]]] = {}
    for kenh, hangs in phien.hang.items():
        ra[kenh] = []
        for hang, so in hangs.items():
            for _ in range(so):
                dem[hang] += 1
                ra[kenh].append((tien_to_ma(hang, dem[hang]), hang))
    return ra


# Hàng bổ sung ngoài file (ghi sau khi xác nhận P1): [lý do, sản phẩm, số lượng, mã vận đơn nếu có]
BO_SUNG = (
    ("Quà không hiện", "g100", 1, None),
    ("Quà không hiện", "x100", 1, None),
    ("Bù hàng", "u30", 1, None),
    ("Đơn hỏa tốc", "u50", 1, "HT3011001"),
)

# Dòng sổ kho thêm bằng tay trong ngày: chuyển khu (ví dụ châm hàng lên khu A) không đổi tổng tồn.
CHUYEN_KHU = ("D", "A", "u50", 24)

# Kiện hoàn về trong ngày. kien: (mã vận đơn lấy theo (hang, số thứ tự), loại, kiểm: {sp: (đạt, bể)} )
HANG_HOAN = (
    {"hang": "jt", "so": 3, "loai": "bom", "kiem": {"u50": (1, 0), "g100": (1, 0)}},
    {"hang": "spx", "so": 2, "loai": "khach_tra", "kiem": {"u30": (1, 1)}},  # 1 chai đạt, 1 chai bể
    {"hang": "best", "so": 1, "loai": "huy", "kiem": {"x40": (2, 0)}},
)

# --- Excel Salework cuối ngày -------------------------------------------------------------------------
LOAI_BAN = "Xuất bán hàng"
TRANG_THAI_XONG = "HOÀN THÀNH"

# Kịch bản 'lech' dựng ba loại sai lệch quen thuộc:
LECH_SO_LUONG = ("EX301100102", "u30", 4)  # phiếu P1 Shopee: skill đọc 3, Excel ghi 4
LECH_THIEU_TRONG_EXCEL = "EX301100202"  # phiếu skill đã gửi nhưng Excel không có
LECH_THEM_TRONG_EXCEL = Phieu("EX301109999", "TikTok", "17:12", 2, {"u50": 2, "u30": 1})  # Excel có, skill bỏ sót
# Phiếu hoàn: không cộng vào số bán, chỉ vào hàng chờ hàng hoàn.
PHIEU_HOAN_TRONG_EXCEL = Phieu("EX301100HOAN", "TikTok", "16:55", 1, {"u50": 1})
PHIEU_DANG_XU_LY = Phieu("EX301100DANG", "Shopee", "17:20", 3, {"g330": 3})  # không HOÀN THÀNH, bị bỏ qua


def phieu_excel(kich_ban: str) -> list[Phieu]:
    """Các phiếu 'Xuất bán hàng' HOÀN THÀNH có trong file Excel của ngày."""
    tat_ca = [p for ph in PHIEN for p in ph.phieu]
    if kich_ban == "khop":
        return tat_ca
    if kich_ban != "lech":
        raise ValueError(kich_ban)
    ra = []
    ma, sp, so = LECH_SO_LUONG
    for p in tat_ca:
        if p.ma == LECH_THIEU_TRONG_EXCEL:
            continue
        if p.ma == ma:
            dong = dict(p.dong)
            dong[sp] = so
            p = Phieu(p.ma, p.kenh, p.gio, p.so_don, dong)
        ra.append(p)
    ra.append(LECH_THEM_TRONG_EXCEL)
    return ra


# --- Kết quả mong đợi -----------------------------------------------------------------------------------
def tong_ban(phien: tuple[Phien, ...] = PHIEN) -> dict[str, int]:
    ra: dict[str, int] = {}
    for ph in phien:
        for sp, so in ph.tong_sp().items():
            ra[sp] = ra.get(sp, 0) + so
    return ra


def tong_bo_sung() -> dict[str, int]:
    ra: dict[str, int] = {}
    for _, sp, so, _ in BO_SUNG:
        ra[sp] = ra.get(sp, 0) + so
    return ra


def hang_hoan_dat() -> dict[str, int]:
    ra: dict[str, int] = {}
    for k in HANG_HOAN:
        for sp, (dat, _be) in k["kiem"].items():
            ra[sp] = ra.get(sp, 0) + dat
    return ra


def ton_so_cuoi_ngay() -> dict[str, int]:
    """Tồn sổ kho cuối ngày = tồn đầu - bán - bổ sung + hàng hoàn đạt (chuyển khu không đổi tổng)."""
    ban, bo_sung, hoan = tong_ban(), tong_bo_sung(), hang_hoan_dat()
    return {sp: TON_DAU[sp] - ban.get(sp, 0) - bo_sung.get(sp, 0) + hoan.get(sp, 0) for sp in TON_DAU}


# Chênh lệch bịa cài vào lúc đếm (thực đếm - tồn sổ) và khu phát hiện ra.
CHENH_CAI_VAO: dict[str, tuple[str, int]] = {
    "u30": ("F", 3),  # DƯ 3 ở khu F
    "g330": ("A", -2),  # THIẾU 2 ở khu A
    "oil": ("D", -1),  # THIẾU 1 ở khu D
}

# Cách chia tồn từng sản phẩm ra các khu (phần trăm, khu cuối nhận phần dư).
CHIA_KHU: dict[str, list[tuple[str, int]]] = {
    "gy": [("A", 10), ("B", 15), ("E", 75)],
    "xy": [("A", 10), ("B", 12), ("E", 78)],
    "ku": [("A", 3), ("D", 20), ("E", 77)],
    "oil": [("A", 8), ("B", 7), ("D", 85)],
    "u50": [("A", 4), ("C", 20), ("D", 76)],
    "u30": [("A", 1), ("C", 7), ("F", 92)],
    "u10": [("A", 12), ("C", 18), ("D", 70)],
    "x120": [("A", 6), ("C", 12), ("D", 82)],
    "x40": [("A", 3), ("C", 7), ("D", 90)],
    "g330": [("A", 4), ("D", 96)],
    "x330": [("A", 100)],
    "g100": [("A", 2), ("D", 98)],
    "x100": [("A", 5), ("C", 3), ("E", 92)],
    "mineoki": [("A", 100)],
}


def chia_khu(sp: str, tong: int) -> dict[str, int]:
    """Chia 'tong' chai của sản phẩm ra các khu theo CHIA_KHU; khu cuối nhận phần dư. Không âm."""
    phan = CHIA_KHU[sp]
    ra: dict[str, int] = {}
    con = tong
    for khu, pt in phan[:-1]:
        so = min(con, tong * pt // 100)
        ra[khu] = so
        con -= so
    ra[phan[-1][0]] = con
    return ra


def thuc_dem_theo_khu() -> dict[str, dict[str, int]]:
    """khu -> sản phẩm -> số thực đếm (đã cài chênh lệch)."""
    ton = ton_so_cuoi_ngay()
    ra: dict[str, dict[str, int]] = {k: {} for k in KHU}
    for sp, tong in ton.items():
        for khu, so in chia_khu(sp, tong).items():
            ra[khu][sp] = so
    # Chuyển khu D -> A trong ngày đã ghi vào sổ; vị trí vật lý đã nằm ở A: dịch số lượng.
    tu, den, sp, so = CHUYEN_KHU
    ra[tu][sp] -= so
    ra[den][sp] = ra[den].get(sp, 0) + so
    for sp, (khu, chenh) in CHENH_CAI_VAO.items():
        ra[khu][sp] += chenh
    return ra


def chenh_mong_doi() -> dict[str, int]:
    return {sp: chenh for sp, (_khu, chenh) in CHENH_CAI_VAO.items()}


THUNG = 48  # quy cách thùng nguyên dùng khi nhập số đếm


def tach_thung(so: int) -> tuple[int, int]:
    """Số đếm -> (số thùng nguyên, số lẻ) theo quy cách THUNG."""
    return divmod(so, THUNG)


@dataclass
class KetQuaMongDoi:
    """Số liệu để kiểm sau từng bước của ngày."""
    phien_p1: dict = field(default_factory=dict)


def mong_doi_thong_ke(phien: Phien) -> dict:
    return {
        "so_phieu": len(phien.phieu),
        "so_don": {"Shopee": phien.so_don("Shopee"), "TikTok": phien.so_don("TikTok"), "tong": phien.so_don()},
        "so_ma": sum(len(v) for v in ma_van_don(phien).values()),
        "tong_sp": phien.tong_sp(),
        "tong_chai": sum(phien.tong_sp().values()),
    }
