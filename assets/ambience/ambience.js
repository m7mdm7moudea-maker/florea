/*
 * Season ambience: rain on a window, snow, petals and leaves over a shop's banner.
 *
 * ONE file, byte for byte the same in Rafeeq, Sumu and Florea. A shop passes its own colours, pictures and numbers (the
 * "scene"); nothing here knows which shop it is in. WebGL2, no libraries. The drawing runs in a worker where the browser
 * allows it, so the page's own thread stays free; the same file is the worker.
 *
 *   import { mount } from '/ambience/ambience.js'
 *   const stop = mount(host, { scene, level: 'calm' | 'medium' | 'full', once: 14, calm: '.hero-copy' })
 *
 * Page side: when it may start, when it must rest, where the words are. Stage side: the two scenes, `fall` and `glass`.
 */

const TAU = Math.PI * 2;
const mix = (a, b, t) => a + (b - a) * t;
const clamp = (v, a, b) => (v < a ? a : v > b ? b : v);
const rgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255);
const worker = typeof WorkerGlobalScope !== 'undefined' && self instanceof WorkerGlobalScope;

/** A small seeded generator: a test or a screenshot can ask for the same weather twice. */
function dice(seed) {
    let a = seed >>> 0;
    return () => {
        a = (a + 0x6d2b79f5) | 0;
        let t = Math.imul(a ^ (a >>> 15), 1 | a);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/** How many of everything, from what the owner chose. */
const AMOUNT = { calm: 0.62, medium: 1, full: 1.5 };
/** The last seconds of a weather that passes once: it thins out and the canvas fades (the page's end does the fading). */
const FADE = 3;

/** The wind: a slow drift that turns, and gusts that come and go. Never the same twice, never a jump. */
function windAt(t, base, gust) {
    const turn = Math.sin(t * 0.071) * 0.6 + Math.sin(t * 0.0313 + 1.7) * 0.4;
    const swell = Math.max(0, Math.sin(t * 0.19 + Math.sin(t * 0.083) * 2.1) * 0.65 + Math.sin(t * 0.47 + 0.8) * 0.35);
    return base * (0.55 + 0.45 * turn) + gust * swell * swell * (0.6 + 0.4 * turn);
}

/* ───────────────────────────────── the stage ───────────────────────────────── */

const HEAD = '#version 300 es\nprecision highp float;\n';
const FULL = `${HEAD}out vec2 uv; void main(){ vec2 p=vec2((gl_VertexID<<1)&2,gl_VertexID&2); uv=p; gl_Position=vec4(p*2.-1.,0.,1.); }`;

class Stage {
    constructor(canvas, init, say) {
        this.canvas = canvas;
        this.say = say;
        Object.assign(this, { w: init.w, h: init.h, dpr: init.dpr, level: init.level, lite: init.lite, calm: init.calm, scene: init.scene, base: init.base, once: init.once || 0, floor: init.floor });
        this.many = AMOUNT[this.level] ?? AMOUNT.calm;
        this.rand = dice(init.seed || (Math.random() * 1e9) | 0);
        this.step = 0; // how many times the quality has been lowered
        this.running = false;
        this.clock = 0;
        this.shown = 0;
        this.late = [];
        this.tick = this.tick.bind(this);
        const gl = canvas.getContext('webgl2', {
            alpha: true,
            premultipliedAlpha: true,
            antialias: false,
            depth: false,
            stencil: false,
            powerPreference: 'low-power',
            failIfMajorPerformanceCaveat: !init.force, // a phone that would draw this on its processor gets none of it
        });
        if (!gl) throw new Error('no-webgl2');
        this.gl = gl;
        canvas.addEventListener('webglcontextlost', (e) => {
            e.preventDefault();
            this.stop();
            this.say('gone');
        });
    }

    async open() {
        const Kind = this.scene.kind === 'glass' ? Glass : Fall;
        const part = new Kind(this);
        await part.load();
        if (this.closed) return;
        this.part = part;
        this.size(this.w, this.h, this.dpr);
        this.say('ready');
        if (this.wanted) this.go();
    }

    async picture(name) {
        const res = await fetch(new URL(name, this.base).href + this.base.slice(this.base.split('?')[0].length));
        if (!res.ok) throw new Error(`picture ${name}`);
        return createImageBitmap(await res.blob(), { premultiplyAlpha: 'none', colorSpaceConversion: 'none' });
    }

    /** A picture as a texture with its smaller copies: the blur of near and far things is read from those. */
    texture(source, { mips = true, w, h, wrap } = {}) {
        const gl = this.gl;
        const t = gl.createTexture();
        gl.bindTexture(gl.TEXTURE_2D, t);
        gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
        if (source) gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, source);
        else gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA8, w, h, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, mips && source ? gl.LINEAR_MIPMAP_LINEAR : gl.LINEAR);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
        const edge = wrap ? gl.MIRRORED_REPEAT : gl.CLAMP_TO_EDGE;
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, edge);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, edge);
        if (mips && source) gl.generateMipmap(gl.TEXTURE_2D);
        return t;
    }

    target(w, h) {
        const gl = this.gl;
        const tex = this.texture(null, { mips: false, w, h });
        const fb = gl.createFramebuffer();
        gl.bindFramebuffer(gl.FRAMEBUFFER, fb);
        gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, tex, 0);
        gl.clearColor(0, 0, 0, 0);
        gl.clear(gl.COLOR_BUFFER_BIT);
        return { tex, fb, w, h };
    }

    drop(target) {
        if (!target) return;
        this.gl.deleteFramebuffer(target.fb);
        this.gl.deleteTexture(target.tex);
    }

    onto(target) {
        const gl = this.gl;
        gl.bindFramebuffer(gl.FRAMEBUFFER, target ? target.fb : null);
        gl.viewport(0, 0, target ? target.w : this.canvas.width, target ? target.h : this.canvas.height);
    }

    /** Programs are compiled together and only then waited for, off the thread where the browser can. */
    async programs(list, used = list) {
        const gl = this.gl;
        const ext = gl.getExtension('KHR_parallel_shader_compile');
        const made = Object.entries(list).filter(([name]) => used[name]).map(([name, [vs, fs]]) => {
            const p = gl.createProgram();
            for (const [type, src] of [
                [gl.VERTEX_SHADER, vs],
                [gl.FRAGMENT_SHADER, fs],
            ]) {
                const s = gl.createShader(type);
                gl.shaderSource(s, src);
                gl.compileShader(s);
                gl.attachShader(p, s);
            }
            gl.linkProgram(p);
            return [name, p];
        });
        if (ext) while (!made.every(([, p]) => gl.getProgramParameter(p, ext.COMPLETION_STATUS_KHR))) await new Promise((r) => setTimeout(r, 16));
        const out = {};
        for (const [name, p] of made) {
            if (!gl.getProgramParameter(p, gl.LINK_STATUS)) throw new Error(`${name}: ${gl.getAttachedShaders(p).map((s) => gl.getShaderInfoLog(s)).join(' ')}${gl.getProgramInfoLog(p)}`);
            const u = {};
            for (let i = gl.getProgramParameter(p, gl.ACTIVE_UNIFORMS) - 1; i >= 0; i--) {
                const n = gl.getActiveUniform(p, i).name.replace('[0]', '');
                u[n] = gl.getUniformLocation(p, n);
            }
            out[name] = { p, u };
        }
        return out;
    }

    /** One buffer of numbers per thing on screen, refilled every frame. `parts` = sizes of the attributes, in order. */
    flock(parts, max, mesh) {
        const gl = this.gl;
        const stride = parts.reduce((a, b) => a + b, 0);
        const data = new Float32Array(stride * max);
        const vao = gl.createVertexArray();
        gl.bindVertexArray(vao);
        let count = 4;
        if (mesh) {
            const b = gl.createBuffer();
            gl.bindBuffer(gl.ARRAY_BUFFER, b);
            gl.bufferData(gl.ARRAY_BUFFER, mesh, gl.STATIC_DRAW);
            gl.enableVertexAttribArray(0);
            gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
            count = mesh.length / 2;
        }
        const buf = gl.createBuffer();
        gl.bindBuffer(gl.ARRAY_BUFFER, buf);
        gl.bufferData(gl.ARRAY_BUFFER, data.byteLength, gl.DYNAMIC_DRAW);
        let at = 0;
        parts.forEach((n, i) => {
            gl.enableVertexAttribArray(i + 1);
            gl.vertexAttribPointer(i + 1, n, gl.FLOAT, false, stride * 4, at * 4);
            gl.vertexAttribDivisor(i + 1, 1);
            at += n;
        });
        gl.bindVertexArray(null);
        return {
            data,
            stride,
            max,
            draw(n, from = 0) {
                if (!n) return;
                gl.bindBuffer(gl.ARRAY_BUFFER, buf);
                gl.bufferSubData(gl.ARRAY_BUFFER, 0, data, from * stride, n * stride);
                gl.bindVertexArray(vao);
                gl.drawArraysInstanced(mesh ? gl.TRIANGLES : gl.TRIANGLE_STRIP, 0, count, n);
                gl.bindVertexArray(null);
            },
        };
    }

    size(w, h, dpr) {
        Object.assign(this, { w, h, dpr });
        if (!this.part) return;
        const most = this.part.sharp * (this.lite ? 0.75 : 1) * (this.step ? 0.75 : 1);
        this.scale = Math.min(dpr, most);
        this.canvas.width = Math.max(1, Math.round(w * this.scale));
        this.canvas.height = Math.max(1, Math.round(h * this.scale));
        this.part.size();
        if (!this.running) this.draw(0);
    }

    set(change) {
        Object.assign(this, change);
        this.many = AMOUNT[this.level] ?? AMOUNT.calm;
        if (!this.part) return;
        if (change.scene || change.level) this.part.dress();
        if (change.floor) this.part.pile?.size();
        if (!this.running) this.draw(0);
    }

    go() {
        this.wanted = true;
        if (this.running || this.asleep || !this.part || this.closed) return;
        this.running = true;
        this.last = 0;
        this.ask();
    }

    ask() {
        this.raf = self.requestAnimationFrame ? self.requestAnimationFrame(this.tick) : setTimeout(() => this.tick(performance.now()), 16);
    }

    stop() {
        this.wanted = this.running = false;
        if (self.cancelAnimationFrame) self.cancelAnimationFrame(this.raf);
        else clearTimeout(this.raf);
    }

    tick(now) {
        if (!this.running) return;
        this.ask();
        const slow = this.lite || this.step > 1 ? 31 : 14; // weak phones draw every other frame, 120Hz screens draw 60
        if (this.last && now - this.last < slow) return;
        const gap = this.last ? now - this.last : 16;
        this.last = now;
        this.watch(gap, slow > 20 ? 33 : 17);
        this.draw(Math.min(gap, 50) / 1000);
        if (!this.once) return;
        if (this.part.pile) {
            // what has fallen stays where it lies, and nothing is drawn again until somebody brushes it away
            if (!this.part.rested()) return;
            this.stop();
            if (this.part.pile.empty()) return this.say('done');
            this.wanted = this.asleep = true;
            return;
        }
        if (!this.ending && this.clock > this.once - FADE) {
            this.ending = true;
            this.say('ending');
        }
        if (this.clock > this.once) {
            this.stop();
            this.say('done');
        }
    }

    /** The visitor's hand, the page's movement or the stop button reached the pile: wake up if anything moved. */
    stir(how, d) {
        if (!this.part?.pile?.[how](d) || !this.asleep) return;
        this.asleep = false;
        if (this.wanted) this.go();
    }

    /** Too many late frames: fewer pixels first, then fewer things and half the frames, then nothing at all. */
    watch(gap, due) {
        if (gap > 400) return; // the tab was away
        this.late.push(gap > due * 1.55 ? 1 : 0);
        if (this.late.length < 90) return;
        const bad = this.late.reduce((a, b) => a + b, 0);
        this.late = [];
        if (bad < 30) return;
        this.step++;
        if (this.step > 3) {
            this.stop();
            this.say('slow');
            return;
        }
        this.size(this.w, this.h, this.dpr);
        this.part.dress();
    }

    draw(dt) {
        this.clock += dt;
        this.follow(dt);
        this.part.draw(dt, this.clock);
        this.shown++;
    }

    /** The words change (the next book, the next slide): the quiet place moves over to them, it does not jump. */
    follow(dt) {
        const [a = NOWHERE, b = NOWHERE] = this.calm || [];
        const to = [...a, ...b];
        const by = dt && this.at ? Math.min(1, dt * 3) : 1;
        this.at = to.map((v, i) => (by === 1 || Math.abs(v - this.at[i]) > 600 ? v : mix(this.at[i], v, by)));
    }

    words() {
        return this.at;
    }

    close() {
        this.stop();
        this.closed = true;
        this.gl.getExtension('WEBGL_lose_context')?.loseContext();
    }
}

