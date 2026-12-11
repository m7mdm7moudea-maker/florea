# Generates assets/img/og.jpg (1200x630, Arabic only): hero photo + Arabic logo + slogan, from scripts/og-home.html.
# Needs Pillow and a Chromium-based browser (Chrome or Edge); set BROWSER to override the auto-detected path.
# Run: python scripts/build-og-home.py
import os, subprocess, tempfile, shutil
from PIL import Image

root = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), ".."))
page = os.path.join(root, "scripts", "og-home.html")
out = os.path.join(root, "assets", "img", "og.jpg")
cands = [os.environ.get("BROWSER"), shutil.which("chrome"), shutil.which("msedge"),
         r"C:\Program Files\Google\Chrome\Application\chrome.exe",
         r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe",
         "/usr/bin/chromium", "/usr/bin/google-chrome"]
browser = next(b for b in cands if b and os.path.exists(b))
with tempfile.TemporaryDirectory() as tmp:
    png = os.path.join(tmp, "og.png")
    subprocess.run([browser, "--headless=new", "--disable-gpu", "--hide-scrollbars", "--force-device-scale-factor=1",
                    "--allow-file-access-from-files", "--virtual-time-budget=4000", "--window-size=1200,630",
                    f"--user-data-dir={os.path.join(tmp, 'profile')}", f"--screenshot={png}", "file:///" + page.replace("\\", "/")],
                   check=True, capture_output=True, timeout=60)
    im = Image.open(png).convert("RGB")
    assert im.size == (1200, 630), im.size
    q = 86
    while True:
        im.save(out, "JPEG", quality=q, optimize=True, progressive=True)
        if os.path.getsize(out) < 120 * 1024 or q <= 60: break
        q -= 4
print("og.jpg", os.path.getsize(out) // 1024, "KB q", q)
assert os.path.getsize(out) < 120 * 1024
