<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\CollectionEvent;
use App\Models\LabResult;
use App\Services\LabResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LabResultController extends Controller
{
    public function __construct(private readonly LabResultService $labResultService) {}

    public function index(Request $request): View
    {
        $query = LabResult::query()
            ->with(['batch', 'collectionEvent.vendor', 'creator', 'supersededBy'])
            ->orderByDesc('test_date')
            ->orderByDesc('id');

        if ($source = $request->input('test_source')) {
            if (in_array($source, LabResult::SOURCES, true)) {
                $query->where('test_source', $source);
            }
        }

        if ($target = $request->input('target_type')) {
            if ($target === 'batch') {
                $query->whereNotNull('batch_id');
            } elseif ($target === 'collection') {
                $query->whereNotNull('collection_event_id');
            }
        }

        $results = $query->paginate(25)->withQueryString();
        $batches = Batch::orderByDesc('id')->limit(100)->get(['id', 'batch_code']);
        $collections = CollectionEvent::with('vendor')->whereDoesntHave('supersededBy')->orderByDesc('id')->limit(100)->get(['id', 'vendor_id', 'volume_liters']);

        return view('admin.lab-results.index', compact('results', 'batches', 'collections'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'collection_event_id' => ['nullable', 'integer', 'exists:collection_events,id'],
            'ffa_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'miu_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'karl_fischer_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'test_source' => ['required', Rule::in(LabResult::SOURCES)],
            'lab_name' => ['nullable', 'string', 'max:120'],
            'report_ref' => ['nullable', 'string', 'max:120'],
            'test_date' => ['required', 'date', 'before_or_equal:today'],
            'certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'lab_fee_ghs' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'supersedes_lab_result_id' => ['nullable', 'integer', 'exists:lab_results,id'],
            'supersede_reason' => ['nullable', 'string', 'max:500'],
            'confirm_early_date' => ['nullable', 'boolean'],
            'confirm_duplicate_file' => ['nullable', 'boolean'],
        ]);

        $result = $this->labResultService->recordResult(
            payload: $validated,
            certificateFile: $request->file('certificate'),
            actorUserId: $request->user()->id,
            ipAddress: $request->ip()
        );

        $redirectTo = $result->batch_id
            ? route('admin.batches.show', $result->batch_id)
            : route('admin.events.show', $result->collection_event_id);

        return redirect($redirectTo)
            ->with('success', "Lab result #{$result->id} ({$result->sourceLabel()}) recorded.");
    }

    public function downloadCertificate(LabResult $labResult): StreamedResponse
    {
        if (! $labResult->certificate_path || ! Storage::disk('local')->exists($labResult->certificate_path)) {
            abort(404, 'Certificate file not found.');
        }

        return Storage::disk('local')->download(
            $labResult->certificate_path,
            $labResult->certificate_original_name ?: "lab-certificate-{$labResult->id}"
        );
    }
}