/* A grain of less than one step of colour: wide soft shades show no bands. */
const GRAIN = `float grain(){ uvec2 v=uvec2(gl_FragCoord.xy); uint n=v.x*1597334677u^v.y*3812015801u; n=(n^(n>>15))*2246822519u; return float(n>>8)/16777215.-.5; }
`;

/* Where the words are, things grow faint: `calm` is two boxes, [left, top, right, bottom] in css pixels from the top left. */
const NOWHERE = [-999, -999, -998, -998];
const CALM = `uniform vec4 calm[2]; uniform float calmTo;
float away(vec2 px,vec4 b){ vec2 c=(b.xy+b.zw)*.5, r=max((b.zw-b.xy)*.5,1.); return length(max(abs(px-c)-r,0.)); }
float quiet(vec2 px){ return mix(calmTo,1.,smoothstep(0.,70.,min(away(px,calm[0]),away(px,calm[1])))); }
`;

/** A part of the scene as it should be on an upright banner, when the scene says so (`tall`): there the words are at the top. */
const fit = (s, k) => (k && k.tall && s.h > s.w * 1.05 ? { ...k, ...k.tall } : k);

/** A 3:2 picture over the whole banner. */
function cover(s, c) {
    const ar = s.w / s.h / 1.5;
    return [Math.min(1, ar), Math.min(1, 1 / ar), ar < 1 ? (1 - ar) * (c.from ?? 0.12) : 0, ar > 1 ? (1 - 1 / ar) * 0.45 : 0];
}

/* ───────────────────────────────── snow, petals, leaves ───────────────────────────────── */

/** Cells of snow.webp: twelve crystals, and from here on four soft flakes. */
const SOFT = 12;

class Fall {
    constructor(stage) {
        this.s = stage;
        this.sharp = stage.scene.snow || stage.scene.pieces || stage.scene.dust ? 1.6 : 1; // light and shade alone are soft: fewer pixels do
        this.tex = {};
        this.sets = [];
    }

    async load() {
        const { s } = this;
        await this.fetch();
        this.prog = await s.programs({
            air: [FULL, AIR],
            view: [FULL, VIEW_FS],
            sun: [FULL, SUN_FS],
            shade: [FULL, SHADE_FS],
            snow: [SNOW_VS, SNOW_FS],
            piece: [PIECE_VS, PIECE_FS],
            light: [LIGHT_VS, LIGHT_FS],
            dust: [DUST_VS, DUST_FS],
            mound: [FULL, MOUND_FS],
            dim: [FULL, DIM_FS],
        }, this.uses());
        this.flakes = s.flock([4, 4, 3], 2000);
        this.motes = s.flock([4, 4], 700);
        this.bulbs = s.flock([4, 4], 90);
        const n = 7;
        const m = [];
        const at = (i, j) => m.push((i / n) * 2 - 1, (j / n) * 2 - 1);
        for (let j = 0; j < n; j++)
            for (let i = 0; i < n; i++) [at(i, j), at(i + 1, j), at(i, j + 1), at(i, j + 1), at(i + 1, j), at(i + 1, j + 1)];
        this.leaves = s.flock([4, 4, 4, 2, 3], 170, new Float32Array(m));
        if (this.uses().mound) this.pile = new Pile(this);
    }

    /** Only what this scene draws is compiled and downloaded. */
    uses() {
        const c = this.s.scene;
        const mound = this.s.floor && (c.snow || c.pieces);
        return { air: c.air, view: c.view, sun: c.sun, shade: c.shade, snow: c.snow, piece: c.pieces, light: c.lights, dust: c.dust, mound, dim: mound && this.s.once };
    }

    /** Has everything come down? */
    rested() {
        return this.s.clock > this.s.once && this.sets.every(({ list }) => list.every((f) => f.gone)) && this.pile.still;
    }

    async fetch() {
        const c = this.s.scene;
        const names = [c.view, c.snow?.sheet, c.shade?.sheet, ...[c.pieces || []].flat().map((p) => p.sheet)].filter((n) => n && !this.tex[n]);
        await Promise.all(
            [...new Set(names)].map(async (n) => {
                const bmp = await this.s.picture(n);
                this.tex[n] = { t: this.s.texture(bmp, { wrap: n === c.view }), w: bmp.width };
            }),
        );
    }

    size() {
        this.dress();
        this.pile?.size();
    }

    /** How many, from the size of the banner; what is already in the air stays there. */
    dress() {
        const { s } = this;
        const { snow, pieces, dust } = s.scene;
        const lights = fit(s, s.scene.lights);
        const less = (s.lite ? 0.6 : 1) * (s.step > 1 ? 0.6 : 1) * s.many;
        const area = s.w * s.h;
        const want = (list, n, make) => {
            while (list.length < n) list.push(make());
            list.length = n;
            return list.sort((p, q) => q.z - p.z); // the far ones first
        };
        if (snow) this.snow = want(this.snow || [], Math.round(clamp((area / 1000) * snow.density * less, snow.least ?? 40, 1900)), () => this.flake(s.once));
        this.sets = [pieces || []].flat().map((p, i) => {
            const had = this.sets[i]?.list || [];
            const n = clamp((Math.sqrt(area) / 1000) * p.count * less, (p.least ?? 4) * Math.min(1, less), 90);
            return { p, list: want(had, Math.round(n), () => this.leaf(p, s.once)), tints: p.colours.map((c) => [c].flat().map(rgb)) };
        });
        if (dust) this.dust = want(this.dust || [], Math.round(clamp((area / 1000) * dust.density * less, 12, 700)), () => this.mote());
        if (lights) this.hang(lights);
        // a scene for the evening may ask for another view
        if (this.prog) this.fetch().then(() => !s.running && !s.closed && s.draw(0)).catch(() => {});
    }

    /** In a weather that passes once everything starts above the banner, each in its own time, and nothing comes twice. */
    later() {
        const { s } = this;
        return s.once ? s.rand() * Math.max(0, (s.once - FADE) * 0.62 - s.clock) : 0;
    }

    flake(top) {
        const r = this.s.rand;
        // near the eye, crystals big enough for their six arms to be seen; behind them soft flakes, smaller the further they are
        const crystal = r() < 0.3;
        const z = crystal ? mix(0.72, 1.5, Math.pow(r(), 0.75)) : 1 / mix(0.1, 0.5, Math.pow(r(), 1.5));
        return {
            z,
            x: r(),
            y: top ? -0.06 : r(),
            wait: this.later(),
            size: mix(0.75, 1.35, r()),
            kind: crystal ? (r() * SOFT) | 0 : SOFT + ((r() * 4) | 0),
            spin: r() * TAU,
            turn: (r() - 0.5) * 1.6,
            heavy: mix(0.72, 1.3, r()),
            a: r() * TAU,
            b: r() * TAU,
            sway: mix(0.5, 1.5, r()),
            tip: r() * TAU,
        };
    }

    leaf(p, top) {
        const r = this.s.rand;
        const foil = p.kind === 'foil';
        const cells = p.cells || [...Array((p.cols || 4) * (p.rows || 2)).keys()];
        return {
            z: mix(p.near ?? 0.8, 2.9, Math.pow(r(), 0.85)),
            x: r() * 1.2 - 0.1,
            y: top ? -0.12 - r() * 0.1 : r() * 1.2 - 0.15,
            wait: this.later(),
            size: mix(0.75, 1.2, r()),
            kind: cells[(r() * cells.length) | 0],
            tint: (r() * p.colours.length) | 0,
            swing: r() * TAU,
            beat: mix(0.75, 1.25, r()) * (foil ? 1.7 : 1),
            roll: r() * TAU,
            rollBy: (r() - 0.5) * (foil ? 3 : 1.1),
            spin: r() * TAU,
            spinBy: (r() - 0.5) * 0.9,
            tumble: r() < (foil ? 0.9 : 0.22) ? mix(1.2, foil ? 5 : 2.6, r()) * (r() < 0.5 ? -1 : 1) : 0, // some turn over and over, most rock like a boat
            over: r() < 0.35 ? Math.PI : 0, // and some show their back
            curl: foil ? mix(0.05, 0.3, r()) : mix(0.22, 0.62, r()),
            heavy: mix(0.8, 1.2, r()),
        };
    }

    /** A speck of dust in the light, or of gold. A few are close to the eye, large and faint. */
    mote() {
        const r = this.s.rand;
        const z = 1 / mix(0.35, 1.1, Math.pow(r(), 3));
        return { z, x: r(), y: r(), a: r() * TAU, b: r() * TAU, sway: mix(0.4, 1.3, r()), size: mix(0.6, 1.4, r()), shape: r() * 99, beat: mix(0.5, 2.4, r()) };
    }

    /** Strings of small lamps, far out of focus, hung across the top of the banner on slack lines. */
    hang(k) {
        const { s } = this;
        const r = dice(41);
        this.lamps = [];
        const gap = k.gap ?? 92;
        (k.lines || [0.06, 0.2, 0.3]).forEach((top, line) => {
            const z = [1.5, 1, 2.1][line % 3];
            const lean = (r() - 0.5) * 0.1;
            const sag = mix(0.08, 0.17, r());
            for (let x = -0.04 + r() * 0.05; x < 1.05; x += ((gap / z) * mix(0.8, 1.25, r()) + 14) / s.w) {
                const part = (x * (s.w / 620) + line * 0.37) % 1;
                this.lamps.push({ z, x, y: top + lean * x + sag * 4 * part * (1 - part), r: ((k.size ?? 19) * mix(0.85, 1.15, r())) / z, tint: (r() * k.colours.length) | 0, a: r() * TAU, beat: mix(0.6, 1.7, r()) });
            }
        });
        this.lamps = this.lamps.slice(0, 90).sort((p, q) => q.z - p.z);
        this.glow = k.colours.map(rgb);
    }

    draw(dt, t) {
        const { s } = this;
        const { gl } = s;
        const c = s.scene;
        const px = s.scale;
        const wind = windAt(t, c.wind ?? 14, c.gust ?? 46);
        const tall = s.h;
        const { pile } = this;
        // a weather that passes once leaves its pile behind: the light, the mist and the last flakes go by themselves
        const stay = pile && s.once ? clamp((s.once - t) / FADE, 0, 1) : 1;
        s.onto(null);
        gl.clearColor(0, 0, 0, 0);
        gl.clear(gl.COLOR_BUFFER_BIT);
        gl.enable(gl.BLEND);
        gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);

        const common = (u) => {
            gl.uniform2f(u.res, s.w, s.h);
            gl.uniform4fv(u.calm, s.words());
            gl.uniform1f(u.calmTo, c.calmTo ?? 0.35);
            gl.uniform2f(u.fade, c.fadeTop ?? 40, c.fadeBottom ?? 60);
        };
        const land = (u) => pile && gl.uniform2f(u.fade, c.fadeTop ?? 40, 2); // what lands is seen to the last

        const pane = (name) => {
            const { p, u } = this.prog[name];
            gl.useProgram(p);
            common(u);
            gl.uniform1f(u.t, t);
            return u;
        };

        if (c.view && this.tex[c.view]) {
            const u = pane('view');
            gl.bindTexture(gl.TEXTURE_2D, this.tex[c.view].t);
            gl.uniform4fv(u.cover, cover(s, c));
            gl.uniform4f(u.milk, ...rgb(c.mist), c.fog ?? 0.3);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
        }

        if (c.air) {
            const { p, u } = this.prog.air;
            gl.useProgram(p);
            gl.uniform4f(u.top, ...rgb(c.air.top), c.air.topBy);
            gl.uniform4f(u.bottom, ...rgb(c.air.bottom), c.air.bottomBy);
            gl.uniform1f(u.t, t);
            gl.uniform1f(u.mist, c.air.mist ?? 0.1);
            gl.uniform2f(u.res, s.w, s.h);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
        }

        const sun = fit(s, c.sun);
        const shade = fit(s, c.shade);
        if (shade && this.tex[shade.sheet]) {
            const u = pane('shade');
            gl.bindTexture(gl.TEXTURE_2D, this.tex[shade.sheet].t);
            gl.uniform4f(u.dim, ...rgb(shade.colour), shade.by);
            gl.uniform4f(u.warm, ...rgb(shade.warm || '#ffe7b8'), shade.warmBy ?? 0.14);
            gl.uniform2f(u.sway, wind * 0.0016, clamp(tall * 0.86, 300, 760) * (shade.size ?? 1));
            gl.uniform2f(u.from, ...(shade.from || [0, 0]));
            gl.drawArrays(gl.TRIANGLES, 0, 3);
        }

