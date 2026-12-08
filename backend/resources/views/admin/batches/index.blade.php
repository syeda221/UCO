@extends('layouts.admin')

@section('title', 'Batches')
@section('heading', 'Traceable Batches')

@section('header_actions')
    <a href="{{ route('admin.batches.create') }}"
       class="px-4 py-2 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold flex items-center gap-2 hover:brightness-95 transition shadow-sm">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span>New Batch</span>
    </a>
@endsection

@section('content')
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-admin.kpi-card label="Total Batches" :value="$summary['total_batches']" sub="Append-only records">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Effective Batched Oil" :value="number_format($summary['total_liters'], 1) . ' L'" :sub="number_format($summary['total_kg'], 1) . ' kg'" variant="volt">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Animal Origin Flagged" :value="$summary['animal_origin_count']" :alert="$summary['animal_origin_count'] > 0" sub="Inherited from vendors">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Corrected Batches" :value="$summary['corrected_count']" sub="Audit-linked adjustments">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            </x-slot:icon>
        </x-admin.kpi-card>
    </div>

    @php
        $hasFilters = request()->hasAny(['mode', 'status', 'storage_location_id', 'vendor_id', 'animal_origin', 'date_from', 'date_to']);
    @endphp
    <form method="GET" action="{{ route('admin.batches.index') }}"
          class="bg-white rounded-[20px] sm:rounded-[22px] p-3.5 sm:p-4 border border-[#E6E7E3] mb-6 space-y-3 shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
        <div class="flex flex-wrap gap-2.5 items-center">
            <div class="relative w-full sm:flex-1 sm:min-w-[220px]">
                <svg class="w-4 h-4 text-[#7A7D78] absolute left-3.5 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Search Batch ID (e.g. BAT-2026-0001) or vendor..."
                       class="w-full pl-10 pr-4 py-2.5 rounded-full bg-[#F5F5F3] border border-transparent focus:border-[#B6F500] focus:bg-white text-xs focus:outline-none">
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-between sm:justify-end">
                <button type="button"
                        onclick="document.getElementById('batch-filters-grid').classList.toggle('hidden'); document.getElementById('batch-filters-grid').classList.toggle('grid');"
                        class="md:hidden px-4 py-2 rounded-full bg-[#F5F5F3] text-xs font-bold border border-[#E6E7E3]">
                    {{ $hasFilters ? 'Filters (Active)' : 'More Filters' }}
                </button>
                <div class="flex items-center gap-2 ml-auto sm:ml-0">
                    <button type="submit" class="px-5 py-2.5 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-95 transition">Apply</button>
                    @if(request()->hasAny(['search', 'mode', 'status', 'storage_location_id', 'vendor_id', 'animal_origin', 'date_from', 'date_to']))
                        <a href="{{ route('admin.batches.index') }}" class="px-2.5 py-2 text-xs font-bold text-[#5D5F5B] underline">Reset</a>
                    @endif
                </div>
            </div>
        </div>

        <div id="batch-filters-grid" class="{{ $hasFilters ? 'grid' : 'hidden md:grid' }} grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-2.5 pt-2.5 border-t border-[#F0F1EE]">
            <select name="status" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">All Statuses</option>
                <option value="in_storage" @selected(request('status') === 'in_storage')>In Storage</option>
                <option value="lab_tested" @selected(request('status') === 'lab_tested')>Lab Tested</option>
                <option value="depleted" @selected(request('status') === 'depleted')>Depleted</option>
            </select>

            <select name="mode" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">All Modes</option>
                <option value="segregated" @selected(request('mode') === 'segregated')>Segregated</option>
                <option value="mass_balance" @selected(request('mode') === 'mass_balance')>Mass Balance</option>
            </select>

            <select name="storage_location_id" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">All Locations</option>
                @foreach($locations as $loc)
                    <option value="{{ $loc->id }}" @selected((string) request('storage_location_id') === (string) $loc->id)>{{ $loc->code }} — {{ $loc->name }}</option>
                @endforeach
            </select>

            <select name="vendor_id" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">All Vendors</option>
                @foreach($vendors as $v)
                    <option value="{{ $v->id }}" @selected((string) request('vendor_id') === (string) $v->id)>{{ $v->vendor_code }} — {{ $v->name }}</option>
                @endforeach
            </select>

            <select name="animal_origin" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">Animal Origin: Any</option>
                <option value="1" @selected(request('animal_origin') === '1')>Animal Origin Only</option>
                <option value="0" @selected(request('animal_origin') === '0')>Non-Animal Only</option>
            </select>

            <input type="date" name="date_from" value="{{ request('date_from') }}" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
        </div>
    </form>

    <div class="bg-white rounded-[20px] sm:rounded-[24px] border border-[#E6E7E3] overflow-hidden shadow-[0_4px_20px_-2px_rgba(26,28,25,0.04)]">
        @if($batches->isEmpty())
            <div class="py-12 px-6 text-center space-y-3">
                <div class="text-sm font-semibold text-[#5D5F5B]">No batches match the selected filters.</div>
                <a href="{{ route('admin.batches.create') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold">Create First Batch</a>
            </div>
        @else
            <!-- Mobile Stacked Cards -->
            <div class="md:hidden divide-y divide-[#F0F1EE]">
                @foreach($batches as $batch)
                    @php
                        $eff = $batch->latestEffectiveResult;
                        $effLiters = $eff?->total_liters ?? $batch->total_liters;
                        $effKg = $eff?->total_kg ?? $batch->total_kg;
                        $effFfa = $eff?->weighted_ffa ?? $batch->weighted_ffa;
                        $effMiu = $eff?->weighted_miu ?? $batch->weighted_miu;
                        $effAo = $eff?->has_animal_origin ?? $batch->has_animal_origin;
                        $effLoc = $eff?->storageLocation?->name ?? $batch->storageLocation?->name ?? '-';
                        $isCorrected = $batch->corrections->isNotEmpty();
                    @endphp
                    <a href="{{ route('admin.batches.show', $batch) }}" class="block p-4 space-y-2 hover:bg-[#F9FAF8]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-bold text-sm text-[#141513]">{{ $batch->batch_code }}</span>
                            <x-admin.badge tone="{{ $batch->currentStatus() === 'lab_tested' ? 'volt' : ($batch->currentStatus() === 'depleted' ? 'slate' : 'green') }}">
                                {{ $batch->currentStatusLabel() }}
                            </x-admin.badge>
                        </div>
                        <div class="text-xs text-[#5D5F5B]">
                            {{ $batch->modeLabel() }} &bull; {{ $effLoc }} &bull; {{ $eff?->collection_count ?? $batch->collection_count }} collections / {{ $eff?->vendor_count ?? $batch->vendor_count }} vendors
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                            <span class="font-bold text-[#141513]">{{ number_format($effLiters, 2) }} L</span>
                            <span class="text-[#7A7D78]">({{ number_format($effKg, 2) }} kg)</span>
                            @if($effFfa !== null)
                                <span class="px-2 py-0.5 rounded-full bg-[#F5F5F3] font-mono text-[11px]">FFA {{ number_format($effFfa, 2) }}%</span>
                            @endif
                            @if($effMiu !== null)
                                <span class="px-2 py-0.5 rounded-full bg-[#F5F5F3] font-mono text-[11px]">MIU {{ number_format($effMiu, 2) }}%</span>
                            @endif
                            @if($effAo)
                                <x-admin.badge tone="red">Animal Origin</x-admin.badge>
                            @endif
                            @if($isCorrected)
                                <x-admin.badge tone="amber">Corrected</x-admin.badge>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>

            <!-- Desktop Table -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F9FAF8] border-b border-[#E6E7E3] text-[#7A7D78] uppercase tracking-wider text-[10px]">
                        <tr>
                            <th class="py-3.5 px-4 font-bold">Batch ID</th>
                            <th class="py-3.5 px-4 font-bold">Mode &amp; Location</th>
                            <th class="py-3.5 px-4 font-bold">Volume / Weight</th>
                            <th class="py-3.5 px-4 font-bold">Weighted Field Quality</th>
                            <th class="py-3.5 px-4 font-bold">Lineage &amp; Flags</th>
                            <th class="py-3.5 px-4 font-bold">Status</th>
                            <th class="py-3.5 px-4 font-bold text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($batches as $batch)
                            @php
                                $eff = $batch->latestEffectiveResult;
                                $effLiters = $eff?->total_liters ?? $batch->total_liters;
                                $effKg = $eff?->total_kg ?? $batch->total_kg;
                                $effFfa = $eff?->weighted_ffa ?? $batch->weighted_ffa;
                                $effMiu = $eff?->weighted_miu ?? $batch->weighted_miu;
                                $effAo = $eff?->has_animal_origin ?? $batch->has_animal_origin;
                                $effLoc = $eff?->storageLocation?->name ?? $batch->storageLocation?->name ?? '-';
                                $isCorrected = $batch->corrections->isNotEmpty();
                            @endphp
                            <tr class="hover:bg-[#F9FAF8] transition">
                                <td class="py-3.5 px-4">
                                    <div class="font-mono font-bold text-[#141513] text-sm">{{ $batch->batch_code }}</div>
                                    <div class="text-[11px] text-[#7A7D78]">{{ $batch->created_at?->format('d M Y, H:i') }} GMT</div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-semibold text-[#141513]">{{ $batch->modeLabel() }}</div>
                                    <div class="text-[11px] text-[#7A7D78]">{{ $effLoc }}</div>
                                </td>
                                <td class="py-3.5 px-4 font-mono">
                                    <div class="font-bold text-[#141513]">{{ number_format($effLiters, 2) }} L</div>
                                    <div class="text-[11px] text-[#7A7D78]">{{ number_format($effKg, 2) }} kg</div>
                                </td>
                                <td class="py-3.5 px-4 font-mono">
                                    <div>FFA: <strong>{{ $effFfa !== null ? number_format($effFfa, 2) . '%' : 'N/A' }}</strong></div>
                                    <div class="text-[#7A7D78]">MIU: {{ $effMiu !== null ? number_format($effMiu, 2) . '%' : 'N/A' }}</div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="text-[#141513] font-medium mb-1">
                                        {{ $eff?->collection_count ?? $batch->collection_count }} collections &bull; {{ $eff?->vendor_count ?? $batch->vendor_count }} vendors
                                    </div>
                                    <div class="flex flex-wrap gap-1">
                                        @if($effAo)
                                            <x-admin.badge tone="red">Animal Origin</x-admin.badge>
                                        @endif
                                        @if($isCorrected)
                                            <x-admin.badge tone="amber">Corrected</x-admin.badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <x-admin.badge tone="{{ $batch->currentStatus() === 'lab_tested' ? 'volt' : ($batch->currentStatus() === 'depleted' ? 'slate' : 'green') }}">
                                        {{ $batch->currentStatusLabel() }}
                                    </x-admin.badge>
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <a href="{{ route('admin.batches.show', $batch) }}"
                                       class="inline-flex items-center px-3.5 py-1.5 rounded-full bg-[#1A1C19] text-white font-bold hover:bg-[#B6F500] hover:text-[#141513] transition">
                                        Inspect
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($batches->hasPages())
                <div class="px-4 py-3 border-t border-[#E6E7E3]">
                    {{ $batches->links() }}
                </div>
            @endif
        @endif
    </div>
@endsection
