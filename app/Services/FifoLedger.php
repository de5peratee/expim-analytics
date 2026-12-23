<?php

namespace App\Services;

use App\Support\Format;
use Closure;
use DateTimeImmutable;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Журнал операций и FIFO-себестоимость.
 *
 * Факты (receipts, sales, expenses) - источник правды. Таблица sale_allocations
 * производная: при каждой записи она пересчитывается заново из журнала в той же
 * транзакции. Деньги везде в целых копейках.
 */
class FifoLedger
{
    public const MARKETS = ['Ozon', 'WB'];

    public const EXPENSE_LABELS = [
        'commission' => 'Комиссия',
        'logistics' => 'Логистика',
        'ads' => 'Реклама',
    ];

    private const EXTRA_EXPENSE_LABELS = [
        'storage' => 'Хранение',
        'acquiring' => 'Эквайринг',
        'penalty' => 'Штрафы',
    ];

    public function addReceipt(string $day, int $productId, int $qty, int $unitCost): int
    {
        $this->assertDay($day);
        $this->assertPositive($qty, 'Количество');
        $this->assertPositive($unitCost, 'Цена закупки');

        return $this->writeTransaction(function () use ($day, $productId, $qty, $unitCost): int {
            if (! DB::table('products')->where('id', $productId)->exists()) {
                throw new DomainException('Товар не найден.');
            }

            $id = DB::table('receipts')->insertGetId([
                'day' => $day,
                'product_id' => $productId,
                'qty' => $qty,
                'unit_cost' => $unitCost,
            ]);

            $this->rebuildAllocations();

            return (int) $id;
        });
    }

    public function addSale(
        string $day,
        int $productId,
        string $marketplace,
        int $qty,
        int $unitPrice,
        int $commission = 0,
        int $logistics = 0,
        int $ads = 0,
    ): int {
        $this->assertDay($day);
        $this->assertPositive($qty, 'Количество');
        $this->assertPositive($unitPrice, 'Цена продажи');
        foreach (['commission' => $commission, 'logistics' => $logistics, 'ads' => $ads] as $label => $amount) {
            if ($amount < 0) {
                throw new InvalidArgumentException('Расход не может быть отрицательным.');
            }
        }
        if (trim($marketplace) === '') {
            throw new InvalidArgumentException('Площадка не указана.');
        }

        return $this->writeTransaction(function () use ($day, $productId, $marketplace, $qty, $unitPrice, $commission, $logistics, $ads): int {
            $listed = DB::table('listings')
                ->where('product_id', $productId)
                ->where('marketplace', $marketplace)
                ->exists();
            if (! $listed) {
                throw new DomainException("Товар не представлен на площадке {$marketplace}.");
            }

            $id = DB::table('sales')->insertGetId([
                'day' => $day,
                'product_id' => $productId,
                'marketplace' => $marketplace,
                'qty' => $qty,
                'unit_price' => $unitPrice,
            ]);

            foreach (['commission' => $commission, 'logistics' => $logistics, 'ads' => $ads] as $type => $amount) {
                if ($amount > 0) {
                    DB::table('expenses')->insert(['sale_id' => $id, 'type' => $type, 'amount' => $amount]);
                }
            }

            $this->rebuildAllocations();

            return (int) $id;
        });
    }

    /** Пересчитать FIFO-распределения по всему журналу. */
    public function recalculate(): void
    {
        $this->writeTransaction(function (): void {
            $this->rebuildAllocations();
        });
    }