        const ray = (u) => {
            gl.uniform2f(u.from, ...(sun?.from || [0, 0]));
            gl.uniform1f(u.beams, sun ? 1 : 0);
        };
        if (sun) {
            const u = pane('sun');
            ray(u);
            gl.uniform4f(u.warm, ...rgb(sun.colour), sun.by);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
        }

        if (c.lights) {
            const d = this.bulbs.data;
            let i = 0;
            for (const f of this.lamps) {
                const g = this.glow[f.tint];
                d[i++] = f.x * s.w + (Math.sin(t * 0.7 + f.x * 5) * 3 + wind * 0.12) / f.z;
                d[i++] = f.y * tall + Math.sin(t * 0.9 + f.x * 7) * 2;
                d[i++] = f.r;
                d[i++] = (c.lights.by ?? 0.8) * (0.8 + 0.2 * Math.sin(t * f.beat + f.a) * Math.sin(t * f.beat * 0.37 + f.a * 3)); // a lamp in the wind is never quite steady
                d[i++] = g[0];
                d[i++] = g[1];
                d[i++] = g[2];
                d[i++] = f.a;
            }
            pane('light');
            this.bulbs.draw(this.lamps.length);
        }

        if (stay < 1) {
            gl.useProgram(this.prog.dim.p);
            gl.blendFunc(gl.ZERO, gl.CONSTANT_ALPHA);
            gl.blendColor(0, 0, 0, stay);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
            gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
        }

        let near = 0;
        this.up = 0;
        if (c.snow) {
            const k = c.snow;
            this.flakeUse = () => {
                const { p, u } = this.prog.snow;
                gl.useProgram(p);
                common(u);
                land(u);
                gl.uniform3fv(u.light, rgb(k.light));
                gl.uniform3fv(u.shade, rgb(k.shade));
                gl.bindTexture(gl.TEXTURE_2D, this.tex[k.sheet].t);
            };
        }
        if (c.snow && this.snow && stay) {
            const k = c.snow;
            const cell = this.tex[k.sheet].w / 4;
            const d = this.flakes.data;
            let i = 0;
            near = 0;
            for (const f of this.snow) {
                if (f.wait > 0) {
                    f.wait -= dt;
                    continue;
                }
                if (f.gone) continue;
                if (f.z >= 1.5) near++; // the far ones come first in the list
                f.a += dt * f.sway;
                f.b += dt * f.sway * 0.37;
                // a flake falls at about its own speed whatever its size; the air carries it sideways more than down
                const eddy = Math.sin(f.a + f.y * 5) * 9 + Math.sin(f.b * 2.3 + f.x * 7) * 13;
                const vx = (wind * (1.5 - f.heavy * 0.5) + eddy) / f.z;
                const vy = ((k.speed * f.heavy * (f.kind < SOFT ? 1.25 : 1) + Math.cos(f.a * 0.9) * 5) * (1 - 0.12 * Math.min(1, Math.abs(wind) / 60))) / f.z;
                f.x += (vx * dt * 1.9) / s.w;
                f.y += (vy * dt * 1.9) / tall;
                f.spin += f.turn * dt;
                f.tip += f.turn * 0.7 * dt;
                if (f.y > 1.06 || (pile && f.y * tall > pile.top(f.x * s.w) + 3)) {
                    if (s.once) f.gone = true;
                    else Object.assign(f, { y: -0.06, x: s.rand() });
                }
                if (f.x < -0.08) f.x += 1.16;
                else if (f.x > 1.08) f.x -= 1.16;
                const size = (k.size * f.size) / f.z;
                const crystal = f.kind < SOFT;
                const out = crystal ? Math.max(0, 1 / f.z - 1.12) * k.size * 0.45 : 0; // how far out of focus, css px: only what comes very close
                const grown = size + out;
                const speed = Math.hypot(vx, vy) || 1;
                d[i++] = f.x * s.w;
                d[i++] = f.y * tall;
                d[i++] = grown;
                d[i++] = f.spin;
                d[i++] = f.kind;
                d[i++] = clamp(Math.log2(Math.max((out / grown) * cell * 0.36, cell / ((crystal ? 3.6 : 2.4) * grown * px))), 0, 4.2); // which smaller copy to read
                d[i++] = clamp(Math.pow(size / grown, 1.15) * mix(0.62, 1, clamp(2.2 / f.z, 0, 1)) * Math.min(1, size * px * 0.8), 0, 1) * k.strength * stay;
                d[i++] = crystal ? mix(0.5, 1, Math.abs(Math.cos(f.tip))) : 1; // a crystal turns over as it comes down
                d[i++] = (vx / speed) * Math.min(speed * 0.0011, 0.2);
                d[i++] = (vy / speed) * Math.min(speed * 0.0011, 0.2);
                d[i++] = clamp(out / grown, 0, 1);
            }
            this.up = i / 11;
            this.flakeUse();
            this.flakes.draw(near);
        }

        const tail = pile && s.once ? clamp((s.once + 11 - t) / 2, 0, 1) : 1; // the last leaf is not waited for longer than this
        this.sets.forEach(({ p: k, list, tints }, set) => {
            const d = this.leaves.data;
            let i = 0;
            for (const f of list) {
                if (f.wait > 0) {
                    f.wait -= dt;
                    continue;
                }
                if (f.gone) continue;
                // a falling petal rocks: it slides to one side, stalls at the end of the swing, then slides back
                f.swing += dt * 1.9 * f.beat;
                const sw = Math.sin(f.swing);
                f.over += dt * f.tumble * (1 + Math.abs(wind) * 0.012);
                f.roll += dt * f.rollBy * (1 + Math.abs(wind) * 0.02);
                f.spin += dt * (f.spinBy + sw * 0.35);
                const vx = (wind * 1.25 + Math.cos(f.swing) * 46) / f.z;
                const vy = (k.speed * f.heavy * (0.62 + 0.55 * sw * sw) - Math.max(0, Math.abs(wind) - 30) * 0.5) / f.z;
                f.x += (vx * dt * 1.9) / s.w;
                f.y += (vy * dt * 1.9) / tall;
                const size = (k.size * f.size) / f.z;
                const out = Math.abs(1 / f.z - 1 / (c.pieceFocus ?? 1.5)) * k.size * 0.16;
                const blur = clamp(Math.log2(1 + out * px * 0.8), 0, 2.2); // on top of what its size already asks for
                // rocking, or over and over; seldom edge on, as a flat thing rides the air
                const lean = [sw * 0.62 + f.over + 0.18, Math.sin(f.roll) * 0.8 + (f.over % Math.PI) * 0.3, f.spin];
                const landed = pile && vy > 0 && f.y * tall > pile.bed(f.x * s.w, size);
                if (landed) pile.land({ set, size, blur, lean, x: f.x * s.w, y: f.y * tall, z: f.z, kind: f.kind, tint: f.tint, curl: f.curl });
                if (landed || f.y > 1.15 || !tail) {
                    if (s.once) f.gone = true;
                    else Object.assign(f, this.leaf(k, true), { z: f.z, kind: f.kind });
                }
                const wide = 90 / s.w;
                if (f.x < -wide) f.x += 1 + 2 * wide;
                else if (f.x > 1 + wide) f.x -= 1 + 2 * wide;
                if (landed) continue; // the pile draws it from now on
                const [tint, turned = tint] = tints[f.tint] || tints[0];
                d[i++] = f.x * s.w;
                d[i++] = f.y * tall;
                d[i++] = size;
                d[i++] = blur;
                for (const v of lean) d[i++] = v;
                d[i++] = f.curl + 0.12 * Math.sin(f.swing * 2);
                d[i++] = tint[0];
                d[i++] = tint[1];
                d[i++] = tint[2];
                d[i++] = f.kind;
                d[i++] = mix(1, 0.8, clamp((f.z - 1.6) / 2, 0, 1)) * tail;
                d[i++] = clamp((f.z - 1) / 2.6, 0, 1);
                d[i++] = turned[0];
                d[i++] = turned[1];
                d[i++] = turned[2];
            }
            this.leafUse(k, common, land);
            this.leaves.draw(i / 17);
        });

        if (c.snow && this.snow && near < this.up) {
            this.flakeUse();
            this.flakes.draw(this.up - near, near);
        }

        pile?.draw(dt, t, wind * stay, common);

        if (c.dust && this.dust && stay) {
            const k = c.dust;
            const d = this.motes.data;
            let i = 0;
            for (const f of this.dust) {
                f.a += dt * f.sway;
                f.b += dt * f.sway * 0.43;
                f.x += ((wind * 0.5 + Math.sin(f.a) * 7 + Math.sin(f.b * 1.7 + f.y * 6) * 9) * dt) / f.z / s.w;
                f.y += (((k.fall ?? -5) + Math.cos(f.b) * 6) * dt) / f.z / tall;
                f.x = (f.x + 1.04) % 1.04;
                f.y = (f.y + 1.04) % 1.04;
                const out = Math.abs(1 / f.z - 0.55) * (k.size ?? 2) * 3.4;
                const size = (k.size ?? 2) * f.size * 0.6 + out;
                d[i++] = f.x * 1.02 * s.w;
                d[i++] = f.y * 1.02 * tall;
                d[i++] = Math.max(size, 0.9);
                d[i++] = f.shape;
                // a speck shines for a moment when one of its sides faces the light
                d[i++] = stay * (k.by ?? 0.8) * clamp(1.5 / size, 0.1, 1) * mix(1, 0.25 + 1.5 * Math.pow(Math.abs(Math.sin(f.a * f.beat)), 6), k.glint ?? 0.5);
                d[i++] = clamp(out / size, 0, 1);
                d[i++] = 0;
                d[i++] = 0;
            }
            const u = pane('dust');
            ray(u);
            gl.uniform3fv(u.light, rgb(k.colour));
            this.motes.draw(this.dust.length);
        }
    }

    /** Petals, leaves or foil, in the air or on the ground. */
    leafUse(k, common, land) {
        const { gl } = this.s;
        const { p, u } = this.prog.piece;
        gl.useProgram(p);
        common(u);
        land(u);
        gl.uniform2f(u.grid, k.cols || 4, k.rows || 2);
        gl.uniform1f(u.mode, { leaf: 1, foil: 2 }[k.kind] || 0);
        gl.uniform3fv(u.pale, rgb(k.pale || '#fff3ea'));
        gl.uniform3fv(u.key, rgb(k.key || '#fff6ee'));
        gl.uniform3fv(u.room, rgb(k.room || '#b9a5b4'));
        if (k.sheet) gl.bindTexture(gl.TEXTURE_2D, this.tex[k.sheet].t);
    }
}

/* ───────────────────────────────── what has fallen ───────────────────────────────── */

const COL = 5; // css px to a column of the pile
const NONE = 1e5; // no ground under this column: things fall past it

/**
 * What comes down stays on the ground the page gives (`floor`: [left, right, y] of each ledge, css px): snow as a soft drift,
 * petals and leaves as a heap of real ones. A hand that comes near sends them flying; most do not come back.
 */
class Pile {
    constructor(fall) {
        this.fall = fall;
        this.s = fall.s;
        this.list = [];
        this.puffs = [];
        this.still = true;
        this.n = 0;
        const { gl } = this.s;
        this.map = gl.createTexture();
        gl.bindTexture(gl.TEXTURE_2D, this.map);
        for (const k of [gl.TEXTURE_MIN_FILTER, gl.TEXTURE_MAG_FILTER]) gl.texParameteri(gl.TEXTURE_2D, k, gl.NEAREST);
        for (const k of [gl.TEXTURE_WRAP_S, gl.TEXTURE_WRAP_T]) gl.texParameteri(gl.TEXTURE_2D, k, gl.CLAMP_TO_EDGE);
        this.air = this.s.flock([4, 4, 3], 420);
    }

    /** The ground in columns: its height on the page, the snow on it, the leaves on that, and where the wind heaps them. */
    size() {
        const { s } = this;
        const n = Math.max(24, Math.ceil(s.w / COL));
        const old = this.n && { n: this.n, snow: this.snow, w: this.w };
        this.n = n;
        this.ground = new Float32Array(n).fill(NONE);
        this.under = new Float32Array(n); // how far the floor goes on below that line: towards whoever is looking
        this.drift = new Float32Array(n);
        this.snow = new Float32Array(n);
        this.heap = new Float32Array(n);
        const r = dice(7);
        const waves = [0, 1, 2].map((i) => [TAU / (mix(150, 420, r()) / (1 + i * 0.9)), r() * TAU, 1 / (1 + i)]);
        for (const [a, b, y, under = 0] of s.floor || [])
            for (let i = Math.max(0, Math.floor(a / COL)); i < Math.min(n, b / COL); i++) {
                const x = (i + 0.5) * COL;
                // the rounded end of a ledge holds less, and the edge of the screen is no end
                const end = Math.min(a > 4 ? x - a : 99, b < s.w - 4 ? b - x : 99);
                if (end < 0) continue;
                const q = clamp(1 - end / 14, 0, 1);
                this.ground[i] = y + 14 * (1 - Math.sqrt(1 - q * q));
                this.under[i] = under;
                const wave = waves.reduce((sum, [f, p, k]) => sum + Math.sin(x * f + p) * k, 0) / 1.83;
                this.drift[i] = mix(0.42, 1, wave * 0.5 + 0.5) * clamp(end / 46, 0.08, 1);
            }
        if (old) {
            for (let i = 0; i < n; i++) this.snow[i] = this.ground[i] < NONE ? old.snow[Math.min(old.n - 1, ((i / n) * old.n) | 0)] : 0;
            if (old.w !== s.w) this.list.forEach((f) => (f.x *= s.w / old.w));
        }
        this.w = s.w;
        this.deep = (s.w < 600 ? 22 : 34) * mix(0.8, 1.15, clamp(s.many - 0.6, 0, 1)); // the deepest the snow gets
        this.heapUp();
    }

