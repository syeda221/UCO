<?php

namespace App\Http\Controllers;

use App\Models\CollectionConfirmation;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ConfirmController extends Controller
{
    public function show(string $token): View
    {
        $confirmation = CollectionConfirmation::query()
            ->with([
                'collectionEvent.vendor',
                'collectionEvent.collector:id,name,phone',
                'collectionEvent.container:id,qr_code,qualiplast_tier,capacity_liters',
            ])
            ->where('token', $token)
            ->firstOrFail();

        return view('confirm.show', [
            'confirmation' => $confirmation,
            'event' => $confirmation->collectionEvent,
            'expired' => $confirmation->isExpired(),
        ]);
    }

    public function respond(Request $request, string $token, AuditService $audit): RedirectResponse
    {
        $confirmation = CollectionConfirmation::query()
            ->where('token', $token)
            ->firstOrFail();

        if ($confirmation->isExpired()) {
            return redirect()
                ->route('confirm.show', $token)
                ->with('error', 'This confirmation link has expired (valid for 7 days from collection).');
        }

        if (in_array($confirmation->status, ['confirmed', 'disputed'], true)) {
            return redirect()
                ->route('confirm.show', $token)
                ->with('error', 'This delivery has already been responded to and is locked for audit traceability.');
        }

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['confirm', 'dispute'])],
            'dispute_reason' => ['required_if:decision,dispute', 'nullable', 'string', 'min:3', 'max:500'],
        ], [
            'dispute_reason.required_if' => 'Please briefly describe what is incorrect about this delivery.',
        ]);

        $newStatus = $validated['decision'] === 'confirm' ? 'confirmed' : 'disputed';
        $reason = $newStatus === 'disputed' ? trim((string) $validated['dispute_reason']) : null;

        DB::transaction(function () use ($confirmation, $newStatus, $reason, $request, $audit) {
            $confirmation->update([
                'status' => $newStatus,
                'responded_at' => now(),
                'dispute_reason' => $reason,
                'responded_ip' => $request->ip(),
            ]);

            $audit->log(
                actorUserId: null,
                action: $newStatus === 'confirmed' ? 'vendor_confirmed_delivery' : 'vendor_disputed_delivery',
                entityType: 'collection_event',
                entityId: $confirmation->collection_event_id,
                metadata: [
                    'confirmation_id' => $confirmation->id,
                    'status' => $newStatus,
                    'dispute_reason' => $reason,
                ],
                ipAddress: $request->ip()
            );
        });

        $message = $newStatus === 'confirmed'
            ? 'Thank you! This UCO collection delivery has been confirmed.'
            : 'Thank you. Your discrepancy report has been flagged for our operations supervisor.';

        return redirect()
            ->route('confirm.show', $token)
            ->with('status', $message);
    }
}