    /**
     * Отчёт за период [from; until] включительно. Если даты не переданы, берётся весь период данных.
     * Остатки считаются на конец until.
     */
    public function report(?string $from = null, ?string $until = null): array
    {
        $bounds = DB::selectOne(
            'SELECT MIN(day) AS min_day, MAX(day) AS max_day
             FROM (SELECT day FROM receipts UNION ALL SELECT day FROM sales) AS days'
        );
        $minDay = $bounds->min_day ?? null;
        $maxDay = $bounds->max_day ?? null;

        if ($from !== null && $from !== '') {
            $this->assertDay($from);
        } else {
            $from = null;
        }
        if ($until !== null && $until !== '') {
            $this->assertDay($until);
        } else {
            $until = null;
        }

        $firstDay = $minDay ?? date('Y-m-d');
        $lastDay = $maxDay ?? date('Y-m-d');
        $from ??= ($until !== null && $until < $firstDay) ? $until : $firstDay;
        $until ??= $from > $lastDay ? $from : $lastDay;
        if ($from > $until) {
            throw new InvalidArgumentException('Начало периода позже окончания.');
        }

        $sales = $this->salesWithLots($from, $until);

        $expenseLabels = self::EXPENSE_LABELS;
        $expenseByType = array_fill_keys(array_keys(self::EXPENSE_LABELS), 0);
        foreach (DB::select(
            'SELECT e.type, SUM(e.amount) AS amount
             FROM expenses e JOIN sales s ON s.id = e.sale_id
             WHERE s.day BETWEEN ? AND ?
             GROUP BY e.type
             ORDER BY e.type',
            [$from, $until]
        ) as $row) {
            $type = (string) $row->type;
            if (! array_key_exists($type, $expenseLabels)) {
                $expenseLabels[$type] = self::EXTRA_EXPENSE_LABELS[$type] ?? 'Прочее: '.$type;
            }
            $expenseByType[$type] = (int) $row->amount;
        }

        $markets = self::MARKETS;
        foreach ($sales as $sale) {
            if (! in_array($sale['marketplace'], $markets, true)) {
                $markets[] = $sale['marketplace'];
            }
        }
        $expenseByMarket = array_fill_keys($markets, 0);
        foreach (DB::select(
            'SELECT s.marketplace, SUM(e.amount) AS amount
             FROM expenses e JOIN sales s ON s.id = e.sale_id
             WHERE s.day BETWEEN ? AND ?
             GROUP BY s.marketplace',
            [$from, $until]
        ) as $row) {
            if (array_key_exists($row->marketplace, $expenseByMarket)) {
                $expenseByMarket[$row->marketplace] = (int) $row->amount;
            }
        }

        $totals = $this->emptySum();
        $byProduct = [];
        foreach (DB::table('products')->orderBy('id')->get(['id', 'name']) as $product) {
            $byProduct[(int) $product->id] = ['product_id' => (int) $product->id, 'product' => $product->name] + $this->emptySum();
        }
        $byMarket = [];
        foreach ($markets as $market) {
            $byMarket[$market] = ['marketplace' => $market] + $this->emptySum();
        }
        foreach ($sales as $sale) {
            $totals = $this->accumulate($totals, $sale);
            $byProduct[$sale['product_id']] = $this->accumulate($byProduct[$sale['product_id']], $sale);
            $byMarket[$sale['marketplace']] = $this->accumulate($byMarket[$sale['marketplace']], $sale);
        }
        $totals = $this->withMargins($totals);
        $byProduct = array_values(array_map(fn (array $row): array => $this->withMargins($row), array_filter($byProduct, fn (array $row): bool => $row['qty'] > 0)));
        $byMarket = array_values(array_map(fn (array $row): array => $this->withMargins($row), array_filter($byMarket, fn (array $row): bool => $row['qty'] > 0)));

        $stockRows = DB::select(File::get(database_path('sql/stock.sql')), [$until, $until]);
        $stock = ['products' => [], 'total_qty' => 0, 'total_value' => 0];
        $remainingByReceipt = [];
        foreach ($stockRows as $row) {
            $productId = (int) $row->product_id;
            $qty = (int) $row->remaining_qty;
            $value = (int) $row->remaining_value;
            $stock['products'][$productId] ??= ['product_id' => $productId, 'product' => $row->product, 'qty' => 0, 'value' => 0, 'lots' => []];
            $stock['products'][$productId]['qty'] += $qty;
            $stock['products'][$productId]['value'] += $value;
            $stock['products'][$productId]['lots'][] = [
                'receipt_id' => (int) $row->receipt_id,
                'receipt_day' => $row->receipt_day,
                'qty' => $qty,
                'unit_cost' => (int) $row->unit_cost,
                'value' => $value,
            ];
            $remainingByReceipt[(int) $row->receipt_id] = $qty;
            $stock['total_qty'] += $qty;
            $stock['total_value'] += $value;
        }
        $stock['products'] = array_values($stock['products']);

        $receipts = [];
        foreach (DB::select(
            'SELECT r.id, r.day, r.product_id, p.name AS product, r.qty, r.unit_cost, r.qty * r.unit_cost AS value
             FROM receipts r JOIN products p ON p.id = r.product_id
             WHERE r.day BETWEEN ? AND ?
             ORDER BY r.day, r.id',
            [$from, $until]
        ) as $row) {
            $receipts[] = [
                'id' => (int) $row->id,
                'day' => $row->day,
                'product_id' => (int) $row->product_id,
                'product' => $row->product,
                'qty' => (int) $row->qty,
                'unit_cost' => (int) $row->unit_cost,
                'value' => (int) $row->value,
                'remaining' => $remainingByReceipt[(int) $row->id] ?? 0,
            ];
        }

        $recon = DB::selectOne(
            'SELECT
                (SELECT COALESCE(SUM(qty * unit_cost), 0) FROM receipts WHERE day <= ?) AS received,
                (SELECT COALESCE(SUM(a.qty * a.unit_cost), 0)
                 FROM sale_allocations a JOIN sales s ON s.id = a.sale_id
                 WHERE s.day <= ?) AS written_off',
            [$until, $until]
        );

        return [
            'bounds' => ['min' => $minDay, 'max' => $maxDay],
            'period' => ['from' => $from, 'until' => $until],
            'kpi' => [
                'revenue' => $totals['revenue'],
                'cost' => $totals['cost'],
                'expenses' => $totals['expenses'],
                'profit' => $totals['profit'],
                'margin' => $totals['margin'],
                'gross' => $totals['gross'],
                'gross_margin' => $totals['gross_margin'],
                'qty' => $totals['qty'],
                'stock_value' => $stock['total_value'],
                'stock_qty' => $stock['total_qty'],
            ],
            'totals' => $totals,
            'expense_breakdown' => array_map(
                fn (string $type): array => ['type' => $type, 'label' => $expenseLabels[$type], 'amount' => $expenseByType[$type]],
                array_keys($expenseByType)
            ),
            'expense_by_market' => array_map(
                fn (string $market): array => ['marketplace' => $market, 'amount' => $expenseByMarket[$market]],
                $markets
            ),
            'waterfall' => self::waterfall($totals['revenue'], $totals['cost'], $totals['profit'], $expenseByType, $expenseLabels),
            'by_product' => $byProduct,
            'by_market' => $byMarket,
            'sales' => $sales,
            'receipts' => $receipts,
            'stock' => $stock,
            'reconciliation' => [
                'received' => (int) $recon->received,
                'written_off' => (int) $recon->written_off,
                'stock_value' => $stock['total_value'],
            ],
        ];
    }

