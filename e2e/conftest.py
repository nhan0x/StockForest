"""Cấu hình chung của bộ test giao diện (Selenium + Chrome headless).

Biến môi trường:
  STOCKFOREST_URL   địa chỉ web (mặc định http://127.0.0.1:8123)
  E2E_HEADED=1      mở cửa sổ Chrome thật để xem
  E2E_SHOTS=1       chụp ảnh từng bước vào e2e/screenshots/
"""
from __future__ import annotations

import os
import re
import sys
from pathlib import Path

import pytest
from selenium import webdriver
from selenium.webdriver.chrome.options import Options

sys.path.insert(0, str(Path(__file__).parent))

BASE_URL = os.environ.get("STOCKFOREST_URL", "http://127.0.0.1:8123").rstrip("/")
SHOTS = Path(__file__).parent / "screenshots"


@pytest.fixture(scope="session")
def base_url() -> str:
    return BASE_URL


@pytest.fixture(scope="session")
def driver():
    opts = Options()
    if not os.environ.get("E2E_HEADED"):
        opts.add_argument("--headless=new")
    opts.add_argument("--window-size=1440,1000")
    opts.add_argument("--lang=vi-VN")
    opts.set_capability("goog:loggingPrefs", {"browser": "ALL"})
    d = webdriver.Chrome(options=opts)
    d.implicitly_wait(0)
    yield d
    d.quit()


@pytest.fixture()
def chup(driver, request):
    """chup('ten-buoc') lưu ảnh nếu E2E_SHOTS=1."""

    def _chup(ten: str) -> None:
        if not os.environ.get("E2E_SHOTS"):
            return
        SHOTS.mkdir(exist_ok=True)
        goc = re.sub(r"[^A-Za-z0-9]+", "-", request.node.name.split("[")[0]).strip("-")
        tep = re.sub(r"[^A-Za-z0-9]+", "-", ten).strip("-") or "trang"
        driver.save_screenshot(str(SHOTS / f"{goc}-{tep}.png"))

    return _chup
