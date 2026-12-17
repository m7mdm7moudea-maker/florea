"""The snow sheet of the season ambience: 12 snow crystals that read as snowflakes at 16 to 30 px, and 4 soft flakes.

A crystal is one arm, its side branches at 60 degrees, turned six times: perfectly even, as people picture a snowflake. The
lines are thick on purpose: what is fine on the sheet is gone at the size it falls at. The soft flakes are for the distance
and for the snow a hand stirs up.
    python scripts/ambience/build-snow.py <out.webp>
RGB = light on the flake (a ridge along every arm, a cooler edge), alpha = how much of it there is. Our own work.
"""
import sys
import cv2
import numpy as np
from PIL import Image

CELL, GRID, BIG = 128, 4, 1024
rng = np.random.default_rng(20261217)

# Every crystal: the arm (how thick at the root and at the tip), its branches (where, how long, how thick), the plate in the
# middle (radius, and whether it is open), and what sits at the end of the arm.
CRYSTALS = [
    dict(arm=(.075, .05), twigs=[(.42, .30, .05), (.66, .22, .045)], plate=(.15, True)),
    dict(arm=(.07, .05), twigs=[(.30, .20, .05), (.52, .30, .05), (.74, .20, .045)], plate=(.10, False)),
    dict(arm=(.08, .06), twigs=[(.58, .30, .055)], plate=(.24, True), end='fork'),
    dict(arm=(.07, .05), twigs=[(.48, .26, .05)], plate=(.17, False), end='hex'),
    dict(arm=(.06, .04), twigs=[(.26, .16, .042), (.42, .25, .042), (.58, .27, .042), (.74, .20, .04), (.88, .10, .035)], plate=(.08, False)),
    dict(arm=(.10, .05), twigs=[(.36, .34, .06)], plate=(.14, False), end='dot'),
    dict(arm=(.07, .05), twigs=[(.40, .18, .05), (.68, .30, .05)], plate=(.22, True), end='fork'),
    dict(arm=(.085, .05), twigs=[(.46, .38, .055), (.72, .17, .045)], plate=(.12, False)),
    dict(arm=(.07, .055), twigs=[(.34, .24, .05), (.60, .16, .045)], plate=(.16, True), end='hex'),
    dict(arm=(.065, .045), twigs=[(.50, .20, .045), (.64, .24, .045), (.78, .18, .04)], plate=(.28, True)),
    dict(arm=(.09, .06), twigs=[(.52, .28, .06)], plate=(.18, False), end='dot'),
    dict(arm=(.07, .05), twigs=[(.32, .32, .05), (.56, .20, .05), (.78, .13, .045)], plate=(.11, True)),
]


def crystal(spec):
    n, c, R = BIG, BIG / 2, BIG * 0.455
    img = np.zeros((n, n), np.uint8)

    def line(p, q, w0, w1):
        """A line that tapers, with round ends."""
        for f in np.linspace(0, 1, 60):
            x = p + (q - p) * f
            cv2.circle(img, (int(x[0] * 16), int(x[1] * 16)), int((w0 + (w1 - w0) * f) * R / 2 * 16), 255, -1, cv2.LINE_AA, 4)

    def hexagon(at, r, turn, thick=None):
        pts = np.array([at + r * np.array([np.cos(turn + np.pi / 3 * k), np.sin(turn + np.pi / 3 * k)]) for k in range(6)])
        if thick is None:
            cv2.fillConvexPoly(img, (pts * 16).astype(np.int32), 255, cv2.LINE_AA, 4)
        else:
            for k in range(6):
                line(pts[k], pts[(k + 1) % 6], thick, thick)

    for k in range(6):
        t = np.pi / 3 * k + np.pi / 6
        way = lambda a: np.array([np.cos(a), np.sin(a)])
        at = lambda r: np.array([c, c]) + way(t) * R * r
        end = spec.get('end')
        reach = {'hex': .86, 'dot': .9}.get(end, .97)
        line(at(0), at(reach), *spec['arm'])
        for r, l, w in spec['twigs']:
            for side in (1, -1):
                line(at(r), at(r) + way(t + side * np.pi / 3) * R * l, w, w * .8)
        if end == 'fork':
            for side in (1, -1):
                line(at(.82), at(.82) + way(t + side * np.pi / 3) * R * .13, .05, .045)
        elif end == 'hex':
            hexagon(at(.88), R * .09, t)
        elif end == 'dot':
            cv2.circle(img, tuple(int(v * 16) for v in at(.91)), int(R * .062 * 16), 255, -1, cv2.LINE_AA, 4)
    r, hollow = spec['plate']
    hexagon(np.array([c, c]), R * r, np.pi / 6, .055 if hollow else None)

    # ice: a bright ridge along the middle of every arm, and a little less light on its edges and underneath
    deep = cv2.distanceTransform((img > 127).astype(np.uint8), cv2.DIST_L2, 5)
    ridge = np.clip(deep / (R * .026), 0, 1)
    soft = cv2.GaussianBlur(img.astype(np.float32) / 255, (0, 0), n / 130)
    up = cv2.Sobel(soft, cv2.CV_32F, 0, 1, ksize=5)
    light = np.clip(.66 + .34 * ridge + .2 * up / (np.abs(up).max() + 1e-6), .4, 1)
    return light, img.astype(np.float32) / 255


def fluff():
    """A soft flake: a few round tufts close together, so it is round from afar and still not a disc."""
    n = BIG
    y, x = np.mgrid[0:n, 0:n].astype(np.float32)
    a = np.zeros((n, n), np.float32)
    for k in range(9):
        t, far = rng.uniform(0, 2 * np.pi), (0 if k == 0 else rng.uniform(.06, .17) * n)
        r = rng.uniform(.11, .17) * n
        d = np.hypot(x - n / 2 - far * np.cos(t), y - n / 2 - far * np.sin(t)) / r
        a = 1 - (1 - a) * (1 - .8 * np.exp(-d * d * 1.1))
    light = np.clip(1.02 - .22 * np.clip((y - n / 2) / (n * .3), 0, 1), 0, 1)
    return light, np.clip(a * 1.15, 0, 1)


sheet = np.zeros((CELL * GRID, CELL * GRID, 4), np.uint8)
for i in range(GRID * GRID):
    light, a = crystal(CRYSTALS[i]) if i < len(CRYSTALS) else fluff()
    light, a = (cv2.resize(m.astype(np.float32), (CELL, CELL), interpolation=cv2.INTER_AREA) for m in (light, a))
    y, x = (i // GRID) * CELL, (i % GRID) * CELL
    sheet[y:y + CELL, x:x + CELL, :3] = (np.clip(light, 0, 1) * 255).astype(np.uint8)[..., None]
    sheet[y:y + CELL, x:x + CELL, 3] = (np.clip(a, 0, 1) * 255).astype(np.uint8)
Image.fromarray(sheet).save(sys.argv[1], quality=60, alpha_quality=70, method=6)
