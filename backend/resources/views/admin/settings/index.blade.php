@extends('layouts.admin')

@section('title', 'System Settings')
@section('heading', 'System Settings')

@section('content')
    <div class="max-w-3xl space-y-6">
        <div class="bg-[#1A1C19] text-white rounded-[20px] sm:rounded-[26px] p-4 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-widest text-[#B6F500]">
                    <span class="w-2 h-2 rounded-full bg-[#B6F500]"></span>
                    Configurable Parameters
                </div>
                <h2 class="font-display font-extrabold text-xl mt-1">Conversion &amp; GPS Verification Rules</h2>
                <p class="text-xs text-[#A3A6A0] mt-1 max-w-xl">
                    Updating these values applies immediately to newly captured collections and mobile syncs. Historical collection events store their own immutable <code class="text-[#B6F500]">density_used</code> snapshot so past reports never drift.
                </p>
            </div>
            @if($updatedAt)
                <div class="text-right shrink-0 bg-white/10 rounded-2xl px-4 py-2.5 border border-white/10">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[#A3A6A0]">Last Updated</div>
                    <div class="text-xs font-bold text-white mt-0.5">{{ \Illuminate\Support\Carbon::parse($updatedAt)->format('d M Y, H:i') }}</div>
                </div>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.settings.update') }}"
              class="bg-white rounded-[20px] sm:rounded-[26px] border border-[#E6E7E3] p-4 sm:p-7 space-y-5 sm:space-y-6 shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
            @csrf
            @method('PUT')

            <div class="grid sm:grid-cols-2 gap-6">
                <div>
                    <label for="uco_density_kg_per_liter" class="block text-xs font-bold uppercase tracking-wider text-[#5D5F5B] mb-2">
                        UCO Density (kg per Liter) <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <input type="text"
                               inputmode="decimal"
                               id="uco_density_kg_per_liter"
                               name="uco_density_kg_per_liter"
                               value="{{ old('uco_density_kg_per_liter', number_format($density, 4, '.', '')) }}"
                               class="w-full rounded-2xl border border-[#D4D6D0] bg-[#FAFBF9] px-4 py-3 text-sm font-semibold text-[#141513] focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:border-[#141513]"
                               required>
                        <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs font-bold text-[#7A7D78]">kg/L</span>
                    </div>
                    <p class="mt-2 text-xs text-[#7A7D78]">
                        Standard UCO density is <strong class="text-[#141513]">0.92 kg/L</strong> (allowed range 0.75–1.10 kg/L). Comma decimals like <code class="bg-[#F5F5F3] px-1 rounded">0,92</code> are normalized automatically.
                    </p>
                    @error('uco_density_kg_per_liter')
                        <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="gps_mismatch_threshold_meters" class="block text-xs font-bold uppercase tracking-wider text-[#5D5F5B] mb-2">
                        GPS Mismatch Threshold (meters) <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <input type="number"
                               id="gps_mismatch_threshold_meters"
                               name="gps_mismatch_threshold_meters"
                               min="10"
                               max="5000"
                               step="1"
                               value="{{ old('gps_mismatch_threshold_meters', (int) $gpsThreshold) }}"
                               class="w-full rounded-2xl border border-[#D4D6D0] bg-[#FAFBF9] px-4 py-3 text-sm font-semibold text-[#141513] focus:outline-none focus:ring-2 focus:ring-[#B6F500] focus:border-[#141513]"
                               required>
                        <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs font-bold text-[#7A7D78]">m</span>
                    </div>
                    <p class="mt-2 text-xs text-[#7A7D78]">
                        Pickups farther than this distance from the registered vendor pin trigger a <strong class="text-[#141513]">GPS Mismatch</strong> review flag (default 200 m).
                    </p>
                    @error('gps_mismatch_threshold_meters')
                        <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="pt-4 border-t border-[#E6E7E3] flex flex-wrap items-center justify-between gap-3">
                <span class="text-xs text-[#7A7D78]">All changes are logged in the immutable Audit Trail.</span>
                <button type="submit"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-full bg-[#B6F500] hover:bg-[#a6e000] text-[#141513] font-bold text-sm px-6 py-3 shadow-sm transition-colors cursor-pointer">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>
                    </svg>
                    Save Settings
                </button>
            </div>
        </form>
    </div>
@endsection