    /**
     * FIFO-распределения из журнала. События товара идут по датам; в один день
     * сначала все поступления, затем продажи; внутри вида по номеру записи.
     * Продажа списывает самые ранние партии; при нехватке исключение и откат транзакции.
     */
    private function rebuildAllocations(): void
    {
        DB::table('sale_allocations')->delete();

        $receipts = DB::table('receipts')->orderBy('id')->get(['id', 'product_id', 'day', 'qty', 'unit_cost'])
            ->map(fn ($r): array => ['id' => (int) $r->id, 'product_id' => (int) $r->product_id, 'day' => $r->day, 'qty' => (int) $r->qty, 'unit_cost' => (int) $r->unit_cost]);
        $sales = DB::table('sales')->orderBy('id')->get(['id', 'product_id', 'day', 'qty'])
            ->map(fn ($s): array => ['id' => (int) $s->id, 'product_id' => (int) $s->product_id, 'day' => $s->day, 'qty' => (int) $s->qty]);

        $productIds = $receipts->pluck('product_id')->merge($sales->pluck('product_id'))->unique()->sort()->values();

        foreach ($productIds as $productId) {
            $events = [];
            foreach ($receipts as $receipt) {
                if ($receipt['product_id'] === $productId) {
                    $events[] = ['day' => $receipt['day'], 'phase' => 0, 'id' => $receipt['id'], 'receipt' => $receipt];
                }
            }
            foreach ($sales as $sale) {
                if ($sale['product_id'] === $productId) {
                    $events[] = ['day' => $sale['day'], 'phase' => 1, 'id' => $sale['id'], 'sale' => $sale];
                }
            }
            usort($events, fn (array $a, array $b): int => [$a['day'], $a['phase'], $a['id']] <=> [$b['day'], $b['phase'], $b['id']]);

            $lots = [];
            $head = 0;
            foreach ($events as $event) {
                if (isset($event['receipt'])) {
                    $lots[] = [
                        'id' => $event['receipt']['id'],
                        'remaining' => $event['receipt']['qty'],
                        'unit_cost' => $event['receipt']['unit_cost'],
                    ];

                    continue;
                }

                $sale = $event['sale'];
                $need = $sale['qty'];
                while ($need > 0) {
                    while (isset($lots[$head]) && $lots[$head]['remaining'] === 0) {
                        $head++;
                    }
                    if (! isset($lots[$head])) {
                        throw new DomainException(sprintf(
                            'Недостаточно товара для продажи №%d от %s: не хватает %d шт.',
                            $sale['id'],
                            Format::day($sale['day']),
                            $need,
                        ));
                    }

                    $take = min($need, $lots[$head]['remaining']);
                    DB::table('sale_allocations')->insert([
                        'sale_id' => $sale['id'],
                        'receipt_id' => $lots[$head]['id'],
                        'qty' => $take,
                        'unit_cost' => $lots[$head]['unit_cost'],
                    ]);
                    $lots[$head]['remaining'] -= $take;
                    $need -= $take;
                }
            }
        }
    }

