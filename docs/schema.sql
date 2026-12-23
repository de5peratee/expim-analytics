-- EXPIM: фактическая схема базы приложения (SQLite).
-- Экспорт из sqlite_master после php artisan migrate --seed (служебная таблица migrations опущена).
-- Деньги: целые копейки. Даты: YYYY-MM-DD.

CREATE TABLE "products" ("id" integer primary key autoincrement not null, "name" varchar not null);

CREATE TABLE "listings" ("id" integer primary key autoincrement not null, "product_id" integer not null, "marketplace" varchar not null, "external_sku" varchar not null, foreign key("product_id") references "products"("id") on delete cascade);

CREATE TABLE "receipts" ("id" integer primary key autoincrement not null, "day" date not null, "product_id" integer not null, "qty" integer not null, "unit_cost" integer not null, foreign key("product_id") references "products"("id"));

CREATE TABLE "sales" ("id" integer primary key autoincrement not null, "day" date not null, "product_id" integer not null, "marketplace" varchar not null, "qty" integer not null, "unit_price" integer not null, foreign key("product_id") references "products"("id"));

-- FIFO-расшифровка: сколько единиц какой партии (поступления) списано в продажу.
CREATE TABLE "sale_allocations" ("id" integer primary key autoincrement not null, "sale_id" integer not null, "receipt_id" integer not null, "qty" integer not null, "unit_cost" integer not null, foreign key("sale_id") references "sales"("id") on delete cascade, foreign key("receipt_id") references "receipts"("id") on delete cascade);

-- Финансовые операции продажи: commission, logistics, ads.
CREATE TABLE "expenses" ("id" integer primary key autoincrement not null, "sale_id" integer not null, "type" varchar not null, "amount" integer not null, foreign key("sale_id") references "sales"("id") on delete cascade);

CREATE UNIQUE INDEX "products_name_unique" on "products" ("name");

CREATE UNIQUE INDEX "listings_marketplace_external_sku_unique" on "listings" ("marketplace", "external_sku");
CREATE UNIQUE INDEX "listings_product_id_marketplace_unique" on "listings" ("product_id", "marketplace");

CREATE INDEX "receipts_day_index" on "receipts" ("day");
CREATE INDEX "receipts_product_id_day_index" on "receipts" ("product_id", "day");

CREATE INDEX "sales_day_index" on "sales" ("day");
CREATE INDEX "sales_product_id_day_index" on "sales" ("product_id", "day");

CREATE INDEX "sale_allocations_receipt_id_index" on "sale_allocations" ("receipt_id");
CREATE UNIQUE INDEX "sale_allocations_sale_id_receipt_id_unique" on "sale_allocations" ("sale_id", "receipt_id");

CREATE UNIQUE INDEX "expenses_sale_id_type_unique" on "expenses" ("sale_id", "type");

-- Отчётная вьюха: выручка, себестоимость по FIFO, расходы и прибыль каждой продажи.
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
