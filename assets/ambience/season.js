/*
 * The season of the day on a shop's home page: what to show, where, and the visitor's own button. ONE file, the same in the
 * three shops. The shop calls start() once its page has loaded and is quiet; the drawing (ambience.js) and the looks are
 * fetched only when there is something to show.
 *
 * settings, as the dashboard saves them:
 *   mode    off | auto (by the date) | fixed
 *   fixed   the season or occasion shown in `fixed`
 *   looks   { winter: 'snow', ramadan: 'off', … }: the look of each, `off` leaves it out of `auto`
 *   play    once | loop, and `seconds` for once
 *   amount  calm | medium | full        clarity  30…100
 *   hero, dividers   where it shows
 *   pile    what falls stays at the foot of the banner until the visitor brushes it away
 */

const VERSION = new URL(import.meta.url).search;
const KEY = 'season-ambience';

/* ───────────────────────────────── the date ───────────────────────────────── */

const num = (parts, type) => +parts.find((p) => p.type === type).value;

/** Day, month and year in Egypt, whatever the visitor's clock says; and the same day in the Hijri calendar (Umm al-Qura). */
export function dayOf(date) {
    const read = (calendar) => new Intl.DateTimeFormat(`en-u-ca-${calendar}-nu-latn`, { timeZone: 'Africa/Cairo', day: 'numeric', month: 'numeric', year: 'numeric' }).formatToParts(date);
    const g = read('gregory');
    const out = { d: num(g, 'day'), m: num(g, 'month'), y: num(g, 'year'), hd: 0, hm: 0 };
    try {
        const h = read('islamic-umalqura');
        Object.assign(out, { hd: num(h, 'day'), hm: num(h, 'month') });
    } catch {
        /* a browser without the calendar shows the season of the year instead */
    }
    return out;
}

/** Sham el-Nessim is the Monday after the Coptic Easter (Meeus, Julian calendar + 13 days until 2099). UTC midnight. */
export function shamElNessim(y) {
    const d = (19 * (y % 19) + 15) % 30;
    const e = (2 * (y % 4) + 4 * (y % 7) - d + 34) % 7;
    const n = d + e + 114;
    return Date.UTC(y, ((n / 31) | 0) - 1, (n % 31) + 1 + 13 + 1);
}

const inside = (t, from, to) => {
    const at = t.m * 100 + t.d;
    return from <= to ? at >= from && at <= to : at >= from || at <= to;
};

/** When each one is on. The occasions come first: the first that fits is the one shown. */
export const WHEN = {
    'eid-fitr': (t) => t.hm === 10 && t.hd <= 4,
    'eid-adha': (t) => t.hm === 12 && t.hd >= 8 && t.hd <= 13,
    ramadan: (t) => t.hm === 9,
    'sham-el-nessim': (t) => {
        const days = (shamElNessim(t.y) - Date.UTC(t.y, t.m - 1, t.d)) / 864e5;
        return days >= 0 && days <= 4;
    },
    'mothers-day': (t) => inside(t, 314, 321),
    valentine: (t) => inside(t, 209, 214) || inside(t, 1102, 1104),
    'new-year': (t) => inside(t, 1226, 103),
    mawlid: (t) => t.hm === 3 && t.hd >= 10 && t.hd <= 12,
    winter: (t) => inside(t, 1201, 229),
    spring: (t) => inside(t, 301, 531),
    summer: (t) => inside(t, 601, 915),
    autumn: (t) => inside(t, 916, 1130),
};

/** What to show on this day: { key, look }, or null. */
export function choose(settings, date = new Date()) {
    if (!settings || settings.mode === 'off' || !settings.mode) return null;
    const look = (key) => settings.looks?.[key];
    if (settings.mode === 'fixed') return WHEN[settings.fixed] ? { key: settings.fixed, look: look(settings.fixed) } : null;
    const t = dayOf(date);
    const key = Object.keys(WHEN).find((k) => look(k) !== 'off' && WHEN[k](t));
    return key ? { key, look: look(key) } : null;
}

/** ?ambience=winter.snow&amount=full&clarity=80&play=loop&seconds=20 shows a look on this page only: the dashboard's preview. */
export function preview(search = location.search) {
    const q = new URLSearchParams(search);
    const [key, look] = (q.get('ambience') || '').split('.');
    if (!WHEN[key]) return null;
    const pick = (name, list) => (list.includes(q.get(name)) ? q.get(name) : undefined);
    const on = (name) => (q.has(name) ? q.get(name) !== '0' : true);
    return { mode: 'fixed', fixed: key, looks: { [key]: look }, amount: pick('amount', ['calm', 'medium', 'full']), play: pick('play', ['once', 'loop']), seconds: +q.get('seconds') || undefined, clarity: +q.get('clarity') || undefined, hero: on('banner'), dividers: on('dividers'), pile: on('pile') };
}

