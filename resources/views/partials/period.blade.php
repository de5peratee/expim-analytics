@use('App\Support\Format')
@php
    $periodFrom = $report['period']['from'];
    $periodUntil = $report['period']['until'];
@endphp
<details class="period" data-period>
    <summary class="btn btn--secondary period__summary" aria-label="Выбрать период">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
        <span>{{ Format::day($periodFrom) }} - {{ Format::day($periodUntil) }}</span>
        <svg class="period__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </summary>
    <form class="period__panel" method="GET" action="{{ url()->current() }}">
        <div class="period__fields">
            <label class="field">
                <span>Начало</span>
                <input type="date" name="from" value="{{ $periodFrom }}" required>
            </label>
            <label class="field">
                <span>Конец</span>
                <input type="date" name="until" value="{{ $periodUntil }}" required>
            </label>
        </div>
        <div class="period__actions">
            <a class="btn btn--ghost" href="{{ url()->current() }}">Весь период</a>
            <button class="btn btn--primary" type="submit">Применить</button>
        </div>
    </form>
</details>
