"""The branches whose shade moves on the wall in the summer look: stems drawn here, leaves from our own leaves.webp (CC0 scans).

    python scripts/ambience/build-branches.py assets/ambience/leaves.webp assets/ambience/branches.webp

Two branches side by side, each 512 x 512 and hanging from the top middle. Only how dark it is counts (R), so it is grey.
"""
import sys
import cv2
import numpy as np
from PIL import Image

SRC, OUT = sys.argv[1:3]
S = 512
K = 2  # drawn larger, then made smaller
sheet = np.asarray(Image.open(SRC))[..., 3].astype(np.float32) / 255
cell = [sheet[r * 192:(r + 1) * 192, c * 192:(c + 1) * 192] for r in (1, 2) for c in range(4)]


def branch(seed, kinds, reach):
    rng = np.random.default_rng(seed)
    art = np.zeros((S * K, S * K), np.float32)

    def leaf(x, y, angle, size):
        c = cell[kinds[rng.integers(len(kinds))]]
        m = cv2.getRotationMatrix2D((96, 12), np.degrees(-angle), size / 168)  # turned about the end of its stem
        c = np.flipud(c)
        m[:, 2] += np.array([x - 96, y - 12])
        narrow = rng.uniform(0.6, 1)  # some are seen from the side
        c = cv2.warpAffine(c, np.float32([[narrow, 0, 96 * (1 - narrow)], [0, 1, 0]]), (192, 192))
        np.maximum(art, cv2.warpAffine(c, m, (S * K, S * K)) * rng.uniform(0.82, 1), out=art)

    def stem(x, y, angle, length, thick, depth):
        bend = rng.uniform(-0.5, 0.5) / length
        step, side, since = 5, rng.choice([-1, 1]), 0
        for i in range(int(length / step)):
            nx, ny = x + np.sin(angle) * step, y + np.cos(angle) * step
            part = i * step / length
            cv2.line(art, (int(x * 8), int(y * 8)), (int(nx * 8), int(ny * 8)), 1.0, max(1, int(thick * (1 - part * 0.75))), cv2.LINE_AA, 3)
            x, y, angle, since = nx, ny, angle + bend * step, since + step
            gap = 30 if depth else 64
            if since > gap * rng.uniform(0.8, 1.25) and part > 0.1:
                since, side = 0, -side
                if depth:
                    leaf(x, y, angle + side * rng.uniform(0.7, 1.15), rng.uniform(88, 128) * (1 - part * 0.3))
                else:
                    stem(x, y, angle + side * rng.uniform(0.6, 1.0), length * rng.uniform(0.36, 0.5) * (1.1 - part * 0.5), thick * 0.5, 1)
        leaf(x, y, angle, 100)

    stem(S * K / 2, 0, 0.0, S * K * reach, 9, 0)
    return cv2.resize(art, (S, S), interpolation=cv2.INTER_AREA)


both = np.hstack([branch(5, (0, 1, 2, 3), 0.74), branch(12, (4, 5, 6, 7), 0.78)])
# clean edges all round: nothing is cut off where the picture ends
edge = np.ones(S, np.float32)
ramp = np.linspace(0, 1, 16, dtype=np.float32)
edge[:16], edge[-16:] = ramp, ramp[::-1]
down = np.ones(S, np.float32)
down[-16:] = ramp[::-1]
both *= np.hstack([edge, edge])[None, :] * down[:, None]
Image.fromarray((both * 255).astype(np.uint8)).convert("RGB").save(OUT, quality=70, method=6)
