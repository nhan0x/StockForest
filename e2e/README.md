# E2E: kiểm thử giao diện bằng Selenium

Python 3.12 + Selenium 4 + Chrome. Mọi dữ liệu là dữ liệu bịa. Kịch bản đầy đủ: [docs/requirements/E2E-SCENARIO.md](../docs/requirements/E2E-SCENARIO.md).

```powershell
python -m pip install selenium pytest openpyxl          # một lần
python e2e/gen_fixtures.py                              # sinh lại JSON của skill và Excel Salework
python -m pytest e2e/tests/test_scenario_selfcheck.py   # kiểm số liệu kịch bản, không cần web
python -m pytest e2e/tests/test_smoke_pages.py          # mở mọi màn hình bằng Chrome thật (cần web đang chạy)
```

Biến môi trường: `STOCKFOREST_URL` (mặc định `http://127.0.0.1:8123`), `E2E_HEADED=1` (xem Chrome chạy), `E2E_SHOTS=1` (chụp ảnh từng bước vào `e2e/screenshots/`).

Cấu trúc: `scenario/day.py` (dữ liệu và kết quả mong đợi), `scenario/fixtures.py` (sinh JSON và xlsx), `tests/` (test).
