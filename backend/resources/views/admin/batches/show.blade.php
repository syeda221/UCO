@extends('layouts.admin')

@section('title', $batch->batch_code)
@section('heading', 'Batch ' . $batch->batch_code)

@section('header_actions')
    <a href="{{ route('admin.batches.index') }}"
       class="px-4 py-2 rounded-full bg-white border border-[#E6E7E3] text-[#141513] text-xs font-bold hover:bg-[#F5F5F3] transition">
        &larr; All Batches
    </a>
@endsection

@section('content')
    @php
        $eff = $batch->latestEffectiveResult;
        $effLiters = $eff?->total_liters ?? $batch->total_liters;
        $effKg = $eff?->total_kg ?? $batch->total_kg;
        $effCount = $eff?->collection_count ?? $batch->collection_count;
        $effVendorsCount = $eff?->vendor_count ?? $batch->vendor_count;
        $effFfa = $eff?->weighted_ffa ?? $batch->weighted_ffa;
        $effMiu = $eff?->weighted_miu ?? $batch->weighted_miu;
        $effMissingPct = $eff?->readings_missing_pct ?? $batch->readings_missing_pct;
        $effAnimalOrigin = $eff?->has_animal_origin ?? $batch->has_animal_origin;
        $effLocation = $eff?->storageLocation ?? $batch->storageLocation;
        $effVendorSummaries = $eff?->effective_vendor_summaries_json ?? $batch->vendorSummaries->toArray();
        $hasCorrections = $batch->corrections->isNotEmpty();

        $activeRows = collect($effectiveLineage)->filter(fn ($r) => ! $r['is_removed']);
        $gpsCount = $activeRows->where('gps_mismatch_flag', true)->count();
        $overVolCount = $activeRows->where('volume_above_expected_flag', true)->count();
        $wbMismatchCount = $activeRows->where('weighbridge_mismatch_flag', true)->count();
        $wbTotalKg = $activeRows->whereNotNull('weighbridge_kg')->sum('weighbridge_kg');
        $wbCount = $activeRows->whereNotNull('weighbridge_kg')->count();
        $aoVendorNames = collect($effVendorSummaries)->where('has_animal_origin_snapshot', true)->pluck('vendor_name_snapshot')->all();
    @endphp

    <div class="space-y-6">
        <!-- FR-C04 No Active Retained Sample Warning -->
        @if(!$hasActiveSample && $effLiters > 0)
            <div class="p-4 sm:p-5 rounded-[22px] bg-amber-50 border border-amber-300 flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-1 text-xs text-amber-950">
                    <div class="font-bold text-sm">No active retained sample recorded</div>
                    <div>Record a retained sample bottle (Sample ID + Sample Store location) for this batch. This reminder does not block operations.</div>
                </div>
                <a href="#retained-samples-panel" onclick="showBatchTab('samples')" class="px-4 py-2 rounded-lg bg-[#1A1C19] text-[#B6F500] text-xs font-bold">Record Sample</a>
            </div>
        @endif

        <!-- FR-A19 Pending Source Correction Banner -->
        @if(!empty($pendingSourceCorrections))
            <div class="p-4 sm:p-5 rounded-[22px] bg-amber-50 border border-amber-300 flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-1 text-xs text-amber-950">
                    <div class="font-bold text-sm">Warning: Source Collection Corrected in Phase 1</div>
                    <div>
                        Collection(s)
                        <span class="font-mono font-bold">
                            {{ collect($pendingSourceCorrections)->map(fn ($r) => '#' . $r['collection_event_id'])->implode(', ') }}
                        </span>
                        were later superseded by a Phase 1 correction record. Log a batch correction (`change_liters` / `remove_collection`) or log `source_reviewed` with a review note below.
                    </div>
                </div>
                <a href="#batch-correction-panel" onclick="showBatchTab('corrections')" class="px-4 py-2 rounded-lg bg-[#1A1C19] text-[#B6F500] text-xs font-bold">Review / Correct</a>
            </div>
        @endif

        <!-- Summary KPI Strip (FR-A11) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <x-admin.kpi-card label="Effective Volume" :value="number_format($effLiters, 2) . ' L'" :sub="number_format($effKg, 2) . ' kg (' . $batch->modeLabel() . ')'" variant="volt" />
            <x-admin.kpi-card label="Storage & Status" :value="$batch->currentStatusLabel()" :sub="$effLocation?->code . ' — ' . $effLocation?->name" />
            <x-admin.kpi-card label="Effective Quality" :value="'FFA ' . ($effFfa !== null ? number_format($effFfa, 2) . '%' : 'N/A')" :sub="'MIU: ' . ($effMiu !== null ? number_format($effMiu, 2) . '%' : 'N/A') . ($effMissingPct > 0 ? ' • Missing: ' . number_format($effMissingPct, 1) . '%' : '')" />
            <x-admin.kpi-card label="Origin & Lineage" :value="$effAnimalOrigin ? 'Animal Origin' : 'Plant/UCO Only'" :alert="$effAnimalOrigin" :sub="$effCount . ' collections • ' . $effVendorsCount . ' vendors'" />
        </div>

        @if($hasCorrections)
            <div class="p-4 rounded-2xl bg-[#F9FAF8] border border-[#E6E7E3] text-xs flex flex-wrap items-center justify-between gap-2">
                <div>
                    <x-admin.badge tone="amber">Corrected Batch</x-admin.badge>
                    <span class="ml-2 text-[#5D5F5B]">
                        Original at creation: <strong class="font-mono text-[#141513]">{{ number_format($batch->total_liters, 2) }} L / {{ number_format($batch->total_kg, 2) }} kg</strong>
                        (FFA {{ $batch->weighted_ffa !== null ? number_format($batch->weighted_ffa, 2) . '%' : 'N/A' }}, {{ $batch->storageLocation?->name }})
                    </span>
                </div>
                <div class="text-[#7A7D78]">Created {{ $batch->created_at?->format('d M Y, H:i') }} GMT by {{ $batch->creator?->name ?? '-' }}</div>
            </div>
        @endif

        <!-- Clean Tab Navigation -->
        <div class="flex flex-wrap items-center gap-2 p-1.5 rounded-2xl bg-white border border-[#E6E7E3] shadow-sm">
            <button type="button" onclick="showBatchTab('overview')" data-tab-btn="overview"
                    class="batch-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition bg-[#1A1C19] text-[#B6F500]">
                Overview &amp; Quality
            </button>
            <button type="button" onclick="showBatchTab('collections')" data-tab-btn="collections"
                    class="batch-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition text-[#5D5F5B] hover:bg-[#F5F5F3]">
                Collections ({{ $activeRows->count() }})
            </button>
            <button type="button" onclick="showBatchTab('samples')" data-tab-btn="samples"
                    class="batch-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition text-[#5D5F5B] hover:bg-[#F5F5F3]">
                Retained Samples ({{ $batch->retainedSamples->count() }})
            </button>
            <button type="button" onclick="showBatchTab('lab')" data-tab-btn="lab"
                    class="batch-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition text-[#5D5F5B] hover:bg-[#F5F5F3]">
                Lab Results ({{ $batch->labResults->count() }})
            </button>
            <button type="button" onclick="showBatchTab('corrections')" data-tab-btn="corrections"
                    class="batch-tab-btn px-4 py-2 rounded-xl text-xs font-bold transition text-[#5D5F5B] hover:bg-[#F5F5F3]">
                Corrections &amp; Audit ({{ $batch->corrections->count() }})
            </button>
        </div>

        <div class="space-y-6">
            <!-- TAB 1: Overview & Quality -->
            <div data-batch-tab="overview" class="space-y-6">
                <!-- Quality & Vendor Breakdown (FR-B01..B07) -->
                <x-admin.panel>
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-[#E6E7E3] mb-4">
                        <div>
                            <h3 class="font-display font-bold text-base text-[#141513]">Quality Profile &amp; Vendor Lineage</h3>
                            <p class="text-[11px] text-[#7A7D78]">Volume-weighted field FFA/MIU per vendor from immutable creation snapshots.</p>
                        </div>
                        @if($effAnimalOrigin)
                            <x-admin.badge tone="red">Animal Origin: {{ implode(', ', $aoVendorNames) }}</x-admin.badge>
                        @endif
                    </div>

                    @if($effMissingPct > 0)
                        <div class="mb-3 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 font-medium">
                            Readings missing for <strong>{{ number_format($effMissingPct, 2) }}%</strong> of effective litres (excluded from weighted averages).
                        </div>
                    @endif

                    <div class="mb-4 flex flex-wrap gap-2 text-xs">
                        <span class="px-3 py-1 rounded-full bg-[#F5F5F3] font-medium">GPS Mismatch: <strong>{{ $gpsCount }}</strong></span>
                        <span class="px-3 py-1 rounded-full bg-[#F5F5F3] font-medium">Over Expected: <strong>{{ $overVolCount }}</strong></span>
                        <span class="px-3 py-1 rounded-full bg-[#F5F5F3] font-medium">Weighbridge Mismatch: <strong>{{ $wbMismatchCount }}</strong></span>
                        @if($wbCount > 0)
                            <span class="px-3 py-1 rounded-full bg-[#F5F5F3] font-mono">Source Weighbridge Sum: <strong>{{ number_format($wbTotalKg, 2) }} kg</strong> ({{ $wbCount }} pickups)</span>
                        @endif
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#F9FAF8] border-b border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px]">
                                <tr>
                                    <th class="py-2.5 px-3">Vendor (Snapshot)</th>
                                    <th class="py-2.5 px-3">Origin</th>
                                    <th class="py-2.5 px-3">Effective Litres / kg</th>
                                    <th class="py-2.5 px-3">Share</th>
                                    <th class="py-2.5 px-3">Weighted FFA</th>
                                    <th class="py-2.5 px-3">Weighted MIU</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#F0F1EE]">
                                @foreach($effVendorSummaries as $v)
                                    <tr>
                                        <td class="py-2.5 px-3">
                                            <a href="{{ route('admin.vendors.edit', $v['vendor_id']) }}" class="font-semibold text-[#141513] underline">{{ $v['vendor_name_snapshot'] }}</a>
                                            <span class="font-mono text-[11px] text-[#7A7D78]">({{ $v['vendor_code_snapshot'] }} &bull; {{ ucfirst($v['vendor_tier_snapshot']) }})</span>
                                        </td>
                                        <td class="py-2.5 px-3">
                                            @if(!empty($v['has_animal_origin_snapshot']))
                                                <x-admin.badge tone="red">Animal Origin</x-admin.badge>
                                            @else
                                                <x-admin.badge tone="green">Non-Animal</x-admin.badge>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-3 font-mono font-bold">{{ number_format($v['liters'], 2) }} L <span class="font-normal text-[#7A7D78]">({{ number_format($v['kg'], 2) }} kg)</span></td>
                                        <td class="py-2.5 px-3 font-mono">{{ number_format($v['share_pct'], 2) }}%</td>
                                        <td class="py-2.5 px-3 font-mono">{{ $v['weighted_ffa'] !== null ? number_format($v['weighted_ffa'], 2) . '%' : 'N/A' }}</td>
                                        <td class="py-2.5 px-3 font-mono">{{ $v['weighted_miu'] !== null ? number_format($v['weighted_miu'], 2) . '%' : 'N/A' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-admin.panel>
            </div>

            <!-- TAB 2: Collections -->
            <div data-batch-tab="collections" class="hidden space-y-6">
                <!-- Collections & Lineage Table (FR-A13, FR-A18) -->
                <x-admin.panel>
                    <h3 class="font-display font-bold text-base text-[#141513] mb-3">Contributing Collections ({{ count($effectiveLineage) }})</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#F9FAF8] border-b border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px]">
                                <tr>
                                    <th class="py-2.5 px-3">Collection</th>
                                    <th class="py-2.5 px-3">Vendor &amp; Collector</th>
                                    <th class="py-2.5 px-3">Original Alloc</th>
                                    <th class="py-2.5 px-3">Effective Alloc</th>
                                    <th class="py-2.5 px-3">Field FFA / MIU</th>
                                    <th class="py-2.5 px-3">Status / Flags</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#F0F1EE]">
                                @foreach($effectiveLineage as $row)
                                    @php $evt = $row['batch_collection']->collectionEvent; @endphp
                                    <tr class="{{ $row['is_removed'] ? 'bg-[#F5F5F3]/70 text-[#7A7D78]' : '' }}">
                                        <td class="py-2.5 px-3">
                                            <a href="{{ route('admin.events.show', $row['collection_event_id']) }}" class="font-mono font-bold text-[#141513] underline">
                                                #{{ $row['collection_event_id'] }}
                                            </a>
                                            <div class="text-[11px] text-[#7A7D78]">{{ $evt?->collected_at?->format('d M Y') }}</div>
                                        </td>
                                        <td class="py-2.5 px-3">
                                            <div class="font-semibold">{{ $row['vendor_name'] }}</div>
                                            <div class="text-[11px] text-[#7A7D78]">{{ $evt?->collector?->name ?? '-' }}</div>
                                        </td>
                                        <td class="py-2.5 px-3 font-mono">{{ number_format($row['original_liters'], 2) }} L</td>
                                        <td class="py-2.5 px-3 font-mono font-bold">
                                            @if($row['is_removed'])
                                                <span class="line-through">0.00 L</span> (Removed)
                                            @else
                                                {{ number_format($row['liters'], 2) }} L
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-3 font-mono">
                                            {{ $row['field_ffa_percent'] !== null ? number_format($row['field_ffa_percent'], 2) . '%' : 'N/A' }}
                                            /
                                            {{ $row['field_miu_percent'] !== null ? number_format($row['field_miu_percent'], 2) . '%' : 'N/A' }}
                                        </td>
                                        <td class="py-2.5 px-3">
                                            <div class="flex flex-wrap gap-1">
                                                @if($row['is_source_superseded'])
                                                    <x-admin.badge tone="amber">Source Corrected (#{{ $row['superseded_by_id'] }})</x-admin.badge>
                                                @endif
                                                @if($row['gps_mismatch_flag']) <x-admin.badge tone="amber">GPS</x-admin.badge> @endif
                                                @if($row['volume_above_expected_flag']) <x-admin.badge tone="amber">Over Vol</x-admin.badge> @endif
                                                @if($row['weighbridge_mismatch_flag']) <x-admin.badge tone="amber">WB</x-admin.badge> @endif
                                                @if($row['disputed_acknowledged']) <x-admin.badge tone="red">Disputed Ack</x-admin.badge> @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-admin.panel>
            </div>

            <!-- TAB 5: Corrections & Audit -->
            <div data-batch-tab="corrections" class="hidden space-y-6">
                <!-- Batch Correction History + Status History + Audit Trail -->
                <x-admin.panel>
                    <h3 class="font-display font-bold text-base text-[#141513] mb-3">Corrections, Status History &amp; Audit Trail</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div class="space-y-2">
                            <div class="font-bold text-[#5D5F5B] uppercase text-[10px]">Batch Corrections ({{ $batch->corrections->count() }})</div>
                            @forelse($batch->corrections as $corr)
                                <div class="p-3 rounded-2xl bg-[#F5F5F3] space-y-1">
                                    <div class="flex items-center justify-between font-bold text-[#141513]">
                                        <span>#{{ $corr->id }} &bull; {{ str_replace('_', ' ', $corr->type) }}</span>
                                        <span class="font-mono text-[10px] text-[#7A7D78]">{{ $corr->created_at?->format('d M Y, H:i') }}</span>
                                    </div>
                                    <div class="text-[#5D5F5B]">{{ $corr->reason }}</div>
                                    <div class="text-[10px] text-[#7A7D78]">By {{ $corr->creator?->name ?? '-' }}</div>
                                </div>
                            @empty
                                <div class="p-3 rounded-2xl bg-[#F5F5F3] text-[#7A7D78]">No corrections logged — batch stands as originally created.</div>
                            @endforelse
                        </div>

                        <div class="space-y-2">
                            <div class="font-bold text-[#5D5F5B] uppercase text-[10px]">Status History &amp; Audit ({{ $auditLogs->count() }})</div>
                            @foreach($batch->statusHistories as $sh)
                                <div class="p-3 rounded-2xl bg-[#F9FAF8] border border-[#E6E7E3] space-y-0.5">
                                    <div class="flex items-center justify-between font-bold">
                                        <span class="uppercase text-[#141513]">{{ str_replace('_', ' ', $sh->status) }}</span>
                                        <span class="font-mono text-[10px] text-[#7A7D78]">{{ $sh->created_at?->format('d M Y, H:i') }}</span>
                                    </div>
                                    <div class="text-[#5D5F5B]">{{ $sh->note }}</div>
                                </div>
                            @endforeach
                            @foreach($auditLogs as $log)
                                <div class="p-2.5 rounded-xl bg-[#F5F5F3] text-[11px] flex items-center justify-between gap-2">
                                    <span><strong>{{ $log->action }}</strong> by {{ $log->actor?->name ?? 'System' }}</span>
                                    <span class="font-mono text-[10px] text-[#7A7D78]">{{ $log->created_at?->format('d M, H:i') }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </x-admin.panel>
            </div>

            <!-- Append-Only Batch Correction Panel (FR-A12, FR-A17, FR-A19) -->
            <div class="lg:col-span-12 min-w-0" id="batch-correction-panel">
                <x-admin.panel class="shadow-sm border border-[#E6E7E3]">
                    <div class="flex items-center gap-2 pb-3 border-b border-[#E6E7E3] mb-4">
                        <span class="w-7 h-7 rounded-full bg-[#1A1C19] text-[#B6F500] flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </span>
                        <div>
                            <h3 class="font-display font-bold text-base text-[#141513]">Log Append-Only Correction</h3>
                            <div class="text-[11px] text-[#7A7D78]">No edit/delete allowed — creates linked adjustment</div>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('admin.batches.corrections.store', $batch) }}" class="space-y-3.5">
                        @csrf
                        <div>
                            <label class="block text-xs font-bold text-[#141513] mb-1">Correction Type *</label>
                            <select name="type" id="corr_type" required onchange="syncCorrectionFields()"
                                    class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm font-medium">
                                <option value="change_liters" @selected(old('type') === 'change_liters')>Change Collection Litres</option>
                                <option value="remove_collection" @selected(old('type') === 'remove_collection')>Remove Collection from Batch</option>
                                <option value="change_storage_location" @selected(old('type') === 'change_storage_location')>Change Storage Location</option>
                                <option value="source_reviewed" @selected(old('type') === 'source_reviewed')>Mark Source Correction Reviewed</option>
                                <option value="other" @selected(old('type') === 'other')>Other Correction Note</option>
                            </select>
                        </div>

                        <div id="corr_collection_wrap">
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Target Collection</label>
                            <select name="collection_event_id" class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-medium">
                                @foreach($activeRows as $row)
                                    <option value="{{ $row['collection_event_id'] }}">
                                        #{{ $row['collection_event_id'] }} — {{ $row['vendor_name'] }} ({{ number_format($row['liters'], 2) }} L)
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div id="corr_liters_wrap">
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">New Allocated Litres</label>
                            <input type="number" step="0.01" min="0.01" name="new_liters" value="{{ old('new_liters') }}" placeholder="e.g. 45.00"
                                   class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm font-mono">
                        </div>

                        <div id="corr_location_wrap" class="hidden">
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">New Storage Location</label>
                            <select name="new_storage_location_id" class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-medium">
                                @foreach($locations as $loc)
                                    <option value="{{ $loc->id }}" @selected($loc->id === $effLocation?->id)>{{ $loc->code }} — {{ $loc->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-[#141513] mb-1">Mandatory Reason *</label>
                            <textarea name="reason" rows="3" required minlength="5"
                                      placeholder="Explain why this batch correction is needed..."
                                      class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">{{ old('reason') }}</textarea>
                        </div>

                        <button type="submit"
                                class="w-full py-3 rounded-full bg-[#B6F500] text-[#141513] text-xs font-extrabold hover:brightness-95 transition">
                            Append Batch Correction
                        </button>
                    </form>
                </x-admin.panel>
            </div>
            </div>

        <!-- TAB 3: Retained Samples Section (FR-C01..C07) -->
        <div data-batch-tab="samples" class="hidden">
        <x-admin.panel id="retained-samples-panel" class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-[#E6E7E3]">
                <div>
                    <h3 class="font-display font-bold text-base text-[#141513]">Retained Samples ({{ $batch->retainedSamples->count() }})</h3>
                    <p class="text-xs text-[#7A7D78]">Strictly append-only sample records linked to Sample Store locations.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <div class="lg:col-span-7 space-y-3 min-w-0">
                    @forelse($batch->retainedSamples as $sample)
                        @php
                            $effId = $sample->effectiveSampleId();
                            $effSampleLoc = $sample->effectiveStorageLocation();
                            $isUsedUp = $sample->effectiveStatus() === 'used_up';
                        @endphp
                        <div class="p-4 rounded-2xl border border-[#E6E7E3] bg-[#F9FAF8] space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-full bg-[#1A1C19] text-[#B6F500]">{{ $effId }}</span>
                                        <x-admin.badge tone="{{ $isUsedUp ? 'slate' : 'green' }}">{{ $isUsedUp ? 'Used Up' : 'Active' }}</x-admin.badge>
                                        <span class="text-xs text-[#5D5F5B]">Taken: <strong>{{ $sample->date_taken?->format('d M Y') }}</strong></span>
                                    </div>
                                    <div class="text-xs text-[#7A7D78]">
                                        Location: <strong class="text-[#141513]">{{ $effSampleLoc?->code }} — {{ $effSampleLoc?->name }}</strong>
                                        • By: <strong class="text-[#141513]">{{ $sample->takenByUser?->name ?? '-' }}</strong>
                                    </div>
                                    @if($sample->note)
                                        <div class="text-[11px] text-[#5D5F5B]">{{ $sample->note }}</div>
                                    @endif
                                </div>
                                <button type="button"
                                        onclick="document.getElementById('sample-hist-form-{{ $sample->id }}').classList.toggle('hidden')"
                                        class="px-3 py-1.5 rounded-full bg-white border border-[#E6E7E3] text-xs font-bold text-[#141513] hover:border-[#1A1C19]">
                                    Update / History
                                </button>
                            </div>

                            <form id="sample-hist-form-{{ $sample->id }}" method="POST"
                                  action="{{ route('admin.batches.samples.history.store', [$batch, $sample]) }}"
                                  class="hidden pt-3 border-t border-[#E6E7E3] space-y-2.5">
                                @csrf
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Event *</label>
                                        <select name="event" class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-semibold">
                                            @if(!$isUsedUp)
                                                <option value="moved">Move to Another Sample Store</option>
                                                <option value="used_up">Mark as Used Up</option>
                                            @endif
                                            <option value="correction">Correction (Sample ID / Location)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Sample Store Location</label>
                                        <select name="storage_location_id" class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                                            <option value="">-- Keep / Select --</option>
                                            @foreach($sampleLocations as $sLoc)
                                                <option value="{{ $sLoc->id }}">{{ $sLoc->code }} — {{ $sLoc->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Corrected Sample ID (if correction)</label>
                                        <input type="text" name="corrected_sample_id" maxlength="60" placeholder="Optional"
                                               class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono uppercase">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Reason *</label>
                                        <input type="text" name="reason" required minlength="5" placeholder="Min 5 chars..."
                                               class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                                    </div>
                                </div>
                                <div class="flex justify-end">
                                    <button type="submit" class="px-4 py-1.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold">
                                        Save History Event
                                    </button>
                                </div>
                            </form>

                            <div class="pt-2 border-t border-[#E6E7E3]/70 space-y-1 text-[11px] text-[#5D5F5B]">
                                @foreach($sample->histories as $h)
                                    <div>
                                        <span class="font-bold uppercase text-[#141513]">{{ str_replace('_', ' ', $h->event) }}</span>
                                        @if($h->corrected_sample_id) • ID &rarr; <span class="font-mono">{{ $h->corrected_sample_id }}</span> @endif
                                        @if($h->storageLocation) • Loc: {{ $h->storageLocation->code }} @endif
                                        @if($h->reason) — {{ $h->reason }} @endif
                                        <span class="text-[#7A7D78]">({{ $h->actor?->name ?? 'Admin' }}, {{ $h->created_at?->format('d M H:i') }})</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="p-6 text-center text-xs text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                            No retained samples recorded for this batch yet.
                        </div>
                    @endforelse
                </div>

                <div class="lg:col-span-5 min-w-0">
                    <form method="POST" action="{{ route('admin.batches.samples.store', $batch) }}"
                          class="p-4 rounded-2xl border border-[#E6E7E3] bg-[#F9FAF8] space-y-3">
                        @csrf
                        <h4 class="font-display font-bold text-sm text-[#141513]">Record Retained Sample</h4>
                        @if($sampleLocations->isEmpty())
                            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                                No active <strong>Sample Store</strong> location found. Add one in <a href="{{ route('admin.storage-locations.index') }}" class="underline font-bold">Storage Locations</a> first.
                            </div>
                        @else
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Sample ID (leave blank to auto-generate)</label>
                                <input type="text" name="sample_id" value="{{ old('sample_id') }}" maxlength="60" placeholder="Auto: SMP-{{ now()->format('Y') }}-XXXX"
                                       class="w-full px-3.5 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono uppercase">
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Date Taken *</label>
                                    <input type="date" name="date_taken" value="{{ old('date_taken', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required
                                           class="w-full px-3.5 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Sample Store *</label>
                                    <select name="storage_location_id" required class="w-full px-3.5 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                                        @foreach($sampleLocations as $sLoc)
                                            <option value="{{ $sLoc->id }}">{{ $sLoc->code }} — {{ $sLoc->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Note</label>
                                <input type="text" name="note" value="{{ old('note') }}" maxlength="500" placeholder="Optional bottle/seal note"
                                       class="w-full px-3.5 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                            </div>
                            <button type="submit" class="w-full py-2.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold hover:opacity-95 transition">
                                Save Retained Sample
                            </button>
                        @endif
                    </form>
                </div>
            </div>
        </x-admin.panel>
        </div>

        <!-- TAB 4: Lab Results & Field-vs-Lab Comparison (FR-D01..D12) -->
        <div data-batch-tab="lab" class="hidden">
        @php
            $collectionLabResults = $batch->batchCollections
                ->flatMap(fn ($bc) => $bc->collectionEvent?->labResults ?? collect())
                ->unique('id')
                ->sortByDesc('test_date');
        @endphp
        <x-admin.panel id="lab-results-panel" class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-[#E6E7E3]">
                <div>
                    <h3 class="font-display font-bold text-base text-[#141513]">Lab Results &amp; Field vs Lab Comparison ({{ $batch->labResults->count() }})</h3>
                    <p class="text-xs text-[#7A7D78]">Weighted Field FFA: <strong>{{ $effFfa !== null ? number_format($effFfa, 2) . '%' : 'N/A' }}</strong> • Weighted Field MIU: <strong>{{ $effMiu !== null ? number_format($effMiu, 2) . '%' : 'N/A' }}</strong></p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <div class="lg:col-span-7 space-y-3 min-w-0">
                    @forelse($batch->labResults as $lab)
                        @php
                            $ffaDiff = ($lab->ffa_percent !== null && $effFfa !== null) ? round($lab->ffa_percent - $effFfa, 2) : null;
                            $miuDiff = ($lab->miu_percent !== null && $effMiu !== null) ? round($lab->miu_percent - $effMiu, 2) : null;
                        @endphp
                        <div class="p-4 rounded-2xl border border-[#E6E7E3] {{ $lab->isSuperseded() ? 'bg-[#F5F5F3]/70 opacity-70' : 'bg-[#F9FAF8]' }} space-y-2.5">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs font-bold text-[#141513]">{{ $lab->test_date?->format('d M Y') }}</span>
                                        <x-admin.badge tone="volt">{{ $lab->sourceLabel() }}</x-admin.badge>
                                        <x-admin.badge tone="{{ $lab->isSuperseded() ? 'amber' : 'green' }}">{{ $lab->isSuperseded() ? 'Superseded' : 'Current' }}</x-admin.badge>
                                    </div>
                                    <div class="text-xs text-[#5D5F5B] flex flex-wrap gap-x-4 gap-y-1 font-mono">
                                        <span>FFA: <strong>{{ $lab->ffa_percent !== null ? number_format($lab->ffa_percent, 2) . '%' : '—' }}</strong>
                                            @if($ffaDiff !== null) <span class="text-[11px] text-[#7A7D78]">({{ $ffaDiff >= 0 ? '+' : '' }}{{ number_format($ffaDiff, 2) }}% vs field)</span> @endif
                                        </span>
                                        <span>MIU: <strong>{{ $lab->miu_percent !== null ? number_format($lab->miu_percent, 2) . '%' : '—' }}</strong>
                                            @if($miuDiff !== null) <span class="text-[11px] text-[#7A7D78]">({{ $miuDiff >= 0 ? '+' : '' }}{{ number_format($miuDiff, 2) }}% vs field)</span> @endif
                                        </span>
                                        <span>KF Water: <strong>{{ $lab->karl_fischer_percent !== null ? number_format($lab->karl_fischer_percent, 2) . '%' : '—' }}</strong></span>
                                    </div>
                                    <div class="text-[11px] text-[#7A7D78]">
                                        @if($lab->lab_name) Lab: <strong>{{ $lab->lab_name }}</strong> • @endif
                                        @if($lab->report_ref) Ref: <span class="font-mono">{{ $lab->report_ref }}</span> • @endif
                                        @if($lab->lab_fee_ghs !== null) Fee: GHS {{ number_format($lab->lab_fee_ghs, 2) }} • @endif
                                        By {{ $lab->creator?->name ?? 'Admin' }}
                                    </div>
                                    @if($lab->certificate_path)
                                        <div><a href="{{ route('admin.lab-results.certificate', $lab) }}" class="text-xs font-bold underline text-[#141513]">Download Certificate ({{ $lab->certificate_original_name }})</a></div>
                                    @else
                                        <div class="text-[11px] text-[#7A7D78]">No certificate</div>
                                    @endif
                                </div>
                                @if(!$lab->isSuperseded())
                                    <button type="button"
                                            onclick="document.getElementById('supersede-lab-{{ $lab->id }}').classList.toggle('hidden')"
                                            class="px-3 py-1.5 rounded-full bg-white border border-[#E6E7E3] text-xs font-bold text-[#141513] hover:border-[#1A1C19]">
                                        Supersede
                                    </button>
                                @endif
                            </div>

                            @if(!$lab->isSuperseded())
                                <form id="supersede-lab-{{ $lab->id }}" method="POST" action="{{ route('admin.lab-results.store') }}" enctype="multipart/form-data"
                                      class="hidden pt-3 border-t border-[#E6E7E3] space-y-2.5">
                                    @csrf
                                    <input type="hidden" name="batch_id" value="{{ $batch->id }}">
                                    <input type="hidden" name="supersedes_lab_result_id" value="{{ $lab->id }}">
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                        <input type="number" step="0.01" min="0" max="100" name="ffa_percent" placeholder="New FFA %" class="px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                                        <input type="number" step="0.01" min="0" max="100" name="miu_percent" placeholder="New MIU %" class="px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                                        <input type="number" step="0.01" min="0" max="100" name="karl_fischer_percent" placeholder="New KF %" class="px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <select name="test_source" required class="px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                                            <option value="gsa">GSA</option>
                                            <option value="private_lab">Private Lab</option>
                                            <option value="in_house">In-house (Karl Fischer)</option>
                                        </select>
                                        <input type="date" name="test_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required class="px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                                    </div>
                                    <input type="text" name="lab_name" placeholder="Lab Name (required if Private Lab)" class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                                    <input type="file" name="certificate" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs">
                                    <input type="text" name="supersede_reason" required minlength="5" placeholder="Reason for superseding (min 5 chars)..." class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                                    <button type="submit" class="px-4 py-1.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold">Save Corrected Lab Result</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="p-6 text-center text-xs text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                            No lab results recorded for this batch yet.
                        </div>
                    @endforelse

                    @if($collectionLabResults->isNotEmpty())
                        <div class="pt-3 border-t border-[#E6E7E3] space-y-2">
                            <div class="text-xs font-bold text-[#141513]">Pre-Blend Lab Results (From Contributing Collections)</div>
                            @foreach($collectionLabResults as $cLab)
                                <div class="p-3 rounded-xl bg-[#F5F5F3] text-xs flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <a href="{{ route('admin.events.show', $cLab->collection_event_id) }}" class="font-mono font-bold underline">From Collection #{{ $cLab->collection_event_id }}</a>
                                        • {{ $cLab->test_date?->format('d M Y') }} • {{ $cLab->sourceLabel() }}
                                    </div>
                                    <div class="font-mono">
                                        FFA: {{ $cLab->ffa_percent !== null ? number_format($cLab->ffa_percent, 2) . '%' : '—' }} |
                                        MIU: {{ $cLab->miu_percent !== null ? number_format($cLab->miu_percent, 2) . '%' : '—' }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="lg:col-span-5 min-w-0">
                    <form method="POST" action="{{ route('admin.lab-results.store') }}" enctype="multipart/form-data"
                          class="p-4 rounded-2xl border border-[#E6E7E3] bg-[#F9FAF8] space-y-3">
                        @csrf
                        <input type="hidden" name="batch_id" value="{{ $batch->id }}">
                        <h4 class="font-display font-bold text-sm text-[#141513]">Record Batch Lab Result</h4>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">FFA %</label>
                                <input type="number" step="0.01" min="0" max="100" name="ffa_percent" value="{{ old('ffa_percent') }}" placeholder="0–100"
                                       class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">MIU %</label>
                                <input type="number" step="0.01" min="0" max="100" name="miu_percent" value="{{ old('miu_percent') }}" placeholder="0–100"
                                       class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Karl Fischer %</label>
                                <input type="number" step="0.01" min="0" max="100" name="karl_fischer_percent" value="{{ old('karl_fischer_percent') }}" placeholder="Water %"
                                       class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Test Source *</label>
                                <select name="test_source" required class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                                    <option value="gsa">GSA</option>
                                    <option value="private_lab">Private Lab</option>
                                    <option value="in_house">In-house (Karl Fischer)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Test Date *</label>
                                <input type="date" name="test_date" value="{{ old('test_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required
                                       class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Lab Name</label>
                                <input type="text" name="lab_name" value="{{ old('lab_name') }}" placeholder="Required if Private Lab"
                                       class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Report Ref / Lab Fee (GHS)</label>
                                <div class="grid grid-cols-2 gap-1.5">
                                    <input type="text" name="report_ref" value="{{ old('report_ref') }}" placeholder="Ref #" class="w-full px-2.5 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                                    <input type="number" step="0.01" min="0" name="lab_fee_ghs" value="{{ old('lab_fee_ghs') }}" placeholder="GHS" class="w-full px-2.5 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono">
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Certificate (PDF/JPG/PNG, required for GSA/Private)</label>
                            <input type="file" name="certificate" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs">
                        </div>

                        <button type="submit" class="w-full py-2.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold hover:opacity-95 transition">
                            Save Lab Result
                        </button>
                    </form>
                </div>
            </div>
        </x-admin.panel>
        </div>
        </div>
    </div>

    <script>
        function showBatchTab(name) {
            document.querySelectorAll('[data-batch-tab]').forEach(el => {
                el.classList.toggle('hidden', el.getAttribute('data-batch-tab') !== name);
            });
            document.querySelectorAll('[data-tab-btn]').forEach(btn => {
                const active = btn.getAttribute('data-tab-btn') === name;
                btn.classList.toggle('bg-[#1A1C19]', active);
                btn.classList.toggle('text-[#B6F500]', active);
                btn.classList.toggle('text-[#5D5F5B]', !active);
                btn.classList.toggle('hover:bg-[#F5F5F3]', !active);
            });
            try { sessionStorage.setItem('batch_tab_{{ $batch->id }}', name); } catch (e) {}
        }
        (function () {
            const hash = window.location.hash;
            if (hash === '#retained-samples-panel') return showBatchTab('samples');
            if (hash === '#lab-results-panel') return showBatchTab('lab');
            if (hash === '#batch-correction-panel') return showBatchTab('corrections');
            try {
                const saved = sessionStorage.getItem('batch_tab_{{ $batch->id }}');
                if (saved) showBatchTab(saved);
            } catch (e) {}
        })();
        function syncCorrectionFields() {
            const type = document.getElementById('corr_type')?.value || 'change_liters';
            const colWrap = document.getElementById('corr_collection_wrap');
            const litWrap = document.getElementById('corr_liters_wrap');
            const locWrap = document.getElementById('corr_location_wrap');

            colWrap.classList.toggle('hidden', !['change_liters', 'remove_collection'].includes(type));
            litWrap.classList.toggle('hidden', type !== 'change_liters');
            locWrap.classList.toggle('hidden', type !== 'change_storage_location');
        }
        syncCorrectionFields();
    </script>
@endsection
