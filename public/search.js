'use strict';

const API = '/api/v1/airports';
const DEBOUNCE_MS = 100;
const LISTED = 8;      // строк в списке
const ON_MAP = 30;     // точек на карте

const TEXT = {
    ru: { title: 'Поиск аэропортов', theme: 'Сменить тему', from: 'Откуда', to: 'Куда', try: 'Например', empty: 'Ничего не нашлось. Попробуйте другое название или код', error: 'Не удалось загрузить подсказки. Попробуйте ещё раз', km: 'км', swap: 'Поменять местами' },
    kk: { title: 'Әуежайларды іздеу', theme: 'Тақырыпты ауыстыру', from: 'Қайдан', to: 'Қайда', try: 'Мысалы', empty: 'Ештеңе табылмады. Басқа атауды немесе кодты енгізіңіз', error: 'Ұсыныстарды жүктеу мүмкін болмады. Қайталап көріңіз', km: 'км', swap: 'Орындарын ауыстыру' },
    en: { title: 'Airport search', theme: 'Switch theme', from: 'From', to: 'To', try: 'For example', empty: 'Nothing found. Try another name or code', error: 'Could not load suggestions. Try again', km: 'km', swap: 'Swap' },
};

let lang = 'ru';
const t = (key) => TEXT[lang][key];

// ---------- Форматирование ----------

function el(tag, className, ...children) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    node.append(...children); // строки попадают как текст, поэтому XSS невозможен
    return node;
}

function countryName(code) {
    try {
        return new Intl.DisplayNames([lang], { type: 'region' }).of(code);
    } catch {
        return code ?? '';
    }
}

// Посимвольная замена (длина строки не меняется), как в TextNormalizer на сервере.
const FOLD = { ё: 'е', ә: 'а', ғ: 'г', қ: 'к', ң: 'н', ө: 'о', ұ: 'у', ү: 'у', һ: 'х', і: 'и' };
const fold = (text) => [...text].map((char) => {
    const lower = char.toLowerCase();
    return FOLD[lower] ?? (/\p{Script=Latin}/u.test(lower) ? lower.normalize('NFD')[0] : lower);
});

/** Подсвечивает слова, которые начинаются с введённого текста. */
function highlight(text, query) {
    const chars = [...text];
    const folded = fold(text);
    const words = fold(query).join('').split(/[^\p{L}\p{N}]+/u).filter(Boolean);
    const marked = new Set();

    folded.forEach((_, i) => {
        if (i > 0 && /[\p{L}\p{N}]/u.test(folded[i - 1])) return; // не начало слова
        const rest = folded.slice(i).join('');
        for (const word of words) {
            if (rest.startsWith(word)) for (let k = 0; k < [...word].length; k++) marked.add(i + k);
        }
    });

    const parts = [];
    for (let i = 0; i < chars.length;) {
        const on = marked.has(i);
        let j = i;
        while (j < chars.length && marked.has(j) === on) j++;
        const chunk = chars.slice(i, j).join('');
        parts.push(on ? el('mark', '', chunk) : chunk);
        i = j;
    }
    return parts;
}

const title = (airport) => [airport.city, airport.name].filter((v, i, all) => v && all.indexOf(v) === i).join(', ');

// ---------- Запросы ----------

const responses = new Map();

