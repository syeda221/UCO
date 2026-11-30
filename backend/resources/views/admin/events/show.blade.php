@extends('layouts.admin')

@section('title', 'Inspect Collection Event #' . $event->id)
@section('heading', 'Collection Event #' . $event->id)

@section('header_actions')
    <a href="{{ route('admin.events.index') }}" class="px-4 py-2 rounded-full bg-white border border-[#E6E7E3] text-xs font-semibold hover:bg-[#F5F5F3] transition">
        &larr; Back to Events
    </a>
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left 2 Columns: Custody Data & Photos -->
        <div class="lg:col-span-2 space-y-6">
            @if($event->supersedes_event_id)
                <div class="px-5 py-4 rounded-2xl bg-[#1A1C19] text-white text-sm flex items-center justify-between">
                    <div>
                        <span class="font-semibold text-[#B6F500]">Correction Record:</span>
                        Supersedes original event <a href="{{ route('admin.events.show', $event->supersedes_event_id) }}" class="underline font-mono">#{{ $event->supersedes_event_id }}</a>.
                        Reason: {{ $event->correction_reason }}
                    </div>
                </div>
            @endif

            @if($event->supersededBy)
                <div class="px-5 py-4 rounded-2xl bg-amber-50 border border-amber-300 text-amber-900 text-sm">
                    This original record is preserved for audit history and was superseded by
                    <a href="{{ route('admin.events.show', $event->supersededBy) }}" class="underline font-bold">#{{ $event->supersededBy->id }}</a>.
                </div>
            @endif

            <!-- Core Custody Summary -->
            <x-admin.panel>
                <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                    <div>
                        <div class="font-mono text-xs text-[#7A7D78]">UUID: {{ $event->client_event_uuid }}</div>
                        <h2 class="font-display font-bold text-lg mt-0.5">{{ $event->vendor?->name }} ({{ $event->vendor?->vendor_code }})</h2>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if($event->volume_above_expected_flag)
                            <x-admin.badge tone="amber">Above Expected Monthly Volume</x-admin.badge>
                        @endif
                        <x-admin.badge tone="neutral">Immutable • Append-Only</x-admin.badge>
                    </div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div class="p-4 rounded-2xl bg-[#B6F500] text-[#141513]">
                        <div class="text-xs font-bold text-[#141513]/75">Volume &amp; Weight</div>
                        <div class="font-display font-extrabold text-xl mt-1">{{ number_format($event->volume_liters, 2) }} L</div>
                        <div class="text-[11px] font-bold">~{{ number_format($event->computedKg(), 2) }} kg</div>
                    </div>
                    <div class="p-4 rounded-2xl bg-[#F5F5F3]">
                        <div class="text-xs text-[#7A7D78]">Field FFA / MIU</div>
                        <div class="font-display font-bold text-xl mt-1">
                            {{ $event->field_ffa_percent !== null ? $event->field_ffa_percent . '%' : 'N/A' }}
                            <span class="text-xs font-normal text-[#7A7D78]">
                                / {{ $event->field_miu_percent !== null ? $event->field_miu_percent . '%' : 'N/A' }}
                            </span>
                        </div>
                    </div>
                    <div class="p-4 rounded-2xl bg-[#F5F5F3]">
                        <div class="text-xs text-[#7A7D78]">Testing Device</div>
                        <div class="font-semibold text-sm mt-1 capitalize">{{ str_replace('_', ' ', $event->field_device_type) }}</div>
                    </div>
                    <div class="p-4 rounded-2xl bg-[#F5F5F3]">
                        <div class="text-xs text-[#7A7D78]">Vendor Payment</div>
                        <div class="font-semibold text-sm mt-1">{{ number_format($event->payment_amount, 2) }}</div>
                        <div class="text-[11px] text-[#7A7D78] uppercase">{{ $event->payment_method }} {{ $event->payment_reference ? '• ' . $event->payment_reference : '' }}</div>
                    </div>
                </div>

                <div class="mt-5 pt-5 border-t border-[#E6E7E3] grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div>
                        <span class="text-[#7A7D78]">Collector:</span>
                        <span class="font-semibold">{{ $event->collector?->name }}</span>
                        @if($event->collector?->assigned_area)
                            <span class="text-[#7A7D78]">({{ $event->collector->assigned_area }})</span>
                        @endif
                    </div>
                    <div>
                        <span class="text-[#7A7D78]">Container QR:</span>
                        <span class="font-mono font-semibold">{{ $event->container?->qr_code }}</span>
                        ({{ $event->scan_method === 'manual_fallback' ? 'Manual Fallback: ' . $event->fallback_reason : 'QR Scanned' }})
                    </div>
                    <div>
                        <span class="text-[#7A7D78]">Collected At (Device):</span>
                        <span class="font-semibold">{{ $event->collected_at?->format('d M Y, H:i:s') }}</span>
                    </div>
                    <div>
                        <span class="text-[#7A7D78]">Synced At (Server):</span>
                        <span class="font-semibold">{{ $event->synced_at?->format('d M Y, H:i:s') }}</span>
                    </div>
                    <div>
                        <span class="text-[#7A7D78]">Trip Cost Inputs:</span>
                        <span class="font-semibold">
                            {{ $event->trip_distance_km !== null ? $event->trip_distance_km . ' km' : 'Distance N/A' }}
                            &bull; Fuel: {{ $event->fuel_trip_cost !== null ? number_format($event->fuel_trip_cost, 2) : '0.00' }}
                            &bull; Collector Pay: {{ $event->collector_pay !== null ? number_format($event->collector_pay, 2) : '0.00' }}
                        </span>
                    </div>
                    <div>
                        <span class="text-[#7A7D78]">Vendor Receipt Channel:</span>
                        <span class="font-semibold uppercase">{{ $event->receipt_channel ?: 'Pending / Not logged' }}</span>
                    </div>
                </div>

                @php
                    $primaryContact = $event->vendor?->contact_chain_json[0] ?? null;
                    $rawPhone = trim((string) ($primaryContact['phone'] ?? ''));
                    $intlDigits = null;
                    if (str_starts_with($rawPhone, '+')) {
                        $intlDigits = preg_replace('/\D+/', '', $rawPhone);
                    } elseif (str_starts_with($rawPhone, '00')) {
                        $intlDigits = preg_replace('/\D+/', '', substr($rawPhone, 2));
                    }
                    $waReceiptText = implode("\n", [
                        'UCO Trace — Collection Delivery Receipt',
                        'Event: #' . $event->id . ' (' . substr($event->client_event_uuid, 0, 8) . ')',
                        'Vendor: ' . ($event->vendor?->name ?? 'N/A') . ' (' . ($event->vendor?->vendor_code ?? '') . ')',
                        'Collector: ' . ($event->collector?->name ?? 'N/A'),
                        'Container QR: ' . ($event->container?->qr_code ?? 'N/A'),
                        'Volume: ' . number_format($event->volume_liters, 1) . ' L (~' . number_format($event->computedKg(), 1) . ' kg)',
                        'Field FFA: ' . ($event->field_ffa_percent !== null ? $event->field_ffa_percent . '%' : 'N/A') . ' (' . str_replace('_', ' ', $event->field_device_type) . ')',
                        'Payment: ' . number_format($event->payment_amount, 2) . ' (' . strtoupper($event->payment_method) . ')',
                        'Date: ' . ($event->collected_at?->format('d M Y, H:i') ?? 'N/A'),
                    ]);
                    $waUrl = ($intlDigits && strlen($intlDigits) >= 8)
                        ? 'https://wa.me/' . $intlDigits . '?text=' . rawurlencode($waReceiptText)
                        : 'https://wa.me/?text=' . rawurlencode($waReceiptText);
                @endphp

                <div class="mt-5 pt-4 border-t border-[#E6E7E3] flex flex-wrap items-center justify-between gap-3">
                    <div class="text-xs">
                        <div class="font-bold text-[#141513]">Vendor Confirmation Receipt (Free WhatsApp / Copy)</div>
                        <div class="text-[11px] text-[#7A7D78]">
                            @if($rawPhone)
                                Primary Contact: {{ $primaryContact['name'] ?? 'Vendor' }} ({{ $rawPhone }})
                            @else
                                Opens WhatsApp Web/App with pre-filled pickup details (zero API cost).
                            @endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ $waUrl }}" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold hover:brightness-95 transition shadow-sm">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
                            </svg>
                            <span>Send via WhatsApp (Free)</span>
                        </a>
                        <button type="button"
                                onclick="copyVendorReceipt(this)"
                                data-receipt="{{ $waReceiptText }}"
                                class="px-4 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-90 transition">
                            Copy Receipt
                        </button>
                    </div>
                </div>
            </x-admin.panel>

            <!-- GPS Comparison Card -->
            <div class="bg-[#1A1C19] text-white rounded-[24px] p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-display font-bold text-base">GPS Verification (200m Threshold)</h3>
                    @if($event->gps_mismatch_flag)
                        <span class="px-3 py-1 rounded-full bg-amber-500 text-[#141513] text-xs font-bold">
                            Mismatch Flag: {{ number_format($event->gps_distance_meters ?? 0, 1) }} m
                        </span>
                    @else
                        <span class="px-3 py-1 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold">
                            Within Range ({{ number_format($event->gps_distance_meters ?? 0, 1) }} m)
                        </span>
                    @endif
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div class="p-4 rounded-2xl bg-[#272A25]">
                        <div class="text-[#A3A6A0]">Registered Vendor GPS</div>
                        <div class="font-mono text-sm mt-1">{{ $event->vendor?->gps_lat }}, {{ $event->vendor?->gps_lng }}</div>
                    </div>
                    <div class="p-4 rounded-2xl bg-[#272A25]">
                        <div class="text-[#A3A6A0]">Captured Pickup GPS (Accuracy ±{{ $event->gps_accuracy_meters ?? '?' }}m)</div>
                        <div class="font-mono text-sm mt-1">{{ $event->gps_lat }}, {{ $event->gps_lng }}</div>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <a href="https://maps.google.com/?q={{ $event->gps_lat }},{{ $event->gps_lng }}" target="_blank"
                               class="text-[#B6F500] underline">Open in Google Maps &rarr;</a>
                            <form method="POST" action="{{ route('admin.events.set-vendor-gps', $event) }}">
                                @csrf
                                <button type="submit"
                                        class="px-3 py-1 rounded-full bg-white text-[#141513] text-[11px] font-bold hover:opacity-90">
                                    Set Vendor GPS from this Pickup
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Photo Evidence -->
            <x-admin.panel>
                <h3 class="font-display font-bold text-base mb-4">Photo Evidence ({{ $event->photos->count() }})</h3>
                @if($event->photos->isEmpty())
                    <p class="text-xs text-[#7A7D78]">No photos uploaded for this event yet.</p>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @foreach($event->photos as $photo)
                            <div class="rounded-2xl overflow-hidden border border-[#E6E7E3] bg-[#F5F5F3]">
                                <img src="{{ route('admin.photos.show', $photo) }}" alt="{{ $photo->photo_type }}"
                                     class="w-full h-56 object-cover">
                                <div class="p-3 text-xs space-y-1">
                                    <div class="font-semibold capitalize">{{ str_replace('_', ' ', $photo->photo_type) }}</div>
                                    <div class="font-mono text-[10px] text-[#7A7D78] break-all">SHA-256: {{ $photo->sha256_hash }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-admin.panel>
        </div>

        <!-- Right Column: Append-Only Correction Form -->
        <div>
            <x-admin.panel class="sticky top-6">
                <h3 class="font-display font-bold text-base">Log Append-Only Correction</h3>
                <p class="text-xs text-[#7A7D78] mt-1 mb-4">
                    Original record #{{ $event->id }} cannot be edited or deleted. Submitting creates a new linked correction record.
                </p>

                @if($event->supersededBy)
                    <div class="p-4 rounded-2xl bg-[#F5F5F3] text-xs text-[#5D5F5B]">
                        Already superseded by #{{ $event->supersededBy->id }}. Open the latest record to log another correction.
                    </div>
                @else
                    <form method="POST" action="{{ route('admin.events.correction', $event) }}" class="space-y-3">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Corrected Volume (Liters) *</label>
                            <input type="number" step="0.01" name="volume_liters" value="{{ old('volume_liters', $event->volume_liters) }}" required
                                   class="w-full px-4 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Field FFA %</label>
                                <input type="number" step="0.01" name="field_ffa_percent" value="{{ old('field_ffa_percent', $event->field_ffa_percent) }}"
                                       class="w-full px-4 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Field MIU %</label>
                                <input type="number" step="0.01" name="field_miu_percent" value="{{ old('field_miu_percent', $event->field_miu_percent) }}"
                                       class="w-full px-4 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Vendor Payment *</label>
                                <input type="number" step="0.01" name="payment_amount" value="{{ old('payment_amount', $event->payment_amount) }}" required
                                       class="w-full px-4 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Method *</label>
                                <select name="payment_method" class="w-full px-3 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                                    @foreach(\App\Models\CollectionEvent::PAYMENT_METHODS as $pm)
                                        <option value="{{ $pm }}" @selected($event->payment_method === $pm)>{{ strtoupper($pm) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Dist (km)</label>
                                <input type="number" step="0.1" name="trip_distance_km" value="{{ old('trip_distance_km', $event->trip_distance_km) }}"
                                       class="w-full px-3 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Fuel Cost</label>
                                <input type="number" step="0.01" name="fuel_trip_cost" value="{{ old('fuel_trip_cost', $event->fuel_trip_cost) }}"
                                       class="w-full px-3 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Col. Pay</label>
                                <input type="number" step="0.01" name="collector_pay" value="{{ old('collector_pay', $event->collector_pay) }}"
                                       class="w-full px-3 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Payment Reference</label>
                            <input type="text" name="payment_reference" value="{{ old('payment_reference', $event->payment_reference) }}"
                                   class="w-full px-4 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Mandatory Correction Reason *</label>
                            <textarea name="correction_reason" rows="3" required minlength="10"
                                      placeholder="Explain why this correction is required (min 10 chars)..."
                                      class="w-full px-4 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">{{ old('correction_reason') }}</textarea>
                        </div>
                        <button type="submit" class="w-full py-2.5 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold hover:brightness-95 transition">
                            Append Correction Record
                        </button>
                    </form>
                @endif
            </x-admin.panel>
        </div>
    </div>

    <script>
        function copyVendorReceipt(btn) {
            const text = btn.getAttribute('data-receipt') || '';
            if (!navigator.clipboard) return;
            navigator.clipboard.writeText(text).then(() => {
                const prev = btn.textContent;
                btn.textContent = 'Copied!';
                setTimeout(() => { btn.textContent = prev; }, 1800);
            });
        }
    </script>
@endsection
