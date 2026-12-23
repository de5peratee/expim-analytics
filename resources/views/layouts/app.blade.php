<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'EXPIM')</title>
    <link rel="icon" href="{{ asset('images/logo.svg') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @if (request()->routeIs('overview'))
        <script src="{{ asset('js/vendor/chart.umd.min.js') }}" defer></script>
    @endif
    <script src="{{ asset('js/app.js') }}" defer></script>
</head>
<body data-open-form="{{ (session('error') || $errors->any()) ? old('_form', 'receipt') : '' }}">
@php
    $periodQuery = $periodQuery ?? [];
    $stockQuery = $stockQuery ?? [];
@endphp
<div class="app">
    <aside class="sidebar" id="sidebar" aria-label="Навигация">
        <a class="brand" href="{{ route('overview', $periodQuery) }}">
            <img src="{{ asset('images/logo.svg') }}" alt="EXPIM" width="122" height="28">
        </a>
        <nav class="nav">
            <a href="{{ route('overview', $periodQuery) }}" @class(['nav__link', 'is-active' => request()->routeIs('overview')])>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20V11M10 20V5M16 20v-7M21 20H3"/></svg>
                Обзор
            </a>
            <a href="{{ route('operations', $periodQuery) }}" @class(['nav__link', 'is-active' => request()->routeIs('operations')])>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
                Операции
            </a>
            <a href="{{ route('stock', $stockQuery) }}" @class(['nav__link', 'is-active' => request()->routeIs('stock')])>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3zM4 7.5l8 4.5 8-4.5M12 12v9"/></svg>
                Остатки
            </a>
            <a href="{{ route('system') }}" @class(['nav__link', 'is-active' => request()->routeIs('system')])>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.01"/></svg>
                О системе
            </a>
        </nav>
    </aside>
    <div class="sidebar-backdrop" data-close-sidebar hidden></div>

    <div class="main">
        <header class="mobile-head">
            <button type="button" class="icon-btn" data-toggle-sidebar aria-controls="sidebar" aria-expanded="false" aria-label="Открыть меню">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <a class="brand" href="{{ route('overview', $periodQuery) }}">
                <img src="{{ asset('images/logo.svg') }}" alt="EXPIM" width="105" height="24">
            </a>
        </header>

        <main class="content">
            @yield('content')
        </main>
    </div>
</div>

<dialog class="modal" id="detail-modal" aria-labelledby="detail-title">
    <div class="modal__head">
        <h2 id="detail-title"></h2>
        <button type="button" class="icon-btn" data-close-detail aria-label="Закрыть">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="modal__body" id="detail-body"></div>
</dialog>

@if (request()->routeIs('overview') || request()->routeIs('operations'))
    @include('partials.add-dialog')
@endif
</body>
</html>
