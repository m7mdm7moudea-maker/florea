/*
 * Season ambience: rain on a window, snow, petals and leaves over a shop's banner.
 *
 * ONE file, byte for byte the same in Rafeeq, Sumu and Florea. A shop passes its own colours, pictures and numbers (the
 * "scene"); nothing here knows which shop it is in. WebGL2, no libraries. The drawing runs in a worker where the browser
 * allows it, so the page's own thread stays free; the same file is the worker.
 *
 *   import { mount } from '/ambience/ambience.js'
 *   const stop = mount(host, { scene, level: 'calm' | 'medium', calm: '.hero-copy' })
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
        Object.assign(this, { w: init.w, h: init.h, dpr: init.dpr, level: init.level, lite: init.lite, calm: init.calm, scene: init.scene, base: init.base });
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
        const res = await fetch(new URL(name, this.base));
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
    async programs(list) {
        const gl = this.gl;
        const ext = gl.getExtension('KHR_parallel_shader_compile');
        const made = Object.entries(list).map(([name, [vs, fs]]) => {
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
        if (!this.part) return;
        if (change.scene || change.level) this.part.dress();
        if (!this.running) this.draw(0);
    }

    go() {
        this.wanted = true;
        if (this.running || !this.part || this.closed) return;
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

/* ───────────────────────────────── snow, petals, leaves ───────────────────────────────── */

class Fall {
    constructor(stage) {
        this.s = stage;
        this.sharp = 1.6;
    }

    async load() {
        const { s } = this;
        const { snow, pieces } = s.scene;
        const [a, b] = await Promise.all([snow && s.picture(snow.sheet), pieces && s.picture(pieces.sheet)]);
        this.snowTex = a && s.texture(a);
        this.pieceTex = b && s.texture(b);
        this.px = { snow: a && a.width / 4, piece: b && b.width / (pieces.cols || 4) };
        const list = { air: [FULL, AIR] };
        if (a) list.snow = [SNOW_VS, SNOW_FS];
        if (b) list.piece = [PIECE_VS, PIECE_FS];
        this.prog = await s.programs(list);
        if (a) this.flakes = s.flock([4, 4, 3], 1400);
        if (b) {
            const n = 7;
            const m = [];
            const at = (i, j) => m.push((i / n) * 2 - 1, (j / n) * 2 - 1);
            for (let j = 0; j < n; j++)
                for (let i = 0; i < n; i++) [at(i, j), at(i + 1, j), at(i, j + 1), at(i, j + 1), at(i + 1, j), at(i + 1, j + 1)];
            this.leaves = s.flock([4, 4, 4, 2], 64, new Float32Array(m));
        }
    }

    size() {
        this.dress();
    }

    /** How many, from the size of the banner; what is already in the air stays there. */
    dress() {
        const { s } = this;
        const { snow, pieces } = s.scene;
        const less = (s.lite ? 0.6 : 1) * (s.step > 1 ? 0.6 : 1) * (s.level === 'medium' ? 1 : 0.62);
        const area = s.w * s.h;
        const want = (list, n, make) => {
            while (list.length < n) list.push(make());
            list.length = n;
            return list.sort((p, q) => q.z - p.z); // the far ones first
        };
        if (snow) this.snow = want(this.snow || [], Math.round(clamp((area / 1000) * snow.density * less, 40, 1300)), () => this.flake());
        if (pieces) this.piece = want(this.piece || [], Math.round(clamp(Math.sqrt(area) / 1000 * pieces.count * less, (pieces.least ?? 4) * less, 60)), () => this.leaf());
        this.tints = pieces && pieces.colours.map(rgb);
    }

    flake(top) {
        const r = this.s.rand;
        // the room in front of the eye is a cone: most snow is far away and tiny, very little of it comes close
        const z = 1 / mix(0.1, 1.12, Math.pow(r(), 2.7));
        return {
            z,
            x: r(),
            y: top ? -0.06 : r(),
            size: mix(0.75, 1.35, r()),
            // a lone crystal only where it is sharp and small; close up it would look like an icon
            kind: r() < 0.05 && z > 1.9 && z < 4 ? (r() * 4) | 0 : 4 + ((r() * 12) | 0),
            spin: r() * TAU,
            turn: (r() - 0.5) * 1.6,
            heavy: mix(0.72, 1.3, r()),
            a: r() * TAU,
            b: r() * TAU,
            sway: mix(0.5, 1.5, r()),
            tip: r() * TAU,
        };
    }

