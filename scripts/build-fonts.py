"""Builds the WOFF2 files the store loads from the full WOFF files in assets/fonts (run: python scripts/build-fonts.py).

Needs: pip install fonttools brotli. Keeps the weight axis and every OpenType feature (Arabic joining and marks need them);
drops only characters the store never shows. The unicode-range values in assets/fonts/fonts.css mirror RANGES below.
"""
from pathlib import Path

from fontTools import subset

FONTS = Path(__file__).resolve().parent.parent / "assets" / "fonts"
LATIN = "U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2212"
ARABIC = "U+0600-06FF,U+200C-200F,U+2010-2011,U+25CC,U+FDF2,U+FDFC"
RANGES = {
    "noto-naskh-arabic": LATIN + "," + ARABIC,  # Arabic pages use it for everything, Latin digits included
    "cormorant": LATIN,
    "cormorant-italic": LATIN,
    "dm-sans": LATIN,
}

for name, chars in RANGES.items():
    src, out = FONTS / f"{name}.woff", FONTS / f"{name}.woff2"
    subset.main([str(src), f"--unicodes={chars}", "--layout-features=*", "--flavor=woff2", f"--output-file={out}"])
    print(f"{name}: {src.stat().st_size // 1024} KB -> {out.stat().st_size // 1024} KB")
