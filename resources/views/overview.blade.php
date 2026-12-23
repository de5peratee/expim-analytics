@extends('layouts.app')

@use('App\Support\Format')

@section('title', 'EXPIM: Обзор')

@section('content')
    @php
        $kpi = $report['kpi'];
        $totals = $report['totals'];
        $until = $report['period']['until'];
        $expenseShare = $kpi['revenue'] > 0
            ? Format::margin(round($kpi['expenses'] / $kpi['revenue'] * 100, 2)).' от выручки'
            : 'Выручки нет';
        $waterfallSummary = collect($report['waterfall'])
            ->map(fn (array $step): string => $step['label'].' '.Format::money($step['value']))
            ->implode(', ');
        $expenseSummary = 'Расходы '.Format::money($kpi['expenses']).': '.collect($report['expense_breakdown'])
            ->map(fn (array $row): string => mb_strtolower($row['label']).' '.Format::money($row['amount']))
            ->implode(', ');
    @endphp

    <header class="page-head">
        <h1>Обзор</h1>
        <div class="page-head__actions">
            @include('partials.period')
            <button type="button" class="btn btn--primary" data-open-add>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Добавить операцию
            </button>
        </div>
    </header>

    @include('partials.flash')

    <section class="kpis" aria-label="Ключевые показатели">
        <button type="button" class="kpi kpi--accent" data-detail="profit">
            <span class="kpi__label">Прибыль от продаж</span>
            <span class="kpi__value">{{ Format::money($kpi['profit']) }}</span>
            <span class="kpi__meta">Маржа {{ Format::margin($kpi['margin']) }}</span>
        </button>
        <button type="button" class="kpi" data-detail="revenue">
            <span class="kpi__label">Выручка</span>
            <span class="kpi__value">{{ Format::money($kpi['revenue']) }}</span>
            <span class="kpi__meta">{{ $kpi['qty'] }} шт.</span>
        </button>
        <button type="button" class="kpi" data-detail="expenses">
            <span class="kpi__label">Расходы</span>
            <span class="kpi__value">{{ Format::money($kpi['expenses']) }}</span>
            <span class="kpi__meta">{{ $expenseShare }}</span>
        </button>
        <button type="button" class="kpi" data-detail="stock">
            <span class="kpi__label">Остатки</span>
            <span class="kpi__value">{{ Format::money($kpi['stock_value']) }}</span>
            <span class="kpi__meta">{{ $kpi['stock_qty'] }} шт. на {{ Format::day($until) }}</span>
        </button>
    </section>

    <div class="grid-2">
        <section class="card" aria-labelledby="waterfall-title">
            <div class="card__head">
                <h2 id="waterfall-title">От выручки к прибыли</h2>
            </div>
            <div class="chart-box">
                <canvas id="waterfall-chart" role="img" aria-label="От выручки к прибыли: {{ $waterfallSummary }}"></canvas>
            </div>
        </section>

        <section class="card" aria-labelledby="expenses-title">
            <div class="card__head">
                <h2 id="expenses-title">Расходы</h2>
                <button type="button" class="btn btn--ghost btn--sm" data-detail="expenses">Подробнее</button>
            </div>
            <div class="expenses__chart">
                <div class="donut-box">
                    <canvas id="expenses-chart" role="img" aria-label="{{ $expenseSummary }}"></canvas>
                    <div class="donut-center" aria-hidden="true">
                        <strong>{{ Format::money($kpi['expenses']) }}</strong>
                        <span>расходы</span>
                    </div>
                </div>
                <ul class="legend">
                    @foreach ($report['expense_breakdown'] as $row)
                        <li>
                            <span class="legend__dot legend__dot--{{ $row['type'] }}"></span>
                            <span class="legend__label">{{ $row['label'] }}</span>
                            <span class="legend__value">{{ Format::money($row['amount']) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            <h3 class="expenses__subtitle">По площадкам</h3>
            <ul class="market-list">
                @foreach ($report['expense_by_market'] as $row)
                    <li>
                        <span class="market-list__label">{{ $row['marketplace'] }}</span>
                        <span class="market-track"><span class="market-fill" style="width: {{ $kpi['expenses'] > 0 ? round($row['amount'] / $kpi['expenses'] * 100) : 0 }}%"></span></span>
                        <span class="market-list__value">{{ Format::money($row['amount']) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <section class="card" aria-labelledby="results-title">
        <div class="card__head">
            <h2 id="results-title">Результаты продаж</h2>
            <div class="segmented" role="tablist" aria-label="Разрез отчёта">
                <button type="button" class="segmented__btn is-active" data-table-toggle="products" role="tab" aria-selected="true">По товарам</button>
                <button type="button" class="segmented__btn" data-table-toggle="markets" role="tab" aria-selected="false">По площадкам</button>
            </div>
        </div>
        @include('partials.results', ['type' => 'products', 'rows' => $report['by_product'], 'totals' => $totals, 'hidden' => false])
        @include('partials.results', ['type' => 'markets', 'rows' => $report['by_market'], 'totals' => $totals, 'hidden' => true])
    </section>

    <script type="application/json" id="report-data">{!! json_encode($report, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endsection
