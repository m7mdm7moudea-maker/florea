"""The petal sheet of the season ambience, cut out of real photographs of rose petals.

Photos (Pexels licence: free for commercial use, no credit needed), by Karola G / Kaboompics:
    4041313  https://www.pexels.com/photo/4041313/
    4041251  https://www.pexels.com/photo/scattered-rose-petals-on-white-background-4041251/
    python scripts/ambience/build-petals.py <folder with big-<id>.jpg, 3000px wide> <out.webp>

The sheet keeps the photo's own veins, folds and pale base, without its colour: R = light, G = how much pigment, so each
shop paints the same petals in its own colours.
"""
import sys
import cv2
import numpy as np
from PIL import Image

SRC, OUT = sys.argv[1:3]
CELL, COLS, ROWS = 192, 4, 2
S = 3000 / 900
# rough outlines, in a 900px wide copy of the photo, and the turn that puts the pale base at the bottom
PETALS = [
    ('4041313', -100, [(428, 545), (485, 490), (580, 470), (690, 540), (728, 600), (700, 668), (640, 682), (540, 640), (430, 575)]),
    ('4041313', -35, [(2, 868), (105, 814), (260, 828), (290, 880), (275, 950), (215, 1005), (160, 1014), (60, 965)]),
    ('4041251', 25, [(690, 90), (710, 50), (760, 38), (797, 72), (780, 118), (740, 140), (700, 128)]),
    ('4041251', 170, [(624, 212), (690, 172), (735, 182), (753, 210), (742, 266), (680, 262), (630, 250)]),
    ('4041251', 10, [(747, 250), (775, 215), (825, 208), (868, 255), (862, 300), (820, 322), (770, 315), (748, 285)]),
    ('4041251', 0, [(202, 295), (250, 285), (267, 310), (258, 350), (228, 363), (205, 335)]),
    ('4041251', 60, [(713, 535), (740, 483), (800, 495), (815, 530), (800, 560), (750, 570), (720, 558)]),
    ('4041251', -60, [(397, 55), (440, 50), (505, 55), (480, 100), (430, 116), (405, 92)]),
]


def cut(photo, pts):
    im = cv2.imread(f'{SRC}/big-{photo}.jpg')
    pts = (np.array(pts) * S).astype(int)
    x, y, w, h = cv2.boundingRect(pts)
    x0, y0 = max(0, x - 40), max(0, y - 40)
    c = im[y0:y + h + 40, x0:x + w + 40]
    poly = np.zeros(c.shape[:2], np.uint8)
    cv2.fillPoly(poly, [pts - [x0, y0]], 1)
    r = int(max(w, h) * 0.05) | 1
    outer, inner = cv2.dilate(poly, np.ones((r, r), np.uint8)), cv2.erode(poly, np.ones((r * 4 | 1,) * 2, np.uint8))
    m = np.where(inner > 0, cv2.GC_FGD, np.where(poly > 0, cv2.GC_PR_FGD, np.where(outer > 0, cv2.GC_PR_BGD, cv2.GC_BGD))).astype(np.uint8)
    cv2.grabCut(c, m, None, np.zeros((1, 65)), np.zeros((1, 65)), 8, cv2.GC_INIT_WITH_MASK)
    fg = ((m == 1) | (m == 3)).astype(np.uint8)
    _, lab, st, _ = cv2.connectedComponentsWithStats(fg)
    fg = (lab == 1 + np.argmax(st[1:, 4])).astype(np.uint8)
    k = max(w, h) / 70
    fg = (cv2.GaussianBlur(cv2.morphologyEx(fg, cv2.MORPH_CLOSE, np.ones((21, 21), np.uint8)).astype(np.float32), (0, 0), k) > 0.56).astype(np.uint8)  # a petal's rim is smooth
    inside = cv2.erode(fg, np.ones((11, 11), np.uint8))
    # the petal's own colour runs on past the rim, so no pale paper shows there
    col = cv2.inpaint(c, (1 - inside) * cv2.dilate(fg, np.ones((31, 31), np.uint8)), 5, cv2.INPAINT_TELEA)
    return col, cv2.GaussianBlur(fg.astype(np.float32), (0, 0), k * 0.45)


sheet = np.zeros((CELL * ROWS, CELL * COLS, 4), np.float32)
for i, (photo, turn, pts) in enumerate(PETALS):
    col, a = cut(photo, pts)
    lab = cv2.cvtColor(col.astype(np.float32) / 255, cv2.COLOR_BGR2LAB)
    on = a > 0.9
    L = lab[..., 0] / np.percentile(lab[..., 0][on], 97)
    broad = cv2.GaussianBlur(L, (0, 0), max(a.shape) / 60)
    L = np.clip(L + (L - broad) * 0.8, 0, 1.0)  # the veins have to survive at 30px
    ch = np.hypot(lab[..., 1], lab[..., 2])
    g = np.clip((ch - 6) / (np.percentile(ch[on], 85) - 6), 0, 1)
    h, w = a.shape
    R = CELL * 0.41 / (np.hypot(*(np.array(np.where(a > 0.5)) - np.array([[h / 2], [w / 2]]))).max())
    M = cv2.getRotationMatrix2D((w / 2, h / 2), turn, 1)
    k = max(w, h) * 2
    M[:, 2] += [k / 2 - w / 2, k / 2 - h / 2]
    size = int(round(k * R))
    lay = []
    for ch1, mode in ((L, cv2.BORDER_REPLICATE), (g, cv2.BORDER_REPLICATE), (a, cv2.BORDER_CONSTANT)):
        t = cv2.warpAffine(ch1.astype(np.float32), M, (k, k), flags=cv2.INTER_CUBIC, borderMode=mode)
        lay.append(cv2.resize(t, (size, size), interpolation=cv2.INTER_AREA))
    o = (size - CELL) // 2
    L, g, a = (t[o:o + CELL, o:o + CELL] if size >= CELL else cv2.copyMakeBorder(t, -o, CELL - size + o, -o, CELL - size + o, cv2.BORDER_REPLICATE) for t in lay)
    y, x = (i // COLS) * CELL, (i % COLS) * CELL
    sheet[y:y + CELL, x:x + CELL] = np.dstack([L, g, L, np.clip(a, 0, 1)])
Image.fromarray((np.clip(sheet, 0, 1) * 255).astype(np.uint8)).save(OUT, quality=66, alpha_quality=70, method=6)
