@extends('layouts.admin')

@section('title', 'New Batch — Collection Picker')
@section('heading', 'New Batch: Select Eligible Collections')

@section('header_actions')
    <a href="{{ route('admin.batches.index') }}"
       class="px-4 py-2 rounded-full bg-white border border-[#E6E7E3] text-[#141513] text-xs font-bold hover:bg-[#F5F5F3] transition">
        &larr; Back to Batches
    </a>
@endsection

@section('content')
    @php
        $hasAdvanced = request()->hasAny([
            'date_from', 'date_to', 'vendor_id', 'tier', 'collector_id',
            'ffa_min', 'ffa_max', 'miu_min', 'miu_max',
            'gps_mismatch', 'over_volume', 'weighbridge_mismatch',
            'iscc_status', 'confirmation_status',
        ]);
        $oldSelected = collect(old('selected', []))->map(fn ($id) => (int) $id)->all();
    @endphp

    <!-- Collection Eligibility Filters (FR-A02) -->
    <form method="GET" action="{{ route('admin.batches.create') }}"
          class="bg-white rounded-[20px] sm:rounded-[22px] p-3.5 sm:p-4 border border-[#E6E7E3] mb-6 space-y-3 shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
        <div class="flex flex-wrap gap-2.5 items-center">
            <div class="relative w-full sm:flex-1 sm:min-w-[220px]">
                <svg class="w-4 h-4 text-[#7A7D78] absolute left-3.5 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Filter collections by event ID, UUID, vendor, collector..."
                       class="w-full pl-10 pr-4 py-2.5 rounded-full bg-[#F5F5F3] border border-transparent focus:border-[#B6F500] focus:bg-white text-xs focus:outline-none">
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-between sm:justify-end">
                <button type="button"
                        onclick="document.getElementById('picker-filters-grid').classList.toggle('hidden'); document.getElementById('picker-filters-grid').classList.toggle('grid');"
                        class="md:hidden px-4 py-2 rounded-full bg-[#F5F5F3] text-xs font-bold border border-[#E6E7E3]">
                    {{ $hasAdvanced ? 'Filters (Active)' : 'More Filters' }}
                </button>
                <div class="flex items-center gap-2 ml-auto sm:ml-0">
                    <button type="submit" class="px-5 py-2.5 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-95 transition">Filter Eligible</button>
                    @if(request()->hasAny(['search', 'date_from', 'date_to', 'vendor_id', 'tier', 'collector_id', 'ffa_min', 'ffa_max', 'miu_min', 'miu_max', 'gps_mismatch', 'over_volume', 'weighbridge_mismatch', 'iscc_status', 'confirmation_status']))
                        <a href="{{ route('admin.batches.create') }}" class="px-2.5 py-2 text-xs font-bold text-[#5D5F5B] underline">Reset</a>
                    @endif
                </div>
            </div>
        </div>

        <div id="picker-filters-grid" class="{{ $hasAdvanced ? 'grid' : 'hidden md:grid' }} grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 pt-2.5 border-t border-[#F0F1EE]">
            <select name="vendor_id" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">All Vendors</option>
                @foreach($vendors as $v)
                    <option value="{{ $v->id }}" @selected((string) request('vendor_id') === (string) $v->id)>{{ $v->vendor_code }} — {{ $v->name }}</option>
                @endforeach
            </select>

            <select name="tier" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">All Vendor Tiers</option>
                <option value="hotel" @selected(request('tier') === 'hotel')>Hotel</option>
                <option value="restaurant" @selected(request('tier') === 'restaurant')>Restaurant</option>
                <option value="street" @selected(request('tier') === 'street')>Street</option>
            </select>

            <select name="collector_id" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">All Collectors</option>
                @foreach($collectors as $c)
                    <option value="{{ $c->id }}" @selected((string) request('collector_id') === (string) $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>

            <select name="confirmation_status" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">Any Confirmation</option>
                <option value="confirmed" @selected(request('confirmation_status') === 'confirmed')>Confirmed</option>
                <option value="pending" @selected(request('confirmation_status') === 'pending')>Pending</option>
                <option value="disputed" @selected(request('confirmation_status') === 'disputed')>Disputed</option>
                <option value="none" @selected(request('confirmation_status') === 'none')>No Receipt</option>
            </select>

            <select name="iscc_status" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium">
                <option value="">Any Vendor ISCC</option>
                <option value="active" @selected(request('iscc_status') === 'active')>ISCC Active</option>
                <option value="pending" @selected(request('iscc_status') === 'pending')>ISCC Pending</option>
                <option value="expired" @selected(request('iscc_status') === 'expired')>ISCC Expired</option>
                <option value="none" @selected(request('iscc_status') === 'none')>No ISCC</option>
            </select>

            <input type="date" name="date_from" value="{{ request('date_from') }}" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium" title="Collected From">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium" title="Collected To">

            <div class="grid grid-cols-2 gap-1.5">
                <input type="number" step="0.1" name="ffa_min" value="{{ request('ffa_min') }}" placeholder="FFA min" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-mono">
                <input type="number" step="0.1" name="ffa_max" value="{{ request('ffa_max') }}" placeholder="FFA max" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-mono">
            </div>

            <div class="grid grid-cols-2 gap-1.5">
                <input type="number" step="0.1" name="miu_min" value="{{ request('miu_min') }}" placeholder="MIU min" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-mono">
                <input type="number" step="0.1" name="miu_max" value="{{ request('miu_max') }}" placeholder="MIU max" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-mono">
            </div>

            <div class="flex flex-wrap items-center gap-3 px-2 text-xs font-medium text-[#5D5F5B]">
                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                    <input type="checkbox" name="gps_mismatch" value="1" @checked(request()->boolean('gps_mismatch')) class="accent-[#1A1C19]">
                    <span>GPS Flag</span>
                </label>
                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                    <input type="checkbox" name="over_volume" value="1" @checked(request()->boolean('over_volume')) class="accent-[#1A1C19]">
                    <span>Over Vol</span>
                </label>
                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                    <input type="checkbox" name="weighbridge_mismatch" value="1" @checked(request()->boolean('weighbridge_mismatch')) class="accent-[#1A1C19]">
                    <span>WB Flag</span>
                </label>
            </div>
        </div>
    </form>

    @if($locations->isEmpty())
        <div class="mb-6 p-5 rounded-[22px] bg-amber-50 border border-amber-200 flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs text-amber-900 font-medium">
                No active oil storage locations (Tank, Drum Bay, or Warehouse Zone) exist yet. Create one before creating a batch.
            </div>
            <a href="{{ route('admin.storage-locations.index') }}" class="px-4 py-2 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold">
                Add Storage Location &rarr;
            </a>
        </div>
    @endif

    <!-- Batch Builder Form (submits to Mandatory Review Step) -->
    <form method="POST" action="{{ route('admin.batches.review') }}" id="batch-builder-form" class="space-y-6">
        @csrf

        <x-admin.panel class="shadow-sm border border-[#E6E7E3]">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-3">
                    <label class="block text-xs font-bold text-[#141513] mb-1">Batch Mode *</label>
                    <select name="mode" required class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                        <option value="segregated" @selected(old('mode', 'segregated') === 'segregated')>Segregated (Default)</option>
                        <option value="mass_balance" @selected(old('mode') === 'mass_balance')>Mass Balance</option>
                    </select>
                </div>

                <div class="md:col-span-4">
                    <label class="block text-xs font-bold text-[#141513] mb-1">Storage Location *</label>
                    <select name="storage_location_id" required class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                        <option value="">Select active tank / drum / warehouse...</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc->id }}" @selected((string) old('storage_location_id') === (string) $loc->id)>
                                {{ $loc->code }} — {{ $loc->name }} ({{ $loc->typeLabel() }}{{ $loc->capacity_liters ? ', ' . number_format($loc->capacity_liters, 0) . ' L cap' : '' }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-3">
                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Batch Notes (Optional)</label>
                    <input type="text" name="notes" value="{{ old('notes') }}" maxlength="1000" placeholder="Blending or tank note..."
                           class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                </div>

                <div class="md:col-span-2">
                    <button type="submit" @disabled($locations->isEmpty() || $eligibleEvents->isEmpty())
                            class="w-full py-2.5 px-4 rounded-full bg-[#B6F500] text-[#141513] text-xs font-extrabold hover:brightness-95 transition shadow-sm disabled:opacity-40">
                        Review Batch &rarr;
                    </button>
                </div>
            </div>
        </x-admin.panel>

        <div class="bg-white rounded-[20px] sm:rounded-[24px] border border-[#E6E7E3] overflow-hidden shadow-[0_4px_20px_-2px_rgba(26,28,25,0.04)]">
            <div class="px-4 py-3 bg-[#F9FAF8] border-b border-[#E6E7E3] flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="font-bold text-[#141513]">
                    Eligible Collections ({{ $eligibleEvents->total() }} available with unallocated litres)
                </div>
                <div class="flex items-center gap-3">
                    <button type="button" onclick="toggleAllPickerRows(true)" class="font-bold underline text-[#141513]">Select All Visible</button>
                    <button type="button" onclick="toggleAllPickerRows(false)" class="font-semibold text-[#7A7D78] underline">Clear</button>
                </div>
            </div>

            @if($eligibleEvents->isEmpty())
                <div class="py-12 px-6 text-center text-xs text-[#7A7D78]">
                    No synced effective collections with remaining unallocated litres match your filters.
                </div>
            @else
                <!-- Mobile Picker Cards -->
                <div class="md:hidden divide-y divide-[#F0F1EE]">
                    @foreach($eligibleEvents as $evt)
                        @php
                            $rem = round((float) $evt->remaining_liters, 2);
                            $confStatus = $evt->confirmation?->status ?? 'none';
                            $isDisputed = $confStatus === 'disputed';
                            $checked = in_array($evt->id, $oldSelected, true);
                            $valLiters = old("allocations.{$evt->id}.liters", number_format($rem, 2, '.', ''));
                            $ackChecked = (bool) old("allocations.{$evt->id}.disputed_acknowledged", false);
                        @endphp
                        <div class="p-4 space-y-2.5 {{ $isDisputed ? 'bg-amber-50/60' : '' }}">
                            <div class="flex items-start justify-between gap-2">
                                <label class="flex items-center gap-2 text-xs font-bold text-[#141513] cursor-pointer">
                                    <input type="checkbox" name="selected[]" value="{{ $evt->id }}" @checked($checked) class="picker-checkbox accent-[#1A1C19] w-4 h-4">
                                    <span class="font-mono">#{{ $evt->id }}</span>
                                    <span>{{ $evt->vendor?->name }}</span>
                                </label>
                                <span class="font-mono text-[11px] font-bold text-[#141513]">{{ number_format($rem, 2) }} L free</span>
                            </div>
                            <div class="text-[11px] text-[#7A7D78]">
                                {{ $evt->vendor?->vendor_code }} &bull; {{ ucfirst($evt->vendor?->tier ?? '') }} &bull; FFA: {{ $evt->field_ffa_percent !== null ? $evt->field_ffa_percent . '%' : 'Missing' }} &bull; MIU: {{ $evt->field_miu_percent !== null ? $evt->field_miu_percent . '%' : 'Missing' }}
                            </div>
                            <div class="flex flex-wrap gap-1">
                                @if($evt->vendor?->has_animal_origin) <x-admin.badge tone="red">Animal Origin</x-admin.badge> @endif
                                @if($evt->gps_mismatch_flag) <x-admin.badge tone="amber">GPS Flag</x-admin.badge> @endif
                                @if($evt->volume_above_expected_flag) <x-admin.badge tone="amber">Over Vol</x-admin.badge> @endif
                                @if($evt->weighbridge_mismatch_flag) <x-admin.badge tone="amber">WB Flag</x-admin.badge> @endif
                                @if($isDisputed) <x-admin.badge tone="red">Disputed</x-admin.badge> @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="text-[11px] font-semibold text-[#5D5F5B]">Litres:</label>
                                <input type="number" step="0.01" min="0.01" max="{{ number_format($rem, 2, '.', '') }}"
                                       name="allocations[{{ $evt->id }}][liters]" value="{{ $valLiters }}"
                                       class="w-28 px-2.5 py-1.5 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono font-bold">
                                @if($isDisputed)
                                    <label class="inline-flex items-center gap-1.5 text-[11px] font-bold text-red-700 cursor-pointer">
                                        <input type="checkbox" name="allocations[{{ $evt->id }}][disputed_acknowledged]" value="1" @checked($ackChecked) class="accent-red-700">
                                        <span>Acknowledge Disputed</span>
                                    </label>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Desktop Picker Table -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F9FAF8] border-b border-[#E6E7E3] text-[#7A7D78] uppercase tracking-wider text-[10px]">
                            <tr>
                                <th class="py-3 px-4 font-bold w-10">Pick</th>
                                <th class="py-3 px-4 font-bold">Collection &amp; Date</th>
                                <th class="py-3 px-4 font-bold">Vendor &amp; Compliance</th>
                                <th class="py-3 px-4 font-bold">Field FFA / MIU</th>
                                <th class="py-3 px-4 font-bold">Available / Total</th>
                                <th class="py-3 px-4 font-bold">Litres to Batch *</th>
                                <th class="py-3 px-4 font-bold">Flags &amp; Confirmation</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#F0F1EE]">
                            @foreach($eligibleEvents as $evt)
                                @php
                                    $rem = round((float) $evt->remaining_liters, 2);
                                    $allocAlready = round((float) ($evt->allocated_liters ?? 0), 2);
                                    $confStatus = $evt->confirmation?->status ?? 'none';
                                    $isDisputed = $confStatus === 'disputed';
                                    $checked = in_array($evt->id, $oldSelected, true);
                                    $valLiters = old("allocations.{$evt->id}.liters", number_format($rem, 2, '.', ''));
                                    $ackChecked = (bool) old("allocations.{$evt->id}.disputed_acknowledged", false);
                                    $isccExpiredOrMissing = ($evt->vendor?->iscc_declaration_status ?? 'none') === 'none' || $evt->vendor?->isIsccExpired();
                                @endphp
                                <tr class="{{ $isDisputed ? 'bg-amber-50/70' : 'hover:bg-[#F9FAF8]' }} transition">
                                    <td class="py-3 px-4">
                                        <input type="checkbox" name="selected[]" value="{{ $evt->id }}" @checked($checked)
                                               class="picker-checkbox accent-[#1A1C19] w-4 h-4 cursor-pointer">
                                    </td>
                                    <td class="py-3 px-4">
                                        <a href="{{ route('admin.events.show', $evt) }}" class="font-mono font-bold text-[#141513] underline">#{{ $evt->id }}</a>
                                        <div class="text-[11px] text-[#7A7D78]">{{ $evt->collected_at?->format('d M Y, H:i') }} GMT</div>
                                        <div class="text-[11px] text-[#7A7D78]">{{ $evt->collector?->name ?? '-' }}</div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-semibold text-[#141513]">{{ $evt->vendor?->name }}</div>
                                        <div class="text-[11px] text-[#7A7D78]">{{ $evt->vendor?->vendor_code }} &bull; {{ ucfirst($evt->vendor?->tier ?? '') }}</div>
                                        <div class="flex flex-wrap gap-1 mt-1">
                                            @if($evt->vendor?->has_animal_origin)
                                                <x-admin.badge tone="red">Animal Origin</x-admin.badge>
                                            @endif
                                            @if($isccExpiredOrMissing)
                                                <x-admin.badge tone="amber">ISCC {{ $evt->vendor?->isIsccExpired() ? 'Expired' : 'Missing' }}</x-admin.badge>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 font-mono">
                                        <div>FFA: <strong>{{ $evt->field_ffa_percent !== null ? number_format($evt->field_ffa_percent, 2) . '%' : 'Missing' }}</strong></div>
                                        <div class="text-[#7A7D78]">MIU: {{ $evt->field_miu_percent !== null ? number_format($evt->field_miu_percent, 2) . '%' : 'Missing' }}</div>
                                    </td>
                                    <td class="py-3 px-4 font-mono">
                                        <div class="font-bold text-[#141513]">{{ number_format($rem, 2) }} L rem</div>
                                        <div class="text-[11px] text-[#7A7D78]">of {{ number_format($evt->volume_liters, 2) }} L ({{ number_format($allocAlready, 2) }} used)</div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <input type="number" step="0.01" min="0.01" max="{{ number_format($rem, 2, '.', '') }}"
                                               name="allocations[{{ $evt->id }}][liters]" value="{{ $valLiters }}"
                                               class="w-28 px-2.5 py-1.5 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono font-bold focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white">
                                    </td>
                                    <td class="py-3 px-4 space-y-1">
                                        <div class="flex flex-wrap gap-1">
                                            @if($evt->gps_mismatch_flag) <x-admin.badge tone="amber">GPS Mismatch</x-admin.badge> @endif
                                            @if($evt->volume_above_expected_flag) <x-admin.badge tone="amber">Over Expected</x-admin.badge> @endif
                                            @if($evt->weighbridge_mismatch_flag) <x-admin.badge tone="amber">WB Mismatch</x-admin.badge> @endif
                                            @if($confStatus !== 'none')
                                                <x-admin.badge tone="{{ $confStatus === 'confirmed' ? 'green' : ($isDisputed ? 'red' : 'slate') }}">
                                                    {{ ucfirst($confStatus) }}
                                                </x-admin.badge>
                                            @endif
                                        </div>
                                        @if($isDisputed)
                                            <label class="inline-flex items-center gap-1.5 text-[11px] font-bold text-red-700 cursor-pointer pt-1">
                                                <input type="checkbox" name="allocations[{{ $evt->id }}][disputed_acknowledged]" value="1" @checked($ackChecked) class="accent-red-700">
                                                <span>Acknowledge Disputed</span>
                                            </label>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($eligibleEvents->hasPages())
                    <div class="px-4 py-3 border-t border-[#E6E7E3]">
                        {{ $eligibleEvents->links() }}
                    </div>
                @endif
            @endif
        </div>
    </form>

    <script>
        function toggleAllPickerRows(checked) {
            document.querySelectorAll('.picker-checkbox').forEach((cb) => {
                cb.checked = checked;
            });
        }
    </script>
@endsection