    at(x) {
        return clamp((x / COL) | 0, 0, this.n - 1);
    }

    /** The top of the snow. */
    top(x) {
        const i = this.at(x);
        return this.ground[i] - this.snow[i];
    }

    /** Where the middle of a leaf comes to lie: on the snow and on the leaves before it. */
    bed(x, size) {
        const i = this.at(x);
        return this.ground[i] - this.snow[i] * 0.9 - this.lie(x, size) - size * 0.16;
    }

    lie(x, size) {
        const reach = Math.max(1, Math.round((size * 0.5) / COL));
        const i = this.at(x);
        let sum = 0;
        for (let k = -reach; k <= reach; k++) sum += this.heap[clamp(i + k, 0, this.n - 1)];
        return sum / (2 * reach + 1);
    }

    put(f) {
        f.up = Math.min(this.lie(f.x, f.size), f.most);
        const reach = Math.ceil((f.size * 0.85) / COL);
        const i = this.at(f.x);
        for (let k = -reach; k <= reach; k++) {
            const c = i + k;
            if (c < 0 || c >= this.n) continue;
            const q = k / (reach + 0.5);
            this.heap[c] = Math.max(this.heap[c], f.up + f.size * 0.24 * (1 - q * q));
        }
    }

    /** The heap again from the first leaf to the last: when one is taken from under the others they sink. */
    heapUp() {
        this.heap.fill(0);
        for (const f of this.list) if (!f.fly) this.put(f);
        this.still = false;
    }

    land(f) {
        const r = this.s.rand;
        const t = this.fall.sets[f.set].tints;
        f.tint = t[f.tint] || t[0];
        // on a phone the buttons are close to the floor: a lower heap of smaller leaves
        const small = clamp(this.s.w / 900, 0.4, 1);
        f.most = mix(34, 62, r()) * small * (this.s.scene.snow ? 0.5 : 1);
        f.fit = Math.min(f.size, mix(40, 50, r()) * Math.sqrt(small)); // the ones that fell close to the eye come to lie with the rest
        f.alpha = 1;
        this.settle(f);
        this.add(f);
        // and a few that came down before anybody looked: a heap is more than what was seen to fall
        for (let n = this.list.length < 70 ? 1 + ((r() * 2.4) | 0) : 0; n > 0; n--) {
            const x = f.x + (r() - 0.5) * f.size * 3.4;
            if (this.ground[this.at(x)] === NONE) continue;
            const g = { ...f, x, size: f.fit * mix(0.5, 0.95, r()), tint: t[(r() * t.length) | 0], lean: [r() * 3, (r() - 0.5) * 2, r() * TAU], curl: f.curl * mix(0.6, 1.2, r()), alpha: 0.01, up: 0, fit: 0 };
            this.settle(g);
            g.lean = [...g.to];
            g.y = this.rest(g) + 4;
            this.add(g);
        }
        const full = clamp(this.s.w / 9, 46, 150) * (this.s.lite ? 0.6 : 1);
        if (this.list.length > full) {
            const first = this.list.find((g) => !g.fly && !g.old);
            if (first) first.old = true; // the bottom one goes without being missed
        }
    }

    /** The nearer ones over the ones behind them. */
    add(f) {
        const i = this.list.findIndex((g) => g.in > f.in + 5);
        if (i < 0) this.list.push(f);
        else this.list.splice(i, 0, f);
    }

    rest(f) {
        const i = this.at(f.x);
        return this.ground[i] - this.snow[i] * 0.9 - f.up - f.size * 0.16 + f.in - 3;
    }

    /** It lies down the way it was already turning: flat on the ground as seen from a little above, any way round. */
    settle(f) {
        const r = this.s.rand;
        const lean = f.lean;
        const near = (a, to) => to + Math.round((a - to) / Math.PI) * Math.PI;
        f.fly = false;
        f.in ??= r() * Math.max(5, this.under[this.at(f.x)]); // further back or nearer on the floor
        lean[1] = Math.atan2(Math.sin(lean[1]), Math.cos(lean[1]));
        f.to = [near(lean[0], -0.98 + (r() - 0.5) * 0.5), clamp(lean[1], -0.75, 0.75), near(lean[2], (r() - 0.5) * 0.5)];
        this.put(f);
        this.still = false;
    }

    launch(f, vx, vy, back) {
        const r = this.s.rand;
        Object.assign(f, { fly: true, back: r() < back, vx, vy, age: 0, turn: [(r() - 0.5) * 16, (r() - 0.5) * 9, (r() - 0.5) * 9], beat: r() * TAU });
    }

    /** A hand at x, y moving at vx, vy (css px a second). Returns whether anything moved. */
    poke({ x, y, vx = 0, vy = 0, r: far = 74 }) {
        const r = this.s.rand;
        let hit = false;
        for (const f of this.list) {
            const dx = f.x - x;
            const dy = (f.y - y) * 0.9;
            const d = Math.hypot(dx, dy) || 1;
            const reach = far + f.size * 0.35;
            if (d > reach || (f.fly && f.age < 0.25)) continue;
            const k = 1 - (d / reach) * 0.7;
            this.launch(f, ((dx / d) * 230 + vx * 0.5 + (r() - 0.5) * 120) * k, -(150 + r() * 230) * k + Math.min(0, vy) * 0.25, 0.22);
            hit = true;
        }
        if (this.brush(x, y, vx, vy, far, 0.85)) hit = true;
        if (hit) this.heapUp();
        return hit;
    }

    /** Snow off the drift around x, and up into the air. */
    brush(x, y, vx, vy, far, by) {
        const r = this.s.rand;
        let hit = false;
        for (let i = this.at(x - far); i <= this.at(x + far); i++) {
            const dx = (i + 0.5) * COL - x;
            const top = this.ground[i] - this.snow[i];
            if (this.snow[i] < 0.8 || y < top - far * 0.55 || y > this.ground[i] + 26) continue;
            const q = dx / far;
            const take = this.snow[i] * by * Math.max(0, 1 - q * q);
            this.snow[i] -= take;
            this.soft = 0.7;
            hit = true;
            for (let n = (take * COL) / 26 + r(); n > 1 && this.puffs.length < 400; n--)
                this.puffs.push({
                    x: x + dx + (r() - 0.5) * COL,
                    y: top + r() * take,
                    vx: (dx / far) * 170 + vx * 0.42 * r() + (r() - 0.5) * 130,
                    vy: -(60 + r() * 260) + Math.min(0, vy) * 0.2,
                    ...(r() < 0.3 ? { size: mix(4, 7.5, r()), kind: (r() * SOFT) | 0 } : { size: mix(1.6, 6, Math.pow(r(), 2.2)), kind: SOFT + ((r() * 4) | 0) }),
                    spin: r() * TAU,
                    age: 0,
                    live: mix(0.7, 1.9, r()),
                });
        }
        return hit;
    }

    /** The page moves under a thumb, so a thumb can not sweep: the air of a quick scroll lifts some of it instead. */
    breeze({ v }) {
        const r = this.s.rand;
        const much = clamp((Math.abs(v) - 300) / 2000, 0, 1);
        if (!much) return false;
        let hit = false;
        for (const f of this.list) {
            if (f.fly || r() > much * 0.22) continue;
            this.launch(f, (r() - 0.5) * 260, -(90 + r() * 170) * (0.6 + much), 0.45);
            hit = true;
        }
        for (let k = 0; k < 3; k++) {
            const x = r() * this.s.w;
            if (r() < much && this.brush(x, this.top(x), 0, -v * 0.1, 46, 0.3 * much)) hit = true;
        }
        if (hit) this.heapUp();
        return hit;
    }

    /** The stop button: one gust takes all of it. */
    sweep() {
        const r = this.s.rand;
        const to = r() < 0.5 ? -1 : 1;
        for (const f of this.list) this.launch(f, to * (260 + r() * 420), -(120 + r() * 300), 0);
        for (let x = 30; x < this.s.w + 30; x += 60) this.brush(x, this.top(x), to * 700, -200, 60, 1);
        this.snow.fill(0);
        this.over = true;
        this.heapUp();
        return true;
    }

    empty() {
        return !this.list.length && !this.puffs.length && !this.snow.some((h) => h > 0.6);
    }

    /** It snows on it: the drift grows where the wind lays it down, and slides where it is too steep. */
    grow(dt, t) {
        const { s, snow, drift, ground, deep, n } = this;
        const until = s.once ? s.once - FADE * 0.6 : Infinity;
        if (s.scene.snow && t > 2.2 && t < until && !this.over) {
            const by = (dt / (s.once ? Math.max(4, until - 2.2) * 0.62 : 26)) * deep;
            for (let i = 0; i < n; i++) if (drift[i]) snow[i] += drift[i] * by * Math.max(0, 1 - snow[i] / (deep * drift[i]));
        }
        let moved = false;
        for (let i = 0; i < n - 1; i++) {
            if (Math.abs(ground[i] - ground[i + 1]) > 20) continue;
            const d = snow[i + 1] - snow[i];
            const over = Math.abs(d) - COL * 0.75;
            if (over < 0.05) continue;
            const go = Math.sign(d) * over * 0.3;
            snow[i] += go;
            snow[i + 1] -= go;
            moved = true;
        }
        if (this.soft > 0) {
            this.soft -= dt;
            moved = true;
            const k = Math.min(0.24, dt * 9);
            let last = snow[0];
            for (let i = 1; i < n - 1; i++) {
                const now = snow[i];
                if (ground[i - 1] < NONE && ground[i + 1] < NONE) snow[i] += (last + snow[i + 1] - 2 * now) * k;
                last = now;
            }
        }
        return moved;
    }

    /** Where every leaf is now. Returns whether any of them still moves. */
    move(dt, wind) {
        const { s } = this;
        const ease = dt ? 1 - Math.exp(-dt * 8) : 1;
        let busy = false;
        let taken = false;
        for (const f of this.list) {
            if (f.old) {
                f.alpha -= dt * 0.8;
                busy = true;
            }
            if (f.fly) {
                busy = true;
                f.age += dt;
                f.beat += dt * 7;
                const drag = Math.exp(-dt * 1.9);
                f.vx = f.vx * drag + (wind * 2.2 + Math.cos(f.beat) * 60) * dt * 1.6;
                f.vy = Math.min(f.vy * drag + 330 * dt, 120);
                f.x += f.vx * dt;
                f.y += f.vy * dt;
                f.turn = f.turn.map((v) => v * Math.exp(-dt * 1.1));
                f.lean = f.lean.map((v, i) => v + f.turn[i] * dt);
                if (!f.back) f.alpha = Math.min(f.alpha, clamp((1.9 - f.age) / 0.9, 0, 1));
                if (f.x < -60 || f.x > s.w + 60 || f.y > s.h + 40) f.alpha = 0;
                else if (f.back && f.vy > 0 && f.y > this.bed(f.x, f.size)) this.settle(f);
            } else {
                const y = this.rest(f);
                if (f.alpha < 1 && !f.old) f.alpha = Math.min(1, f.alpha + dt * 1.6);
                if (f.alpha < 1 || Math.abs(y - f.y) > 0.2 || Math.abs(f.to[0] - f.lean[0]) > 0.01 || Math.abs(f.to[2] - f.lean[2]) > 0.01) busy = true;
                f.y = mix(f.y, y, ease);
                if (f.fit && Math.abs(f.size - f.fit) > 0.3) f.size = mix(f.size, f.fit, ease * 0.5);
                f.lean = f.lean.map((v, k) => mix(v, f.to[k], ease));
            }
            if (f.alpha <= 0) taken = true;
        }
        if (taken) {
            this.list = this.list.filter((f) => f.alpha > 0);
            this.heapUp();
        }
        return busy || taken;
    }

