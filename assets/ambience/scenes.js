/* Florea's seasons: which scene, in which colours. The engine is ambience.js, the same file in the three shops. */

/** Winter: thin snow, and a few rose petals in the shop's own colours. */
const winter = ({ dark }) => ({
    kind: 'fall',
    air: dark ? { top: '#2d202c', topBy: 0.18, bottom: '#3a2638', bottomBy: 0.06, mist: 0.1 } : { top: '#a98fae', topBy: 0.2, bottom: '#c9a2b4', bottomBy: 0.06, mist: 0.14 },
    snow: { sheet: 'snow.webp', density: 0.42, size: 10, speed: 40, strength: dark ? 0.85 : 0.97, light: '#ffffff', shade: dark ? '#b79fbb' : '#c3a6bd' },
    pieces: { sheet: 'petals.webp', cols: 4, rows: 2, count: 27, least: 24, size: 46, speed: 47, colours: ['#ef9ab2', '#d8557c', '#a12c50', '#c3a3e6', '#f6b9c1'], pale: '#fff1e8', key: '#fff4ec', room: dark ? '#8d7790' : '#e6d0d8' },
    wind: 13,
    gust: 44,
    calmTo: 0.5,
    fadeTop: 24,
    fadeBottom: 40,
});

export const HOST = '.hero';
export const BEHIND = '.hero-shade'; // over the photo, under the words and the buttons
export const WORDS = ['.hero .eyebrow, .hero-title', '.hero-sub'];
export const scenes = { winter };