async function getJson(path, signal) {
    if (responses.has(path)) return responses.get(path);

    const response = await fetch(API + path, { signal, headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);

    const json = await response.json();
    if (responses.size > 300) responses.clear();
    responses.set(path, json);
    return json;
}

// ---------- Поле с подсказками ----------

class AirportField {
    constructor(root, onChange) {
        this.id = root.dataset.field;
        this.input = root.querySelector('input');
        this.list = root.querySelector('ul');
        this.badge = root.querySelector('.badge');
        this.message = root.querySelector('.message');
        this.onChange = onChange;
        this.airport = null;
        this.items = [];
        this.active = -1;

        this.input.addEventListener('input', () => this.onInput());
        this.input.addEventListener('keydown', (event) => this.onKey(event));
        this.input.addEventListener('focus', () => { this.input.select(); if (!this.airport) this.load(); });
        this.input.addEventListener('blur', () => this.close());
        // Иначе клик по подсказке сначала снимет фокус и закроет список.
        this.list.addEventListener('pointerdown', (event) => event.preventDefault());
        this.list.addEventListener('mousedown', (event) => event.preventDefault());
        this.list.addEventListener('click', (event) => {
            const option = event.target.closest('[role="option"]');
            if (option) this.choose(this.items[Number(option.dataset.index)]);
        });
        this.list.addEventListener('mousemove', (event) => {
            const option = event.target.closest('[role="option"]');
            if (option) this.activate(Number(option.dataset.index), false);
        });
    }

    onInput() {
        if (this.airport) this.set(null);
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.load(), DEBOUNCE_MS);
    }

    async load() {
        const query = this.input.value.trim();

        // Ответ на «мо» не должен перезаписать ответ на «мос».
        this.request?.abort();
        const request = this.request = new AbortController();

        if (!query) return this.close();

        try {
            const params = new URLSearchParams({ q: query, lang, limit: ON_MAP });
            const { data } = await getJson(`/search?${params}`, request.signal);
            if (!request.signal.aborted && document.activeElement === this.input) this.render(data, query);
        } catch (error) {
            if (error.name !== 'AbortError' && !request.signal.aborted) this.say(t('error'));
        }
    }

    render(airports, query) {
        if (airports.length === 0) return this.say(t('empty'));

        const found = airports;
        airports = found.slice(0, LISTED);
        this.items = airports;
        this.message.hidden = true;
        this.list.replaceChildren(...airports.map((airport, index) => {
            const city = highlight(airport.city ?? airport.code, query);
            const detail = [airport.name, countryName(airport.country)].filter(Boolean).join(', ');
            // Если запрос уже виден в названии города, вторую строку не раскрашиваем.
            const wholeQuery = fold(query).join('').split(/\s+/).length <= city.filter((part) => part instanceof Node).length;
            const option = el('li', '',
                el('span', 'place', ...city),
                el('span', 'detail', ...(wholeQuery ? [detail] : highlight(detail, query))),
                el('span', 'code', ...highlight(airport.code, query)),
            );
            option.id = `${this.id}-option-${index}`;
            option.dataset.index = index;
            option.setAttribute('role', 'option');
            return option;
        }));
        this.list.hidden = false;
        this.list.scrollTop = 0;
        this.input.setAttribute('aria-expanded', 'true');
        this.activate(0);
        map.showHits(found, LISTED, () => freeArea(this));
    }

    say(text) {
        this.close();
        this.message.textContent = text;
        this.message.hidden = false;
    }

    activate(index, scroll = true) {
        this.active = index;
        [...this.list.children].forEach((option, i) => option.setAttribute('aria-selected', String(i === index)));
        const option = this.list.children[index];
        if (!option) return;
        this.input.setAttribute('aria-activedescendant', option.id);
        map.setActive(this.items[index].code);
        if (scroll) option.scrollIntoView({ block: 'nearest' });
    }

    onKey(event) {
        if (event.key === 'Escape') return this.close();
        if (event.isComposing) return;

        if (event.key === 'Enter') {
            event.preventDefault();
            if (!this.list.hidden) this.choose(this.items[this.active]);
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (this.list.hidden) return this.airport ? undefined : this.load();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            this.activate((this.active + step + this.items.length) % this.items.length);
        }
    }

    choose(airport) {
        if (!airport) return;
        clearTimeout(this.timer);
        this.set(airport);
        this.close();
        this.onChosen?.();
    }

    /** null — сбросить выбор, не трогая введённый текст. */
    set(airport) {
        this.airport = airport;
        this.badge.textContent = airport?.code ?? '';
        if (airport) this.input.value = title(airport);
        this.onChange();
    }

    close() {
        const wasOpen = !this.list.hidden || !this.message.hidden;
        clearTimeout(this.timer);
        this.request?.abort();
        this.list.hidden = true;
        this.message.hidden = true;
        this.input.setAttribute('aria-expanded', 'false');
        this.input.removeAttribute('aria-activedescendant');
        if (wasOpen) renderRoute();
    }
}

// ---------- Маршрут ----------