    leaf(top) {
        const r = this.s.rand;
        const p = this.s.scene.pieces;
        return {
            z: mix(0.8, 2.9, Math.pow(r(), 0.85)),
            x: r() * 1.2 - 0.1,
            y: top ? -0.12 - r() * 0.2 : r() * 1.2 - 0.15,
            size: mix(0.75, 1.2, r()),
            kind: (r() * (p.cols || 4) * (p.rows || 2)) | 0,
            tint: (r() * p.colours.length) | 0,
            swing: r() * TAU,
            beat: mix(0.75, 1.25, r()),
            roll: r() * TAU,
            rollBy: (r() - 0.5) * 1.1,
            spin: r() * TAU,
            spinBy: (r() - 0.5) * 0.9,
            tumble: r() < 0.22 ? mix(1.2, 2.6, r()) * (r() < 0.5 ? -1 : 1) : 0, // some turn over and over, most rock like a boat
            over: r() < 0.35 ? Math.PI : 0, // and some show their back
            curl: mix(0.22, 0.62, r()),
            heavy: mix(0.8, 1.2, r()),
        };
    }

    draw(dt, t) {
        const { s } = this;
        const { gl } = s;
        const c = s.scene;
        const px = s.scale;
        const wind = windAt(t, c.wind ?? 14, c.gust ?? 46);
        const tall = s.h;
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

        const focus = c.focus ?? 2.4;
        let near = 0;
        if (this.snow) {
            const k = c.snow;
            const d = this.flakes.data;
            let i = 0;
            near = this.snow.findIndex((f) => f.z < 1.5);
            if (near < 0) near = this.snow.length;
            for (const f of this.snow) {
                f.a += dt * f.sway;
                f.b += dt * f.sway * 0.37;
                // a flake falls at about its own speed whatever its size; the air carries it sideways more than down
                const eddy = Math.sin(f.a + f.y * 5) * 9 + Math.sin(f.b * 2.3 + f.x * 7) * 13;
                const vx = (wind * (1.5 - f.heavy * 0.5) + eddy) / f.z;
                const vy = ((k.speed * f.heavy + Math.cos(f.a * 0.9) * 5) * (1 - 0.12 * Math.min(1, Math.abs(wind) / 60))) / f.z;
                f.x += (vx * dt * 1.9) / s.w;
                f.y += (vy * dt * 1.9) / tall;
                f.spin += f.turn * dt;
                f.tip += f.turn * 0.7 * dt;
                if (f.y > 1.06) Object.assign(f, { y: -0.06, x: s.rand() });
                if (f.x < -0.08) f.x += 1.16;
                else if (f.x > 1.08) f.x -= 1.16;
                const size = (k.size * f.size) / f.z;
                const out = Math.abs(1 / f.z - 1 / focus) * k.size * (f.z < focus ? 0.85 : 0.18); // how far out of focus, css px
                const grown = size + out;
                const speed = Math.hypot(vx, vy) || 1;
                d[i++] = f.x * s.w;
                d[i++] = f.y * tall;
                d[i++] = grown;
                d[i++] = f.spin;
                d[i++] = f.kind;
                d[i++] = clamp(Math.log2(Math.max((out / grown) * this.px.snow * 0.36, this.px.snow / (2.4 * grown * px))), 0, 4.2); // which smaller copy to read
                d[i++] = clamp(Math.pow(size / grown, 1.15) * mix(0.62, 1, clamp(2.2 / f.z, 0, 1)) * Math.min(1, size * px * 0.8), 0, 1) * k.strength;
                d[i++] = 0.8 + 0.2 * Math.abs(Math.cos(f.tip));
                d[i++] = (vx / speed) * Math.min(speed * 0.0011, 0.2);
                d[i++] = (vy / speed) * Math.min(speed * 0.0011, 0.2);
                d[i++] = clamp(out / grown, 0, 1);
            }
            this.flakeUse = () => {
                const { p, u } = this.prog.snow;
                gl.useProgram(p);
                common(u);
                gl.uniform3fv(u.light, rgb(k.light));
                gl.uniform3fv(u.shade, rgb(k.shade));
                gl.bindTexture(gl.TEXTURE_2D, this.snowTex);
            };
            this.flakeUse();
            this.flakes.draw(near);
        }

        if (this.piece) {
            const k = c.pieces;
            const d = this.leaves.data;
            let i = 0;
            for (const f of this.piece) {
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
                if (f.y > 1.15) Object.assign(f, this.leaf(true), { z: f.z, kind: f.kind });
                const wide = 90 / s.w;
                if (f.x < -wide) f.x += 1 + 2 * wide;
                else if (f.x > 1 + wide) f.x -= 1 + 2 * wide;
                const size = (k.size * f.size) / f.z;
                const out = Math.abs(1 / f.z - 1 / (c.pieceFocus ?? 1.5)) * k.size * 0.16;
                const tint = this.tints[f.tint];
                d[i++] = f.x * s.w;
                d[i++] = f.y * tall;
                d[i++] = size;
                d[i++] = clamp(Math.log2(1 + out * px * 0.8), 0, 2.2); // blur on top of what its size already asks for
                d[i++] = sw * 0.62 + f.over + 0.18; // rocking, or over and over
                d[i++] = Math.sin(f.roll) * 0.8 + (f.over % Math.PI) * 0.3; // seldom edge on, as a flat thing rides the air
                d[i++] = f.spin;
                d[i++] = f.curl + 0.12 * Math.sin(f.swing * 2);
                d[i++] = tint[0];
                d[i++] = tint[1];
                d[i++] = tint[2];
                d[i++] = f.kind;
                d[i++] = mix(1, 0.8, clamp((f.z - 1.6) / 2, 0, 1));
                d[i++] = clamp((f.z - 1) / 2.6, 0, 1);
            }
            const { p, u } = this.prog.piece;
            gl.useProgram(p);
            common(u);
            gl.uniform2f(u.grid, k.cols || 4, k.rows || 2);
            gl.uniform1f(u.real, k.real ? 1 : 0);
            gl.uniform3fv(u.pale, rgb(k.pale || '#fff3ea'));
            gl.uniform3fv(u.key, rgb(k.key || '#fff6ee'));
            gl.uniform3fv(u.room, rgb(k.room || '#b9a5b4'));
            gl.bindTexture(gl.TEXTURE_2D, this.pieceTex);
            this.leaves.draw(this.piece.length);
        }

        if (this.snow && near < this.snow.length) {
            this.flakeUse();
            this.flakes.draw(this.snow.length - near, near);
        }
    }
}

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
  // far out of focus, the lens turns the clump into a soft patch that still keeps some of its shape
  float patchy=smoothstep(.95,.25,d)*.55;
  float a=mix(t.a,mix(t.a*1.25,patchy,.45),smoothstep(.25,.9,soft))*smoothstep(1.,.8,d);
  a*=k.w*quiet(px)*smoothstep(0.,fade.x,px.y)*smoothstep(0.,fade.y,res.y-px.y);
  vec3 c=mix(shade,light,smoothstep(.45,.95,t.r));
  o=vec4(c*a,a);
}`;

const PIECE_VS = `${HEAD}layout(location=0) in vec2 m; layout(location=1) in vec4 a; layout(location=2) in vec4 b; layout(location=3) in vec4 c; layout(location=4) in vec2 d;
uniform vec2 res; uniform vec2 grid; out vec2 uv; out vec3 nor; out vec2 px; flat out vec3 tint; flat out vec3 k;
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
  tint=c.rgb; k=vec3(a.w,d);
  gl_Position=vec4(px.x/res.x*2.-1.,1.-px.y/res.y*2.,0.,1.);
}`;
const PIECE_FS = `${HEAD}in vec2 uv; in vec3 nor; in vec2 px; flat in vec3 tint; flat in vec3 k; out vec4 o;
uniform sampler2D tex; uniform vec3 pale, key, room; uniform float real; uniform vec2 res, fade; ${CALM}
void main(){
  vec4 t=texture(tex,uv,k.x);
  float a=smoothstep(.12,.72,t.a);
  if(a<.01) discard;
  vec3 n=normalize(nor); float back=step(n.z,0.); n*=1.-2.*back;
  float ink=mix(.38,1.,smoothstep(.0,.62,t.g));
  // in its own shade a petal grows deeper in colour, not greyer
  vec3 base=mix(pow(mix(pale,tint,ink),vec3(mix(2.6,.9,t.r))),t.rgb*tint*1.15,real);
  base=mix(base,mix(base,pale,.22),back*(1.-real));               // the outside of a petal is paler
  vec3 L=normalize(vec3(-.45,.72,.55));
  float dif=max(dot(n,L)*.62+.38,0.);
  float thru=pow(max(dot(-n,L)*.5+.5,0.),2.);                     // light coming through it
  vec3 c=base*(room*.52+key*dif*.7)+base*base*key*thru*.42;
  float rim=pow(1.-abs(n.z),3.);
  c+=key*rim*.1+key*pow(max(dot(n,normalize(L+vec3(0.,0.,1.))),0.),26.)*.12*(1.-back);
  c=mix(c,room,k.z*.16);                                  // the far ones sink into the air
  a*=k.y*quiet(px)*smoothstep(0.,fade.x,px.y)*smoothstep(0.,fade.y,res.y-px.y);
  o=vec4(min(c,1.)*a,a);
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
        const heavy = s.level === 'medium' ? 1 : 0.62;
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
        const ar = s.w / s.h / 1.5;
        gl.uniform4f(u.cover, Math.min(1, ar), Math.min(1, 1 / ar), ar < 1 ? (1 - ar) * (c.from ?? 0.12) : 0, ar > 1 ? (1 - 1 / ar) * 0.45 : 0);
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
// the same picture out of focus: a smooth curve through the small copy's pixels (B-spline), so no squares show
vec3 haze(vec2 p,float l){
  vec2 c=p*cover.xy+cover.zw; c.y=1.-c.y;
  vec2 sz=vec2(textureSize(view,int(l))), x=c*sz-.5, f=fract(x); x-=f;
  vec2 a=1.-f, w0=a*a*a/6., w1=(4.-6.*f*f+3.*f*f*f)/6., w3=f*f*f/6., w2=1.-w0-w1-w3;
  vec2 g0=w0+w1, g1=w2+w3, h0=(x-.5+w1/g0)/sz, h1=(x+1.5+w3/g1)/sz;
  return (textureLod(view,h0,l).rgb*g0.x+textureLod(view,vec2(h1.x,h0.y),l).rgb*g1.x)*g0.y+(textureLod(view,vec2(h0.x,h1.y),l).rgb*g0.x+textureLod(view,h1,l).rgb*g1.x)*g1.y;
}
// rain falling outside, long thin lines in three depths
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
    close: (s) => s.close(),
};

