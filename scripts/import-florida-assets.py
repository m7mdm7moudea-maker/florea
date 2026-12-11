"""Copies and prepares the Florida photography for the store.

Run:  python scripts/import-florida-assets.py ../florida
First argument = brand package root (read-only). Output goes under assets/img/ in this repo.
"""
import os
import shutil
import sys

from PIL import Image

if len(sys.argv) != 2:
    sys.exit("usage: python scripts/import-florida-assets.py <path-to-florida-package>")

SRC = os.path.abspath(sys.argv[1])
ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), ".."))
PHOTO = os.path.join(SRC, "06-photography")
OUT = os.path.join(ROOT, "assets", "img")

# <category folder>: file key -> product id (keys not listed keep their own name)
CATEGORIES = ["bouquets", "lamps", "frames", "gift-boxes", "shawls", "crochet", "custom"]
ID_MAP = {
    "hero": "bouquet-tulip", "crochet": "crochet-bloom", "custom": "custom-gift", "gift": "gift-classic",
    "frame": "frame-classic", "lamp": "lamp-tulip", "shawl": "shawl-ivory",
}

if not os.path.isdir(PHOTO):
    sys.exit(f"not found: {PHOTO}")


def mk(*parts):
    d = os.path.join(OUT, *parts)
    os.makedirs(d, exist_ok=True)
    return d


def resize_save(src, dst, width=None, size=None, quality=78):
    with Image.open(src) as im:
        im = im.convert("RGB")
        if size:
            im = im.resize(size, Image.LANCZOS)
        elif width:
            im = im.resize((width, round(im.height * width / im.width)), Image.LANCZOS)
        im.save(dst, "WEBP", quality=quality, method=6)


# products
prod = mk("products")
count = 0
for cat in CATEGORIES:
    folder = os.path.join(PHOTO, cat)
    keys = sorted(f[: -len("-portrait-800.webp")] for f in os.listdir(folder) if f.endswith("-portrait-800.webp"))
    if len(keys) != 3:
        sys.exit(f"{cat}: expected 3 photos, found {len(keys)}")
    for key in keys:
        pid = ID_MAP.get(key, key)
        shutil.copyfile(os.path.join(folder, f"{key}-portrait-800.webp"), os.path.join(prod, f"{pid}-800.webp"))
        resize_save(os.path.join(folder, f"{key}-portrait-800.webp"), os.path.join(prod, f"{pid}-400.webp"), width=400, quality=78)
        resize_save(os.path.join(folder, f"{key}-square-1600.webp"), os.path.join(prod, f"{pid}-square.webp"), size=(1000, 1000), quality=80)
        count += 1

# hero
hero = mk("hero")
for f in sorted(os.listdir(os.path.join(PHOTO, "hero"))):
    if f.endswith(("-ltr-1280.webp", "-rtl-1280.webp", "-ltr-1920.webp", "-rtl-1920.webp")):
        shutil.copyfile(os.path.join(PHOTO, "hero", f), os.path.join(hero, f))
for f in sorted(os.listdir(os.path.join(PHOTO, "mobile-hero"))):
    if f.endswith("-1080x1350.webp"):
        shutil.copyfile(os.path.join(PHOTO, "mobile-hero", f), os.path.join(hero, f.replace("-1080x1350.webp", "-mobile.webp")))

# occasions
occ = mk("occ")
for o in sorted(os.listdir(os.path.join(PHOTO, "occasions"))):
    p = os.path.join(PHOTO, "occasions", o, "social-portrait.webp")
    shutil.copyfile(p, os.path.join(occ, f"{o}-social-portrait.webp"))
    resize_save(p, os.path.join(occ, f"{o}-480.webp"), width=480, quality=78)

# lifestyle
life = mk("life")
for f in sorted(os.listdir(os.path.join(PHOTO, "lifestyle"))):
    if f.endswith("-portrait-800.webp"):
        n = f[: -len("-portrait-800.webp")]
        resize_save(os.path.join(PHOTO, "lifestyle", f), os.path.join(life, f"{n}-960.webp"), width=960, quality=78)
        resize_save(os.path.join(PHOTO, "lifestyle", f), os.path.join(life, f"{n}-480.webp"), width=480, quality=78)

# decorative SVGs (replace whatever was there)
deco = os.path.join(OUT, "deco")
shutil.rmtree(deco, ignore_errors=True)
os.makedirs(deco)
for f in sorted(os.listdir(os.path.join(SRC, "07-transparent-assets", "svg"))):
    if f.endswith(".svg"):
        shutil.copyfile(os.path.join(SRC, "07-transparent-assets", "svg", f), os.path.join(deco, f))

# placeholder
shutil.copyfile(os.path.join(SRC, "15-seo-sharing", "product-placeholder.svg"), os.path.join(OUT, "placeholder.svg"))

total = 0
for d, _, files in os.walk(OUT):
    for f in files:
        if "logo" not in d.split(os.sep)[-1:]:
            total += os.path.getsize(os.path.join(d, f))
print(f"products imported: {count}")
print(f"assets/img total (excluding logo/): {total / 1024 / 1024:.2f} MB")
if total > 12 * 1024 * 1024:
    sys.exit("over the 12 MB budget")
