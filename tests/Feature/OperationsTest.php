<?php

namespace Tests\Feature;

use App\Services\FifoLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_overview_shows_reference_figures(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        foreach (['Обзор', '1 610 ₽', '6 900 ₽', '1 290 ₽', '2 800 ₽', '23,3 %', 'Товар А', 'Товар Б', 'Ozon', 'WB'] as $text) {
            $response->assertSee($text);
        }
        $response->assertSee('waterfall-chart', false);
        $response->assertSee('expenses-chart', false);
    }

    public function test_operations_and_stock_pages(): void
    {
        $this->get('/operations')
            ->assertOk()
            ->assertSee('Поступления')
            ->assertSee('Продажи')
            ->assertSee('05.12.2026')
            ->assertSee('1 800 ₽')
            ->assertSee('Добавить операцию');

        $this->get('/stock')
            ->assertOk()
            ->assertSee('На 07.12.2026')
            ->assertSee('Товар А')
            ->assertSee('Товар Б')
            ->assertSee('2 800 ₽')
            ->assertDontSee('Добавить операцию');
    }

    public function test_period_filter_and_system_page(): void
    {
        $this->get('/?from=2026-12-06&until=2026-12-06')
            ->assertOk()
            ->assertSee('200 ₽')
            ->assertSee('4 000 ₽')
            ->assertSee('06.12.2026 - 06.12.2026');

        $this->get('/operations?from=2026-12-06&until=2026-12-06')
            ->assertOk()
            ->assertSee('06.12.2026 - 06.12.2026')
            ->assertSee('1 000 ₽')
            ->assertDontSee('05.12.2026');

        $this->get('/stock?until=2026-12-06')
            ->assertOk()
            ->assertSee('На 06.12.2026')
            ->assertSee('4 000 ₽');

        $this->get('/system')
            ->assertOk()
            ->assertSee('EXPIM: архитектура и развитие')
            ->assertSee('Скачать docx');
    }

    public function test_system_docx_can_be_downloaded(): void
    {
        $response = $this->get(route('system.docx'));

        $response->assertOk();
        $response->assertDownload('EXPIM-arxitektura-i-razvitie.docx');
        $this->assertStringContainsString("filename*=utf-8''", strtolower((string) $response->headers->get('content-disposition')));
    }

    public function test_receipt_and_sale_are_added_and_recalculated(): void
    {
        $productA = (int) DB::table('products')->where('name', 'Товар А')->value('id');

        $this->post('/operations/receipts', [
            '_form' => 'receipt',
            'page' => 'operations',
            'day' => '2026-12-02',
            'product_id' => $productA,
            'qty' => 1,
            'unit_cost' => '900',
        ])->assertRedirect(route('operations'))->assertSessionHas('status');

        $this->assertSame(171000, app(FifoLedger::class)->report()['kpi']['profit']);

        $this->post('/operations/sales', [
            '_form' => 'sale',
            'day' => '2026-12-08',
            'product_id' => $productA,
            'marketplace' => 'WB',
            'qty' => 1,
            'unit_price' => '1250.50',
            'commission' => '100',
            'logistics' => '0',
            'ads' => '0',
        ])->assertRedirect(route('overview'))->assertSessionHas('status');

        $this->assertSame(186050, app(FifoLedger::class)->report()['kpi']['profit']);
        $this->assertDatabaseHas('sales', ['day' => '2026-12-08', 'marketplace' => 'WB', 'unit_price' => 125050]);
        $this->assertDatabaseHas('expenses', ['type' => 'commission', 'amount' => 10000]);
    }

    public function test_deficit_sale_is_rejected_and_period_is_kept(): void
    {
        $productA = (int) DB::table('products')->where('name', 'Товар А')->value('id');
        $before = DB::table('sales')->count();

        $this->post('/operations/sales', [
            '_form' => 'sale',
            'page' => 'operations',
            'day' => '2026-12-08',
            'product_id' => $productA,
            'marketplace' => 'WB',
            'qty' => 2,
            'unit_price' => '1500',
            'commission' => '0',
            'logistics' => '0',
            'ads' => '0',
            'from' => '2026-12-05',
            'until' => '2026-12-07',
        ])
            ->assertRedirect(route('operations', ['from' => '2026-12-05', 'until' => '2026-12-07']))
            ->assertSessionHas('error', 'Недостаточно товара для продажи №4 от 08.12.2026: не хватает 1 шт.');

        $this->assertSame($before, DB::table('sales')->count());
        $this->assertSame(161000, app(FifoLedger::class)->report()['kpi']['profit']);
    }

    public function test_validation_errors_are_returned_for_bad_input(): void
    {
        $this->post('/operations/receipts', [
            '_form' => 'receipt',
            'day' => 'not-a-date',
            'product_id' => 999,
            'qty' => 0,
            'unit_cost' => '-5',
        ])
            ->assertRedirect(route('overview'))
            ->assertSessionHasErrors(['day', 'product_id', 'qty', 'unit_cost']);
    }

    public function test_sale_validation_errors_are_returned(): void
    {
        $this->post('/operations/sales', [
            '_form' => 'sale',
            'day' => 'bad-date',
            'product_id' => 999,
            'marketplace' => '',
            'qty' => 0,
            'unit_price' => 'abc',
            'commission' => '-5',
            'logistics' => '1.234',
            'ads' => '0',
        ])
            ->assertRedirect(route('overview'))
            ->assertSessionHasErrors(['day', 'product_id', 'marketplace', 'qty', 'unit_price', 'commission', 'logistics']);
    }

    public function test_operation_outside_period_is_reported_in_status(): void
    {
        $productB = (int) DB::table('products')->where('name', 'Товар Б')->value('id');

        $this->post('/operations/receipts', [
            '_form' => 'receipt',
            'page' => 'operations',
            'day' => '2026-12-02',
            'product_id' => $productB,
            'qty' => 1,
            'unit_cost' => '100',
            'from' => '2026-12-03',
            'until' => '2026-12-07',
        ])
            ->assertRedirect(route('operations', ['from' => '2026-12-03', 'until' => '2026-12-07']))
            ->assertSessionHas('status', 'Поступление добавлено. Операция вне выбранного периода.');
    }

    public function test_invalid_period_in_url_does_not_break_add_form(): void
    {
        $this->get('/operations?from=abc')
            ->assertOk()
            ->assertSee('Показан весь период')
            ->assertSee('name="from" value="2026-12-01"', false)
            ->assertSee('name="until" value="2026-12-07"', false);

        $this->post('/operations/receipts', [
            '_form' => 'receipt',
            'page' => 'operations',
            'day' => '2026-12-02',
            'product_id' => 1,
            'qty' => 1,
            'unit_cost' => '900',
            'from' => '2026-12-01',
            'until' => '2026-12-07',
        ])->assertRedirect(route('operations', ['from' => '2026-12-01', 'until' => '2026-12-07']));
    }
}
