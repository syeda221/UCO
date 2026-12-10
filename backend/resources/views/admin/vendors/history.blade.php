@extends('layouts.admin')

@section('title', 'Vendor History — ' . $vendor->vendor_code)
@section('heading', 'Vendor History: ' . $vendor->name)

@section('header_actions')
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.vendors.edit', $vendor) }}"
           class="px-4 py-2 rounded-full bg-white border border-[#E6E7E3] text-[#141513] text-xs font-bold hover:bg-[#F5F5F3] transition">
            Edit Vendor
        </a>
        <a href="{{ route('admin.vendors.index') }}"
           class="px-4 py-2 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold hover:opacity-95 transition">
            &larr; All Vendors
        </a>
    </div>
@endsection

@section('content')
    @php
        $totals = $history['totals'];
        $periods = $history['periods'];
        $batches = $history['batches'];
        $expectedLit = $history['expected_monthly_liters'];
    @endphp

    <div class="space-y-6">
        <!-- Vendor Identity Strip + Date/Grouping Filter -->
        <x-admin.panel class="p-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-full bg-[#1A1C19] text-[#B6F500]">{{ $vendor->vendor_code }}</span>
                        <span class="font-display font-bold text-base text-[#141513]">{{ $vendor->name }}</span>
                        <x-admin.badge tone="slate">{{ ucfirst($vendor->tier) }}</x-admin.badge>
                        <x-admin.badge tone="{{ $vendor->is_active ? 'green' : 'red' }}">{{ $vendor->is_active ? 'Active' : 'Inactive' }}</x-admin.badge>
                        @if($vendor->has_animal_origin)
                            <x-admin.badge tone="red">Animal Origin</x-admin.badge>
                        @endif
                    </div>
                    <div class="text-xs text-[#7A7D78]">
                        @if($expectedLit !== null)
                            Expected Monthly Volume: <strong class="text-[#141513] font-mono">{{ number_format($expectedLit, 2) }} L/mo</strong>
                        @else
                            Expected Monthly Volume: Not set
                        @endif
                    </div>
                </div>

                <form method="GET" action="{{ route('admin.vendors.history', $vendor) }}" class="flex flex-wrap items-end gap-2.5">
                    <div>
                        <label class="block text-[10px] font-semibold uppercase text-[#7A7D78] mb-1">From</label>
                        <input type="date" name="date_from" value="{{ $history['from'] }}"
                               class="px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold uppercase text-[#7A7D78] mb-1">To</label>
                        <input type="date" name="date_to" value="{{ $history['to'] }}"
                               class="px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold uppercase text-[#7A7D78] mb-1">Grouping</label>
                        <select name="grouping" class="px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-semibold">
                            <option value="month" @selected($history['grouping'] === 'month')>Monthly</option>
                            <option value="week" @selected($history['grouping'] === 'week')>Weekly</option>
                        </select>
                    </div>
                    <button type="submit" class="px-5 py-2 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold">Apply</button>
                </form>
            </div>
        </x-admin.panel>

        <!-- Summary KPI Strip -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <x-admin.kpi-card label="Total Collected" :value="number_format($totals['liters'], 2) . ' L'" :sub="number_format($totals['kg'], 2) . ' kg'" variant="volt" />
            <x-admin.kpi-card label="Collections" :value="$totals['collection_count']" :sub="$history['from'] . ' to ' . $history['to']" />
            <x-admin.kpi-card label="Avg Weighted Field FFA" :value="$totals['weighted_ffa'] !== null ? number_format($totals['weighted_ffa'], 2) . '%' : 'N/A'" :sub="'Weighted MIU: ' . ($totals['weighted_miu'] !== null ? number_format($totals['weighted_miu'], 2) . '%' : 'N/A')" />
            <x-admin.kpi-card label="Batch Participation" :value="$totals['batch_count']" sub="Batches containing this vendor" />
        </div>

        @if($totals['collection_count'] === 0)
            <x-admin.panel class="p-10 text-center space-y-2">
                <div class="font-display font-bold text-base text-[#141513]">No Collections Found in This Range</div>
                <p class="text-xs text-[#7A7D78]">This vendor has no synced collections between {{ $history['from'] }} and {{ $history['to'] }}. Try expanding the date range.</p>
            </x-admin.panel>
        @else
            <!-- Charts Row -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <x-admin.panel class="p-5 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-display font-bold text-sm text-[#141513]">Volume Trend (Litres)</h3>
                            <p class="text-[11px] text-[#7A7D78]">
                                {{ ucfirst($history['grouping']) }}ly collected volume
                                @if($expectedLit !== null && $history['grouping'] === 'month')
                                    • Dashed = Expected ({{ number_format($expectedLit, 0) }} L)
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="h-64">
                        <canvas id="vendorVolumeChart"></canvas>
                    </div>
                </x-admin.panel>

                <x-admin.panel class="p-5 space-y-3">
                    <div>
                        <h3 class="font-display font-bold text-sm text-[#141513]">Quality Trend (Field FFA % &amp; MIU %)</h3>
                        <p class="text-[11px] text-[#7A7D78]">Weighted field averages; dots show lab results.</p>
                    </div>
                    <div class="h-64">
                        <canvas id="vendorQualityChart"></canvas>
                    </div>
                </x-admin.panel>

                <x-admin.panel class="p-5 space-y-3">
                    <div>
                        <h3 class="font-display font-bold text-sm text-[#141513]">Batch Allocation Split</h3>
                        <p class="text-[11px] text-[#7A7D78]">How this vendor's collected oil is distributed across batches.</p>
                    </div>
                    <div class="h-64">
                        <canvas id="vendorBatchPieChart"></canvas>
                    </div>
                </x-admin.panel>
            </div>

            <!-- Period Breakdown Table -->
            <x-admin.panel class="p-5">
                <h3 class="font-display font-bold text-base text-[#141513] mb-3">Period Breakdown</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F9FAF8] border-y border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px]">
                            <tr>
                                <th class="py-3 px-3">Period</th>
                                <th class="py-3 px-3">Collections</th>
                                <th class="py-3 px-3">Volume (L)</th>
                                <th class="py-3 px-3">Weight (kg)</th>
                                <th class="py-3 px-3">Weighted FFA %</th>
                                <th class="py-3 px-3">Weighted MIU %</th>
                                <th class="py-3 px-3">Lab FFA / MIU</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#F0F1EE]">
                            @foreach($periods as $p)
                                <tr class="{{ $p['above_expected'] ? 'bg-amber-50/70' : '' }}">
                                    <td class="py-2.5 px-3 font-semibold text-[#141513]">
                                        {{ $p['label'] }}
                                        @if($p['above_expected'])
                                            <x-admin.badge tone="amber">Above Expected</x-admin.badge>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 font-mono">{{ $p['collection_count'] }}</td>
                                    <td class="py-2.5 px-3 font-mono font-bold">{{ number_format($p['liters'], 2) }} L</td>
                                    <td class="py-2.5 px-3 font-mono">{{ number_format($p['kg'], 2) }} kg</td>
                                    <td class="py-2.5 px-3 font-mono">{{ $p['weighted_ffa'] !== null ? number_format($p['weighted_ffa'], 2) . '%' : '—' }}</td>
                                    <td class="py-2.5 px-3 font-mono">{{ $p['weighted_miu'] !== null ? number_format($p['weighted_miu'], 2) . '%' : '—' }}</td>
                                    <td class="py-2.5 px-3 font-mono">
                                        @if($p['lab_ffa'] !== null || $p['lab_miu'] !== null)
                                            {{ $p['lab_ffa'] !== null ? number_format($p['lab_ffa'], 2) . '%' : '—' }} /
                                            {{ $p['lab_miu'] !== null ? number_format($p['lab_miu'], 2) . '%' : '—' }}
                                        @else
                                            <span class="text-[#7A7D78]">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin.panel>
        @endif

        <!-- Batch Participation List (FR-E07) -->
        <x-admin.panel class="p-5">
            <h3 class="font-display font-bold text-base text-[#141513] mb-3">Batch Participation ({{ count($batches) }})</h3>
            @if(empty($batches))
                <div class="p-6 text-center text-xs text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                    This vendor has not been included in any batches yet.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F9FAF8] border-y border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px]">
                            <tr>
                                <th class="py-3 px-3">Batch</th>
                                <th class="py-3 px-3">Date</th>
                                <th class="py-3 px-3">Vendor Litres</th>
                                <th class="py-3 px-3">Share %</th>
                                <th class="py-3 px-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#F0F1EE]">
                            @foreach($batches as $b)
                                <tr>
                                    <td class="py-2.5 px-3 font-mono font-bold">
                                        <a href="{{ route('admin.batches.show', $b['batch_id']) }}" class="underline text-[#141513]">{{ $b['batch_code'] }}</a>
                                    </td>
                                    <td class="py-2.5 px-3 text-[#5D5F5B]">{{ $b['created_at']?->format('d M Y') ?? '-' }}</td>
                                    <td class="py-2.5 px-3 font-mono font-bold">{{ number_format($b['liters'], 2) }} L</td>
                                    <td class="py-2.5 px-3 font-mono">{{ number_format($b['share_pct'], 2) }}%</td>
                                    <td class="py-2.5 px-3"><x-admin.badge tone="slate">{{ $b['status_label'] }}</x-admin.badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.panel>
    </div>

    @if($totals['collection_count'] > 0)
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
        <script>
            (function () {
                const periods = @json($periods);
                const labels = periods.map(p => p.label);
                const liters = periods.map(p => p.liters);
                const aboveFlags = periods.map(p => p.above_expected);
                const expectedMonthly = @json($history['grouping'] === 'month' ? $expectedLit : null);

                const volDatasets = [{
                    label: 'Collected Litres',
                    data: liters,
                    backgroundColor: aboveFlags.map(a => a ? '#F59E0B' : '#1A1C19'),
                    borderRadius: 10,
                    borderSkipped: false,
                    maxBarThickness: 34,
                }];

                if (expectedMonthly !== null) {
                    volDatasets.push({
                        label: 'Expected Monthly (L)',
                        data: labels.map(() => expectedMonthly),
                        type: 'line',
                        borderColor: '#65A30D',
                        borderDash: [6, 4],
                        borderWidth: 2,
                        pointRadius: 0,
                        fill: false,
                    });
                }

                const commonGrid = { color: '#F0F1EE', drawTicks: false };
                const commonLegend = {
                    display: true,
                    position: 'bottom',
                    labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8, padding: 16, font: { size: 11, weight: '600' }, color: '#5D5F5B' }
                };

                new Chart(document.getElementById('vendorVolumeChart'), {
                    type: 'bar',
                    data: { labels, datasets: volDatasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: commonLegend },
                        scales: {
                            x: { grid: { display: false }, border: { display: false }, ticks: { color: '#7A7D78', font: { size: 11 } } },
                            y: { beginAtZero: true, grid: commonGrid, border: { display: false }, ticks: { color: '#7A7D78', font: { size: 11 }, callback: v => v + ' L' } }
                        }
                    }
                });

                const qCtx = document.getElementById('vendorQualityChart').getContext('2d');
                const ffaGrad = qCtx.createLinearGradient(0, 0, 0, 240);
                ffaGrad.addColorStop(0, 'rgba(26, 28, 25, 0.14)');
                ffaGrad.addColorStop(1, 'rgba(26, 28, 25, 0.0)');
                const miuGrad = qCtx.createLinearGradient(0, 0, 0, 240);
                miuGrad.addColorStop(0, 'rgba(101, 163, 13, 0.18)');
                miuGrad.addColorStop(1, 'rgba(101, 163, 13, 0.0)');

                new Chart(qCtx, {
                    type: 'line',
                    data: {
                        labels,
                        datasets: [
                            {
                                label: 'Field FFA %',
                                data: periods.map(p => p.weighted_ffa),
                                borderColor: '#1A1C19',
                                backgroundColor: ffaGrad,
                                fill: true,
                                borderWidth: 2.5,
                                pointRadius: 4,
                                pointHoverRadius: 6,
                                pointBackgroundColor: '#1A1C19',
                                tension: 0.35,
                                spanGaps: false,
                            },
                            {
                                label: 'Field MIU %',
                                data: periods.map(p => p.weighted_miu),
                                borderColor: '#65A30D',
                                backgroundColor: miuGrad,
                                fill: true,
                                borderWidth: 2.5,
                                pointRadius: 4,
                                pointHoverRadius: 6,
                                pointBackgroundColor: '#65A30D',
                                tension: 0.35,
                                spanGaps: false,
                            },
                            {
                                label: 'Lab FFA %',
                                data: periods.map(p => p.lab_ffa),
                                borderColor: '#DC2626',
                                backgroundColor: '#DC2626',
                                showLine: false,
                                pointRadius: 6,
                                pointStyle: 'triangle',
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: commonLegend },
                        scales: {
                            x: { grid: { display: false }, border: { display: false }, ticks: { color: '#7A7D78', font: { size: 11 } } },
                            y: { beginAtZero: true, grid: commonGrid, border: { display: false }, ticks: { color: '#7A7D78', font: { size: 11 }, callback: v => v + '%' } }
                        }
                    }
                });

                const batchRows = @json($batches);
                const totalCollected = {{ (float) $totals['liters'] }};
                const batchedSum = batchRows.reduce((acc, b) => acc + parseFloat(b.liters || 0), 0);
                const unbatched = Math.max(0, Math.round((totalCollected - batchedSum) * 100) / 100);
                const pieLabels = batchRows.map(b => b.batch_code);
                const pieData = batchRows.map(b => parseFloat(b.liters || 0));
                if (unbatched > 0 || pieLabels.length === 0) {
                    pieLabels.push('Unbatched');
                    pieData.push(unbatched);
                }
                const palette = ['#1A1C19', '#B6F500', '#65A30D', '#F59E0B', '#3B82F6', '#E5E7EB'];

                new Chart(document.getElementById('vendorBatchPieChart'), {
                    type: 'doughnut',
                    data: {
                        labels: pieLabels,
                        datasets: [{
                            data: pieData,
                            backgroundColor: pieLabels.map((l, idx) => l === 'Unbatched' ? '#E5E7EB' : palette[idx % palette.length]),
                            borderWidth: 2,
                            borderColor: '#FFFFFF',
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '64%',
                        plugins: { legend: commonLegend }
                    }
                });
            })();
        </script>
    @endif
@endsection