function distanceKm(a, b) {
    const rad = (degrees) => degrees * Math.PI / 180;
    const dLat = rad(b.lat - a.lat);
    const dLng = rad(b.lng - a.lng);
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(dLng / 2) ** 2;
    return 2 * 6371 * Math.asin(Math.min(1, Math.sqrt(h)));
}

function localTime(timezone) {
    try {
        return new Intl.DateTimeFormat(lang, { timeZone: timezone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format();
    } catch {
        return null;
    }
}

const tag = document.querySelector('.tag');
const map = new AirportMap(document.querySelector('.map canvas'));
map.load('/points.json').catch(() => { /* без карты поиск всё равно работает */ });

/** Часть холста, не закрытая списком подсказок или биркой. */
function freeArea(field) {
    if (window.innerWidth <= 760) return {};
    const left = map.canvas.getBoundingClientRect().left;
    if (field && !field.list.hidden) {
        const box = field.list.getBoundingClientRect();
        return field.id === 'from' ? { left: box.right - left + 24 } : { right: box.left - left - 24 };
    }
    return tag.hidden ? {} : { left: tag.getBoundingClientRect().right - left + 24 };
}

function renderRoute() {
    const [a, b] = [from.airport, to.airport];
    tag.hidden = !a || !b;

    if (a && b) {
        const put = (name, id, text) => { tag.querySelector(`[data-${name}="${id}"]`).textContent = text; };
        for (const [id, airport] of [['from', a], ['to', b]]) {
            put('code', id, airport.code);
            put('city', id, airport.city ?? '');
            put('time', id, localTime(airport.timezone) ?? '');
        }
        tag.querySelector('.tag-distance').textContent = a.location && b.location
            ? `${new Intl.NumberFormat(lang === 'en' ? 'en' : 'ru').format(Math.round(distanceKm(a.location, b.location)))} ${t('km')}`
            : '';
    }

    map.showSelection([a, b].filter(Boolean), () => freeArea());
}

// ---------- Страница ----------

const [from, to] = [...document.querySelectorAll('.field')].map((root) => new AirportField(root, renderRoute));
from.onChosen = () => { if (!to.airport) to.input.focus(); };

document.querySelector('.form').addEventListener('submit', (event) => event.preventDefault());

document.querySelector('.swap').addEventListener('click', () => {
    const [a, b] = [from, to].map((field) => ({ airport: field.airport, text: field.input.value }));
    for (const [field, other] of [[from, b], [to, a]]) {
        field.close();
        field.input.value = other.text;
        field.set(other.airport);
    }
});

document.querySelectorAll('[data-example]').forEach((button) => button.addEventListener('click', () => {
    const field = from.airport && !to.airport ? to : from;
    field.set(null);
    field.input.value = button.dataset.example;
    field.input.focus();
    field.load();
}));

document.querySelectorAll('[data-lang]').forEach((button) => button.addEventListener('click', async () => {
    lang = button.dataset.lang;
    document.documentElement.lang = lang;
    document.querySelectorAll('[data-lang]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
    document.querySelectorAll('[data-t]').forEach((node) => { node.textContent = t(node.dataset.t); });
    document.title = t('title');
    document.querySelector('.swap').setAttribute('aria-label', t('swap'));
    document.querySelector('.theme').setAttribute('aria-label', t('theme'));
    for (const field of [from, to]) field.list.setAttribute('aria-label', t(field.id));
    renderRoute();

    const requested = lang;
    await Promise.all([from, to].map(async (field) => {
        const airport = field.airport;
        if (!airport) return;
        try {
            const { data } = await getJson(`/${encodeURIComponent(airport.code)}?lang=${requested}`);
            if (lang === requested && field.airport === airport) field.set(data);
        } catch { /* останется название на прежнем языке */ }
    }));
}));

function applyTheme(theme) {
    document.documentElement.dataset.theme = theme;
    document.querySelector('meta[name="theme-color"]').content = getComputedStyle(document.documentElement).getPropertyValue('--page').trim();
    map.readColors();
}

applyTheme(document.documentElement.dataset.theme || 'dark');

document.querySelector('.theme').addEventListener('click', () => {
    const theme = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
    try { localStorage.setItem('theme', theme); } catch { /* выбор не запомнится */ }
    applyTheme(theme);
});