    draw(dt, t, wind, common) {
        const { s, fall } = this;
        const { gl } = s;
        const k = s.scene.snow;
        const slid = this.grow(dt, t);
        const busy = this.move(dt, wind) || slid || this.puffs.length > 0;

        // ── the snow, and the shade of what lies on the ground
        const { n } = this;
        const shadow = (i) => {
            let sum = 0;
            for (let k = -3; k <= 3; k++) sum += this.heap[clamp(i + k, 0, n - 1)] * (4 - Math.abs(k));
            return sum / 16;
        };
        const d = (this.data = this.data?.length === n * 4 ? this.data : new Float32Array(n * 4));
        for (let i = 0; i < n; i++) d.set([this.ground[i], this.snow[i], shadow(i), this.under[i]], i * 4);
        const { p, u } = fall.prog.mound;
        gl.useProgram(p);
        gl.bindTexture(gl.TEXTURE_2D, this.map);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA32F, n, 1, 0, gl.RGBA, gl.FLOAT, d);
        gl.uniform2f(u.res, s.w, s.h);
        gl.uniform1i(u.n, n);
        gl.uniform3fv(u.light, rgb(k?.light || '#ffffff'));
        gl.uniform3fv(u.shade, rgb(k?.shade || '#b9a5b4'));
        gl.uniform4f(u.dark, ...rgb(s.scene.under || '#3a2a30'), 0.2);
        gl.enable(gl.SCISSOR_TEST);
        gl.scissor(0, 0, s.canvas.width, Math.ceil(clamp((s.h - Math.min(...this.ground) + 140) * s.scale, 1, s.canvas.height)));
        gl.drawArrays(gl.TRIANGLES, 0, 3);
        gl.disable(gl.SCISSOR_TEST);

        // ── the leaves, the first to land under the rest
        const clear = [...NOWHERE, ...NOWHERE];
        const open = (v) => {
            gl.uniform4fv(v.calm, clear);
            gl.uniform2f(v.fade, s.scene.fadeTop ?? 40, 2);
        };
        fall.sets.forEach(({ p: what }, set) => {
            const a = fall.leaves.data;
            let i = 0;
            for (const f of this.list) {
                if (f.set !== set || i >= a.length) continue;
                const [tint, turned = tint] = f.tint;
                a.set([f.x, f.y, f.size, f.blur * 0.6, ...f.lean, f.curl, ...tint, f.kind, clamp(f.alpha, 0, 1), clamp((f.z - 1) / 2.6, 0, 1), ...turned], i);
                i += 17;
            }
            if (!i) return;
            fall.leafUse(what, common, open);
            fall.leaves.draw(i / 17);
        });

        // ── snow in the air after a hand went through it
        if (this.puffs.length && k) {
            const a = this.air.data;
            const cell = fall.tex[k.sheet].w / 4;
            let i = 0;
            for (const f of this.puffs) {
                f.age += dt;
                f.vx *= Math.exp(-dt * 2.4);
                f.vy = Math.min(f.vy * Math.exp(-dt * 1.6) + 420 * dt, 190);
                f.x += (f.vx + wind * 0.8) * dt;
                f.y += f.vy * dt;
                if (f.vy > 0 && f.y > this.top(f.x)) f.age = 9;
                if (f.age > f.live) continue;
                const sharp = clamp(Math.log2(cell / (2.4 * f.size * s.scale)), 0, 4.2);
                a.set([f.x, f.y, f.size, f.spin + f.age * 2, f.kind, sharp, clamp((f.live - f.age) / 0.45, 0, 1) * 0.95, 1, 0, 0, 0.1], i);
                i += 11;
            }
            this.puffs = this.puffs.filter((f) => f.age <= f.live);
            if (i) {
                fall.flakeUse();
                open(fall.prog.snow.u);
                this.air.draw(i / 11);
            }
        }
        if (dt) this.still = !busy;
    }
}

const DIM_FS = `${HEAD}out vec4 o; void main(){ o=vec4(0.); }`;

/* The drift: soft pillows of snow over the ground, white on top and cooler below, with the shade of the leaves beside it. */
const MOUND_FS = `${HEAD}in vec2 uv; out vec4 o; uniform sampler2D map; uniform int n; uniform vec2 res; uniform vec3 light, shade; uniform vec4 dark;
float h1(float p){ return fract(sin(p*127.1)*43758.5453); }
float h2(vec2 p){ return fract(sin(dot(p,vec2(127.1,311.7)))*43758.5453); }
float n1(float p){ float i=floor(p), f=fract(p); f=f*f*(3.-2.*f); return mix(h1(i),h1(i+1.),f); }
float n2(vec2 p){ vec2 i=floor(p), f=fract(p); f=f*f*(3.-2.*f); return mix(mix(h2(i),h2(i+vec2(1,0)),f.x),mix(h2(i+vec2(0,1)),h2(i+1.),f.x),f.y); }
vec4 at(int i){ return texelFetch(map,ivec2(clamp(i,0,n-1),0),0); }
void main(){
  vec2 px=vec2(uv.x,1.-uv.y)*res; float c=px.x/${COL}.-.5; int i=int(floor(c)); float f=fract(c);
  // a smooth curve through the columns (and its slope), that stops at the end of a ledge
  vec4 m=at(f<.5?i:i+1), s4=vec4(0.); float w=0., slope=0.;
  if(m.x>9e4) discard;
  for(int k=-3;k<=4;k++){ vec4 q=at(i+k); if(abs(q.x-m.x)>20.) continue; float d=float(k)-f, g=exp(-d*d*.42); s4+=q*g; w+=g; slope+=q.y*d*g; }
  m=s4/w; slope=slope/w*.42/${COL}.*2.;
  float up=m.x-px.y, low=m.w>0.?m.w:2.+3.5*n1(px.x/13.);          // over a lip it hangs a little
  if(up>m.y+m.z+14.||up<-low-1.) discard;
  float some=min(m.y/8.,1.);
  float h=m.y+((n1(px.x/34.)-.5)*5.+(n1(px.x/9.)-.5)*1.6)*some;
  float s=smoothstep(-.7,.8,h-up)*smoothstep(-low-.6,-low+(m.w>0.?.6:1.2),up)*smoothstep(.3,2.5,m.y);
  float deep=max(h-up,0.), far=clamp(deep/max(h+low,8.),0.,1.);
  float lump=n2(vec2(px.x/24.,(up+slope*20.)/10.))-.5;
  float lit=clamp(.98-.5*far*far-.16*far+slope*.5*(1.-far)+lump*.3*smoothstep(1.,9.,deep)+(h2(floor(px*1.5))-.5)*.05,0.,1.);
  vec3 snow=mix(mix(shade,light,.3),light,lit);
  float under=dark.a*smoothstep(1.,9.,m.z)*exp(-abs(up-m.y+m.w*.25)/(3.+m.z*.25+m.w*.18))*(1.-some);
  o=vec4(snow*s+dark.rgb*under*(1.-s),s+under*(1.-s));
}`;

const HAZE = `// the same picture out of focus: a smooth curve through the small copy's pixels (B-spline), so no squares show
vec3 haze(vec2 p,float l){
  vec2 c=p*cover.xy+cover.zw; c.y=1.-c.y;
  vec2 sz=vec2(textureSize(view,int(l))), x=c*sz-.5, f=fract(x); x-=f;
  vec2 a=1.-f, w0=a*a*a/6., w1=(4.-6.*f*f+3.*f*f*f)/6., w3=f*f*f/6., w2=1.-w0-w1-w3;
  vec2 g0=w0+w1, g1=w2+w3, h0=(x-.5+w1/g0)/sz, h1=(x+1.5+w3/g1)/sz;
  return (textureLod(view,h0,l).rgb*g0.x+textureLod(view,vec2(h1.x,h0.y),l).rgb*g1.x)*g0.y+(textureLod(view,vec2(h0.x,h1.y),l).rgb*g0.x+textureLod(view,h1,l).rgb*g1.x)*g1.y;
}
`;

const AIR = `${HEAD}in vec2 uv; out vec4 o; uniform vec4 top, bottom; uniform float t, mist; uniform vec2 res; ${GRAIN}
float h(vec2 p){ return fract(sin(dot(p,vec2(12.9898,78.233)))*43758.5453); }
float n(vec2 p){ vec2 i=floor(p), f=fract(p); f=f*f*(3.-2.*f); return mix(mix(h(i),h(i+vec2(1,0)),f.x),mix(h(i+vec2(0,1)),h(i+1.),f.x),f.y); }
void main(){
  vec2 p=uv*res/420.;
  float m=n(p*vec2(.8,1.5)+vec2(-t*.05,t*.09))*.65+n(p*vec2(1.9,3.1)+vec2(-t*.11,t*.17))*.35;
  vec4 c=mix(bottom,top,smoothstep(0.,1.,uv.y));
  float a=clamp(c.a+(m-.5)*mist,0.,1.);
  a+=grain()/255.;
  o=vec4(c.rgb*a,a);
}`;

const SNOW_VS = `${HEAD}layout(location=1) in vec4 a; layout(location=2) in vec4 b; layout(location=3) in vec3 c;
uniform vec2 res, fade; out vec2 q; out vec2 px; flat out vec4 k; flat out float soft;
void main(){
  q=vec2(gl_VertexID&1,gl_VertexID>>1)*2.-1.;
  float s=sin(a.w), r=cos(a.w);
  vec2 p=mat2(r,s,-s,r)*(q*vec2(1.,b.w));
  p+=c.xy*dot(normalize(c.xy+1e-5),p);
  px=a.xy+p*a.z*1.45;
  k=vec4(mod(b.x,4.),floor(b.x/4.),b.y,b.z); soft=c.z;
  gl_Position=vec4(px.x/res.x*2.-1.,1.-px.y/res.y*2.,0.,1.);
}`;
const SNOW_FS = `${HEAD}in vec2 q; in vec2 px; flat in vec4 k; flat in float soft; out vec4 o;
uniform sampler2D tex; uniform vec3 light, shade; uniform vec2 res, fade; ${CALM}
void main(){
  vec2 uv=(k.xy+clamp(q*.5+.5,.04,.96))/4.;
  vec4 t=textureLod(tex,uv,k.z);
  float d=length(q);
  // far out of focus, the lens turns a flake into a soft patch that still keeps some of its shape
  float patchy=smoothstep(.95,.25,d)*.55;
  float a=mix(t.a,mix(t.a*1.25,patchy,.45),smoothstep(.25,.9,soft));
  float edge=smoothstep(1.,.8,d)*quiet(px)*smoothstep(0.,fade.x,px.y)*smoothstep(0.,fade.y,res.y-px.y);
  a*=k.w*edge;
  vec3 c=mix(shade,light,smoothstep(.45,.95,t.r));
  // a breath of shade around a crystal, so that white shows on a pale banner too
  float dim=k.y<3.?textureLod(tex,uv,k.z+1.8).a*.5*k.w*edge*(1.-a):0.;
  o=vec4(c*a+shade*.72*dim,a+dim);
}`;