/* ───────────────────────────────── the visitor ───────────────────────────────── */

/** What the visitor chose, kept on this device. */
export const choice = {
    off() {
        try {
            return localStorage.getItem(KEY) === 'off';
        } catch {
            return false;
        }
    },
    set(off) {
        try {
            if (off) localStorage.setItem(KEY, 'off');
            else localStorage.removeItem(KEY);
        } catch {
            /* private window: the choice lasts as long as the page */
        }
    },
};

/**
 * A weather that passes once passes once a visit: not again at every return to the home page from a product. Opening the
 * page anew (or refreshing it) plays it, and so does the button.
 */
let played = '';
const passed = {
    is(what) {
        try {
            return played === what || (sessionStorage.getItem(KEY) === what && performance.getEntriesByType('navigation')[0]?.type !== 'reload');
        } catch {
            return false;
        }
    },
    set(what) {
        played = what;
        try {
            sessionStorage.setItem(KEY, what);
        } catch {
            /* private window */
        }
    },
};

/** May it run on this device at all? Less motion, less data, or a browser without WebGL2: the page stays as it is. */
export function allowed() {
    const c = navigator.connection;
    if (c && (c.saveData || /(^|-)2g/.test(c.effectiveType || ''))) return false;
    return !matchMedia('(prefers-reduced-motion: reduce)').matches && typeof WebGL2RenderingContext !== 'undefined' && typeof createImageBitmap === 'function';
}

const ICON = {
    // a leaf in the wind, and the same leaf crossed out
    on: '<path d="M5 19c0-8 4.500-13 14-14 .6 9-4 14-11 13.200M5 19c2-5 5-8 9-9.500"/>',
    off: '<path d="M5 19c0-8 4.500-13 14-14 .6 9-4 14-11 13.200M5 19c2-5 5-8 9-9.500M4 4l16 16"/>',
};

/** The canvas goes right over the picture `behind`, or under everything when there is none (null: last in its parent). */
const over = (el, behind) => {
    const under = behind && el.querySelector(behind);
    return under ? under.nextSibling : el.firstChild;
};

/** Is a window open over the page: an offer, the bag, a photo? Panels that wait outside the screen do not count. */
export function covered() {
    return [...document.querySelectorAll('dialog[open], [role="dialog"], [role="alertdialog"]')].some((d) => {
        const b = d.getBoundingClientRect();
        return b.width && b.height && b.right > 0 && b.left < innerWidth && b.bottom > 0 && b.top < innerHeight && getComputedStyle(d).visibility !== 'hidden';
    });
}

/* ───────────────────────────────── on the page ───────────────────────────────── */

/**
 * Starts the season of the day. Returns { close } (call it when the page goes), or null when there is nothing to show.
 * `dark()` says whether the page is dark now and `onDark(run)` calls back when that changes; `words` = { stop, play }.
 */
