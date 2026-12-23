/* EXPIM: графики, модальные окна деталей, меню и диалог добавления операции. */
(() => {
    'use strict';

    const dataNode = document.getElementById('report-data');
    const report = dataNode ? JSON.parse(dataNode.textContent) : null;
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* Форматирование */

    const money = (kopecks) => {
        const sign = kopecks < 0 ? '−' : '';
        const abs = Math.abs(kopecks);
        const rub = Math.floor(abs / 100);
        const kop = abs % 100;
        let text = String(rub).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        if (kop !== 0) text += ',' + String(kop).padStart(2, '0');
        return sign + text + ' ₽';
    };

    const percent = (profit, revenue) => (revenue > 0 ? (profit / revenue) * 100 : null);

    const fmtMargin = (value) => {
        if (value === null || value === undefined) return 'нет данных';
        const sign = value < 0 ? '−' : '';
        const rounded = Math.round((Math.abs(value) + Number.EPSILON) * 10) / 10;
        return sign + rounded.toFixed(1).replace('.', ',') + ' %';
    };

    const isBackdropClick = (dialogEl, event) => {
        if (event.target !== dialogEl) return false;
        const rect = dialogEl.getBoundingClientRect();
        return event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom;
    };

    const fmtDay = (ymd) => {
        const [year, month, day] = ymd.split('-');
        return `${day}.${month}.${year}`;
    };

    const esc = (value) => String(value).replace(/[&<>"']/g, (ch) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[ch]));

    const tone = (value) => (value < 0 ? 'is-negative' : 'is-accent');

    /* Меню и фильтр */

    const sidebar = document.getElementById('sidebar');
    const sidebarBackdrop = document.querySelector('.sidebar-backdrop');
    const sidebarToggle = document.querySelector('[data-toggle-sidebar]');
    const period = document.querySelector('[data-period]');
    let sidebarOpen = false;

    function setSidebar(open) {
        if (!sidebar) return;
        sidebarOpen = open;
        sidebar.classList.toggle('is-open', open);
        if (sidebarBackdrop) sidebarBackdrop.hidden = !open;
        if (sidebarToggle) sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.classList.toggle('no-scroll', open);
    }

    /* Графики */

    if (typeof window.Chart !== 'undefined') {
        window.Chart.defaults.font.family = '"Segoe UI", -apple-system, BlinkMacSystemFont, Roboto, Arial, sans-serif';
        window.Chart.defaults.font.size = 11;
        window.Chart.defaults.color = '#6b7280';
    }

    function buildWaterfallChart() {
        const canvas = document.getElementById('waterfall-chart');
        if (!canvas || !report || typeof window.Chart === 'undefined') return;

        const steps = report.waterfall;
        const colors = {
            revenue: '#1f2937',
            cost: '#94a3b8',
            commission: '#ef5b24',
            logistics: '#f2996e',
            ads: '#f9c9b4',
            profit: '#ef5b24',
        };
        const labelColors = {
            revenue: '#b44216',
            cost: '#4b5563',
            commission: '#4b5563',
            logistics: '#4b5563',
            ads: '#4b5563',
            profit: '#b44216',
        };
        const fullLabels = steps.map((step) => step.label);
        const shortLabels = steps.map((step) => step.short);
        const endValue = (step) => (step.kind === 'total' || step.kind === 'result' ? step.value : step.from);

        const decorPlugin = {
            id: 'waterfallDecor',
            afterDatasetsDraw(chart) {
                const { ctx } = chart;
                const bars = chart.getDatasetMeta(0).data;
                if (!bars.length) return;

                ctx.save();
                ctx.strokeStyle = '#cbd5e1';
                ctx.lineWidth = 1;
                ctx.setLineDash([3, 3]);
                for (let i = 1; i < bars.length; i++) {
                    const y = chart.scales.y.getPixelForValue(endValue(steps[i - 1]) / 100);
                    ctx.beginPath();
                    ctx.moveTo(bars[i - 1].x, y);
                    ctx.lineTo(bars[i].x, y);
                    ctx.stroke();
                }
                ctx.setLineDash([]);
                ctx.font = `600 ${chart.width < 480 ? 10 : 11}px "Segoe UI", sans-serif`;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'bottom';
                bars.forEach((bar, index) => {
                    const base = typeof bar.base === 'number' ? bar.base : bar.y + bar.height;
                    const top = Math.min(bar.y, base);
                    ctx.fillStyle = labelColors[steps[index].key] || '#4b5563';
                    ctx.fillText(money(steps[index].value), bar.x, Math.max(top - 6, 12));
                });
                ctx.restore();
            },
        };

        new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: fullLabels,
                datasets: [{
                    data: steps.map((step) => [step.from / 100, step.to / 100]),
                    backgroundColor: steps.map((step) => colors[step.key] || '#94a3b8'),
                    borderRadius: 5,
                    borderSkipped: false,
                    barPercentage: 0.62,
                    categoryPercentage: 0.86,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: prefersReducedMotion ? false : { duration: 350 },
                layout: { padding: { top: 24, left: 4, right: 4 } },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#1f2937',
                        padding: 10,
                        cornerRadius: 8,
                        displayColors: false,
                        titleFont: { weight: '600', size: 13 },
                        bodyFont: { size: 13 },
                        callbacks: {
                            title: (items) => fullLabels[items[0].dataIndex],
                            label: (item) => money(steps[item.dataIndex].value),
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        border: { display: false },
                        ticks: {
                            autoSkip: false,
                            maxRotation: 0,
                            font: { size: 10 },
                            color: '#6b7280',
                            callback(value, index) {
                                const compact = this.chart.width < 480;
                                return (compact ? shortLabels : fullLabels)[index] ?? '';
                            },
                        },
                    },
                    y: { display: false, beginAtZero: true },
                },
            },
            plugins: [decorPlugin],
        });
    }

    function buildExpensesChart() {
        const canvas = document.getElementById('expenses-chart');
        if (!canvas || !report || typeof window.Chart === 'undefined') return;

        const rows = report.expense_breakdown;
        const colors = { commission: '#ef5b24', logistics: '#f2996e', ads: '#f9c9b4' };

        new window.Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: rows.map((row) => row.label),
                datasets: [{
                    data: rows.map((row) => row.amount / 100),
                    backgroundColor: rows.map((row) => colors[row.type] || '#94a3b8'),
                    borderColor: '#ffffff',
                    borderWidth: 2,
                    hoverOffset: 3,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '72%',
                animation: prefersReducedMotion ? false : { duration: 350 },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#1f2937',
                        padding: 10,
                        cornerRadius: 8,
                        displayColors: false,
                        callbacks: {
                            label: (item) => `${item.label}: ${money(rows[item.dataIndex].amount)}`,
                        },
                    },
                },
            },
        });
    }

    buildWaterfallChart();
    buildExpensesChart();

    /* Модальное окно деталей */

    const kpi = report ? report.kpi : null;
    const salesById = report ? new Map(report.sales.map((sale) => [String(sale.id), sale])) : new Map();
    const receiptsById = report ? new Map(report.receipts.map((receipt) => [String(receipt.id), receipt])) : new Map();
    const expenseLabels = report ? Object.fromEntries(report.expense_breakdown.map((row) => [row.type, row.label])) : {};

    const kv = (label, value, cls = '') => `<div class="kv ${cls}"><span>${esc(label)}</span><b>${value}</b></div>`;
    const heading = (text) => `<p class="detail-title">${esc(text)}</p>`;

    const hero = (value, sub = '', toneClass = '') =>
        `<div class="detail-hero"><div class="detail-hero__value ${toneClass}">${value}</div>` +
        (sub ? `<div class="detail-hero__sub">${sub}</div>` : '') + '</div>';

    const saleRow = (sale, metric = 'profit') =>
        `<button type="button" class="detail-row" data-detail="sale-${sale.id}">
            <span><b>Продажа №${sale.id}</b><small>${fmtDay(sale.day)}, ${esc(sale.product)}, ${esc(sale.marketplace)}, ${sale.qty} шт.</small></span>
            <b class="${metric === 'profit' ? tone(sale[metric]) : ''}">${money(sale[metric])}</b>
        </button>`;

    const salesList = (metric = 'profit', sales = report ? report.sales : []) => {
        if (!sales.length) return '<p class="empty">За выбранный период продаж нет.</p>';
        return `<div class="detail-list">${sales.map((sale) => saleRow(sale, metric)).join('')}</div>`;
    };

    function overallView(kind) {
        if (kind === 'profit') {
            const expenseRows = report.expense_breakdown
                .map((row) => kv(row.label, money(row.amount)))
                .join('');
            const rows = [
                kv('Выручка', money(kpi.revenue)),
                kv('Себестоимость', money(kpi.cost)),
                kv('Валовая прибыль', money(kpi.gross)),
                expenseRows,
                kv('Прибыль от продаж', money(kpi.profit), 'kv--total'),
            ].join('');

            return {
                title: 'Прибыль от продаж',
                html: hero(money(kpi.profit), `Маржа ${fmtMargin(kpi.margin)}`, tone(kpi.profit)) +
                    `<div class="detail-kv">${rows}</div>` +
                    heading('Продажи') + salesList('profit'),
            };
        }

        if (kind === 'revenue') {
            return {
                title: 'Выручка',
                html: hero(money(kpi.revenue), `${kpi.qty} шт.`, 'is-accent') +
                    heading('Продажи') + salesList('revenue'),
            };
        }

        if (kind === 'cost') {
            return {
                title: 'Себестоимость продаж',
                html: hero(money(kpi.cost), `${kpi.qty} шт.`) +
                    heading('Продажи') + salesList('cost'),
            };
        }

        const typeRows = report.expense_breakdown.map((row) => kv(row.label, money(row.amount))).join('');
        const marketRows = report.expense_by_market.map((row) => kv(row.marketplace, money(row.amount))).join('');

        return {
            title: 'Расходы',
            html: hero(money(kpi.expenses), `Доля в выручке ${fmtMargin(percent(kpi.expenses, kpi.revenue))}`) +
                `<div class="detail-kv">${typeRows}</div>` +
                heading('По площадкам') +
                `<div class="detail-kv">${marketRows}</div>` +
                heading('Продажи') + salesList('expenses'),
        };
    }

    function stockOverallView() {
        const rec = report.reconciliation;
        const rows = [
            kv('Поступило', money(rec.received)),
            kv('Списано', money(rec.written_off)),
            kv('Остаток', money(rec.stock_value), 'kv--total'),
        ].join('');

        const blocks = report.stock.products.map((product) => {
            const lots = product.lots.map((lot) =>
                `<tr><td>Поступление от ${fmtDay(lot.receipt_day)}</td><td class="num">${lot.qty} шт.</td><td class="num">${money(lot.unit_cost)}</td><td class="num">${money(lot.value)}</td></tr>`
            ).join('');

            return `<p class="detail-title">${esc(product.product)}: ${product.qty} шт., ${money(product.value)}</p>
                <table class="detail-table">
                    <thead><tr><th>Партия</th><th class="num">Кол-во</th><th class="num">Цена</th><th class="num">Сумма</th></tr></thead>
                    <tbody>${lots}</tbody>
                </table>`;
        }).join('');

        return {
            title: 'Остатки',
            html: hero(money(kpi.stock_value), `${kpi.stock_qty} шт. на ${fmtDay(report.period.until)}`) +
                `<div class="detail-kv">${rows}</div>` +
                (blocks || '<p class="empty">На эту дату остатков нет.</p>'),
        };
    }

    function saleView(sale) {
        const lots = sale.lots.map((lot) =>
            `<tr><td>Поступление от ${fmtDay(lot.receipt_day)}</td><td class="num">${lot.qty} шт. × ${money(lot.unit_cost)}</td><td class="num">${money(lot.total)}</td></tr>`
        ).join('');

        const summary = [
            kv('Выручка', money(sale.revenue)),
            kv('Себестоимость', money(sale.cost)),
            kv('Расходы', money(sale.expenses)),
            kv('Прибыль', money(sale.profit), 'kv--total'),
        ].join('');

        const expenseRows = Object.entries(sale.expense_items || {})
            .map(([type, amount]) => kv(expenseLabels[type] || type, money(amount)))
            .join('');
        const expenseBlock = expenseRows
            ? `<div class="detail-kv">${expenseRows}</div>`
            : '<p class="empty">Расходов нет.</p>';

        return {
            title: `Продажа №${sale.id}`,
            html: hero(money(sale.profit), `${fmtDay(sale.day)}, ${esc(sale.product)}, ${esc(sale.marketplace)}, маржа ${fmtMargin(percent(sale.profit, sale.revenue))}`, tone(sale.profit)) +
                `<div class="detail-kv">${summary}</div>` +
                heading('Себестоимость по FIFO') +
                `<table class="detail-table">
                    <thead><tr><th>Партия</th><th class="num">Списано</th><th class="num">Сумма</th></tr></thead>
                    <tbody>${lots}</tbody>
                    <tfoot><tr><td colspan="2">Себестоимость</td><td class="num">${money(sale.cost)}</td></tr></tfoot>
                </table>` +
                heading('Расходы продажи') +
                expenseBlock,
        };
    }

    function receiptView(receipt) {
        const remainingValue = receipt.remaining * receipt.unit_cost;
        const rows = [
            kv('Количество', receipt.qty + ' шт.'),
            kv('Цена за единицу', money(receipt.unit_cost)),
            kv('Сумма', money(receipt.value)),
            kv(`Остаток партии на ${fmtDay(report.period.until)}`, `${receipt.remaining} шт., ${money(remainingValue)}`, 'kv--total'),
        ].join('');

        return {
            title: `Поступление №${receipt.id}`,
            html: hero(money(receipt.value), `${fmtDay(receipt.day)}, ${esc(receipt.product)}`) +
                `<div class="detail-kv">${rows}</div>`,
        };
    }

    function sliceView(row, isProduct) {
        const sales = isProduct
            ? report.sales.filter((sale) => sale.product_id === row.product_id)
            : report.sales.filter((sale) => sale.marketplace === row.marketplace);

        const rows = [
            kv('Выручка', money(row.revenue)),
            kv('Себестоимость', money(row.cost)),
            kv('Расходы', money(row.expenses)),
            kv('Прибыль', money(row.profit), 'kv--total'),
        ].join('');

        return {
            title: isProduct ? row.product : `Площадка ${row.marketplace}`,
            html: hero(money(row.profit), `Маржа ${fmtMargin(row.margin)}, ${row.qty} шт.`, tone(row.profit)) +
                `<div class="detail-kv">${rows}</div>` +
                heading('Продажи') + salesList('profit', sales),
        };
    }

    function stockProductView(product) {
        const lots = product.lots.map((lot) =>
            `<tr><td>Поступление от ${fmtDay(lot.receipt_day)}</td><td class="num">${lot.qty} шт.</td><td class="num">${money(lot.unit_cost)}</td><td class="num">${money(lot.value)}</td></tr>`
        ).join('');

        return {
            title: `Остатки: ${product.product}`,
            html: hero(money(product.value), `${product.qty} шт. на ${fmtDay(report.period.until)}`) +
                `<table class="detail-table">
                    <thead><tr><th>Партия</th><th class="num">Кол-во</th><th class="num">Цена</th><th class="num">Сумма</th></tr></thead>
                    <tbody>${lots}</tbody>
                </table>`,
        };
    }

    function buildDetail(key) {
        if (key === 'profit' || key === 'revenue' || key === 'cost' || key === 'expenses') {
            return overallView(key);
        }
        if (key === 'stock') {
            return stockOverallView();
        }
        if (key.startsWith('sale-')) {
            const sale = salesById.get(key.slice(5));
            return sale ? saleView(sale) : null;
        }
        if (key.startsWith('receipt-')) {
            const receipt = receiptsById.get(key.slice(8));
            return receipt ? receiptView(receipt) : null;
        }
        if (key.startsWith('product-')) {
            const row = report.by_product.find((item) => String(item.product_id) === key.slice(8));
            return row ? sliceView(row, true) : null;
        }
        if (key.startsWith('market-')) {
            const row = report.by_market.find((item) => item.marketplace === key.slice(7));
            return row ? sliceView(row, false) : null;
        }
        if (key.startsWith('stock-')) {
            const product = report.stock.products.find((item) => String(item.product_id) === key.slice(6));
            return product ? stockProductView(product) : null;
        }
        return null;
    }

    const detailModal = document.getElementById('detail-modal');
    const detailTitle = document.getElementById('detail-title');
    const detailBody = document.getElementById('detail-body');
    let detailStack = [];

    function renderDetail() {
        const top = detailStack[detailStack.length - 1];
        if (!top) {
            if (detailModal && detailModal.open) detailModal.close();
            return;
        }
        detailTitle.textContent = top.title;
        const back = detailStack.length > 1 ? '<button type="button" class="detail-back" data-detail-back>← Назад</button>' : '';
        detailBody.innerHTML = back + top.html;
        detailBody.scrollTop = 0;
    }

    function openDetail(key) {
        if (!report || !detailModal) return;
        const detail = buildDetail(key);
        if (!detail) return;
        if (!detailModal.open) detailStack = [];
        detailStack.push(detail);
        if (typeof detailModal.showModal === 'function') {
            if (!detailModal.open) detailModal.showModal();
        } else {
            detailModal.setAttribute('open', '');
        }
        document.body.classList.add('no-scroll');
        renderDetail();
    }

    function closeDetail() {
        detailStack = [];
        if (!detailModal) return;
        if (detailModal.open) {
            detailModal.close();
        } else {
            detailModal.removeAttribute('open');
            detailBody.innerHTML = '';
            document.body.classList.remove('no-scroll');
        }
    }

    if (detailModal) {
        detailModal.addEventListener('close', () => {
            detailStack = [];
            detailTitle.textContent = '';
            detailBody.innerHTML = '';
            document.body.classList.remove('no-scroll');
        });
        detailModal.addEventListener('click', (event) => {
            if (isBackdropClick(detailModal, event)) closeDetail();
        });
    }

    /* Диалог добавления операции */

    const dialog = document.getElementById('add-dialog');

    function switchForm(name) {
        if (!dialog) return;
        dialog.querySelectorAll('[data-form-tab]').forEach((button) => {
            const active = button.dataset.formTab === name;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        dialog.querySelectorAll('[data-form]').forEach((form) => {
            form.hidden = form.dataset.form !== name;
        });
    }

    function openDialog(name = 'receipt') {
        if (!dialog) return;
        switchForm(name);
        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    }

    function closeDialog() {
        if (dialog && dialog.open) dialog.close();
    }

    if (dialog) {
        dialog.addEventListener('click', (event) => {
            if (isBackdropClick(dialog, event)) closeDialog();
        });
    }

    /* События */

    document.addEventListener('click', (event) => {
        const target = event.target;

        if (target.closest('[data-toggle-sidebar]')) {
            setSidebar(!sidebarOpen);
            return;
        }
        if (target.closest('[data-close-sidebar]')) {
            setSidebar(false);
            return;
        }
        if (sidebarOpen && target.closest('.nav__link')) {
            setSidebar(false);
        }
        if (period && period.open && !period.contains(target)) {
            period.open = false;
        }

        if (target.closest('[data-close-detail]')) {
            closeDetail();
            return;
        }
        if (target.closest('[data-detail-back]')) {
            detailStack.pop();
            renderDetail();
            return;
        }
        if (target.closest('[data-open-add]')) {
            openDialog('receipt');
            return;
        }
        if (target.closest('[data-close-dialog]')) {
            closeDialog();
            return;
        }

        const formTab = target.closest('[data-form-tab]');
        if (formTab) {
            switchForm(formTab.dataset.formTab);
            return;
        }

        const tableToggle = target.closest('[data-table-toggle]');
        if (tableToggle) {
            const name = tableToggle.dataset.tableToggle;
            document.querySelectorAll('[data-table-toggle]').forEach((button) => {
                const active = button === tableToggle;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-table]').forEach((panel) => {
                panel.hidden = panel.dataset.table !== name;
            });
            return;
        }

        const detailTarget = target.closest('[data-detail]');
        if (detailTarget) {
            event.preventDefault();
            openDetail(detailTarget.dataset.detail);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            if (period && period.open) {
                period.open = false;
                return;
            }
            if (sidebarOpen) {
                setSidebar(false);
                return;
            }
        }
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const row = event.target.closest ? event.target.closest('tr[data-detail]') : null;
        if (row) {
            event.preventDefault();
            openDetail(row.dataset.detail);
        }
    });

    const reopenForm = document.body.dataset.openForm;
    if (reopenForm) {
        openDialog(reopenForm === 'sale' ? 'sale' : 'receipt');
    }
})();
