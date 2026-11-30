"""Khói: mọi màn hình mở được, không lỗi máy chủ, không lỗi JavaScript nghiêm trọng."""
import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support.ui import WebDriverWait

TRANG = [
    ("", "Hôm nay"),
    ("phien-in-don", "Phiên in đơn"),
    ("van-don", "Vận đơn"),
    ("doi-chieu-salework", "Đối chiếu"),
    ("so-kho", "Sổ kho"),
    ("dem-kho", "Đếm kho"),
    ("bang-chenh", "Bảng chênh"),
    ("duyet-dieu-chinh", "Duyệt"),
    ("hang-hoan", "Hàng"),
    ("bao-cao-thang", "Báo cáo"),
    ("san-pham", "Sản phẩm"),
    ("tai-khoan", "Tài khoản"),
    ("lich-su", "Lịch sử"),
]
LOI_BO_QUA = ("favicon", "livewire", "DevTools")


def _mo(driver, base_url, duong_dan):
    driver.get(f"{base_url}/admin/{duong_dan}".rstrip("/"))
    WebDriverWait(driver, 20).until(lambda d: d.find_elements(By.CSS_SELECTOR, ".fi-main, .fi-simple-main"))


@pytest.mark.parametrize("duong_dan,tu_khoa", TRANG)
def test_trang_mo_duoc(driver, base_url, chup, duong_dan, tu_khoa):
    _mo(driver, base_url, duong_dan)
    chup(duong_dan or "hom-nay")
    nguon = driver.page_source
    assert "Whoops" not in nguon and "Server Error" not in nguon and "ErrorException" not in nguon
    assert tu_khoa.lower() in driver.find_element(By.TAG_NAME, "body").text.lower(), f"thiếu '{tu_khoa}' trên /{duong_dan}"
    loi = [
        m["message"]
        for m in driver.get_log("browser")
        if m["level"] == "SEVERE" and not any(b in m["message"] for b in LOI_BO_QUA)
    ]
    assert not loi, loi