    private function salesWithLots(string $from, string $until): array
    {
        $sales = [];
        foreach (DB::select(
            'SELECT f.sale_id, f.day, f.product_id, p.name AS product, f.marketplace, f.qty, f.unit_price,
                    f.revenue, f.cost, f.expenses, f.profit
             FROM sale_financials f
             JOIN products p ON p.id = f.product_id
             WHERE f.day BETWEEN ? AND ?
             ORDER BY f.day, f.sale_id',
            [$from, $until]
        ) as $row) {
            $revenue = (int) $row->revenue;
            $profit = (int) $row->profit;
            $sales[(int) $row->sale_id] = [
                'id' => (int) $row->sale_id,
                'day' => $row->day,
                'product_id' => (int) $row->product_id,
                'product' => $row->product,
                'marketplace' => $row->marketplace,
                'qty' => (int) $row->qty,
                'unit_price' => (int) $row->unit_price,
                'revenue' => $revenue,
                'cost' => (int) $row->cost,
                'expenses' => (int) $row->expenses,
                'profit' => $profit,
                'margin' => $revenue > 0 ? round($profit / $revenue * 100, 2) : null,
                'lots' => [],
            ];
        }

        foreach (DB::select(
            'SELECT a.sale_id, a.qty, a.unit_cost, r.day AS receipt_day, r.id AS receipt_id
             FROM sale_allocations a
             JOIN receipts r ON r.id = a.receipt_id
             JOIN sales s ON s.id = a.sale_id
             WHERE s.day BETWEEN ? AND ?
             ORDER BY a.sale_id, r.day, r.id',
            [$from, $until]
        ) as $lot) {
            $saleId = (int) $lot->sale_id;
            if (isset($sales[$saleId])) {
                $sales[$saleId]['lots'][] = [
                    'receipt_id' => (int) $lot->receipt_id,
                    'receipt_day' => $lot->receipt_day,
                    'qty' => (int) $lot->qty,
                    'unit_cost' => (int) $lot->unit_cost,
                    'total' => (int) $lot->qty * (int) $lot->unit_cost,
                ];
            }
        }

        foreach ($sales as &$sale) {
            $sale['expense_items'] = [];
        }
        unset($sale);
        foreach (DB::select(
            'SELECT e.sale_id, e.type, e.amount
             FROM expenses e JOIN sales s ON s.id = e.sale_id
             WHERE s.day BETWEEN ? AND ?
             ORDER BY e.sale_id, e.id',
            [$from, $until]
        ) as $row) {
            $saleId = (int) $row->sale_id;
            if (isset($sales[$saleId])) {
                $sales[$saleId]['expense_items'][$row->type] = (int) $row->amount;
            }
        }

        return array_values($sales);
    }

