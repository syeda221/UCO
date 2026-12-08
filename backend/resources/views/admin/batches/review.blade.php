@extends('layouts.admin')

@section('title', 'Review New Batch')
@section('heading', 'Review Batch Before Creation')

@section('content')
    @php
        $summary = $preview['summary'];
        $location = $preview['location'];
        $flags = $summary['flags'];
    @endphp

    <div class="max-w-6xl mx-auto space-y-6">
        <!-- Append-Only Warning Banner (FR-A09) -->
        <div class="p-6 sm:p-7 rounded-[26px] bg-[#1A1C19] text-white flex flex-col sm:flex-row sm:items-center justify-between gap-5 shadow-sm">
            <div class="space-y-2 max-w-2xl">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="px-3 py-1 rounded-full bg-[#B6F500] text-[#141513] text-[10px] font-extrabold uppercase tracking-wider">Mandatory Review</span>
                    <span class="font-display font-bold text-lg sm:text-xl tracking-tight">Verify Batch Totals &amp; Lineage</span>
                </div>
                <p class="text-xs sm:text-sm text-[#A3A6A0] leading-relaxed">
                    Once created, this batch and its collection links are strictly append-only and cannot be edited or deleted. Later changes require a linked batch correction with a reason.
                </p>
            </div>
            <div class="px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-left sm:text-right shrink-0 space-y-1">
                <div class="text-[10px] uppercase tracking-wider text-[#A3A6A0] font-semibold">Target Location</div>
                <div class="font-mono text-sm font-bold text-[#B6F500]">{{ $location->code }} — {{ $location->name }}</div>
                <div class="text-[11px] text-[#D4D6D0]">Mode: <strong class="text-white">{{ $preview['mode'] === 'mass_balance' ? 'Mass Balance' : 'Segregated' }}</strong></div>
            </div>
        </div>

        @if(!empty($preview['capacity_warning']))
            <div class="p-4 sm:p-5 rounded-[20px] bg-amber-50 border border-amber-200 text-xs text-amber-950 flex items-start gap-3">
                <span class="px-2 py-0.5 rounded-full bg-amber-200/80 text-amber-950 font-bold text-[10px] uppercase shrink-0 mt-0.5">Capacity</span>
                <div class="leading-relaxed">
                    <span class="font-bold">Capacity Warning:</span> {{ $preview['capacity_warning'] }} You may proceed if physical storage overflow handling is approved.
                </div>
            </div>
        @endif

        @if($summary['has_animal_origin'])
            <div class="p-4 sm:p-5 rounded-[20px] bg-red-50 border border-red-200 text-xs text-red-900 space-y-1.5">
                <div class="font-bold text-sm">Animal Origin Flag Active (Inherited Automatically)</div>
                <div class="leading-relaxed">
                    Contributing vendor(s) flagged with animal origin:
                    <strong>{{ collect($summary['animal_origin_vendors'])->map(fn ($v) => "{$v['vendor_name']} ({$v['vendor_code']})")->implode(', ') }}</strong>
                </div>
            </div>
        @endif

        <!-- Summary KPI Strip -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <x-admin.kpi-card label="Batch Volume" :value="number_format($summary['total_liters'], 2) . ' L'" :sub="number_format($summary['total_kg'], 2) . ' kg'" variant="volt" />
            <x-admin.kpi-card label="Lineage Scope" :value="$summary['collection_count'] . ' Collections'" :sub="$summary['vendor_count'] . ' Contributing Vendors (' . ($preview['mode'] === 'mass_balance' ? 'Mass Balance' : 'Segregated') . ')'" />
            <x-admin.kpi-card label="Weighted Field FFA %" :value="$summary['weighted_ffa'] !== null ? number_format($summary['weighted_ffa'], 2) . '%' : 'N/A'" :sub="$summary['ffa_missing_pct'] > 0 ? 'FFA missing for ' . number_format($summary['ffa_missing_pct'], 1) . '% of litres' : 'All litres measured'" />
            <x-admin.kpi-card label="Weighted Field MIU %" :value="$summary['weighted_miu'] !== null ? number_format($summary['weighted_miu'], 2) . '%' : 'N/A'" :sub="$summary['readings_missing_pct'] > 0 ? 'Readings missing for ' . number_format($summary['readings_missing_pct'], 1) . '% of litres' : 'Readings present'" />
        </div>

        <!-- Flag Breakdown (FR-B07) -->
        @if(($flags['gps_mismatch_count'] + $flags['over_volume_count'] + $flags['weighbridge_mismatch_count'] + $flags['iscc_issue_vendor_count'] + ($flags['disputed_count'] ?? 0)) > 0)
            <x-admin.panel class="border border-amber-200 bg-amber-50/40">
                <h3 class="font-display font-bold text-sm text-[#141513] mb-2">Source Collection Risk Flags Included</h3>
                <div class="flex flex-wrap gap-2 text-xs">
                    @if($flags['gps_mismatch_count'] > 0) <x-admin.badge tone="amber">GPS Mismatch: {{ $flags['gps_mismatch_count'] }}</x-admin.badge> @endif
                    @if($flags['over_volume_count'] > 0) <x-admin.badge tone="amber">Above Expected Vol: {{ $flags['over_volume_count'] }}</x-admin.badge> @endif
                    @if($flags['weighbridge_mismatch_count'] > 0) <x-admin.badge tone="amber">Weighbridge Mismatch: {{ $flags['weighbridge_mismatch_count'] }}</x-admin.badge> @endif
                    @if($flags['iscc_issue_vendor_count'] > 0) <x-admin.badge tone="amber">Missing/Expired Vendor ISCC: {{ $flags['iscc_issue_vendor_count'] }} vendor(s)</x-admin.badge> @endif
                    @if(($flags['disputed_count'] ?? 0) > 0) <x-admin.badge tone="red">Disputed Acknowledged: {{ $flags['disputed_count'] }}</x-admin.badge> @endif
                </div>
            </x-admin.panel>
        @endif

        <!-- Vendor Breakdown Table -->
        <x-admin.panel class="p-6 shadow-sm border border-[#E6E7E3]">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-4 border-b border-[#E6E7E3] mb-4">
                <div>
                    <h3 class="font-display font-bold text-base text-[#141513]">Contributing Vendors &amp; Volume-Weighted Quality</h3>
                    <p class="text-xs text-[#7A7D78] mt-0.5">Immutable vendor snapshots &amp; share percentages locked at batch creation.</p>
                </div>
                <span class="text-xs font-mono font-semibold px-3 py-1 rounded-full bg-[#F5F5F3] text-[#5D5F5B]">
                    {{ count($summary['vendor_summaries']) }} Vendor(s)
                </span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F9FAF8] border-y border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px] tracking-wider">
                        <tr>
                            <th class="py-3 px-4">Vendor</th>
                            <th class="py-3 px-4">Tier &amp; Origin</th>
                            <th class="py-3 px-4">Allocated</th>
                            <th class="py-3 px-4">Share %</th>
                            <th class="py-3 px-4">Weighted FFA %</th>
                            <th class="py-3 px-4">Weighted MIU %</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($summary['vendor_summaries'] as $v)
                            <tr class="hover:bg-[#F9FAF8]/70 transition-colors">
                                <td class="py-3.5 px-4 font-semibold text-[#141513]">
                                    {{ $v['vendor_name_snapshot'] }}
                                    <span class="font-mono text-[11px] text-[#7A7D78] ml-1">({{ $v['vendor_code_snapshot'] }})</span>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-[#5D5F5B] font-medium">{{ ucfirst($v['vendor_tier_snapshot']) }}</span>
                                        @if($v['has_animal_origin_snapshot'])
                                            <x-admin.badge tone="red">Animal Origin</x-admin.badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 font-mono tabular-nums">
                                    <span class="font-bold text-[#141513]">{{ number_format($v['liters'], 2) }} L</span>
                                    <span class="text-[#7A7D78] text-[11px] ml-1">({{ number_format($v['kg'], 2) }} kg)</span>
                                </td>
                                <td class="py-3.5 px-4 font-mono tabular-nums">
                                    <div class="flex items-center gap-2">
                                        <div class="w-16 h-1.5 rounded-full bg-[#E6E7E3] overflow-hidden hidden sm:block">
                                            <div class="h-full bg-[#1A1C19] rounded-full" style="width: {{ min(100, max(0, (float) $v['share_pct'])) }}%"></div>
                                        </div>
                                        <span class="font-semibold text-[#141513]">{{ number_format($v['share_pct'], 2) }}%</span>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 font-mono tabular-nums">{{ $v['weighted_ffa'] !== null ? number_format($v['weighted_ffa'], 2) . '%' : 'N/A' }}</td>
                                <td class="py-3.5 px-4 font-mono tabular-nums">{{ $v['weighted_miu'] !== null ? number_format($v['weighted_miu'], 2) . '%' : 'N/A' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin.panel>

        <!-- Final Confirm Form -->
        <form method="POST" action="{{ route('admin.batches.store') }}" class="bg-white rounded-[24px] p-6 sm:p-7 border border-[#E6E7E3] shadow-sm space-y-5">
            @csrf
            <input type="hidden" name="mode" value="{{ $preview['mode'] }}">
            <input type="hidden" name="storage_location_id" value="{{ $location->id }}">
            <input type="hidden" name="notes" value="{{ $preview['notes'] }}">
            @foreach($allocationsMap as $cid => $spec)
                <input type="hidden" name="selected[]" value="{{ $cid }}">
                <input type="hidden" name="allocations[{{ $cid }}][liters]" value="{{ $spec['liters'] }}">
                @if(!empty($spec['disputed_acknowledged']))
                    <input type="hidden" name="allocations[{{ $cid }}][disputed_acknowledged]" value="1">
                @endif
            @endforeach

            <label class="flex items-start gap-3 p-4 rounded-2xl bg-[#F9FAF8] border border-[#E6E7E3] text-xs font-semibold text-[#141513] cursor-pointer hover:border-[#1A1C19]/40 transition">
                <input type="checkbox" name="confirm_append_only" value="1" required class="mt-0.5 accent-[#1A1C19] w-4 h-4 shrink-0">
                <span class="leading-relaxed">I confirm the selected collections, litres, mode (<strong>{{ $preview['mode'] === 'mass_balance' ? 'Mass Balance' : 'Segregated' }}</strong>), and storage location (<strong>{{ $location->name }}</strong>). I understand this batch is append-only and cannot be edited or deleted afterwards.</span>
            </label>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                <a href="{{ route('admin.batches.create') }}"
                   class="px-5 py-2.5 rounded-full bg-[#F5F5F3] text-[#141513] text-xs font-bold hover:bg-[#E6E7E3] transition">
                    &larr; Change Selection
                </a>
                <button type="submit"
                        class="px-7 py-3 rounded-full bg-[#B6F500] text-[#141513] text-xs font-extrabold hover:brightness-95 transition shadow-sm">
                    Confirm &amp; Create Batch
                </button>
            </div>
        </form>
    </div>
@endsection
