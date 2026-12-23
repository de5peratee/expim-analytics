-- Финансовый результат каждой продажи.
-- Себестоимость берётся из FIFO-распределений, расходы из таблицы expenses.
-- Деньги в целых копейках.

CREATE VIEW sale_financials AS
SELECT
    s.id AS sale_id,
    s.day,
    s.product_id,
    s.marketplace,
    s.qty,
    s.unit_price,
    s.qty * s.unit_price AS revenue,
    COALESCE((SELECT SUM(a.qty * a.unit_cost) FROM sale_allocations a WHERE a.sale_id = s.id), 0) AS cost,
    COALESCE((SELECT SUM(e.amount) FROM expenses e WHERE e.sale_id = s.id), 0) AS expenses,
    s.qty * s.unit_price
        - COALESCE((SELECT SUM(a.qty * a.unit_cost) FROM sale_allocations a WHERE a.sale_id = s.id), 0)
        - COALESCE((SELECT SUM(e.amount) FROM expenses e WHERE e.sale_id = s.id), 0) AS profit
FROM sales s;
