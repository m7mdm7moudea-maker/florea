"""The snow sheet of the season ambience: 16 flakes, none drawn by hand and none a disc.

The crystals are stellar dendrites: six arms, side branches at 60 degrees, every length its own. A falling flake is mostly a
clump, so 12 cells are clumps of several crystals turned in space and caught on one another, and 4 are single crystals.
    python scripts/ambience/build-snow.py <out.webp>
RGB = light on the flake, alpha = how much of it there is. Our own work, no licence needed.
"""
import sys
import cv2
import numpy as np
from PIL import Image

CELL, GRID = 128, 4
rng = np.random.default_rng(20261215)


def crystal(n=512):
    """A stellar dendrite: one arm with paired side branches at 60 degrees, repeated six times, as the ice lattice does.
    Every crystal draws its own lengths, so no two are alike; the six arms differ a little, as they do in nature."""
    img = np.zeros((n, n), np.float32)
    c, R = n / 2, n * 0.46
    joints = np.sort(rng.uniform(0.12, 0.95, int(rng.integers(7, 12))))
    reach = np.sin(np.pi * np.clip(joints, 0, 1) ** rng.uniform(0.6, 1.5)) * rng.uniform(0.22, 0.42) + 0.04
    plate = rng.uniform(0.05, 0.2)

    def line(p, q, w, v):
        one = np.zeros_like(img)
        cv2.line(one, tuple(int(x * 16) for x in p), tuple(int(x * 16) for x in q), v, max(1, int(round(w))), cv2.LINE_AA, 4)
        np.maximum(img, one, out=img)

    for arm in range(6):
        t = np.pi / 3 * arm
        grow = rng.uniform(0.86, 1.0)
        at = lambda r, o=0.0, s=0.0: (c + R * grow * (r * np.cos(t) + s * np.cos(t + o)), c + R * grow * (r * np.sin(t) + s * np.sin(t + o)))
        line(at(0), at(1), 6, 1.0)
        for r, l in zip(joints, reach):
            l = min(l, 1.05 - r * 0.6) * rng.uniform(0.75, 1.1)
            for side in (1, -1):
                o = side * np.pi / 3
                line(at(r), at(r, o, l), 4, 0.85)
                for f in np.arange(0.25, 0.95, 0.2):  # the finest needles run along the arm
                    tip = l * (1 - f) * 0.5
                    a = at(r, o, l * f)
                    line(a, (a[0] + R * grow * tip * np.cos(t), a[1] + R * grow * tip * np.sin(t)), 2.4, 0.65)
    hexagon = np.array([[c + R * plate * np.cos(np.pi / 3 * k), c + R * plate * np.sin(np.pi / 3 * k)] for k in range(6)])
    cv2.fillConvexPoly(img, hexagon.astype(np.int32), 0.9, cv2.LINE_AA)
    return cv2.GaussianBlur(img, (0, 0), 1.2)


CRYSTALS = [crystal() for _ in range(14)]


def put(canvas, depth, img, at, size, spin, tilt, axis):
    """One crystal turned in space: spun in its own plane, then leant back around `axis`."""
    h = img.shape[0] / 2
    c, s = np.cos(spin), np.sin(spin)
    lean = np.array([[np.cos(axis), -np.sin(axis)], [np.sin(axis), np.cos(axis)]]) @ np.diag([1, np.cos(tilt)]) @ np.array([[np.cos(axis), np.sin(axis)], [-np.sin(axis), np.cos(axis)]])
    a = lean @ np.array([[c, -s], [s, c]]) * (size / h)
    m = np.hstack([a, (np.array(at) - a @ [h, h]).reshape(2, 1)])
    w = cv2.warpAffine(img, m, canvas.shape[::-1], flags=cv2.INTER_AREA)
    light = 0.72 + 0.28 * np.cos(tilt) + rng.uniform(-0.1, 0.06)
    depth[:] = np.where(w > 0.05, depth * (1 - np.clip(w, 0, 1) * 0.75) + light * np.clip(w, 0, 1) * 0.75, depth)
    canvas[:] = canvas + w * (1 - 0.35 * np.clip(canvas, 0, 1))


def flake(i):
    S = CELL * 4
    cov, light = np.zeros((S, S), np.float32), np.full((S, S), 0.8, np.float32)
    if i < 4:  # a single crystal, a little off the flat
        put(cov, light, CRYSTALS[i], (S / 2, S / 2), S * 0.4, rng.uniform(0, 1), rng.uniform(0.2, 0.9), rng.uniform(0, 3))
        cov = np.clip(cov, 0, 1)
        soft = 1.6
    else:  # a clump: small crystals land around earlier ones, so the outline is a chance one, ragged and open
        pts = [np.zeros(2)]
        lean, squash = rng.uniform(0, np.pi), rng.uniform(0.78, 1)
        for k in range(int(rng.integers(38, 74))):
            t = rng.uniform(0, 2 * np.pi)
            step = rng.uniform(0.03, 0.085) * S
            pts.append(pts[int(rng.integers(len(pts)))] + step * np.array([np.cos(t), squash * np.sin(t)]))
        pts = np.array(pts) - np.mean(pts, 0)
        far = np.hypot(*pts.T)
        pts = pts * min(1.4, S * 0.33 / np.percentile(far, 92))
        c, s = np.cos(lean), np.sin(lean)
        pts = pts @ np.array([[c, s], [-s, c]]) + S / 2
        for p in pts:
            if np.hypot(*(p - S / 2)) < S * 0.38:
                put(cov, light, CRYSTALS[int(rng.integers(len(CRYSTALS)))], p, S * rng.uniform(0.05, 0.115), rng.uniform(0, 6), rng.uniform(0, 1.35), rng.uniform(0, 3))
        # dense in the middle, thinning to a fluffy rim
        rim = np.hypot(*np.meshgrid(np.arange(S) - S / 2, np.arange(S) - S / 2)) / (S * 0.36)
        cov = 1 - np.exp(-(1.9 - 1.3 * np.clip(rim, 0, 1)) * cov)
        cov = (0.7 * cov + 0.5 * cv2.GaussianBlur(cov, (0, 0), S / 40)).astype(np.float32)
        soft = 2.6
    # light comes from above: the underside of the clump keeps a little shade
    body = cv2.GaussianBlur(cov, (0, 0), S / 22)
    gy = cv2.Sobel(body, cv2.CV_32F, 0, 1, ksize=5)
    light = np.clip(light + gy / (np.abs(gy).max() + 1e-6) * 0.22, 0.4, 1)
    cov = cv2.GaussianBlur(cov, (0, 0), soft)
    light = cv2.GaussianBlur(light, (0, 0), soft)
    return cv2.resize(light, (CELL, CELL), interpolation=cv2.INTER_AREA), cv2.resize(np.clip(cov, 0, 1), (CELL, CELL), interpolation=cv2.INTER_AREA)


sheet = np.zeros((CELL * GRID, CELL * GRID, 4), np.uint8)
for i in range(GRID * GRID):
    l, a = flake(i)
    y, x = (i // GRID) * CELL, (i % GRID) * CELL
    sheet[y:y + CELL, x:x + CELL, :3] = (l * 255).astype(np.uint8)[..., None]
    sheet[y:y + CELL, x:x + CELL, 3] = (a * 255).astype(np.uint8)
Image.fromarray(sheet).save(sys.argv[1], quality=70, alpha_quality=80, method=6)
