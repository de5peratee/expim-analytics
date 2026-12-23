<?php

namespace Database\Seeders;

use App\Services\FifoLedger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Данные из ТЗ: 3 поступления, 3 продажи, 3 набора расходов (декабрь 2026).
 * SKU на площадках условные. Цены в копейках.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            if (DB::table('receipts')->exists() || DB::table('sales')->exists() || DB::table('expenses')->exists()) {
                return;
            }

            $products = [
                'Товар А' => ['Ozon' => 'OZ-A-001', 'WB' => 'WB-A-001'],
                'Товар Б' => ['Ozon' => 'OZ-B-001', 'WB' => 'WB-B-001'],
            ];
            $ids = [];
            foreach ($products as $name => $listings) {
                $id = DB::table('products')->where('name', $name)->value('id');
                $ids[$name] = $id !== null ? (int) $id : (int) DB::table('products')->insertGetId(['name' => $name]);
                foreach ($listings as $marketplace => $sku) {
                    DB::table('listings')->updateOrInsert(
                        ['product_id' => $ids[$name], 'marketplace' => $marketplace],
                        ['external_sku' => $sku],
                    );
                }
            }

            $receipts = [
                ['2026-12-01', 'Товар А', 1, 80000],
                ['2026-12-03', 'Товар А', 3, 100000],
                ['2026-12-04', 'Товар Б', 5, 60000],
            ];
            foreach ($receipts as [$day, $product, $qty, $unitCost]) {
                DB::table('receipts')->insert([
                    'day' => $day,
                    'product_id' => $ids[$product],
                    'qty' => $qty,
                    'unit_cost' => $unitCost,
                ]);
            }

            // [дата, площадка, товар, количество, цена, комиссия, логистика, реклама]
            $sales = [
                ['2026-12-05', 'Ozon', 'Товар А', 2, 150000, 30000, 10000, 15000],
                ['2026-12-06', 'WB', 'Товар А', 1, 150000, 15000, 5000, 10000],
                ['2026-12-07', 'Ozon', 'Товар Б', 2, 120000, 24000, 12000, 8000],
            ];
            foreach ($sales as [$day, $marketplace, $product, $qty, $price, $commission, $logistics, $ads]) {
                $saleId = DB::table('sales')->insertGetId([
                    'day' => $day,
                    'product_id' => $ids[$product],
                    'marketplace' => $marketplace,
                    'qty' => $qty,
                    'unit_price' => $price,
                ]);
                foreach (['commission' => $commission, 'logistics' => $logistics, 'ads' => $ads] as $type => $amount) {
                    DB::table('expenses')->insert(['sale_id' => $saleId, 'type' => $type, 'amount' => $amount]);
                }
            }

            app(FifoLedger::class)->recalculate();
        });
    }
}
