# Generates assets/img/og/<id>.jpg (1200x630, product image contained on a solid background).
# Run: python -I scripts/build-og-images.py   (needs Pillow)
import re, os, sys
from PIL import Image

BG = (0xF7, 0xEF, 0xE5)  # background colour of the preview images (#F7EFE5)
W, H, QUALITY = 1200, 630, 80

root = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..")
cfg = open(os.path.join(root, "assets/js/config.js"), encoding="utf-8").read()
start = cfg.index("products: [")
total = 0
for m in re.finditer(r'\{\s*id:\s*"([^"]+)"(.*?)images:\s*\[\s*"([^"]+)"', cfg[start:], re.S):
    pid, first = m.group(1), m.group(3)
    src = os.path.join(root, first)
    if not os.path.exists(src):
        src = os.path.join(root, f"assets/img/products/{pid}-800.webp")
    im = Image.open(src).convert("RGB")
    im.thumbnail((W - 40, H - 40), Image.LANCZOS)
    bg = Image.new("RGB", (W, H), BG)
    bg.paste(im, ((W - im.width) // 2, (H - im.height) // 2))
    out = os.path.join(root, "assets/img/og", pid + ".jpg")
    os.makedirs(os.path.dirname(out), exist_ok=True)
    bg.save(out, "JPEG", quality=QUALITY, optimize=True, progressive=True)
    total += os.path.getsize(out)
    print(pid, os.path.getsize(out) // 1024, "KB")
print("total", total // 1024, "KB")
