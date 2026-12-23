<?php

namespace Tests\Feature;

use App\Services\FifoLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvariantsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_totals_reconcile_with_slices_waterfall_and_stock(): void
    {
        $ledger = app(FifoLedger::class);
        $report = $ledger->report();
        $totals = $report['totals'];

        foreach (['by_product', 'by_market'] as $slice) {
            foreach (['qty', 'revenue', 'cost', 'expenses', 'profit'] as $key) {
                $this->assertSame($totals[$key], array_sum(array_column($report[$slice], $key)), "{$slice}.{$key}");
            }
        }

        $this->assertSame($report['kpi']['expenses'], array_sum(array_column($report['expense_breakdown'], 'amount')));
        $this->assertSame($report['kpi']['expenses'], array_sum(array_column($report['expense_by_market'], 'amount')));

        $nonProfitSteps = array_filter($report['waterfall'], fn (array $step): bool => $step['key'] !== 'profit');
        $profitStep = collect($report['waterfall'])->firstWhere('key', 'profit');
        $this->assertSame($report['kpi']['profit'], array_sum(array_column($nonProfitSteps, 'value')));
        $this->assertSame($report['kpi']['profit'], $profitStep['value']);

        foreach ($report['sales'] as $sale) {
            $this->assertSame($sale['qty'], array_sum(array_column($sale['lots'], 'qty')));
            $this->assertSame($sale['cost'], array_sum(array_column($sale['lots'], 'total')));
            $this->assertSame($sale['expenses'], array_sum($sale['expense_items']));
        }

        foreach (['2026-12-01', '2026-12-02', '2026-12-05', '2026-12-06', '2026-12-07'] as $day) {
            $daily = $ledger->report($day, $day);
            $this->assertSame(
                $daily['reconciliation']['received'] - $daily['reconciliation']['written_off'],
                $daily['stock']['total_value'],
                "stock on {$day}"
            );
            $this->assertSame(array_sum(array_column($daily['stock']['products'], 'value')), $daily['stock']['total_value'], "products on {$day}");
            $this->assertSame(array_sum(array_column($daily['stock']['products'], 'qty')), $daily['stock']['total_qty'], "qty on {$day}");

            foreach ($daily['stock']['products'] as $product) {
                $this->assertGreaterThanOrEqual(0, $product['qty']);
                $this->assertSame($product['qty'], array_sum(array_column($product['lots'], 'qty')));
                $this->assertSame($product['value'], array_sum(array_column($product['lots'], 'value')));
            }
        }
    }
}
