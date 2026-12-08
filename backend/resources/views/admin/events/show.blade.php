@extends('layouts.admin')

@section('title', 'Inspect Collection Event #' . $event->id)
@section('heading', 'Collection Event #' . $event->id)

@section('header_actions')
    <a href="{{ route('admin.events.index') }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-white border border-[#E6E7E3] text-xs font-semibold hover:bg-[#F5F5F3] transition shadow-sm">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="19" y1="12" x2="5" y2="12"></line>
            <polyline points="12 19 5 12 12 5"></polyline>
        </svg>
        <span>Back to Events</span>
    </a>
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Left Column: Custody Data, GPS Verification & Photo Evidence -->
        <div class="lg:col-span-7 xl:col-span-8 space-y-6">
            @if($event->supersedes_event_id)
                <div class="px-5 py-4 rounded-2xl bg-[#1A1C19] text-white text-sm flex items-center justify-between shadow-sm">
                    <div class="flex items-center gap-3">
                        <span class="w-2.5 h-2.5 rounded-full bg-[#B6F500]"></span>
                        <div>
                            <span class="font-semibold text-[#B6F500]">Correction Record:</span>
                            Supersedes original event <a href="{{ route('admin.events.show', $event->supersedes_event_id) }}" class="underline font-mono font-bold">#{{ $event->supersedes_event_id }}</a>.
                            <span class="text-[#A3A6A0]">Reason: {{ $event->correction_reason }}</span>
                        </div>
                    </div>
                </div>
            @endif

            @if($event->supersededBy)
                <div class="px-5 py-4 rounded-2xl bg-amber-50 border border-amber-300 text-amber-900 text-sm flex items-center justify-between shadow-sm">
                    <div class="flex items-center gap-3">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                        <div>
                            This original record is preserved for audit history and was superseded by
                            <a href="{{ route('admin.events.show', $event->supersededBy) }}" class="underline font-bold">#{{ $event->supersededBy->id }}</a>.
                        </div>
                    </div>
                </div>
            @endif

            <!-- Core Custody Summary -->
            <x-admin.panel>
                <!-- Header / Vendor Title Bar -->
                <div class="flex flex-wrap items-center justify-between gap-3 pb-5 border-b border-[#E6E7E3]">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full bg-[#1A1C19] text-[#B6F500] font-mono text-[11px] font-bold">
                                {{ $event->vendor?->vendor_code ?? 'VND-???' }}
                            </span>
                            <span class="font-mono text-xs text-[#7A7D78]">
                                UUID: <span class="text-[#141513] font-semibold">{{ $event->client_event_uuid }}</span>
                            </span>
                        </div>
                        <h2 class="font-display font-extrabold text-xl md:text-2xl mt-1 text-[#141513]">
                            {{ $event->vendor?->name ?? 'Unknown Vendor' }}
                        </h2>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if($event->confirmation?->status === 'disputed')
                            <x-admin.badge tone="red" dot>Vendor Disputed</x-admin.badge>
                        @elseif($event->confirmation?->status === 'confirmed')
                            <x-admin.badge tone="volt" dot>Vendor Confirmed</x-admin.badge>
                        @endif
                        @if($event->weighbridge_mismatch_flag)
                            <x-admin.badge tone="red" dot>Weighbridge Mismatch (&gt;5%)</x-admin.badge>
                        @endif
                        @if($event->gps_low_accuracy_flag)
                            <x-admin.badge tone="amber" dot>Low GPS Accuracy (&gt;100m)</x-admin.badge>
                        @endif
                        @if($event->inactive_vendor_flag)
                            <x-admin.badge tone="red" dot>Inactive Vendor Offline Pickup</x-admin.badge>
                        @endif
                        @if($event->volume_above_expected_flag)
                            <x-admin.badge tone="amber" dot>Above Expected Monthly Volume</x-admin.badge>
                        @endif
                        @if($event->container_overload_flag)
                            <x-admin.badge tone="amber" dot>Exceeds Container Cap ({{ number_format($event->container?->capacity_liters ?? 0, 0) }}L)</x-admin.badge>
                        @endif
                        @if($event->container_mismatch_flag)
                            <x-admin.badge tone="red" dot>Container Vendor Mismatch</x-admin.badge>
                        @endif
                        @if($event->inactive_container_flag)
                            <x-admin.badge tone="red" dot>Damaged / Retired Container</x-admin.badge>
                        @endif
                        @if($event->gps_is_mocked)
                            <x-admin.badge tone="red" dot>Mock GPS</x-admin.badge>
                        @endif
                        <x-admin.badge tone="dark">Immutable &bull; Append-Only</x-admin.badge>
                    </div>
                </div>

                <!-- 4 Top KPI Metric Cards -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3.5 mt-5">
                    <!-- Volume & Weight -->
                    <div class="p-4 rounded-2xl bg-[#B6F500] text-[#141513] shadow-sm flex flex-col justify-between">
                        <div class="text-[11px] font-bold text-[#141513]/75 uppercase tracking-wider">Volume &amp; Weight</div>
                        <div class="mt-2">
                            <div class="font-display font-extrabold text-2xl tracking-tight leading-none">
                                {{ number_format($event->volume_liters, 2) }} <span class="text-base font-bold">L</span>
                            </div>
                            <div class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-[#141513] text-[#B6F500] text-[11px] font-bold">
                                ~{{ number_format($event->computedKg(), 2) }} kg ({{ number_format((float) ($event->density_used ?? \App\Models\CollectionEvent::UCO_DENSITY_KG_PER_LITER), 2) }} kg/L)
                            </div>
                            @if($event->weighbridge_kg !== null)
                                <div class="mt-1 text-[11px] font-bold {{ $event->weighbridge_mismatch_flag ? 'text-rose-800' : 'text-[#141513]/80' }}">
                                    Weighbridge: {{ number_format($event->weighbridge_kg, 2) }} kg
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Field FFA / MIU -->
                    <div class="p-4 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3]/60 flex flex-col justify-between">
                        <div class="text-[11px] font-semibold text-[#7A7D78] uppercase tracking-wider">Field FFA / MIU</div>
                        <div class="mt-2">
                            <div class="font-display font-bold text-2xl tracking-tight leading-none text-[#141513]">
                                {{ $event->field_ffa_percent !== null ? $event->field_ffa_percent . '%' : 'N/A' }}
                            </div>
                            <div class="text-xs text-[#7A7D78] mt-1 font-medium">
                                {{ $event->field_miu_percent !== null ? $event->field_miu_percent . '% MIU' : 'MIU N/A' }}
                                @if($event->field_ffa_percent !== null && $event->field_ffa_percent > 5)
                                    <span class="text-amber-700 font-bold ml-1 text-[11px]">&bull; High FFA</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Testing Device -->
                    <div class="p-4 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3]/60 flex flex-col justify-between">
                        <div class="text-[11px] font-semibold text-[#7A7D78] uppercase tracking-wider">Testing Device</div>
                        <div class="mt-2">
                            <div class="font-display font-bold text-base md:text-lg text-[#141513] capitalize leading-snug">
                                {{ str_replace('_', ' ', $event->field_device_type) }}
                            </div>
                            <div class="text-[11px] text-[#7A7D78] mt-1">Field Verified</div>
                        </div>
                    </div>

                    <!-- Vendor Payment -->
                    <div class="p-4 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3]/60 flex flex-col justify-between">
                        <div class="text-[11px] font-semibold text-[#7A7D78] uppercase tracking-wider">Vendor Payment</div>
                        <div class="mt-2">
                            <div class="font-display font-bold text-2xl tracking-tight leading-none text-[#141513]">
                                {{ number_format($event->payment_amount, 2) }}
                            </div>
                            <div class="text-[11px] font-bold text-[#5D5F5B] uppercase mt-1">
                                {{ $event->payment_method }}
                                @if($event->payment_reference)
                                    <span class="text-[#7A7D78] font-normal normal-case">&bull; {{ $event->payment_reference }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Structured Custody Information Tiles -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5 mt-5">
                    <!-- Tile 1: Collector & Route -->
                    <div class="p-3.5 rounded-2xl bg-[#F9FAF8] border border-[#EBECE8] flex items-start gap-3">
                        <div class="w-8 h-8 rounded-full bg-[#1A1C19] text-[#B6F500] flex items-center justify-center shrink-0 mt-0.5 font-bold text-xs">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                        </div>
                        <div class="min-w-0 flex-1 text-xs">
                            <div class="text-[#7A7D78] font-semibold">Collector in Charge</div>
                            <div class="font-bold text-sm text-[#141513] mt-0.5 truncate">
                                {{ $event->collector?->name ?? 'Unassigned' }}
                            </div>
                            <div class="text-[11px] text-[#7A7D78] mt-0.5">
                                Assigned Zone: <span class="font-semibold text-[#141513]">{{ $event->collector?->assigned_area ?? 'General' }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Tile 2: Container Asset & Scan Method -->
                    <div class="p-3.5 rounded-2xl bg-[#F9FAF8] border border-[#EBECE8] flex items-start gap-3">
                        <div class="w-8 h-8 rounded-full bg-[#B6F500] text-[#141513] flex items-center justify-center shrink-0 mt-0.5 font-bold text-xs">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7" height="7"></rect>
                                <rect x="14" y="3" width="7" height="7"></rect>
                                <rect x="14" y="14" width="7" height="7"></rect>
                                <rect x="3" y="14" width="7" height="7"></rect>
                            </svg>
                        </div>
                        <div class="min-w-0 flex-1 text-xs">
                            <div class="text-[#7A7D78] font-semibold">Container QR Asset</div>
                            <div class="font-mono font-bold text-sm text-[#141513] mt-0.5 flex items-center gap-1.5">
                                <span>{{ $event->container?->qr_code ?? 'None' }}</span>
                                <span class="px-2 py-0.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-[10px] font-bold uppercase">{{ $event->handling_mode ?? 'swap' }}</span>
                            </div>
                            <div class="mt-1">
                                @if($event->scan_method === 'manual_fallback')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">
                                        Manual Fallback: {{ $event->fallback_reason ?: 'No camera' }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-[#EBFAD2] text-[#2D5A07] text-[10px] font-bold">
                                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                        Camera QR Scanned
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Tile 3: Timestamps Audit -->
                    <div class="p-3.5 rounded-2xl bg-[#F9FAF8] border border-[#EBECE8] flex items-start gap-3">
                        <div class="w-8 h-8 rounded-full bg-[#F0F1ED] text-[#5D5F5B] flex items-center justify-center shrink-0 mt-0.5 font-bold text-xs">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <polyline points="12 6 12 12 16 14"></polyline>
                            </svg>
                        </div>
                        <div class="min-w-0 flex-1 text-xs space-y-1">
                            <div>
                                <span class="text-[#7A7D78]">Collected At (Device):</span>
                                <span class="font-bold text-[#141513] ml-1">{{ $event->collected_at?->format('d M Y, H:i:s') ?? 'N/A' }}</span>
                            </div>
                            <div>
                                <span class="text-[#7A7D78]">Synced At (Server):</span>
                                <span class="font-semibold text-[#5D5F5B] ml-1">{{ $event->synced_at?->format('d M Y, H:i:s') ?? 'N/A' }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Tile 4: Trip Cost Inputs & Logistics -->
                    <div class="p-3.5 rounded-2xl bg-[#F9FAF8] border border-[#EBECE8] flex items-start gap-3">
                        <div class="w-8 h-8 rounded-full bg-[#F0F1ED] text-[#5D5F5B] flex items-center justify-center shrink-0 mt-0.5 font-bold text-xs">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="1" y="3" width="15" height="13"></rect>
                                <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                                <circle cx="5.5" cy="18.5" r="2.5"></circle>
                                <circle cx="18.5" cy="18.5" r="2.5"></circle>
                            </svg>
                        </div>
                        <div class="min-w-0 flex-1 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <div class="text-[#7A7D78] font-semibold">Trip Logistics &amp; Proportional Costs</div>
                                @if($event->dailyTrip)
                                    <a href="{{ route('admin.trips.index', ['collector_id' => $event->collector_id]) }}" class="text-[10px] font-bold underline text-[#141513]">View Trip</a>
                                @endif
                            </div>
                            @if(!empty($tripAllocation) && $tripAllocation['total_liters'] > 0 && ($event->dailyTrip->fuel_trip_cost > 0 || $event->dailyTrip->collector_pay > 0))
                                <div class="mt-1 flex flex-wrap items-center gap-1.5 font-mono text-[11px]">
                                    <span class="px-2 py-0.5 rounded-md bg-[#B6F500]/40 font-bold text-[#141513]">
                                        Share {{ number_format($tripAllocation['share_ratio'] * 100, 1) }}%
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-[#E6E7E3] text-[#141513]">
                                        Fuel: {{ number_format($tripAllocation['allocated_fuel'], 2) }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-[#E6E7E3] text-[#141513]">
                                        Pay: {{ number_format($tripAllocation['allocated_pay'], 2) }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-[#E6E7E3] text-[#5D5F5B]">
                                        {{ number_format($tripAllocation['allocated_distance_km'], 1) }} km
                                    </span>
                                </div>
                            @else
                                <div class="mt-1 flex flex-wrap items-center gap-2 font-mono text-[11px]">
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-[#E6E7E3] font-bold text-[#141513]">
                                        {{ $event->trip_distance_km !== null ? $event->trip_distance_km . ' km' : 'Dist: N/A' }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-[#E6E7E3] text-[#5D5F5B]">
                                        Fuel: {{ $event->fuel_trip_cost !== null ? number_format($event->fuel_trip_cost, 2) : '0.00' }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-[#E6E7E3] text-[#5D5F5B]">
                                        Col. Pay: {{ $event->collector_pay !== null ? number_format($event->collector_pay, 2) : '0.00' }}
                                    </span>
                                </div>
                            @endif
                            <div class="mt-1 text-[11px] text-[#7A7D78]">
                                Receipt Channel: <span class="font-bold text-[#141513] uppercase">{{ $event->receipt_channel ?: 'Pending / Not logged' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Featured Action Box: Vendor WhatsApp & Delivery Receipt -->
                @php
                    $primaryContact = $event->vendor?->primaryContact() ?? ($event->vendor?->contact_chain_json[0] ?? null);
                    $rawPhone = trim((string) ($primaryContact['phone'] ?? ''));
                    $intlDigits = null;
                    if (str_starts_with($rawPhone, '+')) {
                        $intlDigits = preg_replace('/\D+/', '', $rawPhone);
                    } elseif (str_starts_with($rawPhone, '00')) {
                        $intlDigits = preg_replace('/\D+/', '', substr($rawPhone, 2));
                    }
                    $confirmUrl = $event->confirmation ? route('confirm.show', $event->confirmation->token) : null;
                    $waLines = [
                        'UCO Trace — Collection Delivery Receipt',
                        'Event: #' . $event->id . ' (' . substr($event->client_event_uuid, 0, 8) . ')',
                        'Vendor: ' . ($event->vendor?->name ?? 'N/A') . ' (' . ($event->vendor?->vendor_code ?? '') . ')',
                        'Collector: ' . ($event->collector?->name ?? 'N/A'),
                        'Container QR: ' . ($event->container?->qr_code ?? 'N/A') . ' (' . strtoupper($event->handling_mode ?? 'swap') . ')',
                        'Volume: ' . number_format($event->volume_liters, 1) . ' L (~' . number_format($event->computedKg(), 1) . ' kg)',
                        'Field FFA: ' . ($event->field_ffa_percent !== null ? $event->field_ffa_percent . '%' : 'N/A') . ' (' . str_replace('_', ' ', $event->field_device_type) . ')',
                        'Payment: ' . number_format($event->payment_amount, 2) . ' (' . strtoupper($event->payment_method) . ')',
                        'Date: ' . ($event->collected_at?->format('d M Y, H:i') ?? 'N/A'),
                    ];
                    if ($confirmUrl) {
                        $waLines[] = 'Confirm or report incorrect details: ' . $confirmUrl;
                    }
                    $waReceiptText = implode("\n", $waLines);
                    $waUrl = ($intlDigits && strlen($intlDigits) >= 8)
                        ? 'https://wa.me/' . $intlDigits . '?text=' . rawurlencode($waReceiptText)
                        : 'https://wa.me/?text=' . rawurlencode($waReceiptText);
                @endphp

                <div class="mt-6 p-4 md:p-5 rounded-2xl bg-gradient-to-r from-[#F4FBE8] to-[#FFFFFF] border-2 border-[#D8F0B4] shadow-sm space-y-3">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div class="flex items-start gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-[#25D366] text-white flex items-center justify-center shrink-0 shadow-sm mt-0.5">
                                <svg class="w-5 h-5 fill-current" viewBox="0 0 24 24">
                                    <path d="M12.031 2C6.496 2 2 6.494 2 12.029c0 1.77.462 3.498 1.34 5.02L2 22l5.104-1.34a9.98 9.98 0 0 0 4.927 1.28h.004c5.534 0 10.029-4.495 10.029-10.031A9.97 9.97 0 0 0 12.031 2zm0 18.36a8.31 8.31 0 0 1-4.238-1.154l-.304-.18-3.149.827.84-3.07-.197-.315a8.29 8.29 0 0 1-1.272-4.439c0-4.597 3.742-8.338 8.32-8.338 2.222 0 4.31.866 5.88 2.436a8.27 8.27 0 0 1 2.435 5.885c0 4.598-3.742 8.34-8.316 8.34zm4.56-6.236c-.25-.125-1.478-.73-1.708-.813-.23-.083-.397-.125-.564.125-.167.25-.646.813-.792.98-.146.166-.292.187-.542.062a6.93 6.93 0 0 1-2.012-1.242 7.64 7.64 0 0 1-1.392-1.733c-.146-.25-.015-.385.11-.51.112-.112.25-.292.375-.438.125-.146.167-.25.25-.417.083-.167.042-.313-.02-.438-.063-.125-.564-1.36-.773-1.863-.203-.49-.41-.423-.564-.431l-.48-.008c-.166 0-.437.062-.666.312-.23.25-.875.855-.875 2.084 0 1.23.896 2.418 1.021 2.585.125.166 1.764 2.694 4.274 3.777.597.258 1.064.412 1.428.528.6.191 1.146.164 1.578.1.481-.072 1.478-.604 1.687-1.188.209-.584.209-1.084.146-1.188-.062-.104-.229-.167-.479-.292z"/>
                                </svg>
                            </div>
                            <div>
                                <div class="font-display font-bold text-sm text-[#141513]">
                                    Vendor Confirmation Receipt &amp; Signed Verification Link
                                </div>
                                <div class="text-xs text-[#5D5F5B] mt-0.5">
                                    @if($rawPhone)
                                        Primary Contact: <span class="font-bold text-[#141513]">{{ $primaryContact['name'] ?? 'Vendor' }}</span>
                                        <span class="font-mono font-semibold text-[#2D5A07]">({{ $rawPhone }})</span>
                                    @else
                                        <span class="text-[#7A7D78]">Opens WhatsApp Web/App with pre-filled pickup details + vendor confirmation URL.</span>
                                    @endif
                                    @if(isset($receiptLogs) && $receiptLogs->isNotEmpty())
                                        <div class="text-[11px] font-semibold text-[#2D5A07] mt-1" id="receipt-audit-status">
                                            Last Dispatched: {{ $receiptLogs->first()->created_at?->format('d M Y, H:i') }} ({{ $receiptLogs->first()->actor?->name ?? 'Admin' }})
                                        </div>
                                    @else
                                        <div class="text-[11px] font-semibold text-[#2D5A07] mt-1 hidden" id="receipt-audit-status"></div>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 w-full md:w-auto shrink-0">
                            <a href="{{ $waUrl }}" target="_blank" rel="noopener"
                               onclick="logReceiptDispatch('whatsapp')"
                               class="flex-1 md:flex-none justify-center inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold hover:brightness-95 transition shadow-sm">
                                <svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 24 24">
                                    <path d="M12.031 2C6.496 2 2 6.494 2 12.029c0 1.77.462 3.498 1.34 5.02L2 22l5.104-1.34a9.98 9.98 0 0 0 4.927 1.28h.004c5.534 0 10.029-4.495 10.029-10.031A9.97 9.97 0 0 0 12.031 2zm0 18.36a8.31 8.31 0 0 1-4.238-1.154l-.304-.18-3.149.827.84-3.07-.197-.315a8.29 8.29 0 0 1-1.272-4.439c0-4.597 3.742-8.338 8.32-8.338 2.222 0 4.31.866 5.88 2.436a8.27 8.27 0 0 1 2.435 5.885c0 4.598-3.742 8.34-8.316 8.34zm4.56-6.236c-.25-.125-1.478-.73-1.708-.813-.23-.083-.397-.125-.564.125-.167.25-.646.813-.792.98-.146.166-.292.187-.542.062a6.93 6.93 0 0 1-2.012-1.242 7.64 7.64 0 0 1-1.392-1.733c-.146-.25-.015-.385.11-.51.112-.112.25-.292.375-.438.125-.146.167-.25.25-.417.083-.167.042-.313-.02-.438-.063-.125-.564-1.36-.773-1.863-.203-.49-.41-.423-.564-.431l-.48-.008c-.166 0-.437.062-.666.312-.23.25-.875.855-.875 2.084 0 1.23.896 2.418 1.021 2.585.125.166 1.764 2.694 4.274 3.777.597.258 1.064.412 1.428.528.6.191 1.146.164 1.578.1.481-.072 1.478-.604 1.687-1.188.209-.584.209-1.084.146-1.188-.062-.104-.229-.167-.479-.292z"/>
                                </svg>
                                <span>Send via WhatsApp (Free)</span>
                            </a>
                            <button type="button"
                                    onclick="copyVendorReceipt(this)"
                                    data-receipt="{{ $waReceiptText }}"
                                    class="flex-1 md:flex-none justify-center inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:bg-[#272A25] transition shadow-sm">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                </svg>
                                <span>Copy Receipt</span>
                            </button>
                        </div>
                    </div>

                    @if($event->confirmation)
                        <div class="pt-3 border-t border-[#D8F0B4]/80 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div>
                                <span class="font-bold text-[#141513]">Vendor Portal Reply:</span>
                                @if($event->confirmation->status === 'confirmed')
                                    <span class="font-bold text-[#2D5A07]">Confirmed on {{ $event->confirmation->responded_at?->format('d M Y, H:i') }}</span>
                                @elseif($event->confirmation->status === 'disputed')
                                    <span class="font-bold text-rose-700">Disputed: {{ $event->confirmation->dispute_reason }}</span>
                                @else
                                    <span class="text-[#5D5F5B]">Pending (expires {{ $event->confirmation->expires_at?->format('d M Y') }})</span>
                                @endif
                            </div>
                            <a href="{{ $confirmUrl }}" target="_blank" rel="noopener" class="font-mono text-[11px] font-bold underline text-[#141513]">
                                Open Confirm Link &rarr;
                            </a>
                        </div>
                    @endif
                </div>
            </x-admin.panel>

            <!-- GPS Comparison & Verification Card -->
            <div class="bg-[#1A1C19] text-white rounded-[24px] p-6 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-full bg-[#272A25] flex items-center justify-center text-[#B6F500]">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="2" y1="12" x2="22" y2="12"></line>
                                <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="font-display font-bold text-base text-white">GPS Verification</h3>
                            <div class="text-[11px] text-[#A3A6A0]">{{ (int) \App\Models\AppSetting::gpsThresholdMeters() }}m Maximum Radius Threshold</div>
                        </div>
                    </div>
                    @if($event->gps_mismatch_flag)
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-500 text-[#141513] text-xs font-bold shadow-sm">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                            Mismatch Flag: {{ number_format($event->gps_distance_meters ?? 0, 1) }} m
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold shadow-sm">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            Within Range ({{ number_format($event->gps_distance_meters ?? 0, 1) }} m)
                        </span>
                    @endif
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <!-- Registered Vendor GPS -->
                    <div class="p-4 rounded-2xl bg-[#272A25] border border-white/5 flex flex-col justify-between">
                        <div>
                            <div class="text-[#A3A6A0] font-semibold text-[11px] uppercase tracking-wider">Registered Vendor Location</div>
                            <div class="font-mono text-sm mt-1.5 font-bold text-white">
                                {{ $event->vendor?->gps_lat ?? 'N/A' }}, {{ $event->vendor?->gps_lng ?? 'N/A' }}
                            </div>
                        </div>
                        <div class="text-[11px] text-[#A3A6A0] mt-3">
                            Vendor Onboarding GPS coordinates
                        </div>
                    </div>

                    <!-- Captured Pickup GPS -->
                    <div class="p-4 rounded-2xl bg-[#272A25] border border-white/5 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between">
                                <span class="text-[#A3A6A0] font-semibold text-[11px] uppercase tracking-wider">Captured Pickup GPS</span>
                                <span class="text-[10px] px-2 py-0.5 rounded-full bg-white/10 text-[#B6F500] font-mono">
                                    Accuracy &plusmn;{{ $event->gps_accuracy_meters ?? '?' }}m
                                </span>
                            </div>
                            <div class="font-mono text-sm mt-1.5 font-bold text-white">
                                {{ $event->gps_lat }}, {{ $event->gps_lng }}
                            </div>
                        </div>
                        <div class="mt-4 flex flex-wrap items-center gap-2">
                            <a href="https://maps.google.com/?q={{ $event->gps_lat }},{{ $event->gps_lng }}" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full bg-white/10 text-[#B6F500] text-xs font-semibold hover:bg-white/20 transition">
                                <span>Open Maps</span>
                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                            </a>
                            <form method="POST" action="{{ route('admin.events.set-vendor-gps', $event) }}">
                                @csrf
                                <button type="submit"
                                        class="inline-flex items-center gap-1 px-3.5 py-1.5 rounded-full bg-white text-[#141513] text-xs font-bold hover:bg-[#B6F500] transition shadow-sm">
                                    <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 2v20M2 12h20"></path></svg>
                                    <span>Set Vendor GPS from this Pickup</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Photo Evidence Section -->
            <x-admin.panel>
                <div class="flex items-center justify-between pb-4 border-b border-[#E6E7E3] mb-4">
                    <div class="flex items-center gap-2">
                        <h3 class="font-display font-bold text-base text-[#141513]">Photo Evidence</h3>
                        <span class="px-2 py-0.5 rounded-full bg-[#1A1C19] text-white text-[11px] font-bold">
                            {{ $event->photos->count() }}
                        </span>
                    </div>
                    <span class="text-xs text-[#7A7D78]">Tamper-evident SHA-256 Hashes</span>
                </div>

                @if($event->photos->isEmpty())
                    <div class="p-8 rounded-2xl bg-[#F5F5F3] text-center text-xs text-[#7A7D78]">
                        <svg class="w-8 h-8 mx-auto text-[#A3A6A0] mb-2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                            <circle cx="8.5" cy="8.5" r="1.5"></circle>
                            <polyline points="21 15 16 10 5 21"></polyline>
                        </svg>
                        No photographic evidence logged for this event.
                    </div>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @foreach($event->photos as $photo)
                            <div class="rounded-2xl overflow-hidden border border-[#E6E7E3] bg-[#F5F5F3] group hover:border-[#141513] transition shadow-sm">
                                <a href="{{ route('admin.photos.show', $photo) }}" target="_blank" class="block relative overflow-hidden bg-black/5">
                                    <img src="{{ route('admin.photos.show', $photo) }}" alt="{{ $photo->photo_type }}"
                                         class="w-full h-56 object-cover group-hover:scale-105 transition duration-300">
                                    <div class="absolute inset-0 bg-black/30 opacity-0 group-hover:opacity-100 transition flex items-center justify-center text-white text-xs font-bold gap-1">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>
                                        <span>View Full Resolution</span>
                                    </div>
                                </a>
                                <div class="p-3 text-xs space-y-1 bg-white">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold text-[#141513] capitalize">
                                            {{ str_replace('_', ' ', $photo->photo_type) }}
                                        </span>
                                        <span class="text-[10px] text-[#7A7D78] font-mono">
                                            #{{ $photo->id }}
                                        </span>
                                    </div>
                                    <div class="font-mono text-[10px] text-[#7A7D78] truncate" title="{{ $photo->sha256_hash }}">
                                        SHA-256: {{ $photo->sha256_hash }}
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-admin.panel>

            <!-- Phase 2 Lineage Cross-Link: Batches Using This Collection (FR-A14) -->
            <x-admin.panel>
                <div class="flex items-center justify-between pb-3 border-b border-[#E6E7E3] mb-4">
                    <div class="flex items-center gap-2">
                        <h3 class="font-display font-bold text-base text-[#141513]">Batches Using This Collection</h3>
                        <span class="px-2 py-0.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-[11px] font-bold">
                            {{ $event->batchAllocations->count() }}
                        </span>
                    </div>
                    <a href="{{ route('admin.batches.create', ['search' => $event->id]) }}" class="text-xs font-bold underline text-[#141513]">Create Batch &rarr;</a>
                </div>
                @if($event->batchAllocations->isEmpty())
                    <div class="py-5 text-center text-xs text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">Not allocated to any batch yet.</div>
                @else
                    <div class="space-y-2.5">
                        @foreach($event->batchAllocations as $alloc)
                            @php
                                $b = $alloc->batch;
                                $effLoc = $b?->latestEffectiveResult?->storageLocation?->name ?? $b?->storageLocation?->name ?? '-';
                            @endphp
                            @if($b)
                                <div class="flex flex-wrap items-center justify-between gap-2 p-3 rounded-2xl bg-[#F5F5F3] text-xs">
                                    <div>
                                        <div class="font-mono font-bold text-[#141513]">{{ $b->batch_code }}</div>
                                        <div class="text-[#7A7D78]">
                                            {{ $b->modeLabel() }} &bull; {{ $effLoc }} &bull; Allocated: <span class="font-semibold text-[#141513]">{{ number_format($alloc->liters_allocated, 2) }} L</span>
                                        </div>
                                    </div>
                                    <a href="{{ route('admin.batches.show', $b) }}" class="px-3 py-1 rounded-full bg-[#1A1C19] text-white font-bold hover:bg-[#B6F500] hover:text-[#141513] transition">Open Batch</a>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endif
            </x-admin.panel>
        </div>

        <!-- Right Column: Append-Only Correction Audit Form -->
        <div class="lg:col-span-5 xl:col-span-4">
            <x-admin.panel class="sticky top-6 shadow-sm border border-[#E6E7E3]">
                <div class="flex items-center gap-2 pb-3 border-b border-[#E6E7E3] mb-4">
                    <div class="w-7 h-7 rounded-full bg-[#1A1C19] text-[#B6F500] flex items-center justify-center shrink-0">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                    </div>
                    <div>
                        <h3 class="font-display font-bold text-base text-[#141513]">Log Append-Only Correction</h3>
                        <div class="text-[11px] text-[#7A7D78]">Immutable Chain of Custody</div>
                    </div>
                </div>

                <div class="p-3 rounded-xl bg-[#F9FAF8] border border-[#EBECE8] text-xs text-[#5D5F5B] mb-4">
                    Original record <span class="font-mono font-bold text-[#141513]">#{{ $event->id }}</span> cannot be edited or deleted. Submitting creates a linked correction record while preserving full audit history.
                </div>

                @if($event->supersededBy)
                    <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-900 font-medium">
                        Already superseded by <a href="{{ route('admin.events.show', $event->supersededBy) }}" class="underline font-bold">#{{ $event->supersededBy->id }}</a>. Open the latest record to log another correction.
                    </div>
                @else
                    <form method="POST" action="{{ route('admin.events.correction', $event) }}" class="space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-bold text-[#141513] mb-1">
                                Corrected Volume (Liters) <span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="number" step="0.01" min="0.01" max="50000" name="volume_liters" value="{{ old('volume_liters', $event->volume_liters) }}" required
                                       class="w-full pl-4 pr-10 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                                <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs font-bold text-[#7A7D78]">L</span>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Field FFA %</label>
                                <input type="number" step="0.01" min="0" max="100" name="field_ffa_percent" value="{{ old('field_ffa_percent', $event->field_ffa_percent) }}"
                                       class="w-full px-3 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Field MIU %</label>
                                <input type="number" step="0.01" min="0" max="100" name="field_miu_percent" value="{{ old('field_miu_percent', $event->field_miu_percent) }}"
                                       class="w-full px-3 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Vendor Payment *</label>
                                <input type="number" step="0.01" min="0" max="1000000" name="payment_amount" value="{{ old('payment_amount', $event->payment_amount) }}" required
                                       class="w-full px-3 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Method *</label>
                                <select name="payment_method" class="w-full px-3 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                                    @foreach(\App\Models\CollectionEvent::PAYMENT_METHODS as $pm)
                                        <option value="{{ $pm }}" @selected($event->payment_method === $pm)>{{ strtoupper($pm) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#5D5F5B] uppercase tracking-wider mb-1.5">
                                Trip Logistics &amp; Cost Inputs
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <div>
                                    <label class="block text-[10px] text-[#7A7D78] mb-0.5">Dist (km)</label>
                                    <input type="number" step="0.1" min="0" max="10000" name="trip_distance_km" value="{{ old('trip_distance_km', $event->trip_distance_km) }}" placeholder="0.0"
                                           class="w-full px-2.5 py-1.5 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                                </div>
                                <div>
                                    <label class="block text-[10px] text-[#7A7D78] mb-0.5">Fuel Cost</label>
                                    <input type="number" step="0.01" min="0" max="1000000" name="fuel_trip_cost" value="{{ old('fuel_trip_cost', $event->fuel_trip_cost) }}" placeholder="0.00"
                                           class="w-full px-2.5 py-1.5 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                                </div>
                                <div>
                                    <label class="block text-[10px] text-[#7A7D78] mb-0.5">Col. Pay</label>
                                    <input type="number" step="0.01" min="0" max="1000000" name="collector_pay" value="{{ old('collector_pay', $event->collector_pay) }}" placeholder="0.00"
                                           class="w-full px-2.5 py-1.5 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Payment Reference</label>
                            <input type="text" name="payment_reference" value="{{ old('payment_reference', $event->payment_reference) }}"
                                   placeholder="e.g. MOMO-TRX-88219"
                                   class="w-full px-3 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-[#141513] mb-1">
                                Mandatory Correction Reason <span class="text-red-500">*</span>
                            </label>
                            <textarea name="correction_reason" rows="3" required minlength="10"
                                      placeholder="Explain why this correction is required (min 10 characters)..."
                                      class="w-full px-3 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white transition">{{ old('correction_reason') }}</textarea>
                            <div class="text-[10px] text-[#7A7D78] mt-1">Audit log records reason permanently.</div>
                        </div>

                        <button type="submit" class="w-full py-3 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold hover:brightness-95 transition shadow-sm flex items-center justify-center gap-1.5">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <span>Append Correction Record</span>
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
                const prev = btn.innerHTML;
                btn.innerHTML = '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg><span>Copied!</span>';
                setTimeout(() => { btn.innerHTML = prev; }, 1800);
            });
            logReceiptDispatch('clipboard');
        }

        function logReceiptDispatch(channel) {
            fetch("{{ route('admin.events.receipt-dispatched', $event) }}", {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': "{{ csrf_token() }}",
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ channel })
            }).then((r) => r.ok ? r.json() : null).then((data) => {
                const el = document.getElementById('receipt-audit-status');
                if (data && data.timestamp && el) {
                    el.textContent = `Last Dispatched: ${data.timestamp} (Logged in Audit Trail)`;
                    el.classList.remove('hidden');
                }
            }).catch(() => {});
        }
    </script>
@endsection
