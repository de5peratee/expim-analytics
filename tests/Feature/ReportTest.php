<?php

namespace Tests\Feature;

use App\Services\FifoLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_report_totals_and_slices_match_reference(): void
    {
        $report = app(FifoLedger::class)->report();

        $this->assertSame(['from' => '2026-12-01', 'until' => '2026-12-07'], $report['period']);
        $this->assertSame(690000, $report['kpi']['revenue']);
        $this->assertSame(400000, $report['kpi']['cost']);
        $this->assertSame(129000, $report['kpi']['expenses']);
        $this->assertSame(161000, $report['kpi']['profit']);
        $this->assertSame(290000, $report['kpi']['gross']);
        $this->assertEqualsWithDelta(23.33, $report['kpi']['margin'], 0.01);
        $this->assertSame(5, $report['kpi']['qty']);

        $this->assertSame(
            ['commission' => 69000, 'logistics' => 27000, 'ads' => 33000],
            array_column($report['expense_breakdown'], 'amount', 'type'),
        );
        $this->assertSame(
            [['Ozon', 99000], ['WB', 30000]],
            array_map(fn (array $row): array => [$row['marketplace'], $row['amount']], $report['expense_by_market']),
        );

        $products = collect($report['by_product'])->keyBy('product');
        $this->assertSame(450000, $products['Товар А']['revenue']);
        $this->assertSame(280000, $products['Товар А']['cost']);
        $this->assertSame(85000, $products['Товар А']['expenses']);
        $this->assertSame(85000, $products['Товар А']['profit']);
        $this->assertSame(76000, $products['Товар Б']['profit']);
        $this->assertEqualsWithDelta(18.89, $products['Товар А']['margin'], 0.01);
        $this->assertEqualsWithDelta(31.67, $products['Товар Б']['margin'], 0.01);

        $markets = collect($report['by_market'])->keyBy('marketplace');
        $this->assertSame(540000, $markets['Ozon']['revenue']);
        $this->assertSame(141000, $markets['Ozon']['profit']);
        $this->assertSame(150000, $markets['WB']['revenue']);
        $this->assertSame(20000, $markets['WB']['profit']);
    }

    public function test_waterfall_and_fifo_lots(): void
    {
        $report = app(FifoLedger::class)->report();

        $this->assertSame(
            ['revenue', 'cost', 'commission', 'logistics', 'ads', 'profit'],
            array_column($report['waterfall'], 'key'),
        );
        $this->assertSame(
            [690000, -400000, -69000, -27000, -33000, 161000],
            array_column($report['waterfall'], 'value'),
        );

        $sale = $report['sales'][0];
        $this->assertSame([
            ['receipt_day' => '2026-12-01', 'qty' => 1, 'unit_cost' => 80000, 'total' => 80000],
            ['receipt_day' => '2026-12-03', 'qty' => 1, 'unit_cost' => 100000, 'total' => 100000],
        ], array_map(fn (array $lot): array => [
            'receipt_day' => $lot['receipt_day'],
            'qty' => $lot['qty'],
            'unit_cost' => $lot['unit_cost'],
            'total' => $lot['total'],
        ], $sale['lots']));
        $this->assertSame(180000, $sale['cost']);
        $this->assertSame(55000, $sale['expenses']);
        $this->assertSame(65000, $sale['profit']);
        $this->assertSame(['commission' => 30000, 'logistics' => 10000, 'ads' => 15000], $sale['expense_items']);
    }

    public function test_period_filter_and_stock_as_of_until(): void
    {
        $report = app(FifoLedger::class)->report('2026-12-06', '2026-12-06');

        $this->assertSame(150000, $report['kpi']['revenue']);
        $this->assertSame(100000, $report['kpi']['cost']);
        $this->assertSame(30000, $report['kpi']['expenses']);
        $this->assertSame(20000, $report['kpi']['profit']);
        $this->assertEqualsWithDelta(13.33, $report['kpi']['margin'], 0.01);
        $this->assertSame(400000, $report['kpi']['stock_value']);
        $this->assertSame(6, $report['kpi']['stock_qty']);

        $this->assertCount(1, $report['sales']);
        $this->assertSame(100000, $report['sales'][0]['cost']);
        $this->assertSame(100000, $report['sales'][0]['lots'][0]['unit_cost']);

        $this->assertSame(680000, $report['reconciliation']['received']);
        $this->assertSame(280000, $report['reconciliation']['written_off']);
        $this->assertSame(400000, $report['reconciliation']['stock_value']);

        $stock = collect($report['stock']['products'])->keyBy('product');
        $this->assertSame(1, $stock['Товар А']['qty']);
        $this->assertSame(100000, $stock['Товар А']['value']);
        $this->assertSame(5, $stock['Товар Б']['qty']);
        $this->assertSame(300000, $stock['Товар Б']['value']);
    }

    public function test_single_sided_period_is_supported(): void
    {
        $ledger = app(FifoLedger::class);

        $this->assertSame(['from' => '2026-12-06', 'until' => '2026-12-07'], $ledger->report('2026-12-06')['period']);
        $this->assertSame(['from' => '2026-12-01', 'until' => '2026-12-06'], $ledger->report(null, '2026-12-06')['period']);

        $after = $ledger->report('2026-12-10');
        $this->assertSame(['from' => '2026-12-10', 'until' => '2026-12-10'], $after['period']);
        $this->assertSame(0, $after['kpi']['revenue']);
        $this->assertSame(280000, $after['kpi']['stock_value']);

        $before = $ledger->report(null, '2026-11-01');
        $this->assertSame(['from' => '2026-11-01', 'until' => '2026-11-01'], $before['period']);
        $this->assertSame(0, $before['kpi']['revenue']);
        $this->assertSame(0, $before['kpi']['stock_value']);
    }

    public function test_report_handles_extra_marketplace_and_expense_type(): void
    {
        $productA = (int) DB::table('products')->where('name', 'Товар А')->value('id');
        $saleId = DB::table('sales')->insertGetId([
            'day' => '2026-12-08',
            'product_id' => $productA,
            'marketplace' => 'Yandex',
            'qty' => 1,
            'unit_price' => 100000,
        ]);
        DB::table('expenses')->insert(['sale_id' => $saleId, 'type' => 'storage', 'amount' => 5000]);
        app(FifoLedger::class)->recalculate();

        $report = app(FifoLedger::class)->report();

        $this->assertSame(134000, $report['kpi']['expenses']);
        $this->assertSame(134000, array_sum(array_column($report['expense_breakdown'], 'amount')));
        $this->assertSame(134000, array_sum(array_column($report['expense_by_market'], 'amount')));
        $breakdown = collect($report['expense_breakdown'])->keyBy('type');
        $this->assertSame(5000, $breakdown['storage']['amount']);
        $markets = collect($report['by_market'])->keyBy('marketplace');
        $this->assertArrayHasKey('Yandex', $markets->all());
        $this->assertSame(156000, $report['kpi']['profit']);
        $this->assertSame(156000, array_sum(array_column($report['by_market'], 'profit')));
        $waterfall = collect($report['waterfall'])->keyBy('key');
        $this->assertSame(-5000, $waterfall['storage']['value']);
        $this->assertSame(156000, $waterfall['profit']['value']);
        $this->assertSame(
            156000,
            array_sum(array_column($report['waterfall'], 'value')) - $waterfall['profit']['value']
        );
    }

    public function test_negative_profit_and_zero_revenue_are_handled(): void
    {
        $productB = (int) DB::table('products')->where('name', 'Товар Б')->value('id');
        $ledger = app(FifoLedger::class);
        $ledger->addSale('2026-12-08', $productB, 'Ozon', 1, 50000, 10000);

        $loss = $ledger->report('2026-12-08', '2026-12-08');
        $this->assertSame(50000, $loss['kpi']['revenue']);
        $this->assertSame(60000, $loss['kpi']['cost']);
        $this->assertSame(10000, $loss['kpi']['expenses']);
        $this->assertSame(-20000, $loss['kpi']['profit']);
        $this->assertEqualsWithDelta(-40.0, $loss['kpi']['margin'], 0.01);
        $waterfall = collect($loss['waterfall'])->keyBy('key');
        $this->assertSame(-20000, $waterfall['profit']['value']);
        $this->assertSame(-20000, array_sum(array_column($loss['waterfall'], 'value')) - $waterfall['profit']['value']);

        $empty = $ledger->report('2026-12-10', '2026-12-11');
        $this->assertSame(0, $empty['kpi']['revenue']);
        $this->assertSame(0, $empty['kpi']['profit']);
        $this->assertNull($empty['kpi']['margin']);
    }

    public function test_expense_types_named_like_waterfall_keys_are_safe(): void
    {
        $saleId = (int) DB::table('sales')->where('day', '2026-12-05')->value('id');
        foreach (['cost', 'profit', 'revenue'] as $type) {
            DB::table('expenses')->insert(['sale_id' => $saleId, 'type' => $type, 'amount' => 1000]);
        }

        $report = app(FifoLedger::class)->report();
        $waterfall = collect($report['waterfall'])->keyBy('key');

        $this->assertSame(158000, $report['kpi']['profit']);
        foreach (['cost', 'profit', 'revenue'] as $type) {
            $this->assertSame(-1000, $waterfall['expense:'.$type]['value']);
            $this->assertSame('minus', $waterfall['expense:'.$type]['kind']);
        }
        $this->assertCount(1, collect($report['waterfall'])->where('key', 'profit'));
        $this->assertCount(1, collect($report['waterfall'])->where('key', 'cost'));
        $this->assertCount(1, collect($report['waterfall'])->where('key', 'revenue'));
        $this->assertSame(158000, $waterfall['profit']['value']);
        $this->assertSame(158000, array_sum(array_column($report['waterfall'], 'value')) - $waterfall['profit']['value']);
    }
}
