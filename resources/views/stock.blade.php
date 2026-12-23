@extends('layouts.app')

@use('App\Support\Format')

@section('title', 'EXPIM: Остатки')

@section('content')
    @php
        $until = $report['period']['until'];
        $reconciliation = $report['reconciliation'];
    @endphp

    <header class="page-head">
        <h1>Остатки</h1>
        <form class="date-filter" method="GET" action="{{ route('stock') }}">
            <label class="date-filter__label" for="stock-until">На дату</label>
            <input type="date" id="stock-until" name="until" value="{{ $until }}" required>
            <button type="submit" class="btn btn--secondary">Показать</button>
        </form>
    </header>

    @include('partials.flash')

    <section class="card" aria-labelledby="stock-title">
        <div class="card__head">
            <h2 id="stock-title">На {{ Format::day($until) }}</h2>
        </div>
        @if (count($report['stock']['products']) === 0)
            <p class="empty">На {{ Format::day($until) }} остатков нет.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Товар</th>
                        <th class="num">Количество, шт.</th>
                        <th class="num">Стоимость</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($report['stock']['products'] as $product)
                        <tr class="is-clickable" tabindex="0" data-detail="stock-{{ $product['product_id'] }}">
                            <td>{{ $product['product'] }}</td>
                            <td class="num">{{ $product['qty'] }}</td>
                            <td class="num">{{ Format::money($product['value']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        <td>Итого</td>
                        <td class="num">{{ $report['stock']['total_qty'] }}</td>
                        <td class="num">{{ Format::money($report['stock']['total_value']) }}</td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        @endif
        <p class="recon">Поступило {{ Format::money($reconciliation['received']) }}, списано {{ Format::money($reconciliation['written_off']) }}, остаток {{ Format::money($reconciliation['stock_value']) }}</p>
    </section>

    <script type="application/json" id="report-data">{!! json_encode($report, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endsection