const PIECE_VS = `${HEAD}layout(location=0) in vec2 m; layout(location=1) in vec4 a; layout(location=2) in vec4 b; layout(location=3) in vec4 c; layout(location=4) in vec2 d; layout(location=5) in vec3 f;
uniform vec2 res; uniform vec2 grid; out vec2 uv; out vec3 nor; out vec2 px; out vec2 lo; flat out vec3 tint; flat out vec3 tint2; flat out vec4 k;
mat3 turn(vec3 r){ vec3 s=sin(r), c=cos(r);
  mat3 X=mat3(1,0,0, 0,c.x,s.x, 0,-s.x,c.x), Y=mat3(c.y,0,-s.y, 0,1,0, s.y,0,c.y), Z=mat3(c.z,s.z,0, -s.z,c.z,0, 0,0,1);
  return Z*Y*X; }
void main(){
  // a cup, with a lip that rolls back at the far end and a small twist: no two bend alike
  float e=b.w, tw=sin(c.w*2.3)*.22;
  float z=e*(m.x*m.x*.75+m.y*m.y*.4)-e*.55*smoothstep(.35,1.,m.y)*(m.y-.35)+tw*m.x*m.y;
  float zx=e*1.5*m.x+tw*m.y;
  float zy=e*.8*m.y-e*.55*step(.35,m.y)+tw*m.x;
  mat3 R=turn(b.xyz);
  vec3 p=R*vec3(m*(1.-.12*e),z-.2*e);
  nor=R*normalize(vec3(-zx,-zy,1.));
  px=a.xy+vec2(p.x,-p.y)*a.z*(1./(1.-p.z*.28));
  float i=c.w; vec2 cell=vec2(mod(i,grid.x),floor(i/grid.x));
  uv=(cell+clamp(vec2(m.x,-m.y)*.5+.5,.01,.99))/grid;
  tint=c.rgb; tint2=f; lo=m; k=vec4(a.w,d,c.w);
  gl_Position=vec4(px.x/res.x*2.-1.,1.-px.y/res.y*2.,0.,1.);
}`;
const PIECE_FS = `${HEAD}in vec2 uv; in vec3 nor; in vec2 px; in vec2 lo; flat in vec3 tint; flat in vec3 tint2; flat in vec4 k; out vec4 o;
uniform sampler2D tex; uniform vec3 pale, key, room; uniform float mode; uniform vec2 res, fade; ${CALM}
void main(){
  vec4 t=vec4(1.); float a;
  if(mode>1.5){                                                    // gold paper, cut by hand: squares, strips and slivers
    float s=mod(k.w,3.); vec2 cut=s<.5?vec2(.62,.6):s<1.5?vec2(.9,.3):vec2(.78,.5);
    vec2 e=(abs(lo+vec2(lo.y*.12,0.))-cut)/fwidth(lo); a=1.-smoothstep(-.5,.9,max(e.x,e.y)/(1.+k.x));
  }else{ t=texture(tex,uv,k.x); a=smoothstep(.12,.72,t.a); }
  vec3 n=normalize(nor); a*=smoothstep(.03,.2,abs(n.z));           // edge on it is only a ragged line
  if(a<.01) discard; float back=step(n.z,0.); n*=1.-2.*back;
  float ink=mix(.38,1.,smoothstep(.0,.62,t.g));
  // in its own shade a petal grows deeper in colour, not greyer
  vec3 base=mode<.5?pow(mix(pale,tint,ink),vec3(mix(2.6,.9,t.r))):mix(tint,tint2,t.g)*(t.r/.74);
  if(mode<.5) base=mix(base,mix(base,pale,.22),back);              // the outside of a petal is paler
  else if(mode<1.5) base=mix(base,vec3(dot(base,vec3(.3,.59,.11)))*1.2+base*.12,back*.3); // the underside of a leaf is duller
  vec3 L=normalize(vec3(-.45,.72,.55));
  float dif=max(dot(n,L)*.62+.38,0.);
  float thru=pow(max(dot(-n,L)*.5+.5,0.),2.);                     // light coming through it
  vec3 c=base*(room*.52+key*dif*.7)+base*base*key*thru*.42;
  float rim=pow(1.-abs(n.z),3.);
  c+=key*rim*.1+key*pow(max(dot(n,normalize(L+vec3(0.,0.,1.))),0.),26.)*.12*(1.-back);
  if(mode>1.5){
    // what a sheet of metal shows is the room around it: bright where it faces the light, dark where it does not
    vec2 w=n.xy+vec2(sin(lo.y*5.+k.w),cos(lo.x*4.+k.w*2.))*.07;
    float e=smoothstep(-.35,.8,sin(w.x*3.1+w.y*4.3+1.1)*.6+w.y*.5);
    c=mix(tint2,tint,.25+.75*e)*mix(.82,1.12,e)+key*smoothstep(.55,1.,sin(w.x*5.-w.y*3.7+k.w))*.6;
  }
  c=mix(c,room,k.z*.16);                                  // the far ones sink into the air
  a*=k.y*quiet(px)*smoothstep(0.,fade.x,px.y)*smoothstep(0.,fade.y,res.y-px.y);
  o=vec4(min(c,1.)*a,a);
}`;

/* A view through the window, out of focus, under the falling things. */
const VIEW_FS = `${HEAD}in vec2 uv; out vec4 o; uniform sampler2D view; uniform vec2 res, fade; uniform vec4 cover, milk; uniform float t; ${CALM}${GRAIN}${HAZE}
void main(){
  vec2 px=vec2(uv.x,1.-uv.y)*res; float q=quiet(px);
  vec3 c=mix(haze(uv,1.),milk.rgb,clamp(milk.a+(1.-q)*.8,0.,.94))+grain()/255.;
  float e=smoothstep(0.,fade.x,px.y)*smoothstep(0.,fade.y,res.y-px.y);
  o=vec4(c*e,e);
}`;

const NOISE = `float h(vec2 p){ return fract(sin(dot(p,vec2(12.9898,78.233)))*43758.5453); }
float n2(vec2 p){ vec2 i=floor(p), f=fract(p); f=f*f*(3.-2.*f); return mix(mix(h(i),h(i+vec2(1,0)),f.x),mix(h(i+vec2(0,1)),h(i+1.),f.x),f.y); }
`;
/* Shafts of light from a corner, cut by leaves that move a little. The dust shines where they pass. */
const BEAM = `uniform vec2 from; uniform float t;
float beam(vec2 px){
  vec2 d=px/res.y-from*vec2(res.x/res.y,1.); float an=atan(d.x,d.y), r=length(d);
  float s=n2(vec2(an*9.+t*.035,t*.06))*.6+n2(vec2(an*23.-t*.05,t*.09+7.))*.3+n2(vec2(an*51.,t*.05+3.))*.1;
  return smoothstep(.36,.78,s)*exp(-r*.62)*1.25;
}
`;
const SUN_FS = `${HEAD}in vec2 uv; out vec4 o; uniform vec2 res, fade; uniform vec4 warm; ${CALM}${GRAIN}${NOISE}${BEAM}
void main(){
  vec2 px=vec2(uv.x,1.-uv.y)*res; vec2 d=px/res.y-from*vec2(res.x/res.y,1.);
  float a=(beam(px)+exp(-length(d)*1.9)*.75)*warm.a*quiet(px);
  a=1.-exp(-a*1.4)+grain()/255.;
  a*=smoothstep(0.,fade.y,res.y-px.y);
  o=vec4(mix(warm.rgb,vec3(1.),a*.35)*a,a*.62);                    // light is added to what it falls on, it does not cover it
}`;

/* The shade of a tree on the wall: four branches, each at its own distance, so each has its own softness, in a slow wind. */
const SHADE_FS = `${HEAD}in vec2 uv; out vec4 o; uniform sampler2D tex; uniform vec2 res, fade, sway, from; uniform vec4 dim, warm; uniform float t; ${CALM}${GRAIN}${NOISE}
float bough(vec2 d,float lean,float which,float l,float own){
  float far=length(d);
  float an=lean+(sway.x+sin(t*.43+own)*.035+sin(t*1.1+own*3.+far*2.)*.012)*(.35+far);   // the tip moves more than the root
  vec2 q=vec2(dot(d,vec2(cos(an),-sin(an)))+.5,dot(d,vec2(sin(an),cos(an))));
  if(q.x<.01||q.x>.99||q.y<.002||q.y>.99) return 0.;
  q.x=(q.x+which)*.5; float s=exp2(l)/512.*.8, c=0.;
  c+=textureLod(tex,q,l).r*2.; c+=textureLod(tex,q+vec2(s*.5,s*.4),l).r; c+=textureLod(tex,q+vec2(-s*.5,s*.4),l).r;
  c+=textureLod(tex,q+vec2(s*.3,-s),l).r; c+=textureLod(tex,q+vec2(-s*.3,-s),l).r;
  float m=min(fract(q.x*2.),1.-fract(q.x*2.));
  return c/6.*smoothstep(0.,.06,m)*smoothstep(.99,.88,q.y);
}
void main(){
  vec2 px=vec2(uv.x,1.-uv.y)*res; if(from.x>.5) px.x=res.x-px.x;
  vec2 d=(px-vec2(0.,from.y*res.y))/sway.y;
  float a=bough(d-vec2(.16,-.2),.62,1.,2.2,0.), b=bough(d-vec2(-.1,-.02),1.02,0.,3.1,2.1);
  float c=bough((d-vec2(.62,-.3))*.82,.34,0.,3.6,4.4), e=bough((d-vec2(-.22,.2))*.9,.8,1.,3.9,1.2);
  float s=1.-(1.-a*.8)*(1.-b*.72)*(1.-c*.55)*(1.-e*.5);
  float near=smoothstep(1.75,.2,length(d*vec2(.8,1.)));
  float q=quiet(vec2(uv.x,1.-uv.y)*res)*smoothstep(0.,fade.y,res.y-px.y);
  float sh=s*dim.a*q*smoothstep(2.1,.9,length(d)), li=(1.-s)*near*(.7+.5*n2(d*2.2+t*.05))*warm.a*q;
  o=vec4(dim.rgb*sh+warm.rgb*li*(1.-sh),sh+li*(1.-sh)*.6)+grain()/255.;
}`;

/* A small lamp far out of focus: an even disc with a brighter rim, seven faint corners from the lens, a halo around it. */
const LIGHT_VS = `${HEAD}layout(location=1) in vec4 a; layout(location=2) in vec4 b; uniform vec2 res; out vec2 q; out vec2 px; flat out vec4 k; flat out float by;
void main(){ q=(vec2(gl_VertexID&1,gl_VertexID>>1)*2.-1.)*3.4; px=a.xy+q*a.z; k=b; by=a.w; gl_Position=vec4(px.x/res.x*2.-1.,1.-px.y/res.y*2.,0.,1.); }`;
const LIGHT_FS = `${HEAD}in vec2 q; in vec2 px; flat in vec4 k; flat in float by; out vec4 o; uniform vec2 res, fade; uniform float t; ${CALM}${GRAIN}
void main(){
  float r=length(q), an=atan(q.y,q.x)+k.w;
  float seven=r*(1.+.014*cos(an*7.)*smoothstep(.4,1.,r));
  float disc=smoothstep(1.04,.84,seven), rim=smoothstep(.5,.95,seven)*disc;
  float halo=exp(-r*1.25)*.75*smoothstep(3.4,1.6,r);
  float a=(disc*(.5+.2*rim+.16*smoothstep(.9,0.,r))+halo*(1.-disc*.5))*by*quiet(px)*smoothstep(0.,fade.x*.4,px.y);
  o=vec4(mix(k.rgb,vec3(1.,.95,.82),disc*(.2*smoothstep(1.,0.,r)+.08*rim))*a,a*.74);
}`;

const DUST_VS = `${HEAD}layout(location=1) in vec4 a; layout(location=2) in vec4 b; uniform vec2 res; out vec2 q; out vec2 px; flat out vec3 k;
void main(){ q=vec2(gl_VertexID&1,gl_VertexID>>1)*2.-1.; px=a.xy+q*a.z*1.6; k=vec3(a.w,b.xy); gl_Position=vec4(px.x/res.x*2.-1.,1.-px.y/res.y*2.,0.,1.); }`;
const DUST_FS = `${HEAD}in vec2 q; in vec2 px; flat in vec3 k; out vec4 o; uniform vec2 res, fade; uniform vec3 light; uniform float beams; ${CALM}${NOISE}${BEAM}
void main(){
  float an=atan(q.y,q.x), s=k.x;
  float r=length(q*vec2(1.,1.+.5*fract(s*1.7)))*1.25/(1.+.16*sin(an*2.+s)+.1*sin(an*3.+s*2.3));
  float a=mix(exp(-r*r*4.5),smoothstep(1.,.72,r)*.6,smoothstep(.55,.95,k.z))*k.y;
  a*=quiet(px)*smoothstep(0.,fade.x,px.y)*smoothstep(0.,fade.y,res.y-px.y)*mix(1.,.12+1.5*beam(px),beams);
  o=vec4(mix(light,vec3(1.),a*.3)*a,a);
}`;

/* ───────────────────────────────── rain on a window ───────────────────────────────── */

class Glass {
    constructor(stage) {
        this.s = stage;
        this.sharp = 1.5;
        this.drops = [];
        this.todo = { beads: [], wipes: [] };
    }

    async load() {
        const { s } = this;
        this.view = {};
        await this.look();
        this.prog = await s.programs({ drop: [DROP_VS, DROP_FS], wipe: [DROP_VS, WIPE_FS], mend: [FULL, MEND_FS], pane: [FULL, PANE_FS] });
        this.big = s.flock([4, 4], 700);
        this.small = s.flock([4, 4], 2600);
    }

    /** The view outside, one picture for the day and one for the evening; only the one in use is fetched. */
    async look() {
        const name = this.s.scene.view;
        if (!this.view[name]) this.view[name] = this.s.texture(await this.s.picture(name), { wrap: true });
        this.now = this.view[name];
    }

    dress() {
        this.look().then(() => !this.s.running && this.s.part === this && this.s.draw(0)).catch(() => {});
    }

    size() {
        const { s } = this;
        const { width: w, height: h } = s.canvas;
        for (const k of ['water', 'beads', 'clear']) s.drop(this[k]);
        this.water = s.target(w, h);
        this.beads = s.target(w, h);
        this.clear = s.target(Math.ceil(w / 3), Math.ceil(h / 3));
        const area = (s.w * s.h) / 1000;
        this.todo.beads = [];
        const n = Math.min(2600, Math.round(area * 3.4 * (s.lite ? 0.6 : 1)));
        for (let i = 0; i < n; i++) this.bead();
        if (!this.drops.length) {
            for (let i = 0; i < area * 0.24; i++) this.drops.push(this.fresh(true));
            for (let i = 0; i < 500; i++) this.move(0.033, true); // the rain has been falling for a while already
        }
        this.drops = this.drops.filter((d) => d.x < s.w + 20 && d.y < s.h + 20);
    }

