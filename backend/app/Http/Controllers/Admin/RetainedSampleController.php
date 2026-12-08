<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\RetainedSample;
use App\Services\RetainedSampleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RetainedSampleController extends Controller
{
    public function __construct(private readonly RetainedSampleService $sampleService) {}

    public function store(Request $request, Batch $batch): RedirectResponse
    {
        $validated = $request->validate([
            'sample_id' => ['nullable', 'string', 'max:60'],
            'storage_location_id' => ['required', 'integer', 'exists:storage_locations,id'],
            'date_taken' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $sample = $this->sampleService->createSample(
            batch: $batch,
            payload: $validated,
            actorUserId: $request->user()->id,
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('admin.batches.show', $batch)
            ->with('success', "Retained sample {$sample->sample_id} recorded.");
    }

    public function storeHistory(Request $request, Batch $batch, RetainedSample $sample): RedirectResponse
    {
        $validated = $request->validate([
            'event' => ['required', Rule::in(['moved', 'used_up', 'correction'])],
            'storage_location_id' => ['nullable', 'integer', 'exists:storage_locations,id'],
            'corrected_sample_id' => ['nullable', 'string', 'max:60'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $this->sampleService->recordHistoryEvent(
            batch: $batch,
            sample: $sample,
            payload: $validated,
            actorUserId: $request->user()->id,
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('admin.batches.show', $batch)
            ->with('success', "Sample history ({$validated['event']}) recorded.");
    }
}
