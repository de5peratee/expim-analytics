<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReceiptRequest;
use App\Http\Requests\StoreSaleRequest;
use App\Services\FifoLedger;
use App\Support\Money;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardController extends Controller
{
    public function __construct(private readonly FifoLedger $ledger) {}

    public function overview(Request $request): View
    {
        return $this->reportPage($request, 'overview');
    }

    public function operations(Request $request): View
    {
        return $this->reportPage($request, 'operations');
    }

    public function stock(Request $request): View
    {
        $until = $this->queryDay($request, 'until');
        $periodError = null;

        try {
            $report = $until !== null ? $this->ledger->report($until, $until) : $this->ledger->report();
        } catch (InvalidArgumentException $e) {
            $periodError = $e->getMessage();
            $report = $this->ledger->report();
        }

        $stockQuery = $until !== null ? ['until' => $report['period']['until']] : [];

        return view('stock', [
            'report' => $report,
            'periodError' => $periodError,
            'periodQuery' => $stockQuery,
            'stockQuery' => $stockQuery,
        ]);
    }

    public function system(): View
    {
        return view('system', [
            'content' => File::json(resource_path('content/system.json')),
        ]);
    }

    public function systemDocx(): BinaryFileResponse
    {
        $path = base_path('docs/EXPIM-архитектура-и-развитие.docx');
        abort_unless(is_file($path), 404);

        return response()->download($path, 'EXPIM-архитектура-и-развитие.docx');
    }

    public function storeReceipt(StoreReceiptRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $this->ledger->addReceipt(
                $data['day'],
                (int) $data['product_id'],
                (int) $data['qty'],
                Money::toKopecks($data['unit_cost']),
            );
        } catch (DomainException $e) {
            return $this->backToPage($request)->withInput()->with('error', $e->getMessage());
        } catch (QueryException $e) {
            report($e);

            return $this->backToPage($request)->withInput()->with('error', 'Не удалось сохранить операцию, повторите попытку.');
        }

        return $this->backToPage($request)->with('status', $this->statusFor($request, 'Поступление добавлено.', $data['day']));
    }

    public function storeSale(StoreSaleRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $this->ledger->addSale(
                $data['day'],
                (int) $data['product_id'],
                $data['marketplace'],
                (int) $data['qty'],
                Money::toKopecks($data['unit_price']),
                Money::toKopecks($data['commission'] ?? 0),
                Money::toKopecks($data['logistics'] ?? 0),
                Money::toKopecks($data['ads'] ?? 0),
            );
        } catch (DomainException $e) {
            return $this->backToPage($request)->withInput()->with('error', $e->getMessage());
        } catch (QueryException $e) {
            report($e);

            return $this->backToPage($request)->withInput()->with('error', 'Не удалось сохранить операцию, повторите попытку.');
        }

        return $this->backToPage($request)->with('status', $this->statusFor($request, 'Продажа добавлена.', $data['day']));
    }

    private function statusFor(Request $request, string $message, string $day): string
    {
        $from = $request->input('from');
        $until = $request->input('until');
        $outside = (is_string($from) && $from !== '' && $day < $from)
            || (is_string($until) && $until !== '' && $day > $until);

        return $outside ? $message.' Операция вне выбранного периода.' : $message;
    }

    private function reportPage(Request $request, string $view): View
    {
        $periodError = null;

        try {
            $report = $this->ledger->report(
                $this->queryDay($request, 'from'),
                $this->queryDay($request, 'until'),
            );
        } catch (InvalidArgumentException $e) {
            $periodError = $e->getMessage();
            $report = $this->ledger->report();
        }

        $periodQuery = ($this->queryDay($request, 'from') !== null || $this->queryDay($request, 'until') !== null)
            ? ['from' => $report['period']['from'], 'until' => $report['period']['until']]
            : [];

        return view($view, [
            'report' => $report,
            'periodError' => $periodError,
            'periodQuery' => $periodQuery,
        ]);
    }

    private function queryDay(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function backToPage(Request $request): RedirectResponse
    {
        $page = $request->input('page');
        $route = in_array($page, ['overview', 'operations'], true) ? $page : 'overview';
        $query = array_filter(
            ['from' => $request->input('from'), 'until' => $request->input('until')],
            fn ($value): bool => is_string($value) && $value !== '',
        );

        return redirect()->route($route, $query);
    }
}
