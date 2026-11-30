"""Sinh lại thư mục e2e/fixtures: python e2e/gen_fixtures.py"""
from pathlib import Path

from scenario import fixtures

if __name__ == "__main__":
    ra = fixtures.ghi_tat_ca(Path(__file__).parent / "fixtures")
    for f in ra:
        print(f.relative_to(Path(__file__).parent))
