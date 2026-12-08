@extends('layouts.admin')

@section('title', 'Review New Batch')
@section('heading', 'Review Batch Before Creation')

@section('content')
    @php
        $summary = $preview['summary'];
        $location = $preview['location'];
        $flags = $summary['flags'];
    @endphp

    <div class="space-y-6">
        <!-- Append-Only Warning Banner (FR-A09) -->
        <div class="p-4 sm:p-5 rounded-[22px] bg-[#1A1C19] text-white flex flex-wrap items-center justify-between gap-4">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full bg-[#B6F500] text-[#141513] text-[10px] font-extrabold uppercase">Mandatory Review</span>
                    <span class="font-display font-bold text-base">Verify Batch Totals &amp; Lineage</span>
                </div>
                <p class="text-xs text-[#A3A6A0]">
                    Once created, this batch and its collection links are strictly append-only and cannot be edited or deleted. Later changes require a linked batch correction with a reason.
                </p>
            </div>
            <div class="text-right font-mono text-xs">
                <div class="text-[#A3A6A0]">Target Location</div>
                <div class="font-bold text-[#B6F500]">{{ $location->code }} — {{ $location->name }}</div>
            </div>
        </div>

        @if(!empty($preview['capacity_warning']))
            <div class="p-4 rounded-2xl bg-amber-50 border border-amber-300 text-xs text-amber-950 font-semibold">
                Capacity Warning: {{ $preview['capacity_warning'] }} You may proceed if physical storage overflow handling is approved.
            </div>
        @endif

        @if($summary['has_animal_origin'])
            <div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-xs text-red-900 space-y-1">
                <div class="font-bold">Animal Origin Flag Active (Inherited Automatically)</div>
                <div>
                    Contributing vendor(s) flagged with animal origin:
                    <strong>{{ collect($summary['animal_origin_vendors'])->map(fn ($v) => "{$v['vendor_name']} ({$v['vendor_code']})")->implode(', ') }}</strong>
                </div>
            </div>
        @endif

        <!-- Summary KPI Strip -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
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
        <x-admin.panel>
            <h3 class="font-display font-bold text-base text-[#141513] mb-3">Contributing Vendors &amp; Volume-Weighted Quality</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F9FAF8] border-b border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px]">
                        <tr>
                            <th class="py-2.5 px-3">Vendor</th>
                            <th class="py-2.5 px-3">Tier &amp; Origin</th>
                            <th class="py-2.5 px-3">Allocated</th>
                            <th class="py-2.5 px-3">Share %</th>
                            <th class="py-2.5 px-3">Weighted FFA %</th>
                            <th class="py-2.5 px-3">Weighted MIU %</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($summary['vendor_summaries'] as $v)
                            <tr>
                                <td class="py-2.5 px-3 font-semibold">{{ $v['vendor_name_snapshot'] }} <span class="font-mono text-[#7A7D78]">({{ $v['vendor_code_snapshot'] }})</span></td>
                                <td class="py-2.5 px-3">
                                    {{ ucfirst($v['vendor_tier_snapshot']) }}
                                    @if($v['has_animal_origin_snapshot'])
                                        <x-admin.badge tone="red">Animal Origin</x-admin.badge>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 font-mono font-bold">{{ number_format($v['liters'], 2) }} L ({{ number_format($v['kg'], 2) }} kg)</td>
                                <td class="py-2.5 px-3 font-mono">{{ number_format($v['share_pct'], 2) }}%</td>
                                <td class="py-2.5 px-3 font-mono">{{ $v['weighted_ffa'] !== null ? number_format($v['weighted_ffa'], 2) . '%' : 'N/A' }}</td>
                                <td class="py-2.5 px-3 font-mono">{{ $v['weighted_miu'] !== null ? number_format($v['weighted_miu'], 2) . '%' : 'N/A' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin.panel>

        <!-- Final Confirm Form -->
        <form method="POST" action="{{ route('admin.batches.store') }}" class="bg-white rounded-[22px] p-5 border border-[#E6E7E3] space-y-4">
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

            <label class="flex items-start gap-2.5 text-xs font-semibold text-[#141513] cursor-pointer">
                <input type="checkbox" name="confirm_append_only" value="1" required class="mt-0.5 accent-[#1A1C19] w-4 h-4">
                <span>I confirm the selected collections, litres, mode ({{ $preview['mode'] }}), and storage location ({{ $location->name }}). I understand this batch is append-only and cannot be edited or deleted afterwards.</span>
            </label>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                <a href="{{ route('admin.batches.create') }}"
                   class="px-5 py-2.5 rounded-full bg-[#F5F5F3] text-[#141513] text-xs font-bold hover:bg-[#E6E7E3] transition">
                    &larr; Change Selection
                </a>
                <button type="submit"
                        class="px-6 py-3 rounded-full bg-[#B6F500] text-[#141513] text-xs font-extrabold hover:brightness-95 transition shadow-sm">
                    Confirm &amp; Create Batch
                </button>
            </div>
        </form>
    </div>
@endsection