export async function start({ settings, dark = () => false, onDark, words, date }) {
    const trial = preview();
    const set = { amount: 'calm', clarity: 100, play: 'once', seconds: 14, hero: true, dividers: true, pile: true };
    for (const [k, v] of Object.entries(trial || settings || {})) if (v !== undefined && v !== null) set[k] = v;
    const pick = choose(set, date);
    if (!pick || !allowed() || (!set.hero && !set.dividers)) return null;

    const shop = await import(`./scenes.js${VERSION}`);
    const host = document.querySelector(shop.HOST);
    if (!host) return null;
    // the looks and the drawing come only when it plays: a visitor who stopped it downloads neither
    let kit;
    const need = () =>
        (kit ??= Promise.all([import(`./looks.js${VERSION}`), import(`./ambience.js${VERSION}`)]).then(([{ looks, parts, thin }, { mount, weak }]) => {
            const of = shop.scenes({ looks, parts })[pick.key];
            return { build: of[pick.look] || Object.values(of)[0], thin, mount, weak };
        }));

    const once = set.play === 'loop' ? 0 : Math.min(60, Math.max(8, +set.seconds || 14));
    const same = { level: set.amount, once, clarity: Math.min(100, Math.max(30, +set.clarity || 100)) / 100, now: true };
    let live = new Map(); // host element → what runs there
    const left = new Set(); // what the stop button is still blowing away
    let eye;
    let closed = false;
    let on = false; // as the visitor sees it: playing, or waiting further down the page

    const tell = () => {
        host.dataset.ambience = on ? 'on' : 'off';
        button?.();
    };
    // it waits behind an open window and goes on from where it was: the visitor misses none of it
    let held = false;
    const mind = () => {
        const now = live.size > 0 && covered();
        if (now === held) return;
        held = now;
        live.forEach((v) => (held ? v.pause() : v.play()));
    };
    const watch = setInterval(mind, 250);
    const put = (el, mount, scene, more) => {
        if (closed || live.has(el)) return;
        live.set(el, {
            ...mount(el, {
                scene: scene(),
                ...same,
                ...more,
                onstate: (s) => {
                    if (left.has(scene)) return; // the visitor stopped this one: the next may have begun already
                    if (s === 'off') {
                        live.delete(el);
                        if (el === host) on = false; // passed once, or could not run: the button offers it again
                    }
                    tell();
                },
            }),
            scene,
        });
        if (held) live.get(el).pause();
        else mind();
    };
    const go = async () => {
        on = true;
        later?.();
        tell();
        const { build, thin, mount, weak } = await need();
        if (closed || !on) return;
        if (set.hero) {
            put(host, mount, () => build({ dark: dark() }), { calm: shop.WORDS, before: over(host, shop.BEHIND), ground: set.pile ? shop.GROUND : undefined });
        }
        if (!set.dividers || weak()) return; // a weak phone gets the banner only
        eye?.disconnect();
        eye = new IntersectionObserver(
            (seen) =>
                seen.forEach(({ isIntersecting, target }) => {
                    if (!isIntersecting) return;
                    eye.unobserve(target);
                    const d = shop.DIVIDERS.find((one) => target.matches(one.at));
                    if (getComputedStyle(target).position === 'static') target.style.position = 'relative';
                    put(target, mount, () => thin(build({ dark: d.dark ?? dark() })), { calm: d.words, before: over(target, d.behind) });
                }),
            { threshold: 0.35 },
        );
        for (const d of shop.DIVIDERS) document.querySelectorAll(d.at).forEach((el) => eye.observe(el));
    };
    const halt = (gently) => {
        eye?.disconnect();
        [...live.values()].forEach((v) => {
            if (gently) left.add(v.scene);
            gently ? v.leave() : v.close();
        });
        live = new Map();
        on = false;
        tell();
    };

    let button = null;
    let later = null;
    let hush;
    let b;
    if (words) {
        b = document.createElement('button');
        b.type = 'button';
        b.className = 'season-btn';
        b.style.cssText = `position:absolute;z-index:6;width:44px;height:44px;padding:0;border:0;border-radius:50%;display:grid;place-items:center;cursor:pointer`;
        const css = document.createElement('style');
        css.textContent = `.season-btn span{position:absolute;inset-inline-end:0;bottom:calc(100% + 8px);padding:5px 12px;border-radius:99px;background:#fffaf3;color:#3a2430;box-shadow:0 2px 12px rgba(40,24,32,.18);font-size:13px;line-height:1.6;white-space:nowrap;opacity:0;visibility:hidden;transition:opacity .4s,visibility .4s}.season-btn.say span{opacity:1;visibility:visible}@media(hover:hover){.season-btn:hover span{opacity:1;visibility:visible}}${shop.BUTTON}`;
        const label = document.createElement('span');
        label.setAttribute('aria-hidden', 'true'); // the button has the same words as its name
        b.append(css, label);
        b.addEventListener('click', () => {
            if (!trial) choice.set(on);
            if (on) halt(true);
            else go();
        });
        let quiet = false;
        button = () => {
            const say = on ? words.stop : words.play;
            b.setAttribute('aria-label', say);
            label.textContent = say;
            b.classList.toggle('say', on && !quiet);
            b.querySelector('svg')?.remove();
            b.insertAdjacentHTML('beforeend', `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICON[on ? 'on' : 'off']}</svg>`);
        };
        host.append(b);
        button();
        // it says what it is for a moment, then only the leaf stays
        later = () => {
            clearTimeout(hush);
            quiet = false;
            hush = setTimeout(() => {
                quiet = true;
                button();
            }, 7000);
        };
    }

    const what = `${pick.key}.${pick.look}`;
    if (trial || (!choice.off() && !(once && passed.is(what)))) {
        if (!trial && once) passed.set(what);
        await go();
    } else tell();
    const undo = onDark?.(() => live.forEach((v) => v.set({ scene: v.scene() })));

    return {
        pick,
        close() {
            closed = true;
            clearInterval(watch);
            clearTimeout(hush);
            halt();
            undo?.();
            b?.remove();
            delete host.dataset.ambience;
        },
    };
}
