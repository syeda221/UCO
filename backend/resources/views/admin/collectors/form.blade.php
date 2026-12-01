@extends('layouts.admin')

@section('title', $isEdit ? 'Edit Collector' : 'Add Collector')
@section('heading', $isEdit ? 'Edit Collector: ' . $collector->name : 'Register Field Collector')

@section('header_actions')
    <a href="{{ route('admin.collectors.index') }}"
       class="px-4 py-2 rounded-full bg-white border border-[#E6E7E3] text-xs font-semibold hover:bg-[#F5F5F3] transition">
        &larr; Back to Collectors
    </a>
    @if($isEdit)
        <a href="{{ route('admin.events.index', ['collector_id' => $collector->id]) }}"
           class="px-4 py-2 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold inline-flex items-center gap-2 shadow-sm hover:brightness-95 transition">
            <span>Pickup History &rarr;</span>
        </a>
    @endif
@endsection

@section('content')
    @if($isEdit && $profileStats)
        <div class="max-w-4xl bg-[#1A1C19] text-white rounded-[20px] sm:rounded-[24px] p-4 sm:p-6 mb-6 shadow-md">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-2xl bg-[#B6F500] text-[#141513] font-display font-extrabold text-sm flex items-center justify-center shrink-0">
                        {{ strtoupper(substr($collector->name, 0, 2)) }}
                    </div>
                    <div>
                        <div class="text-xs font-semibold text-[#B6F500] uppercase tracking-wider">Field Collector Performance</div>
                        <div class="font-display font-bold text-lg text-white flex flex-wrap items-center gap-2 mt-0.5">
                            <span>{{ $collector->name }}</span>
                            @if($collector->assigned_area)
                                <span class="px-2.5 py-0.5 rounded-full bg-white/10 text-[#E6E7E3] text-xs font-semibold">{{ $collector->assigned_area }}</span>
                            @endif
                        </div>
                    </div>
                </div>
                <span class="px-3 py-1 rounded-full text-xs font-bold {{ $collector->is_active ? 'bg-[#B6F500] text-[#141513]' : 'bg-red-100 text-red-800' }}">
                    {{ $collector->is_active ? 'App Access Active' : 'Deactivated' }}
                </span>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="rounded-2xl bg-[#B6F500] text-[#141513] p-4">
                    <div class="text-xs font-bold text-[#141513]/75">Total Volume</div>
                    <div class="font-display font-extrabold text-xl mt-1">{{ number_format($profileStats['total_liters'], 1) }} L</div>
                    <div class="text-[11px] font-semibold mt-0.5">~{{ number_format($profileStats['total_kg'], 0) }} kg net</div>
                </div>
                <div class="rounded-2xl bg-white/10 p-4">
                    <div class="text-xs text-[#A3A6A0]">Verified Pickups</div>
                    <div class="font-display font-bold text-xl text-white mt-1">{{ $profileStats['pickups_count'] }}</div>
                </div>
                <div class="rounded-2xl bg-white/10 p-4">
                    <div class="text-xs text-[#A3A6A0]">Flagged Events</div>
                    <div class="font-display font-bold text-xl text-amber-300 mt-1">{{ $profileStats['flagged_count'] }}</div>
                </div>
                <div class="rounded-2xl bg-white/10 p-4">
                    <div class="text-xs text-[#A3A6A0]">Last Sync</div>
                    <div class="font-display font-bold text-sm text-[#B6F500] mt-2">
                        {{ $collector->last_synced_at ? $collector->last_synced_at->diffForHumans() : 'Never' }}
                    </div>
                </div>
            </div>
        </div>
    @endif

    <form method="POST"
          action="{{ $isEdit ? route('admin.collectors.update', $collector) : route('admin.collectors.store') }}"
          autocomplete="off"
          class="max-w-4xl space-y-6">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <!-- Off-screen trap so browser password manager does not autofill Admin credentials -->
        <div style="position: fixed; left: -9999px; top: -9999px; opacity: 0; pointer-events: none;" aria-hidden="true">
            <input type="text" name="_trap_user" autocomplete="username" tabindex="-1">
            <input type="password" name="_trap_pass" autocomplete="current-password" tabindex="-1">
        </div>

        <x-admin.panel class="space-y-4">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-2xl bg-[#B6F500] text-[#141513] flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/>
                    </svg>
                </span>
                <div>
                    <h2 class="font-display font-bold text-base">1. Collector Identity &amp; Contact</h2>
                    <p class="text-xs text-[#7A7D78]">Active collectors sign in on the Flutter Collector App using phone or email.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Full Name *</label>
                    <input type="text" name="name" value="{{ old('name', $collector->name) }}" required autocomplete="off"
                           placeholder="Collector full name"
                           class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Collector ID / License No.</label>
                    <input type="text" name="collector_id_number" value="{{ old('collector_id_number', $collector->collector_id_number) }}"
                           placeholder="e.g. COL-01 / ID-8492"
                           class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm font-mono focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Phone (for Login) *</label>
                    <input type="tel" name="phone" value="{{ old('phone', $collector->phone) }}" required autocomplete="off"
                           @if(!$isEdit) readonly onfocus="this.removeAttribute('readonly')" @endif
                           placeholder="Collector phone number"
                           class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Email *</label>
                    <input type="email" name="email" value="{{ old('email', $collector->email) }}" required autocomplete="off"
                           @if(!$isEdit) readonly onfocus="this.removeAttribute('readonly')" @endif
                           placeholder="collector@domain.com"
                           class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                </div>
            </div>
        </x-admin.panel>

        <x-admin.panel class="space-y-4">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-2xl bg-[#1A1C19] text-[#B6F500] flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>
                    </svg>
                </span>
                <div>
                    <h2 class="font-display font-bold text-base">2. Assigned Area / Route &amp; Vehicle</h2>
                    <p class="text-xs text-[#7A7D78]">Synced to mobile app so collector sees their route vendors first.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Assigned Area / Route</label>
                    <input type="text" name="assigned_area" list="area_zone_suggestions"
                           value="{{ old('assigned_area', $collector->assigned_area) }}"
                           placeholder="e.g. North Zone, Osu - Airport"
                           class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                    @if($areaZones->isNotEmpty())
                        <datalist id="area_zone_suggestions">
                            @foreach($areaZones as $zone)
                                <option value="{{ $zone }}">
                            @endforeach
                        </datalist>
                    @endif
                </div>
                <div>
                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Vehicle Details (Type &amp; Plate)</label>
                    <input type="text" name="vehicle_details" value="{{ old('vehicle_details', $collector->vehicle_details) }}"
                           placeholder="e.g. Pickup Van • GW-4421-24"
                           class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                </div>
            </div>
        </x-admin.panel>

        <x-admin.panel class="space-y-4">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-2xl bg-[#B6F500] text-[#141513] flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                </span>
                <div>
                    <h2 class="font-display font-bold text-base">3. App Access &amp; Credentials</h2>
                    <p class="text-xs text-[#7A7D78]">Deactivating revokes active Sanctum mobile tokens immediately.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">
                        {{ $isEdit ? 'New Password (leave blank to keep existing)' : 'Initial Password (min 8 chars) *' }}
                    </label>
                    <input type="password" name="password" value=""
                           @if(!$isEdit) required @endif minlength="8"
                           autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')"
                           placeholder="{{ $isEdit ? 'Enter new password to reset' : 'Min 8 characters' }}"
                           class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Account Status *</label>
                    <select name="is_active" class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                        <option value="1" @selected(old('is_active', $collector->is_active ? '1' : '0') == '1')>Active (App Sign-In Allowed)</option>
                        <option value="0" @selected(old('is_active', $collector->is_active ? '1' : '0') == '0')>Deactivated (Revokes App Access)</option>
                    </select>
                </div>
            </div>

            <div class="pt-2 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 sm:gap-3">
                <a href="{{ route('admin.collectors.index') }}"
                   class="w-full sm:w-auto text-center px-5 py-2.5 rounded-full bg-[#F5F5F3] text-[#141513] text-xs font-bold hover:bg-[#E6E7E3] transition">
                    Cancel
                </a>
                <button type="submit"
                        class="w-full sm:w-auto justify-center px-6 py-2.5 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold hover:brightness-95 transition flex items-center gap-2 shadow-sm">
                    <span>{{ $isEdit ? 'Save Collector Updates' : '+ Create Collector Account' }}</span>
                </button>
            </div>
        </x-admin.panel>
    </form>
@endsection