    /** @return array{qty:int,revenue:int,cost:int,expenses:int,profit:int} */
    private function emptySum(): array
    {
        return ['qty' => 0, 'revenue' => 0, 'cost' => 0, 'expenses' => 0, 'profit' => 0];
    }

    private function accumulate(array $sum, array $sale): array
    {
        foreach (array_keys($this->emptySum()) as $key) {
            $sum[$key] += $sale[$key];
        }

        return $sum;
    }

    private function withMargins(array $sum): array
    {
        $sum['margin'] = self::margin($sum['profit'], $sum['revenue']);
        $sum['gross'] = $sum['revenue'] - $sum['cost'];
        $sum['gross_margin'] = self::margin($sum['gross'], $sum['revenue']);

        return $sum;
    }

    /** Шаги водопада «от выручки к прибыли» с координатами столбцов. */
    private static function waterfall(int $revenue, int $cost, int $profit, array $expenseByType, array $expenseLabels): array
    {
        $steps = [
            ['key' => 'revenue', 'label' => 'Выручка', 'amount' => $revenue, 'detail' => 'revenue', 'kind' => 'total'],
            ['key' => 'cost', 'label' => 'Себестоимость', 'amount' => $cost, 'detail' => 'cost', 'kind' => 'minus'],
        ];
        foreach ($expenseByType as $type => $amount) {
            $key = in_array($type, ['revenue', 'cost', 'profit'], true) ? 'expense:'.$type : $type;
            $steps[] = ['key' => $key, 'label' => $expenseLabels[$type], 'amount' => $amount, 'detail' => 'expenses', 'kind' => 'minus'];
        }
        $steps[] = ['key' => 'profit', 'label' => 'Прибыль', 'amount' => $profit, 'detail' => 'profit', 'kind' => 'result'];

        $min = min(0, $profit);
        $max = max(0, $revenue);
        $range = $max - $min;
        $running = 0;
        $out = [];
        foreach ($steps as $step) {
            if ($step['kind'] === 'total') {
                $bottom = 0;
                $height = $step['amount'];
                $running = $step['amount'];
                $signed = $step['amount'];
            } elseif ($step['kind'] === 'result') {
                $bottom = min(0, $step['amount']);
                $height = abs($step['amount']);
                $signed = $step['amount'];
            } else {
                $running -= $step['amount'];
                $bottom = $running;
                $height = $step['amount'];
                $signed = -$step['amount'];
            }

            $out[] = [
                'key' => $step['key'],
                'label' => $step['label'],
                'short' => match ($step['key']) {
                    'revenue' => 'Выруч.',
                    'cost' => 'Себест.',
                    'commission' => 'Комис.',
                    'logistics' => 'Логист.',
                    'ads' => 'Рекл.',
                    default => mb_substr($step['label'], 0, 7),
                },
                'detail' => $step['detail'],
                'kind' => $step['kind'],
                'value' => $signed,
                'from' => $bottom,
                'to' => $bottom + $height,
                'bottom_pct' => $range > 0 ? round(($bottom - $min) / $range * 100, 2) : 0,
                'height_pct' => $range > 0 ? round($height / $range * 100, 2) : 0,
            ];
        }

        return $out;
    }

    private static function margin(int $profit, int $revenue): ?float
    {
        return $revenue > 0 ? round($profit / $revenue * 100, 2) : null;
    }

    /** Транзакция записи с повторами и паузой при занятой базе SQLite. */
    private function writeTransaction(Closure $callback, int $attempts = 6): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction($callback);
            } catch (QueryException $e) {
                if ($attempt >= $attempts || ! $this->isLockError($e)) {
                    throw $e;
                }
                usleep(random_int(15_000, 45_000) * $attempt);
            }
        }
    }

    private function isLockError(QueryException $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'database is locked')
            || str_contains($message, 'database table is locked')
            || str_contains($message, 'database schema is locked');
    }

    private function assertDay(string $day): void
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if ($date === false || $date->format('Y-m-d') !== $day) {
            throw new InvalidArgumentException('Некорректная дата. Ожидается формат ГГГГ-ММ-ДД.');
        }
    }

    private function assertPositive(int $value, string $label): void
    {
        if ($value < 1) {
            throw new InvalidArgumentException("{$label}: ожидается целое число больше нуля.");
        }
    }
}
