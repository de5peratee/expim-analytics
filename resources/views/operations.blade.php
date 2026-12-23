@extends('layouts.app')

@use('App\Support\Format')

@section('title', 'EXPIM: Операции')

@section('content')
    @php
        $totals = $report['totals'];
        $receiptQty = array_sum(array_column($report['receipts'], 'qty'));
        $receiptValue = array_sum(array_column($report['receipts'], 'value'));
    @endphp

    <header class="page-head">
        <h1>Операции</h1>
        <div class="page-head__actions">
            @include('partials.period')
            <button type="button" class="btn btn--primary" data-open-add>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Добавить операцию
            </button>
        </div>
    </header>

    @include('partials.flash')

    <div class="stack">
        <section class="card" aria-labelledby="receipts-title">
            <div class="card__head">
                <h2 id="receipts-title">Поступления</h2>
            </div>
            @if (count($report['receipts']) === 0)
                <p class="empty">За выбранный период поступлений нет.</p>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>№</th>
                            <th>Дата</th>
                            <th>Товар</th>
                            <th class="num">Кол-во, шт.</th>
                            <th class="num">Цена за шт.</th>
                            <th class="num">Сумма</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($report['receipts'] as $receipt)
                            <tr class="is-clickable" tabindex="0" data-detail="receipt-{{ $receipt['id'] }}">
                                <td>{{ $receipt['id'] }}</td>
                                <td class="nowrap">{{ Format::day($receipt['day']) }}</td>
                                <td>{{ $receipt['product'] }}</td>
                                <td class="num">{{ $receipt['qty'] }}</td>
                                <td class="num">{{ Format::money($receipt['unit_cost']) }}</td>
                                <td class="num">{{ Format::money($receipt['value']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                        <tr>
                            <td colspan="3">Итого</td>
                            <td class="num">{{ $receiptQty }}</td>
                            <td></td>
                            <td class="num">{{ Format::money($receiptValue) }}</td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </section>

        <section class="card" aria-labelledby="sales-title">
            <div class="card__head">
                <h2 id="sales-title">Продажи</h2>
            </div>
            @if (count($report['sales']) === 0)
                <p class="empty">За выбранный период продаж нет.</p>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>№</th>
                            <th>Дата</th>
                            <th>Площадка</th>
                            <th>Товар</th>
                            <th class="num">Кол-во, шт.</th>
                            <th class="num">Выручка</th>
                            <th class="num">Себестоимость</th>
                            <th class="num">Расходы</th>
                            <th class="num">Прибыль</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($report['sales'] as $sale)
                            <tr class="is-clickable" tabindex="0" data-detail="sale-{{ $sale['id'] }}">
                                <td>{{ $sale['id'] }}</td>
                                <td class="nowrap">{{ Format::day($sale['day']) }}</td>
                                <td><span class="badge badge--{{ strtolower($sale['marketplace']) }}">{{ $sale['marketplace'] }}</span></td>
                                <td>{{ $sale['product'] }}</td>
                                <td class="num">{{ $sale['qty'] }}</td>
                                <td class="num">{{ Format::money($sale['revenue']) }}</td>
                                <td class="num">{{ Format::money($sale['cost']) }}</td>
                                <td class="num">{{ Format::money($sale['expenses']) }}</td>
                                <td class="num {{ $sale['profit'] < 0 ? 'is-negative' : 'is-accent' }}">{{ Format::money($sale['profit']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                        <tr>
                            <td colspan="4">Итого</td>
                            <td class="num">{{ $totals['qty'] }}</td>
                            <td class="num">{{ Format::money($totals['revenue']) }}</td>
                            <td class="num">{{ Format::money($totals['cost']) }}</td>
                            <td class="num">{{ Format::money($totals['expenses']) }}</td>
                            <td class="num {{ $totals['profit'] < 0 ? 'is-negative' : 'is-accent' }}">{{ Format::money($totals['profit']) }}</td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <script type="application/json" id="report-data">{!! json_encode($report, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endsection