    bead(x, y, r) {
        const { s, todo } = this;
        const k = s.rand();
        todo.beads.push([x ?? s.rand() * s.w, y ?? s.rand() * s.h, r ?? mix(0.6, 2.5, k * k * k * k), s.rand() * 99]);
    }

    fresh(old) {
        const r = this.s.rand;
        const k = r();
        return { x: r() * this.s.w, y: r() * this.s.h * (old ? 1 : 0.96), r: mix(1.9, old ? 8.6 : 6.4, k * k * k), seed: r() * 99, hold: mix(7.4, 11.5, r()), v: 0, go: 0, slip: r() * TAU, left: 0, lean: 0, born: old ? 1 : 0 };
    }

    /** Drops grow from the rain that keeps hitting them, hang on until they are too heavy, run, and leave a wet path. */
    move(dt, quiet) {
        const { s, todo } = this;
        const heavy = Math.min(1.2, s.many);
        const area = (s.w * s.h) / 1000;
        const most = Math.min(640, area * 0.4 * (s.lite ? 0.7 : 1));
        this.owe = (this.owe || 0) + dt * area * 0.042 * heavy;
        while (this.owe > 1) {
            this.owe--;
            if (this.drops.length < most) this.drops.push(this.fresh(false));
        }
        const t = s.clock;
        for (const d of this.drops) {
            d.born = Math.min(1, d.born + dt * 9);
            if (!d.go) {
                d.r += dt * 0.07 * heavy * (d.r > 4 ? 1.6 : 0.4);
                if (d.r > d.hold) {
                    d.go = 1;
                    d.run = 0;
                }
                else continue;
            }
            // stick and slip: it hurries, catches on the glass, and lets go again
            d.slip += dt * mix(1.4, 2.6, (d.seed % 1));
            const grip = 0.5 + 0.5 * Math.sin(d.slip) * Math.sin(d.slip * 0.43 + d.seed);
            const want = Math.max(0, (d.r - 4.2) * 27 * mix(0.05, 1.4, grip * grip));
            d.v += (want - d.v) * Math.min(1, dt * 5);
            const dy = d.v * dt;
            d.lean += (Math.sin(d.y * 0.045 + d.seed * 7) * 0.34 + Math.sin(d.y * 0.013 + d.seed) * 0.22 - d.lean) * Math.min(1, dt * 4);
            d.x += d.lean * dy;
            d.y += dy;
            d.run += dy;
            d.r -= dy * 0.0011 * d.r;
            // the wet path: as wide as the drop's foot, narrowing and widening a little, faint where the run began
            if (dy > 0.02 && !quiet) todo.wipes.push([d.x, d.y - d.r * 0.2, d.r * (0.66 + 0.16 * Math.sin(d.y * 0.11 + d.seed) * Math.sin(d.y * 0.037)), 1, 1, 0, Math.min(1, d.run / 190) ** 1.4]);
            d.left -= dy;
            if (d.left < 0) {
                d.left = mix(6, 30, s.rand() ** 1.5) * (d.r / 7);
                const r = d.r * mix(0.1, 0.32, s.rand() ** 2);
                const x = d.x + (s.rand() - 0.5) * d.r * 0.7;
                if (r > 1.35) this.drops.push({ ...this.fresh(true), x, y: d.y - d.r * 1.5, r, hold: mix(6, 9, s.rand()) });
                else if (!quiet) this.bead(x, d.y - d.r * 1.7, r);
            }
            if (d.r < 4.3) {
                d.go = 0;
                d.v = 0;
                d.hold = mix(6.5, 10, s.rand());
            }
            for (const o of this.drops) {
                if (o === d || o.gone || o.r > d.r) continue;
                const x = o.x - d.x;
                const y = o.y - d.y;
                if (x * x + y * y < (d.r + o.r * 0.7) ** 2 && y > -d.r * 0.7) {
                    o.gone = true;
                    d.r = Math.min(14, Math.cbrt(d.r ** 3 + o.r ** 3 * 0.8));
                    d.v *= 1.1;
                }
            }
        }
        this.drops = this.drops.filter((d) => !d.gone && d.y < s.h + 14);
        if (quiet) return;
        // the glass mists over again between the paths
        this.mist = (this.mist || 0) + dt * area * 0.26 * heavy;
        while (this.mist > 1) {
            this.mist--;
            this.bead();
        }
        // and now and then a patch of small beads dries
        this.dry = (this.dry || 0) + dt * area * 0.0032 * heavy;
        while (this.dry > 1) {
            this.dry--;
            todo.wipes.push([s.rand() * s.w, s.rand() * s.h, mix(10, 24, s.rand()), 0]);
        }
        void t;
    }

    stamp(flock, list, prog) {
        const d = flock.data;
        const n = Math.min(list.length, flock.max);
        for (let i = 0, j = 0; i < n; i++) {
            const v = list[i];
            d[j++] = v[0];
            d[j++] = v[1];
            d[j++] = v[2];
            d[j++] = v[3];
            d[j++] = v[4] ?? 1;
            d[j++] = v[5] ?? 0;
            d[j++] = v[6] ?? 1;
            d[j++] = 0;
        }
        this.s.gl.useProgram(prog.p);
        this.s.gl.uniform2f(prog.u.res, this.s.w, this.s.h);
        flock.draw(n);
    }

