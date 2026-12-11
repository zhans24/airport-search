'use strict';

/**
 * Карта из самих аэропортов: каждая точка — запись справочника с координатами.
 * Найденное загорается, камера подъезжает к нему, между двумя выбранными ложится дуга.
 */
class AirportMap {
    static CAMERA_MS = 600;
    static ARC_MS = 800;
    static MAX_ZOOM = 3; // ближе материки уже не узнать
    static CENTER_LNG = 11; // карта «разрезана» по Берингову проливу, а не по Чукотке

    constructor(canvas) {
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.points = [];   // x, y, x, y... в координатах проекции
        this.hits = [];     // подсвеченные: { x, y, code, labeled }
        this.route = [];
        this.active = null;
        this.camera = null;
        this.readColors();
        this.motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        this.home = this.bounds([[-168, 0], [-169, 60], [190, 0], [0, 76], [0, -52]].map(([lng, lat]) => this.project(lng, lat)));
        new ResizeObserver(() => { this.resize(); this.moveTo(this.target(), false); }).observe(canvas);
    }

    async load(url) {
        const raw = await (await fetch(url)).json();
        for (let i = 0; i < raw.length; i += 2) this.points.push(...this.project(raw[i] / 10, raw[i + 1] / 10));
        this.draw();
    }

    /** Цвета берём из темы страницы. */
    readColors() {
        const style = getComputedStyle(document.documentElement);
        const color = (name) => style.getPropertyValue(`--${name}`).trim();
        this.colors = { page: color('page'), text: color('text'), accent: color('accent'), dot: color('dot'), dotDim: color('dot-dim') };
        this.draw();
    }

    /** Проекция Natural Earth: материки выглядят привычно, без раздутых полюсов. */
    project(lng, lat) {
        let shifted = lng - AirportMap.CENTER_LNG;
        if (shifted > 180) shifted -= 360;
        if (shifted < -180) shifted += 360;
        const l = shifted * Math.PI / 180;
        const p = lat * Math.PI / 180;
        const p2 = p * p;
        const p4 = p2 * p2;
        return [
            l * (0.8707 - 0.131979 * p2 + p4 * (-0.013791 + p4 * (0.003971 * p2 - 0.001529 * p4))),
            -p * (1.007226 + p2 * (0.015085 + p4 * (-0.044475 + 0.028874 * p2 - 0.005916 * p4))),
        ];
    }

    /** airports — подсветить; первые labels штук подписать и показать крупно. */
    showHits(airports, labels, area) {
        this.route = [];
        this.setHits(airports, labels);
        this.area = area;
        this.active = airports[0]?.code ?? null;
        this.moveTo(this.target());
    }

    /** Выбранные города: ничего, один или маршрут из двух. */
    showSelection(airports, area) {
        this.setHits(airports, airports.length);
        this.area = area;
        this.active = null;
        const key = airports.map((a) => a.code).join();
        const [a, b] = this.hits;
        this.route = b && a.code !== b.code ? this.greatCircle(a, b) : [];
        if (this.route.length && key !== this.routeKey) this.arcStart = performance.now();
        this.routeKey = key;
        this.moveTo(this.target());
    }

    setActive(code) {
        this.active = code;
        this.draw();
    }

    setHits(airports, labels) {
        this.hits = airports.flatMap((airport, index) => {
            if (!airport.location) return [];
            const { lng, lat } = airport.location;
            const [x, y] = this.project(lng, lat);
            return [{ x, y, lng, lat, code: airport.code, labeled: index < labels }];
        });
    }

    /** Точки кратчайшего пути по поверхности Земли. */
    greatCircle(a, b) {
        const vector = ({ lng, lat }) => {
            const l = lng * Math.PI / 180;
            const p = lat * Math.PI / 180;
            return [Math.cos(p) * Math.cos(l), Math.cos(p) * Math.sin(l), Math.sin(p)];
        };
        const [u, v] = [vector(a), vector(b)];
        const angle = Math.acos(Math.max(-1, Math.min(1, u[0] * v[0] + u[1] * v[1] + u[2] * v[2])));
        if (angle < 1e-6 || Math.PI - angle < 1e-3) return [];

        return Array.from({ length: 101 }, (_, i) => {
            const s = Math.sin((1 - i / 100) * angle) / Math.sin(angle);
            const t = Math.sin(i / 100 * angle) / Math.sin(angle);
            const [x, y, z] = u.map((value, k) => s * value + t * v[k]);
            return this.project(Math.atan2(y, x) * 180 / Math.PI, Math.atan2(z, Math.hypot(x, y)) * 180 / Math.PI);
        });
    }

    // ---------- Камера ----------

    bounds(list) {
        const xs = list.map(([x]) => x);
        const ys = list.map(([, y]) => y);
        return { x0: Math.min(...xs), x1: Math.max(...xs), y0: Math.min(...ys), y1: Math.max(...ys) };
    }

    resize() {
        const ratio = Math.min(window.devicePixelRatio || 1, 2);
        this.width = this.canvas.clientWidth;
        this.height = this.canvas.clientHeight;
        this.canvas.width = Math.round(this.width * ratio);
        this.canvas.height = Math.round(this.height * ratio);
        this.ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    }

