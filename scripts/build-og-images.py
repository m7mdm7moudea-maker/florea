# Generates assets/img/og/<id>.jpg (1200x630, product image contained on a solid background).
# Run: python -I scripts/build-og-images.py   (needs Pillow)
import json, os
from PIL import Image

BG = (0xF7, 0xEF, 0xE7)  # ivory #F7EFE7
W, H, QUALITY = 1200, 630, 80

root = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..")
catalog = json.load(open(os.path.join(root, "data/catalog.json"), encoding="utf-8"))
total = 0
biggest = 0
for p in catalog["products"]:
    pid, first = p["id"], (p["images"] or [""])[0]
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
    size = os.path.getsize(out)
    total += size
    biggest = max(biggest, size)
    print(pid, size // 1024, "KB")
print("total", total // 1024, "KB", "max", biggest // 1024, "KB")
assert biggest < 120 * 1024, "an og image is 120 KB or more"
