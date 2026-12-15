"""The leaf sheet of the season ambience, cut out of real scanned leaves.

Scans by ambientCG (CC0, no credit needed): https://ambientcg.com/view?id=LeafSet028 (maple), LeafSet024 (beech), LeafSet022 (long leaf)
    python scripts/ambience/build-leaves.py <folder with ls028/ ls024/ ls022/ holding the 2K-JPG files> <out.webp>

12 cells, 4 in a row: maple, beech, long. The scan's own light, veins and spots stay; its colour does not. R = light,
G = how far the leaf has turned (the maple's own yellow to red; from the midrib to the edge in the others), so a shop
paints the same leaf from one of its colours to another.
"""
import sys
import cv2
import numpy as np
from PIL import Image

SRC, OUT = sys.argv[1:3]
CELL = 192
rng = np.random.default_rng(7)


def leaves(n):
    c = cv2.imread(f"{SRC}/ls{n}/LeafSet{n}_2K-JPG_Color.jpg").astype(np.float32) / 255
    a = cv2.imread(f"{SRC}/ls{n}/LeafSet{n}_2K-JPG_Opacity.jpg", 0).astype(np.float32) / 255
    count, lab, st, _ = cv2.connectedComponentsWithStats((a > 0.5).astype(np.uint8))
    out = []
    for i in range(1, count):
        x, y, w, h, area = st[i]
        if area < 4000:
            continue
        one = np.where(cv2.dilate((lab == i).astype(np.uint8), np.ones((5, 5))) > 0, a, 0)
        one = np.maximum(one, cv2.morphologyEx(one, cv2.MORPH_CLOSE, np.ones((9, 9))) * (cv2.erode((cv2.morphologyEx((one > 0.5).astype(np.uint8), cv2.MORPH_CLOSE, np.ones((15, 15)))), np.ones((9, 9))) > 0))  # pinholes along the midrib
        out.append((y // 200, x, c[y:y + h, x:x + w], one[y:y + h, x:x + w]))
    return [(c, a) for _, _, c, a in sorted(out, key=lambda o: (o[0], o[1]))]


def cell(c, a, turned):
    if turned:  # the maple lies on its side in the scan: its stem goes down
        c, a = (cv2.rotate(v, cv2.ROTATE_90_COUNTERCLOCKWISE) for v in (c, a))
        top = np.nonzero(a.max(1) > 0.5)[0]
        wide = (a > 0.5).sum(1)
        blade = np.nonzero(wide > wide.max() * 0.12)[0][-1]
        keep = min(a.shape[0], int(blade + (top[-1] - blade) * 0.45))  # half of the long stem is enough
        c, a = c[:keep], a[:keep]
    in_ = a > 0.6
    light = cv2.cvtColor(c, cv2.COLOR_BGR2GRAY)
    lo, hi = np.percentile(light[in_], [2, 98])
    flat = cv2.GaussianBlur(np.where(in_, light, light[in_].mean()), (0, 0), max(a.shape) / 7)
    light = np.clip(0.74 + (light - flat) * 1.5 / max(hi - lo, 0.12) * 0.3 + (flat - flat[in_].mean()) * 0.35, 0.16, 1)
    if turned:
        red = (c[..., 2] - c[..., 1]) / np.maximum(c[..., 2], 0.08)
        turn = np.clip((red - 0.05) / 0.75, 0, 1)
    else:
        d = cv2.distanceTransform(in_.astype(np.uint8), cv2.DIST_L2, 5)
        cloud = cv2.GaussianBlur(rng.random(a.shape).astype(np.float32), (0, 0), max(a.shape) / 12)
        cloud = (cloud - cloud.mean()) / (cloud.std() + 1e-6)
        turn = np.clip(1 - d / (d.max() * 0.85) + cloud * 0.17 - (light - 0.74) * 0.9, 0, 1)
    turn = cv2.GaussianBlur(turn.astype(np.float32), (0, 0), 2)
    # no dark or light rim when it is made smaller: the leaf's own colour runs on under the edge
    spread = cv2.GaussianBlur(in_.astype(np.float32), (0, 0), 9) + 1e-4
    for v in (light, turn):
        v[:] = np.where(in_, v, cv2.GaussianBlur(np.where(in_, v, 0).astype(np.float32), (0, 0), 9) / spread)
    h, w = a.shape
    s = CELL * 0.9 / max(h, w)
    size = (max(1, int(w * s)), max(1, int(h * s)))
    r = np.zeros((CELL, CELL, 4), np.float32)
    r[..., 0], r[..., 1] = 0.7, 0.4
    y, x = (CELL - size[1]) // 2, (CELL - size[0]) // 2
    for k, v in enumerate((light, turn, np.full_like(light, 0.5), a)):
        r[y:y + size[1], x:x + size[0], k] = cv2.resize(v.astype(np.float32), size, interpolation=cv2.INTER_AREA)
    return r


maple, beech, long = leaves("028"), leaves("024"), leaves("022")
print(len(maple), len(beech), len(long))
pick = [(maple[i], True) for i in (0, 3, 7, 11)] + [(beech[i], False) for i in (0, 1, 3, 8)] + [(long[i], False) for i in (0, 1, 2, 4)]
sheet = np.zeros((CELL * 3, CELL * 4, 4), np.float32)
for i, ((c, a), t) in enumerate(pick):
    y, x = i // 4 * CELL, i % 4 * CELL
    sheet[y:y + CELL, x:x + CELL] = cell(c, a, t)
Image.fromarray((np.clip(sheet, 0, 1) * 255).astype(np.uint8)).save(OUT, quality=80, alpha_quality=85, method=6)
