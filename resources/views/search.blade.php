<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b0d14">
    <title>Поиск аэропортов</title>
    <script>
        // До отрисовки, чтобы страница не мигнула чужой темой.
        try { document.documentElement.dataset.theme = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark'); } catch { /* останется тёмная */ }
    </script>
    <link rel="stylesheet" href="/search.css?v=7">
    <link rel="preload" href="/points.json" as="fetch" crossorigin>
    <script src="/map.js?v=7" defer></script>
    <script src="/search.js?v=7" defer></script>
</head>
<body>
<main class="page">
    <header class="top">
        <h1 data-t="title">Поиск аэропортов</h1>
        <div class="langs" role="group" aria-label="Язык / Language">
            <button type="button" data-lang="ru" aria-pressed="true">Рус</button>
            <button type="button" data-lang="kk" aria-pressed="false" lang="kk">Қаз</button>
            <button type="button" data-lang="en" aria-pressed="false" lang="en">Eng</button>
        </div>
        <button class="theme" type="button" aria-label="Сменить тему">
            <svg class="moon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5Z"/></svg>
            <svg class="sun" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
        </button>
    </header>

    <form class="form" autocomplete="off">
        @foreach (['from' => 'Откуда', 'to' => 'Куда'] as $id => $label)
            <div class="field" data-field="{{ $id }}">
                <label for="{{ $id }}" data-t="{{ $id }}">{{ $label }}</label>
                <input id="{{ $id }}" type="text" maxlength="100" role="combobox" spellcheck="false" autocapitalize="off"
                       aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}-list">
                <span class="badge" aria-hidden="true"></span>
                <ul id="{{ $id }}-list" role="listbox" aria-label="{{ $label }}" hidden></ul>
                <p class="message" role="status" hidden></p>
            </div>
            @if ($id === 'from')
                <button class="swap" type="button" aria-label="Поменять местами">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4 3 8l4 4M3 8h14M17 20l4-4-4-4M21 16H7"/></svg>
                </button>
            @endif
        @endforeach
    </form>

    <p class="examples">
        <span data-t="try">Например</span>
        @foreach (['мос', 'svo', 'москва шер', 'Zürich', 'Мәскеу', 'йорк'] as $example)
            <button type="button" data-example="{{ $example }}">{{ $example }}</button>
        @endforeach
    </p>

    <div class="map">
        <canvas aria-hidden="true"></canvas>
        <section class="tag" aria-live="polite" hidden>
            <div class="tag-line"><span class="tag-code" data-code="from"></span><span class="tag-city" data-city="from"></span><span class="tag-time" data-time="from"></span></div>
            <strong class="tag-code tag-main" data-code="to"></strong>
            <div class="tag-line"><span class="tag-city" data-city="to"></span><span class="tag-time" data-time="to"></span></div>
            <p class="tag-distance"></p>
        </section>
    </div>
</main>
</body>
</html>