/* ───────────────────────────────── the page's end ───────────────────────────────── */

const KEY = 'season-ambience';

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

/** May it run on this device at all? Less motion, less data, or a browser without WebGL2: the page stays as it is. */
export function allowed() {
    const c = navigator.connection;
    if (c && (c.saveData || /(^|-)2g/.test(c.effectiveType || ''))) return false;
    return !matchMedia('(prefers-reduced-motion: reduce)').matches && typeof WebGL2RenderingContext !== 'undefined' && typeof createImageBitmap === 'function';
}

const weak = () => (navigator.deviceMemory || 8) <= 3 || (navigator.hardwareConcurrency || 8) <= 4;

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
 */
export function mount(host, { scene, level = 'calm', calm, before = null, className = 'ambience', seed, force, now, onstate = () => {} }) {
    let canvas;
    let tell;
    let seen = false;
    let held = false;
    let closed = false;
    let watchers = [];
    const base = new URL('.', import.meta.url).href;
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
            canvas.style.opacity = '1';
            onstate('on');
        } else end(why || m);
    };

    const open = () => {
        if (closed || !host.isConnected) return;
        canvas = document.createElement('canvas');
        canvas.className = className;
        canvas.setAttribute('aria-hidden', 'true');
        canvas.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;pointer-events:none;opacity:0;transition:opacity 1.6s ease';
        host.insertBefore(canvas, before);
        const box = { w: host.clientWidth, h: host.clientHeight, dpr: devicePixelRatio || 1 };
        const init = { ...box, level, scene, seed, force, base, lite: weak(), calm: words() };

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
                const [w, h] = [host.clientWidth, host.clientHeight];
                // a phone's address bar comes and goes: that is not a new size
                if (w && h && (w !== box.w || Math.abs(h - box.h) > 1)) tell({ act: 'size', ...Object.assign(box, { w, h }) });
                tell({ act: 'set', change: { calm: words() } });
            }, 160);
        };
        const grown = new ResizeObserver(look);
        grown.observe(host);
        const said = new MutationObserver(look);
        if (calm) said.observe(host, { childList: true, characterData: true, subtree: true });
        watchers.push(() => eye.disconnect(), () => grown.disconnect(), () => said.disconnect(), () => clearTimeout(due));
        on(document, 'visibilitychange', mind);
        on(matchMedia('(prefers-reduced-motion: reduce)'), 'change', (e) => e.matches && end('motion'));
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
        close: () => end('closed'),
    };
}
