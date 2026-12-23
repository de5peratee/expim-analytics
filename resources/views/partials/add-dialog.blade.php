@php
    $openForm = (session('error') || $errors->any()) ? old('_form', 'receipt') : null;
    $currentPage = request()->routeIs('operations') ? 'operations' : 'overview';
    $hasPeriodQuery = request()->query('from') !== null || request()->query('until') !== null;
    $rawFrom = old('from', $hasPeriodQuery ? ($report['period']['from'] ?? '') : '');
    $rawUntil = old('until', $hasPeriodQuery ? ($report['period']['until'] ?? '') : '');
    $formFrom = is_string($rawFrom) ? $rawFrom : '';
    $formUntil = is_string($rawUntil) ? $rawUntil : '';
    $defaultDay = $report['period']['until'] ?? date('Y-m-d');
@endphp
<dialog class="dialog" id="add-dialog" aria-labelledby="add-title">
    <div class="dialog__head">
        <h2 id="add-title">Новая операция</h2>
        <button type="button" class="icon-btn" data-close-dialog aria-label="Закрыть">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>

    <div class="segmented" role="tablist" aria-label="Тип операции">
        <button type="button" class="segmented__btn" data-form-tab="receipt" role="tab">Поступление</button>
        <button type="button" class="segmented__btn" data-form-tab="sale" role="tab">Продажа</button>
    </div>

    <form method="POST" action="{{ route('receipts.store') }}" class="form" data-form="receipt" @if ($openForm === 'sale') hidden @endif>
        @csrf
        <input type="hidden" name="_form" value="receipt">
        <input type="hidden" name="page" value="{{ $currentPage }}">
        <input type="hidden" name="from" value="{{ $formFrom }}">
        <input type="hidden" name="until" value="{{ $formUntil }}">

        @if ($openForm === 'receipt')
            @include('partials.form-errors')
        @endif

        <label class="field">
            <span>Дата</span>
            <input type="date" name="day" value="{{ $openForm === 'receipt' ? old('day', $defaultDay) : $defaultDay }}" required>
        </label>
        <label class="field">
            <span>Товар</span>
            <select name="product_id" required>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected($openForm === 'receipt' && (string) old('product_id') === (string) $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="field">
            <span>Количество, шт.</span>
            <input type="number" name="qty" min="1" step="1" value="{{ $openForm === 'receipt' ? old('qty', 1) : 1 }}" required>
        </label>
        <label class="field">
            <span>Цена закупки за шт., ₽</span>
            <input type="number" name="unit_cost" min="0.01" step="0.01" inputmode="decimal"
                   value="{{ $openForm === 'receipt' ? old('unit_cost') : '' }}" placeholder="например, 900" required>
        </label>
        <div class="form__actions">
            <button type="button" class="btn btn--secondary" data-close-dialog>Отмена</button>
            <button type="submit" class="btn btn--primary">Добавить поступление</button>
        </div>
    </form>

    <form method="POST" action="{{ route('sales.store') }}" class="form" data-form="sale" @if ($openForm !== 'sale') hidden @endif>
        @csrf
        <input type="hidden" name="_form" value="sale">
        <input type="hidden" name="page" value="{{ $currentPage }}">
        <input type="hidden" name="from" value="{{ $formFrom }}">
        <input type="hidden" name="until" value="{{ $formUntil }}">

        @if ($openForm === 'sale')
            @include('partials.form-errors')
        @endif

        <label class="field">
            <span>Дата</span>
            <input type="date" name="day" value="{{ $openForm === 'sale' ? old('day', $defaultDay) : $defaultDay }}" required>
        </label>
        <label class="field">
            <span>Площадка</span>
            <select name="marketplace" required>
                @foreach ($markets as $market)
                    <option value="{{ $market }}" @selected($openForm === 'sale' && old('marketplace') === $market)>{{ $market }}</option>
                @endforeach
            </select>
        </label>
        <label class="field field--wide">
            <span>Товар</span>
            <select name="product_id" required>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected($openForm === 'sale' && (string) old('product_id') === (string) $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="field">
            <span>Количество, шт.</span>
            <input type="number" name="qty" min="1" step="1" value="{{ $openForm === 'sale' ? old('qty', 1) : 1 }}" required>
        </label>
        <label class="field">
            <span>Цена продажи за шт., ₽</span>
            <input type="number" name="unit_price" min="0.01" step="0.01" inputmode="decimal"
                   value="{{ $openForm === 'sale' ? old('unit_price') : '' }}" placeholder="например, 1500" required>
        </label>
        <label class="field">
            <span>Комиссия, ₽</span>
            <input type="number" name="commission" min="0" step="0.01" inputmode="decimal"
                   value="{{ $openForm === 'sale' ? old('commission', '0') : '0' }}">
        </label>
        <label class="field">
            <span>Логистика, ₽</span>
            <input type="number" name="logistics" min="0" step="0.01" inputmode="decimal"
                   value="{{ $openForm === 'sale' ? old('logistics', '0') : '0' }}">
        </label>
        <label class="field">
            <span>Реклама, ₽</span>
            <input type="number" name="ads" min="0" step="0.01" inputmode="decimal"
                   value="{{ $openForm === 'sale' ? old('ads', '0') : '0' }}">
        </label>
        <div class="form__actions">
            <button type="button" class="btn btn--secondary" data-close-dialog>Отмена</button>
            <button type="submit" class="btn btn--primary">Добавить продажу</button>
        </div>
    </form>
</dialog>
