@extends('layouts.admin')

@section('title', 'Storage Locations')
@section('heading', 'Storage Locations')

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Left: Add New Storage Location -->
        <div class="lg:col-span-4 min-w-0">
            <x-admin.panel class="shadow-sm border border-[#E6E7E3]">
                <div class="flex items-center gap-2.5 pb-3 border-b border-[#E6E7E3] mb-4">
                    <span class="w-8 h-8 rounded-xl bg-[#1A1C19] text-[#B6F500] flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    </span>
                    <div>
                        <h2 class="font-display font-bold text-base text-[#141513]">Add Storage Location</h2>
                        <p class="text-[11px] text-[#7A7D78]">Managed tanks, drums, warehouse bays &amp; sample stores (FR-A07, FR-C03).</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.storage-locations.store') }}" class="space-y-3.5">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-[#141513] mb-1">Location Code *</label>
                        <input type="text" name="code" value="{{ old('code') }}" required maxlength="40"
                               placeholder="e.g. TANK-A1 or SMP-BAY-01"
                               class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm font-mono uppercase focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-[#141513] mb-1">Location Name *</label>
                        <input type="text" name="name" value="{{ old('name') }}" required maxlength="120"
                               placeholder="e.g. Tema Depot Main Tank A1"
                               class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-[#141513] mb-1">Type *</label>
                            <select name="type" required class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white">
                                <option value="tank" @selected(old('type') === 'tank')>Storage Tank</option>
                                <option value="drum" @selected(old('type') === 'drum')>Drum Bay</option>
                                <option value="warehouse" @selected(old('type') === 'warehouse')>Warehouse Zone</option>
                                <option value="sample_store" @selected(old('type') === 'sample_store')>Sample Store</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Capacity (Liters)</label>
                            <input type="number" step="0.01" min="1" name="capacity_liters" value="{{ old('capacity_liters') }}"
                                   placeholder="Optional"
                                   class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm font-mono focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Notes</label>
                        <input type="text" name="notes" value="{{ old('notes') }}" maxlength="500"
                               placeholder="Optional depot instructions"
                               class="w-full px-3.5 py-2.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:bg-white">
                    </div>

                    <button type="submit" class="w-full py-3 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold hover:opacity-95 transition">
                        Save Storage Location
                    </button>
                </form>

                <div class="mt-4 p-3 rounded-2xl bg-[#F5F5F3] text-[11px] text-[#5D5F5B]">
                    Locations in use are never deleted to preserve batch &amp; sample traceability — deactivate instead.
                </div>
            </x-admin.panel>
        </div>

        <!-- Right: Managed Locations List -->
        <div class="lg:col-span-8 min-w-0">
            <x-admin.panel class="shadow-sm border border-[#E6E7E3]">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-[#E6E7E3] mb-4">
                    <div>
                        <h2 class="font-display font-bold text-base text-[#141513]">Configured Depot Locations ({{ $locations->count() }})</h2>
                        <p class="text-[11px] text-[#7A7D78]">Rename, adjust capacity, or deactivate locations (changes are logged in Audit Trail).</p>
                    </div>
                </div>

                @if($locations->isEmpty())
                    <div class="py-10 text-center text-xs text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                        No storage locations added yet. Create your first tank, drum bay, warehouse area, or sample store on the left.
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach($locations as $loc)
                            @php
                                $currentLiters = (float) ($stockByLocation[$loc->id] ?? 0);
                                $overCapacity = $loc->capacity_liters && $currentLiters > $loc->capacity_liters;
                            @endphp
                            <div class="p-4 rounded-2xl border {{ $loc->is_active ? 'bg-[#F9FAF8] border-[#E6E7E3]' : 'bg-[#F5F5F3]/70 border-[#E6E7E3] opacity-75' }} space-y-3">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-full bg-[#1A1C19] text-[#B6F500]">{{ $loc->code }}</span>
                                            <span class="font-display font-bold text-sm text-[#141513] break-words">{{ $loc->name }}</span>
                                            <x-admin.badge tone="{{ $loc->type === 'sample_store' ? 'slate' : 'volt' }}">{{ $loc->typeLabel() }}</x-admin.badge>
                                            <x-admin.badge tone="{{ $loc->is_active ? 'green' : 'red' }}">{{ $loc->is_active ? 'Active' : 'Inactive' }}</x-admin.badge>
                                        </div>
                                        <div class="text-xs text-[#7A7D78] mt-2 flex flex-wrap gap-x-4 gap-y-1">
                                            @if($loc->type === 'sample_store')
                                                @php $locSamples = $activeSamplesByLocation->get($loc->id, collect()); @endphp
                                                <span>Active Samples: <strong class="text-[#141513]">{{ $locSamples->count() }}</strong></span>
                                                <span>Type: <strong class="text-[#141513]">Retained Sample Bottles</strong></span>
                                            @else
                                                <span>Batches: <strong class="text-[#141513]">{{ $loc->batches_count }}</strong></span>
                                                <span>Current Stock: <strong class="{{ $overCapacity ? 'text-amber-700' : 'text-[#141513]' }}">{{ number_format($currentLiters, 2) }} L</strong></span>
                                                <span>Capacity: <strong class="text-[#141513]">{{ $loc->capacity_liters ? number_format($loc->capacity_liters, 0) . ' L' : 'Unlimited' }}</strong></span>
                                            @endif
                                        </div>
                                        @if($loc->type === 'sample_store')
                                            @php $locSamples = $activeSamplesByLocation->get($loc->id, collect()); @endphp
                                            @if($locSamples->isNotEmpty())
                                                <div class="mt-2 flex flex-wrap gap-1.5">
                                                    @foreach($locSamples as $smp)
                                                        <a href="{{ route('admin.batches.show', $smp->batch_id) }}"
                                                           class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white border border-[#E6E7E3] text-[11px] font-mono text-[#141513] hover:border-[#1A1C19] transition">
                                                            <span class="font-bold">{{ $smp->effectiveSampleId() }}</span>
                                                            <span class="text-[#7A7D78]">({{ $smp->batch?->batch_code }})</span>
                                                        </a>
                                                    @endforeach
                                                </div>
                                            @endif
                                        @endif
                                        @if($loc->notes)
                                            <div class="text-[11px] text-[#5D5F5B] mt-1.5">{{ $loc->notes }}</div>
                                        @endif
                                    </div>

                                    <div class="flex items-center gap-2 shrink-0">
                                        <button type="button"
                                                onclick="document.getElementById('edit-loc-{{ $loc->id }}').classList.toggle('hidden')"
                                                class="px-3.5 py-1.5 rounded-full text-xs font-bold bg-white border border-[#E6E7E3] text-[#141513] hover:border-[#1A1C19] transition">
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.storage-locations.toggle-active', $loc) }}">
                                            @csrf
                                            <button type="submit"
                                                    class="px-3.5 py-1.5 rounded-full text-xs font-bold border transition {{ $loc->is_active ? 'bg-white border-[#E6E7E3] text-[#5D5F5B] hover:border-red-300 hover:text-red-700' : 'bg-[#B6F500] border-[#B6F500] text-[#141513]' }}">
                                                {{ $loc->is_active ? 'Deactivate' : 'Activate' }}
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                <form id="edit-loc-{{ $loc->id }}" method="POST" action="{{ route('admin.storage-locations.update', $loc) }}"
                                      class="hidden pt-3 border-t border-[#E6E7E3]/80 space-y-3">
                                    @csrf
                                    @method('PUT')
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                        <div>
                                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Location Name *</label>
                                            <input type="text" name="name" value="{{ $loc->name }}" required maxlength="120"
                                                   class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Capacity (Liters)</label>
                                            <input type="number" step="0.01" min="1" name="capacity_liters" value="{{ $loc->capacity_liters }}" placeholder="Unlimited"
                                                   class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs font-mono focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Notes</label>
                                            <input type="text" name="notes" value="{{ $loc->notes }}" placeholder="Optional instructions"
                                                   class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6E7E3] text-xs focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                                        </div>
                                    </div>
                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button"
                                                onclick="document.getElementById('edit-loc-{{ $loc->id }}').classList.add('hidden')"
                                                class="px-3.5 py-1.5 rounded-full text-xs font-semibold text-[#5D5F5B] hover:bg-[#E6E7E3]/50 transition">
                                            Cancel
                                        </button>
                                        <button type="submit"
                                                class="px-4 py-1.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold hover:opacity-95 transition">
                                            Save Changes
                                        </button>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-admin.panel>
        </div>
    </div>
@endsection