    target() {
        // Свободная часть холста: слева или справа может быть открыт список или бирка.
        const area = { left: 24, right: this.width - 24, ...(this.area?.() ?? {}) };
        const width = Math.max(200, area.right - area.left);
        const height = Math.max(120, this.height - 48);
        const home = Math.min(width / (this.home.x1 - this.home.x0), height / (this.home.y1 - this.home.y0));

        const labeled = this.hits.filter((hit) => hit.labeled).map(({ x, y }) => [x, y]);
        const box = labeled.length ? this.bounds([...labeled, ...this.route]) : this.home;
        const margin = labeled.length ? 64 : 0;
        const fit = Math.min((width - margin * 2) / (box.x1 - box.x0 || 1e-6), (height - margin) / (box.y1 - box.y0 || 1e-6));

        return {
            x: (box.x0 + box.x1) / 2,
            y: (box.y0 + box.y1) / 2,
            scale: labeled.length ? Math.max(home, Math.min(fit, home * AirportMap.MAX_ZOOM)) : home,
            sx: (area.left + area.right) / 2,
            sy: this.height / 2,
        };
    }

    moveTo(target, animate = true) {
        if (!this.width || !this.height) return;
        this.from = this.camera ?? target;
        this.to = target;
        this.moveStart = animate && !this.motion.matches ? performance.now() : -Infinity;
        this.tick();
    }

    tick() {
        cancelAnimationFrame(this.frame);
        const step = (now) => {
            const progress = Math.min(1, Math.max(0, (now - this.moveStart) / AirportMap.CAMERA_MS));
            const eased = 1 - (1 - progress) ** 3;
            this.camera = Object.fromEntries(Object.keys(this.to).map((key) => [key,
                // Масштаб меняем в логарифме, иначе наезд кажется рывком.
                key === 'scale'
                    ? this.from.scale * (this.to.scale / this.from.scale) ** eased
                    : this.from[key] + (this.to[key] - this.from[key]) * eased,
            ]));
            this.draw(now);
            const arcRunning = this.route.length && !this.motion.matches && now - this.arcStart < AirportMap.ARC_MS;
            if (progress < 1 || arcRunning) this.frame = requestAnimationFrame(step);
        };
        step(performance.now());
    }

    // ---------- Рисование ----------

    toScreen(x, y) {
        const c = this.camera;
        return [(x - c.x) * c.scale + c.sx, (y - c.y) * c.scale + c.sy];
    }

    draw(now = performance.now()) {
        if (!this.camera) return;
        const { ctx } = this;
        ctx.clearRect(0, 0, this.width, this.height);

        this.drawPoints();
        this.drawRoute(now);
        this.drawHits();
    }

    drawPoints() {
        const { ctx, points } = this;
        const zoom = this.camera.scale / (this.width / 5.4);
        const size = Math.min(2.8, (this.width < 760 ? 1 : 1.5) * Math.max(1, zoom) ** 0.5);
        ctx.fillStyle = this.hits.length ? this.colors.dotDim : this.colors.dot;
        for (let i = 0; i < points.length; i += 2) {
            const [x, y] = this.toScreen(points[i], points[i + 1]);
            if (x > -4 && y > -4 && x < this.width + 4 && y < this.height + 4) ctx.fillRect(x - size / 2, y - size / 2, size, size);
        }
    }

    drawRoute(now) {
        if (!this.route.length) return;
        const { ctx } = this;
        const progress = this.motion.matches ? 1 : Math.min(1, Math.max(0, (now - this.arcStart) / AirportMap.ARC_MS));
        const count = Math.max(1, Math.round((1 - (1 - progress) ** 2) * (this.route.length - 1)));

        ctx.beginPath();
        for (let i = 0; i <= count; i++) {
            const [x, y] = this.toScreen(...this.route[i]);
            // Маршрут через край карты рисуем двумя отрезками, а не линией через весь мир.
            const jump = i > 0 && Math.abs(this.route[i][0] - this.route[i - 1][0]) > 2;
            if (i === 0 || jump) ctx.moveTo(x, y); else ctx.lineTo(x, y);
        }
        ctx.strokeStyle = this.colors.accent;
        ctx.lineWidth = 1.5;
        ctx.lineJoin = 'round';
        ctx.stroke();
    }

    drawHits() {
        const { ctx } = this;
        const rank = (hit) => (hit.code === this.active ? 0 : hit.labeled ? 1 : 2);
        const ordered = [...this.hits].sort((a, b) => rank(a) - rank(b));
        ctx.fillStyle = this.colors.accent;

        for (const hit of ordered) {
            const [x, y] = this.toScreen(hit.x, hit.y);
            ctx.beginPath();
            ctx.arc(x, y, [5, 3.5, 2][rank(hit)], 0, Math.PI * 2);
            ctx.fill();
        }

        // Подписи: важные первыми, налезающие пропускаем.
        const taken = [];
        ctx.textBaseline = 'middle';
        for (const hit of ordered.filter((item) => item.labeled)) {
            const active = hit.code === this.active;
            ctx.font = `${active ? 600 : 500} ${active ? 16 : 13}px ui-monospace, "SF Mono", Menlo, monospace`;
            const [x, y] = this.toScreen(hit.x, hit.y);
            const w = ctx.measureText(hit.code).width;
            // На маршруте западный код ставим слева от точки, чтобы он не лёг на дугу.
            const onLeft = this.route.length && this.hits.every((other) => hit.x <= other.x);
            const box = { x: onLeft ? x - 10 - w : x + 10, y: y - 10, w, h: 20 };
            if (taken.some((t) => box.x < t.x + t.w + 4 && box.x + box.w + 4 > t.x && box.y < t.y + t.h && box.y + box.h > t.y)) continue;
            taken.push(box);
            ctx.lineWidth = 4;
            ctx.lineJoin = 'round';
            ctx.strokeStyle = this.colors.page;
            ctx.strokeText(hit.code, box.x, y);
            ctx.fillStyle = active || this.route.length ? this.colors.accent : this.colors.text;
            ctx.fillText(hit.code, box.x, y);
        }
    }
}
