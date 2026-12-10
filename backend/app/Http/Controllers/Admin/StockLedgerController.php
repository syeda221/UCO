<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\StockLedgerEntry;
use App\Models\StockPeriodClose;
use App\Services\StockLedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockLedgerController extends Controller
{
    public function __construct(private readonly StockLedgerService $ledgerService) {}

    public function index(Request $request): View
    {
        $this->ledgerService->backfillMissingBatchIns();

        $from = $request->input('date_from', now()->startOfMonth()->toDateString());
        $to = $request->input('date_to', now()->endOfMonth()->toDateString());

        $locationSummary = $this->ledgerService->summaryByLocation($from, $to);

        $entries = StockLedgerEntry::query()
            ->with(['batch', 'storageLocation', 'creator', 'reversedBy'])
            ->whereBetween('entry_date', [$from, $to])
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $batches = Batch::with('latestEffectiveResult')->orderByDesc('id')->get();
        $batchBalances = $batches->map(function (Batch $b) {
            $bal = $this->ledgerService->batchBalance($b->id);

            return [
                'batch' => $b,
                'liters' => $bal['liters'],
                'kg' => $bal['kg'],
            ];
        });
        $closedPeriods = StockPeriodClose::with(['closer', 'lines.storageLocation'])
            ->orderByDesc('period_end')
            ->limit(12)
            ->get();

        return view('admin.stock-ledger.index', compact(
            'from',
            'to',
            'locationSummary',
            'entries',
            'batches',
            'batchBalances',
            'closedPeriods'
        ));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->ledgerService->backfillMissingBatchIns();
        $from = $request->input('date_from', now()->startOfMonth()->toDateString());
        $to = $request->input('date_to', now()->endOfMonth()->toDateString());
        $summary = $this->ledgerService->summaryByLocation($from, $to);

        return response()->streamDownload(function () use ($summary, $from, $to) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['UCO Trace Stock Ledger Report', $from . ' to ' . $to]);
            fputcsv($out, ['Location Code', 'Location Name', 'Opening (L)', 'In (L)', 'Losses (L)', 'Loss %', 'Adjustments (L)', 'Closing (L)']);
            foreach ($summary as $row) {
                fputcsv($out, [
                    $row['location']->code,
                    $row['location']->name,
                    number_format($row['opening'], 2, '.', ''),
                    number_format($row['in'], 2, '.', ''),
                    number_format($row['losses'], 2, '.', ''),
                    number_format($row['loss_pct'], 2, '.', ''),
                    number_format($row['adjustments'], 2, '.', ''),
                    number_format($row['closing'], 2, '.', ''),
                ]);
            }
            fclose($out);
        }, "stock-ledger-{$from}-to-{$to}.csv", ['Content-Type' => 'text/csv']);
    }

    public function storeLoss(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'category' => ['required', Rule::in(array_keys(StockLedgerEntry::LOSS_CATEGORIES))],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'unit' => ['required', Rule::in(['liters', 'kg'])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $batch = Batch::findOrFail((int) $validated['batch_id']);
        $this->ledgerService->recordLoss($batch, $validated, $request->user()->id, $request->ip());

        return redirect()
            ->route('admin.stock-ledger.index')
            ->with('success', "Loss recorded for {$batch->batch_code}.");
    }

    public function reverse(Request $request, StockLedgerEntry $entry): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $this->ledgerService->reverseEntry($entry, $validated['reason'], $request->user()->id, $request->ip());

        return redirect()
            ->route('admin.stock-ledger.index')
            ->with('success', "Ledger entry #{$entry->id} reversed.");
    }

    public function closePeriod(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'physical' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $close = $this->ledgerService->closePeriod(
            periodStart: $validated['period_start'],
            periodEnd: $validated['period_end'],
            physicalCountsByLocationId: $validated['physical'] ?? [],
            actorUserId: $request->user()->id,
            notes: $validated['notes'] ?? null,
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('admin.stock-ledger.index')
            ->with('success', "Period {$close->period_start->format('d M Y')} – {$close->period_end->format('d M Y')} closed & reconciled.");
    }
}
