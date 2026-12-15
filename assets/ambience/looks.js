/*
 * The looks of the seasons and the occasions: which things fall, shine or hang in each. ONE file, the same in the three
 * shops; a shop gives its palette and adds or replaces looks of its own (scenes.js). The names shown in the dashboard are
 * in looks.json, and a test keeps the two in step.
 */

/** Cells of leaves.webp. */
const MAPLE = [0, 1, 2, 3];
const BEECH = [4, 5, 6, 7];
const LONG = [8, 9, 10, 11];

/** The parts a look is put together from, in the shop's colours (by day or by night). */
export function parts(p) {
    const lit = { pale: p.pale, key: p.key, room: p.room };
    return {
        scene: (more) => ({ kind: 'fall', wind: 14, gust: 44, calmTo: p.calmTo ?? 0.45, fadeTop: p.fadeTop ?? 30, fadeBottom: p.fadeBottom ?? 50, ...more }),
        snow: (more) => ({ sheet: 'snow.webp', density: 0.5, size: 10, speed: 42, strength: 0.95, light: '#fffdfb', shade: p.frost, ...more }),
        petals: (colours, more) => ({ kind: 'petal', sheet: 'petals.webp', cols: 4, rows: 2, count: 30, least: 22, size: 44, speed: 47, colours, ...lit, ...more }),
        leaves: (colours, cells, more) => ({ kind: 'leaf', sheet: 'leaves.webp', cols: 4, rows: 3, cells, count: 34, least: 20, size: 50, speed: 54, colours, ...lit, ...more }),
        foil: (more) => ({ kind: 'foil', count: 64, least: 40, size: 16, speed: 60, near: 0.7, colours: p.gold, ...lit, key: '#fff4d6', ...more }),
        dust: (more) => ({ colour: p.dust, density: 0.16, size: 2, by: 0.9, glint: 0.6, ...more }),
        lights: (more) => ({ colours: p.lamps, size: 21, gap: 96, by: p.lampsBy ?? 0.8, tall: p.tall?.lights, ...more }),
        sun: (more) => ({ from: [-0.04, -0.2], colour: p.sun, by: p.sunBy ?? 0.6, tall: p.tall?.sun, ...more }),
        shade: (more) => ({ sheet: 'branches.webp', colour: p.shade, by: p.shadeBy ?? 0.26, warm: p.sun, warmBy: p.warmBy ?? 0.16, tall: p.tall?.shade, ...more }),
    };
}

/** Every look, for a palette. `palette({ dark })` gives the colours. */
export function looks(palette) {
    const make = (build) => ({ dark = false } = {}) => {
        const p = palette({ dark });
        const a = parts(p);
        return a.scene(build(a, p));
    };
    const lamps = make((a) => ({ lights: a.lights(), dust: a.dust({ density: 0.12, fall: 3 }) }));
    const golden = make((a) => ({ dust: a.dust({ density: 0.75, size: 3, glint: 0.8, fall: 9, by: 1 }) }));
    const foil = make((a) => ({ pieces: a.foil(), dust: a.dust({ density: 0.1, fall: 8 }), gust: 30 }));
    const feast = make((a) => ({ lights: a.lights({ lines: [0.05, 0.18] }), pieces: a.foil({ count: 46, least: 28 }), gust: 30 }));

    return {
        winter: {
            snow: make((a, p) => ({ air: p.air, snow: a.snow() })),
        },
        spring: {
            blossom: make((a, p) => ({ pieces: [a.leaves(p.green, [...BEECH, 9, 10], { count: 15, least: 10, size: 36 }), a.petals(p.blossom, { count: 24, least: 17, size: 38 })] })),
            leaves: make((a, p) => ({ pieces: a.leaves(p.green, [...BEECH, ...LONG], { count: 36, least: 22, size: 40 }), gust: 56 })),
        },
        summer: {
            sun: make((a) => ({ sun: a.sun(), dust: a.dust({ density: 0.24, fall: -4 }), wind: 8, gust: 14 })),
            shade: make((a) => ({ shade: a.shade(), dust: a.dust({ density: 0.07, fall: -3, by: 0.6 }), wind: 12, gust: 34 })),
        },
        autumn: {
            leaves: make((a, p) => ({ pieces: a.leaves(p.autumn, [...BEECH, ...LONG]) })),
            maple: make((a, p) => ({ pieces: a.leaves(p.autumn, [...MAPLE, ...MAPLE, 4, 9], { size: 56 }) })),
        },
        'new-year': {
            foil,
            snow: make((a) => ({ lights: a.lights({ lines: [0.05, 0.19] }), snow: a.snow({ density: 0.42 }) })),
        },
        valentine: {
            petals: make((a, p) => ({ pieces: a.petals(p.red, { count: 28, least: 24 }) })),
            lights: make((a, p) => ({ lights: a.lights({ colours: p.blush, lines: [0.06, 0.2] }), pieces: a.petals(p.red, { count: 16, least: 13 }) })),
        },
        'mothers-day': {
            petals: make((a, p) => ({ pieces: a.petals(p.blossom, { count: 26, least: 22 }), dust: a.dust({ density: 0.08, fall: 4 }) })),
            sun: make((a, p) => ({ sun: a.sun(), pieces: a.petals(p.blossom, { count: 17, least: 14 }), dust: a.dust({ density: 0.12, fall: -3 }) })),
        },
        'sham-el-nessim': {
            blossom: make((a, p) => ({ sun: a.sun({ by: (p.sunBy ?? 0.6) * 0.8 }), pieces: [a.leaves(p.green, [...BEECH, 9, 10], { count: 15, least: 10, size: 36 }), a.petals(p.blossom, { count: 24, least: 17, size: 40 })], gust: 58 })),
            shade: make((a, p) => ({ shade: a.shade(), pieces: a.petals(p.blossom, { count: 15, least: 12, size: 38 }) })),
        },
        ramadan: { lights: lamps, gold: golden },
        'eid-fitr': { foil, lights: feast },
        'eid-adha': { foil, lights: feast },
        mawlid: { lights: lamps, gold: golden },
    };
}

/** The same weather for a narrow divider further down the page: fewer things, nothing laid over the ground. */
export function thin(scene) {
    if (scene.kind === 'glass') return { ...scene, fadeTop: 34, fadeBottom: 34 };
    const { air, view, shade, sun, ...s } = scene;
    void air, view;
    const some = (p) => ({ ...p, count: p.count * 0.6, least: 6, size: p.size * 0.8 });
    return {
        ...s,
        ...(s.snow && { snow: { ...s.snow, density: s.snow.density * 0.75, least: 24 } }),
        ...(s.pieces && { pieces: [s.pieces].flat().map(some) }),
        ...(s.lights && { lights: { ...s.lights, lines: [0.1], size: s.lights.size * 0.7 } }),
        ...(!s.snow && !s.pieces && !s.lights && (sun || shade) && { ...(sun && { sun }), ...(shade && { shade: { ...shade, size: 1.5 } }) }),
        fadeTop: 24,
        fadeBottom: 24,
    };
}
