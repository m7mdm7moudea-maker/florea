/* Florea's seasons: the colours, the looks that are hers alone, and where they show. Engine: ambience.js; shared looks: looks.js. */

const palette = ({ dark }) => ({
    pale: '#fff1e8',
    key: '#fff4ec',
    room: dark ? '#8d7790' : '#e6d0d8',
    frost: dark ? '#b79fbb' : '#c3a6bd',
    air: dark ? { top: '#2d202c', topBy: 0.18, bottom: '#3a2638', bottomBy: 0.06, mist: 0.1 } : { top: '#a98fae', topBy: 0.2, bottom: '#c9a2b4', bottomBy: 0.06, mist: 0.14 },
    blossom: ['#ef9ab2', '#f6b9c1', '#d8557c', '#c3a3e6', '#fbd7d9'],
    red: ['#a12c50', '#c22a4b', '#8a1c3c', '#d8557c'],
    green: [['#b4cc90', '#7ea066'], ['#cfdfa4', '#96b56f'], ['#a3bd86', '#6f9160']],
    autumn: [['#dfa35e', '#a6573a'], ['#cd8160', '#8a3f4d'], ['#e6bd78', '#bd7541'], ['#b86a7c', '#6d3350']],
    gold: [['#f0cd84', '#8d5f2a'], ['#f3d5a8', '#a06f4a'], ['#eeb0bd', '#a24a66']],
    dust: dark ? '#ffd9a0' : '#fff3d0',
    lamps: ['#ffc98a', '#ffb3a6', '#ffdba8'],
    blush: ['#ff9fb0', '#ffc2b4', '#ffd3a8'],
    sun: dark ? '#ffcf96' : '#fff0cf',
    sunBy: dark ? 0.42 : 0.62,
    shade: dark ? '#1d1120' : '#6d3350',
    shadeBy: dark ? 0.6 : 0.46,
    warmBy: 0.2,
    fadeTop: 24,
    fadeBottom: 40,
    calmTo: 0.3,
    // on a phone the words are above and the flowers below: the light goes down to the flowers
    tall: { lights: { lines: [0.5, 0.56, 0.62] }, shade: { from: [0, 0.42] }, sun: { from: [-0.2, 0.1] } },
});

export function scenes({ looks, parts }) {
    const all = looks(palette);
    const own = (build) => (at = {}) => {
        const p = palette(at);
        const a = parts(p);
        return a.scene(build(a, p));
    };
    const rose = ['#ef9ab2', '#d8557c', '#a12c50', '#c3a3e6', '#f6b9c1'];
    return {
        ...all,
        // thin snow, and a few rose petals in the shop's own colours
        winter: {
            petals: own((a, p) => ({ air: p.air, snow: a.snow({ density: 0.42, speed: 40 }), pieces: a.petals(rose, { count: 27, least: 24, size: 46 }) })),
            snow: all.winter.snow,
        },
        autumn: {
            petals: own((a, p) => ({ pieces: [a.leaves(p.autumn, [4, 5, 6, 8, 9, 11], { count: 28, least: 14, size: 48 }), a.petals(['#d9a08f', '#b86a7c', '#e3bfa0', '#8a3f4d'], { count: 20, least: 14, size: 40 })] })),
            maple: all.autumn.maple,
        },
    };
}

export const HOST = '.hero';
export const BEHIND = '.hero-shade'; // over the photo, under the words and the buttons
export const WORDS = ['.hero .eyebrow, .hero-title', '.hero-sub'];
export const GROUND = { up: 16, deep: 16 }; // a strip of floor that ends behind the crochet edge
export const DIVIDERS = [{ at: '.cta', words: ['.cta h2, .cta p'], dark: true }];
export const BUTTON = `.season-btn{bottom:22px;inset-inline-end:16px;background:rgba(255,250,243,.82);color:#4a2c43}html[data-scheme=dark] .season-btn{background:rgba(45,32,44,.62);color:#f7efe7}`;
