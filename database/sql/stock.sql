-- Остатки по партиям (поступлениям) на конец даты, включительно.
-- Партия: поступление qty по unit_cost. Продажи до даты списывают партии по FIFO
-- (готовые списания лежат в sale_allocations). Параметр ? передаётся дважды: дата среза.
SELECT
    product_id,
    product,
    receipt_id,
    receipt_day,
    unit_cost,
    remaining_qty,
    remaining_value
FROM (
    SELECT
        p.id AS product_id,
        p.name AS product,
        r.id AS receipt_id,
        r.day AS receipt_day,
        r.unit_cost,
        r.qty - COALESCE(SUM(CASE WHEN s.id IS NOT NULL THEN a.qty ELSE 0 END), 0) AS remaining_qty,
        (r.qty - COALESCE(SUM(CASE WHEN s.id IS NOT NULL THEN a.qty ELSE 0 END), 0)) * r.unit_cost AS remaining_value
    FROM receipts r
    JOIN products p ON p.id = r.product_id
    LEFT JOIN sale_allocations a ON a.receipt_id = r.id
    LEFT JOIN sales s ON s.id = a.sale_id AND s.day <= ?
    WHERE r.day <= ?
    GROUP BY r.id, p.id, p.name, r.day, r.unit_cost
) AS lots
WHERE remaining_qty > 0
ORDER BY product_id, receipt_day, receipt_id;
