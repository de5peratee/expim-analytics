@use('App\Support\Format')
@php
    $isProducts = $type === 'products';
@endphp
<div class="table-wrap" data-table="{{ $type }}" @if ($hidden) hidden @endif>
    <table class="table">
        <thead>
        <tr>
            <th>{{ $isProducts ? 'Товар' : 'Площадка' }}</th>
            <th class="num">Продано, шт.</th>
            <th class="num">Выручка</th>
            <th class="num">Себестоимость</th>
            <th class="num">Расходы</th>
            <th class="num">Прибыль</th>
            <th class="num">Маржа</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($rows as $row)
            <tr class="is-clickable" tabindex="0"
                data-detail="{{ $isProducts ? 'product-'.$row['product_id'] : 'market-'.$row['marketplace'] }}">
                <td>{{ $isProducts ? $row['product'] : $row['marketplace'] }}</td>
                <td class="num">{{ $row['qty'] }}</td>
                <td class="num">{{ Format::money($row['revenue']) }}</td>
                <td class="num">{{ Format::money($row['cost']) }}</td>
                <td class="num">{{ Format::money($row['expenses']) }}</td>
                <td class="num {{ $row['profit'] < 0 ? 'is-negative' : 'is-accent' }}">{{ Format::money($row['profit']) }}</td>
                <td class="num">{{ Format::margin($row['margin']) }}</td>
            </tr>
        @endforeach
        @if (count($rows) === 0)
            <tr><td colspan="7" class="empty">За выбранный период продаж нет.</td></tr>
        @endif
        </tbody>
        <tfoot>
        <tr>
            <td>Итого</td>
            <td class="num">{{ $totals['qty'] }}</td>
            <td class="num">{{ Format::money($totals['revenue']) }}</td>
            <td class="num">{{ Format::money($totals['cost']) }}</td>
            <td class="num">{{ Format::money($totals['expenses']) }}</td>
            <td class="num {{ $totals['profit'] < 0 ? 'is-negative' : 'is-accent' }}">{{ Format::money($totals['profit']) }}</td>
            <td class="num">{{ Format::margin($totals['margin']) }}</td>
        </tr>
        </tfoot>
    </table>
</div>