    draw(dt, t) {
        const { s, prog, todo } = this;
        const { gl } = s;
        const c = s.scene;
        if (dt) this.move(dt);
        gl.enable(gl.BLEND);

        if (todo.wipes.length) {
            // a running drop takes the small beads with it and leaves the glass clear
            s.onto(this.beads);
            gl.colorMask(false, false, false, true);
            gl.blendFunc(gl.ZERO, gl.ONE_MINUS_SRC_ALPHA);
            this.stamp(this.small, todo.wipes, prog.wipe);
            gl.colorMask(true, true, true, true);
            s.onto(this.clear);
            gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
            this.stamp(this.small, todo.wipes.filter((w) => w[3]), prog.wipe);
            todo.wipes = [];
        }
        this.mend = (this.mend || 0) + dt;
        if (this.mend > 0.12) {
            this.mend = 0;
            s.onto(this.clear);
            gl.blendEquation(gl.FUNC_REVERSE_SUBTRACT);
            gl.blendFunc(gl.ONE, gl.ONE);
            gl.useProgram(prog.mend.p);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
            gl.blendEquation(gl.FUNC_ADD);
        }
        gl.blendFuncSeparate(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA, gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
        if (todo.beads.length) {
            s.onto(this.beads);
            this.stamp(this.small, todo.beads, prog.drop);
            todo.beads = [];
        }
        s.onto(this.water);
        gl.clearColor(0.5, 0.5, 0, 0);
        gl.clear(gl.COLOR_BUFFER_BIT);
        this.drops.sort((a, b) => a.r - b.r);
        this.stamp(
            this.big,
            this.drops.map((d) => [d.x, d.y, d.r * (0.4 + 0.6 * d.born), d.seed, 1 + Math.min(1.15, d.v * 0.011) + (d.r > 4 ? 0.1 : 0), d.lean * Math.min(1, d.v * 0.05), 1]),
            prog.drop,
        );

        s.onto(null);
        gl.disable(gl.BLEND);
        const { p, u } = prog.pane;
        gl.useProgram(p);
        [this.water.tex, this.beads.tex, this.clear.tex, this.now].forEach((tex, i) => {
            gl.activeTexture(gl.TEXTURE0 + i);
            gl.bindTexture(gl.TEXTURE_2D, tex);
        });
        gl.activeTexture(gl.TEXTURE0);
        gl.uniform1i(u.water, 0);
        gl.uniform1i(u.beads, 1);
        gl.uniform1i(u.clear, 2);
        gl.uniform1i(u.view, 3);
        gl.uniform2f(u.res, s.w, s.h);
        gl.uniform1f(u.t, t);
        // the picture always covers the banner; on a tall phone its left third is what shows, with the lamps
        gl.uniform4fv(u.cover, cover(s, c));
        gl.uniform3fv(u.milk, rgb(c.mist));
        gl.uniform4f(u.mood, c.fog ?? 0.5, c.dark ?? 0, c.glint ?? 0.8, c.streaks ?? 0.2);
        gl.uniform3fv(u.lamp, rgb(c.lamp || '#ffd9a0'));
        gl.uniform4fv(u.calm, s.words());
        gl.uniform1f(u.calmTo, c.calmTo ?? 0.5);
        gl.uniform2f(u.fade, c.fadeTop ?? 70, c.fadeBottom ?? 120);
        gl.uniform1f(u.layers, s.lite || s.step ? 1 : 3);
        gl.drawArrays(gl.TRIANGLES, 0, 3);
    }
}

const DROP_VS = `${HEAD}layout(location=1) in vec4 a; layout(location=2) in vec4 b; uniform vec2 res; out vec2 q; flat out vec3 k; flat out float by;
void main(){
  by=b.z;
  q=(vec2(gl_VertexID&1,gl_VertexID>>1)*2.-1.)*1.35;
  vec2 p=q; float up=step(q.y,0.);
  p.y*=mix(1.,b.x,up);                       // y grows downwards: the tail is above
  p.x-=b.y*p.y*-1.*up*.8;
  vec2 px=a.xy+p*a.z;
  k=vec3(a.w,b.x,a.z);
  gl_Position=vec4(px.x/res.x*2.-1.,1.-px.y/res.y*2.,0.,1.);
}`;
/* One drop: rg = how the surface leans, b = its size, a = where it is. Its outline wanders, each in its own way. */
const DROP_FS = `${HEAD}in vec2 q; flat in vec3 k; out vec4 o;
void main(){
  float an=atan(q.y,q.x), s=k.x;
  float wob=sin(an*2.+s*3.1)*.075+sin(an*3.+s*7.7)*.055+sin(an*5.+s*1.3)*.028;
  wob*=smoothstep(.8,3.5,k.z);
  float tail=mix(1.,mix(1.,.62,smoothstep(0.,-1.2,q.y)),clamp((k.y-1.)*1.2,0.,1.));
  float r=length(vec2(q.x/tail,q.y))/(1.+wob);
  float px=fwidth(r)*1.1+.02;
  float a=smoothstep(1.,1.-px-.06,r);
  if(a<=.002) discard;
  float rr=min(r,1.);
  vec2 n=normalize(q+1e-4)*pow(rr,1.7);      // flat in the middle, steep at the rim, as water lies on glass
  o=vec4(n*vec2(.5,-.5)+.5,min(k.z/16.,1.),a);
}`;
const WIPE_FS = `${HEAD}in vec2 q; flat in vec3 k; flat in float by; out vec4 o;
void main(){ float r=length(q)/1.3; float a=smoothstep(1.,k.x>0.?.45:.1,r)*(k.x>0.?1.:.75)*by; o=vec4(a); }`;
const MEND_FS = `${HEAD}out vec4 o; void main(){ o=vec4(1./255.); }`;

const PANE_FS = `${HEAD}in vec2 uv; out vec4 o;
uniform sampler2D water, beads, clear, view; uniform vec2 res, fade; uniform float t, layers; uniform vec4 cover, mood; uniform vec3 milk, lamp; ${CALM}${GRAIN}
float h1(float n){ return fract(sin(n*91.345)*47453.5453); }
vec3 see(vec2 p,float l){ vec2 c=p*cover.xy+cover.zw; return textureLod(view,vec2(c.x,1.-c.y),l).rgb; }
${HAZE}// rain falling outside, long thin lines in three depths
float rain(vec2 px,float size,float speed,float seed){
  px.x+=px.y*.07;
  float col=floor(px.x/size), id=h1(col+seed);
  float y=px.y/(size*15.)+t*speed*(.8+id*.5)+id*37.;
  float row=floor(y), k=h1(row*7.1+col*3.3+seed);
  float fx=fract(px.x/size)-.5-(k-.5)*.6, fy=fract(y);
  return step(.7,k)*(k-.5)*smoothstep(.5/size+.02,.0,abs(fx))*smoothstep(.0,.3,fy)*smoothstep(.55,.32,fy);
}
void main(){
  vec2 px=vec2(uv.x,1.-uv.y)*res;
  vec4 w=texture(water,uv), b=texture(beads,uv);
  float cl=texture(clear,uv).a;
  float q=quiet(px);
  // outside, seen through the misted glass: softer where the mist is, clearer where a drop has run
  float fog=mood.x*(1.-cl*.3)*mix(1.25,1.,q);
  vec3 far=mix(haze(uv,0.),haze(uv,2.),clamp(mood.x*1.6*(1.-cl*.4)+.1,0.,1.));
  float st=rain(vec2(px.x,res.y-px.y),5.,2.6,3.);
  if(layers>1.5) st+=rain(vec2(px.x,res.y-px.y),9.,2.1,11.)*.9+rain(vec2(px.x,res.y-px.y),15.,1.7,23.)*.7;
  far+=st*mood.w*mix(milk,vec3(1.),.4)*(1.-fog*.5);
  vec3 c=mix(far,milk,clamp(fog,0.,.92));
  c=mix(c,milk,(1.-q)*.92);
  // each drop throws a little shade on the mist beside it
  vec2 e=vec2(.8,2.2)/res;
  float sh=max(texture(water,uv+vec2(-e.x,e.y)).a,texture(beads,uv+vec2(-e.x,e.y)*.6).a*.55);
  c*=1.-sh*(1.-w.a)*mix(.13,.3,mood.y)*q;
  // the drop itself: a small lens. It shows the whole view upside down, dark towards the sky and bright underneath
  float a=max(w.a,b.a); float big=step(b.a,w.a+.001);
  vec4 d=big>.5?w:b;
  if(a>.003){
    vec2 n=d.rg*2.-1.; float s=length(n);
    vec2 to=uv-n*vec2(.34,.42);
    // a whole street inside a few pixels: read from the small copies, or it glitters
    vec3 r=see(to,clamp(6.9-log2(max(d.b*16.,1.)),3.,6.));
    float dark=mood.y;
    r=mix(vec3(dot(r,vec3(.3,.59,.11))),r,1.12)*mix(1.1,1.35,dark);
    r*=mix(.78,1.1,smoothstep(.75,-.6,n.y));                              // the street is at the top, the sky below
    float edge=smoothstep(.62,1.,s);
    r*=1.-edge*mix(.42,.6,dark)*mix(1.,.45,smoothstep(.2,-.9,n.y));        // light misses the eye at the rim, most of all above
    r+=lamp*smoothstep(.35,.9,-n.y)*smoothstep(1.02,.7,s)*mix(.22,.16,dark);  // the glow gathered at the bottom
    vec3 N=normalize(vec3(n*.95,sqrt(max(.02,1.-s*s*.9))));
    float sp=smoothstep(.955,.985,dot(N,normalize(vec3(-.4,.6,.69))))*smoothstep(.2,.5,big);
    r+=sp*mood.z*mix(vec3(1.),lamp,.25);
    float keep=mix(.5,.97,big)*mix(.1,1.,q);
    c=mix(c,r,a*keep);
  }
  c+=grain()/255.;
  float edge=smoothstep(0.,fade.x,px.y)*smoothstep(0.,fade.y,res.y-px.y);
  o=vec4(c*edge,edge);
}`;

/* ───────────────────────────────── the worker's end ───────────────────────────────── */

if (worker) {
    let stage = null;
    self.onmessage = ({ data }) => {
        if (data.open) {
            try {
                stage = new Stage(data.canvas, data.open, (m, why) => self.postMessage({ m, why }));
                stage.open().catch((e) => self.postMessage({ m: 'gone', why: String(e.message || e) }));
            } catch (e) {
                self.postMessage({ m: 'gone', why: e.message });
            }
        } else if (stage) ACT[data.act]?.(stage, data);
    };
}
const ACT = {
    go: (s) => s.go(),
    stop: (s) => s.stop(),
    size: (s, d) => s.size(d.w, d.h, d.dpr),
    set: (s, d) => s.set(d.change),
    poke: (s, d) => s.stir('poke', d),
    breeze: (s, d) => s.stir('breeze', d),
    sweep: (s, d) => s.stir('sweep', d),
    close: (s) => s.close(),
};

/* ───────────────────────────────── the page's end ───────────────────────────────── */

export const weak = () => (navigator.deviceMemory || 8) <= 3 || (navigator.hardwareConcurrency || 8) <= 4;

/** After the page has loaded and its first picture is up, at a quiet moment. */
const settled = (go) => {
    const idle = () => (window.requestIdleCallback ? requestIdleCallback(go, { timeout: 2500 }) : setTimeout(go, 300));
    const wait = () => setTimeout(idle, 700);
    if (document.readyState === 'complete') wait();
    else addEventListener('load', wait, { once: true });
};

/**
 * Puts the ambience in `host`, as a canvas that takes no touches and no focus. Returns { pause, play, set, close }.
 * `before`: the child the canvas goes in front of. `calm`: up to two selectors for the words it must leave readable.
 * `ground`: what falls stays and piles up, on every element that matches `at` (`into` of its height down from its top), or
 * `up` px over the bottom of the host; `deep`: how far the floor goes on below that line, counted the same way. A hand, a tap or a quick scroll brushes it away; leave() sweeps it and goes.
 */
export function mount(host, { scene, level = 'calm', once = 0, clarity = 1, calm, ground, before = null, className = 'ambience', seed, force, now, onstate = () => {} }) {
    let canvas;
    let tell;
    let seen = false;
    let held = false;
    let closed = false;
    let watchers = [];
    const base = new URL('.', import.meta.url).href + new URL(import.meta.url).search; // the files' ?v= goes on to the pictures
    const on = (target, type, fn) => {
        target.addEventListener(type, fn);
        watchers.push(() => target.removeEventListener(type, fn));
    };

    /** The box of the words themselves: a heading is as wide as the page even when it says two words. */
    const ink = (e) => {
        const range = document.createRange();
        range.selectNodeContents(e);
        return range.getBoundingClientRect();
    };
    const words = () => {
        const box = host.getBoundingClientRect();
        return [calm || []].flat().map((some) => {
            const r = [...host.querySelectorAll(some)].map(ink).filter((b) => b.width && b.height);
            if (!r.length) return undefined;
            return [Math.min(...r.map((b) => b.left)) - box.left, Math.min(...r.map((b) => b.top)) - box.top, Math.max(...r.map((b) => b.right)) - box.left, Math.max(...r.map((b) => b.bottom)) - box.top];
        });
    };
    const floor = () => {
        if (!ground) return undefined;
        const box = host.getBoundingClientRect();
        if (!ground.at) return [[0, box.width, box.height - ground.up, ground.deep]];
        return [...document.querySelectorAll(ground.at)]
            .map((e) => e.getBoundingClientRect())
            .filter((b) => b.width && b.height && b.top - box.bottom < 120)
            .map((b) => [b.left - box.left, b.right - box.left, b.top - box.top + b.height * (ground.into ?? 0), b.height * (ground.deep ?? 0)].map(Math.round));
    };
    /** The ground may lie a little under the host: the canvas reaches down to it. */
    const tall = (on) => Math.max(host.clientHeight, ...(ground?.at ? on : []).map(([, , y]) => y + 8));
    const mind = () => tell?.({ act: seen && !held && !document.hidden ? 'go' : 'stop' });

    const end = (why) => {
        if (closed) return;
        closed = true;
        watchers.forEach((f) => f());
        watchers = [];
        tell?.({ act: 'close' });
        canvas?.remove();
        onstate('off', why);
    };

    const hear = (m, why) => {
        if (m === 'ready') {
            canvas.style.opacity = String(clarity);
            onstate('on');
        } else if (m === 'ending') {
            canvas.style.transition = `opacity ${FADE}s ease-in`;
            canvas.style.opacity = '0';
        } else end(why || m);
    };

    /** The mouse, a finger and the scroll, as the pile feels them. Nothing is taken from the page: every listener is passive. */
    const hand = () => {
        let last = null;
        let next = null;
        const listen = (type, fn) => {
            addEventListener(type, fn, { passive: true });
            watchers.push(() => removeEventListener(type, fn));
        };
        const feel = (x, y, at, r) => {
            if (!seen || held || (last && at - last.at < 24)) return;
            const box = host.getBoundingClientRect();
            const p = { x: x - box.left, y: y - box.top, at };
            const gap = last && at - last.at < 160 ? (at - last.at) / 1000 : 0;
            const [vx, vy] = gap ? [(p.x - last.x) / gap, (p.y - last.y) / gap].map((n) => clamp(n, -1600, 1600)) : [0, 0];
            const same = last && Math.hypot(p.x - last.x, p.y - last.y) < 2;
            last = p;
            if (!same && p.y > box.height * 0.5 && p.y < box.height + 120) tell({ act: 'poke', x: p.x, y: p.y, vx, vy, r });
        };
        listen('pointermove', (e) => e.pointerType !== 'touch' && feel(e.clientX, e.clientY, e.timeStamp, 70));
        for (const type of ['touchstart', 'touchmove']) listen(type, (e) => feel(e.touches[0].clientX, e.touches[0].clientY, e.timeStamp, 92));
        if (!matchMedia('(pointer: coarse)').matches) return;
        listen('scroll', () => {
            const now = { y: scrollY, at: performance.now() };
            if (next && now.at - next.at < 90) return;
            const v = next && now.at - next.at < 300 ? ((now.y - next.y) / (now.at - next.at)) * 1000 : 0;
            next = now;
            const low = host.getBoundingClientRect().bottom;
            if (seen && !held && v && low > 60 && low < innerHeight - 20) tell({ act: 'breeze', v });
        });
    };

    const open = () => {
        if (closed || !host.isConnected) return;
        canvas = document.createElement('canvas');
        canvas.className = className;
        canvas.setAttribute('aria-hidden', 'true');
        canvas.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;pointer-events:none;opacity:0;transition:opacity 1.6s ease';
        const under = before?.previousElementSibling;
        if (under && getComputedStyle(under).position !== 'static') canvas.style.zIndex = getComputedStyle(under).zIndex; // really over the child it comes after
        let lies = floor();
        const fit = () => ground && (canvas.style.height = `${tall(lies)}px`);
        fit();
        host.insertBefore(canvas, before);
        const box = { w: host.clientWidth, h: tall(lies), dpr: devicePixelRatio || 1 };
        const init = { ...box, level, once, scene, seed, force, base, lite: weak(), calm: words(), floor: lies };

        const here = () => {
            try {
                const stage = new Stage(canvas, init, hear);
                tell = (m) => ACT[m.act](stage, m);
                stage.open().catch((e) => end(e.message));
            } catch (e) {
                end(e.message);
            }
        };
        if (canvas.transferControlToOffscreen && typeof Worker !== 'undefined') {
            try {
                const w = new Worker(import.meta.url, { type: 'module' });
                const off = canvas.transferControlToOffscreen();
                w.onmessage = ({ data }) => hear(data.m, data.why);
                w.onerror = () => end('worker');
                w.postMessage({ open: init, canvas: off }, [off]);
                tell = (m) => {
                    w.postMessage(m);
                    if (m.act === 'close') setTimeout(() => w.terminate(), 200);
                };
            } catch {
                here();
            }
        } else here();

        const eye = new IntersectionObserver(([e]) => {
            seen = e.isIntersecting;
            mind();
        });
        eye.observe(host);
        let due;
        const look = () => {
            clearTimeout(due);
            due = setTimeout(() => {
                const now = floor();
                const moved = JSON.stringify(now) !== JSON.stringify(lies);
                lies = now;
                fit();
                const [w, h] = [host.clientWidth, tall(lies)];
                // a phone's address bar comes and goes: that is not a new size
                if (w && h && (w !== box.w || Math.abs(h - box.h) > 1)) tell({ act: 'size', ...Object.assign(box, { w, h }) });
                tell({ act: 'set', change: { calm: words(), ...(moved && { floor: lies }) } });
            }, 160);
        };
        const grown = new ResizeObserver(look);
        grown.observe(host);
        const said = new MutationObserver(look);
        if (calm) said.observe(host, { childList: true, characterData: true, subtree: true });
        watchers.push(() => eye.disconnect(), () => grown.disconnect(), () => said.disconnect(), () => clearTimeout(due));
        on(document, 'visibilitychange', mind);
        on(matchMedia('(prefers-reduced-motion: reduce)'), 'change', (e) => e.matches && end('motion'));
        if (ground) hand();
    };

    if (now) open();
    else settled(open);

    return {
        pause() {
            held = true;
            mind();
        },
        play() {
            held = false;
            mind();
        },
        set(change) {
            if (change.scene) scene = change.scene;
            if (change.level) level = change.level;
            tell?.({ act: 'set', change });
        },
        /** The visitor stopped it: one gust takes it away, and then it is gone. */
        leave() {
            if (!canvas || !ground) return end('closed');
            tell?.({ act: 'sweep' });
            canvas.style.transition = 'opacity .7s ease-in .5s';
            canvas.style.opacity = '0';
            setTimeout(() => end('closed'), 1250);
        },
        close: () => end('closed'),
    };
}
