<?php

namespace Tests\Feature;

use App\Services\FifoLedger;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class FifoLedgerTest extends TestCase
{
    use RefreshDatabase;

    private FifoLedger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ledger = app(FifoLedger::class);
    }

    public function test_fifo_cost_of_seed_sales_and_stock(): void
    {
        $sales = DB::table('sale_financials')->orderBy('sale_id')->get();

        $this->assertSame([180000, 100000, 120000], $sales->pluck('cost')->map(fn ($v): int => (int) $v)->all());
        $this->assertSame([65000, 20000, 76000], $sales->pluck('profit')->map(fn ($v): int => (int) $v)->all());

        $lots = DB::table('sale_allocations')->where('sale_id', 1)->orderBy('receipt_id')->get();
        $this->assertSame([[80000, 1], [100000, 1]], $lots->map(fn ($lot): array => [(int) $lot->unit_cost, (int) $lot->qty])->all());

        $report = $this->ledger->report();
        $this->assertSame(280000, $report['stock']['total_value']);
        $this->assertSame(4, $report['stock']['total_qty']);
    }

    public function test_backdated_receipt_recalculates_fifo_and_stock(): void
    {
        $productA = (int) DB::table('products')->where('name', 'Товар А')->value('id');
        $this->ledger->addReceipt('2026-12-02', $productA, 1, 90000);

        $sales = DB::table('sale_financials')->orderBy('sale_id')->get();
        $this->assertSame([170000, 100000, 120000], $sales->pluck('cost')->map(fn ($v): int => (int) $v)->all());

        $report = $this->ledger->report();
        $this->assertSame(171000, $report['kpi']['profit']);
        $this->assertSame(380000, $report['kpi']['stock_value']);
        $this->assertSame(5, $report['kpi']['stock_qty']);
    }

    public function test_sale_added_after_backdated_receipt_recalculates_profit(): void
    {
        $productA = (int) DB::table('products')->where('name', 'Товар А')->value('id');
        $this->ledger->addReceipt('2026-12-02', $productA, 1, 90000);
        $this->ledger->addSale('2026-12-08', $productA, 'WB', 1, 125050, 10000);

        $report = $this->ledger->report();
        $this->assertSame(186050, $report['kpi']['profit']);
        $this->assertSame(280000, $report['kpi']['stock_value']);
        $this->assertSame('2026-12-08', $report['period']['until']);

        $lastSale = $report['sales'][count($report['sales']) - 1];
        $this->assertSame(100000, $lastSale['cost']);
        $this->assertSame(15050, $lastSale['profit']);
    }

    public function test_deficit_sale_is_rejected_without_partial_changes(): void
    {
        $productA = (int) DB::table('products')->where('name', 'Товар А')->value('id');
        $before = DB::table('sales')->count();

        try {
            $this->ledger->addSale('2026-12-08', $productA, 'WB', 2, 150000);
            $this->fail('Ожидалась ошибка дефицита.');
        } catch (DomainException $e) {
            $this->assertSame('Недостаточно товара для продажи №4 от 08.12.2026: не хватает 1 шт.', $e->getMessage());
        }

        $this->assertSame($before, DB::table('sales')->count());
        $this->assertSame(161000, $this->ledger->report()['kpi']['profit']);
    }

    public function test_sale_is_rejected_when_product_is_not_listed_on_marketplace(): void
    {
        $productId = (int) DB::table('products')->insertGetId(['name' => 'Товар В']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Товар не представлен на площадке Ozon.');
        $this->ledger->addSale('2026-12-08', $productId, 'Ozon', 1, 100000);
    }

    public function test_period_validation_rejects_wrong_dates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->ledger->report('2026-12-07', '2026-12-06');
    }

    public function test_receipt_and_sale_on_same_day_use_receipt_first(): void
    {
        $productId = (int) DB::table('products')->insertGetId(['name' => 'Товар В']);
        DB::table('listings')->insert(['product_id' => $productId, 'marketplace' => 'Ozon', 'external_sku' => 'OZ-C-001']);

        $this->ledger->addReceipt('2026-12-10', $productId, 1, 70000);
        $saleId = $this->ledger->addSale('2026-12-10', $productId, 'Ozon', 1, 100000);

        $sale = collect($this->ledger->report('2026-12-10', '2026-12-10')['sales'])->firstWhere('id', $saleId);
        $this->assertSame(70000, $sale['cost']);
        $this->assertSame(30000, $sale['profit']);
    }

    public function test_backdated_sale_that_creates_deficit_is_rejected(): void
    {
        $productA = (int) DB::table('products')->where('name', 'Товар А')->value('id');
        $before = DB::table('sales')->count();

        try {
            $this->ledger->addSale('2026-12-04', $productA, 'WB', 2, 150000);
            $this->fail('Ожидалась ошибка дефицита.');
        } catch (DomainException $e) {
            $this->assertSame('Недостаточно товара для продажи №2 от 06.12.2026: не хватает 1 шт.', $e->getMessage());
        }

        $this->assertSame($before, DB::table('sales')->count());
        $this->assertSame(161000, $this->ledger->report()['kpi']['profit']);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed();

        $this->assertSame(2, DB::table('products')->count());
        $this->assertSame(3, DB::table('receipts')->count());
        $this->assertSame(3, DB::table('sales')->count());
        $this->assertSame(161000, $this->ledger->report()['kpi']['profit']);
    }

    public function test_seeder_fills_missing_journal_when_products_exist(): void
    {
        DB::table('expenses')->delete();
        DB::table('sale_allocations')->delete();
        DB::table('sales')->delete();
        DB::table('receipts')->delete();
        DB::table('listings')->delete();
        DB::table('products')->where('name', 'Товар Б')->delete();

        $this->seed();

        $this->assertSame(2, DB::table('products')->count());
        $this->assertSame(4, DB::table('listings')->count());
        $this->assertSame(3, DB::table('receipts')->count());
        $this->assertSame(3, DB::table('sales')->count());
        $this->assertSame(161000, $this->ledger->report()['kpi']['profit']);
    }
}
