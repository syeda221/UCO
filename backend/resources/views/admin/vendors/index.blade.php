@extends('layouts.admin')

@section('title', 'Vendors Management')
@section('heading', 'Vendors')

@section('header_actions')
    <a href="{{ route('admin.vendors.create') }}"
       class="px-4 py-2 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold flex items-center gap-2 shadow-sm hover:brightness-95 transition whitespace-nowrap">
        <span class="w-5 h-5 rounded-full bg-[#1A1C19] text-[#B6F500] flex items-center justify-center">
            <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
        </span>
        <span>Add Vendor</span>
    </a>
@endsection

@section('content')
    <!-- Stitch Quick Summary Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-admin.kpi-card label="Total Vendors" :value="$summary['total'] ?? $vendors->total()">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Active in App" :value="$summary['active'] ?? 0" variant="volt">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="ISCC Certified" :value="$summary['iscc_active'] ?? 0">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Expiry Attention"
                          :value="$summary['attention'] ?? 0"
                          :alert="($summary['attention'] ?? 0) > 0"
                          :href="route('admin.vendors.index', ['compliance_flag' => 'expiring_attention'])">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>
    </div>

    <!-- Search & Filters -->
    @php
        $hasAdvancedVendorFilter = request()->hasAny(['tier', 'area_zone', 'mou_status', 'iscc_status', 'compliance_flag']);
    @endphp
    <form method="GET" action="{{ route('admin.vendors.index') }}"
          class="bg-white rounded-[20px] sm:rounded-[22px] p-3.5 sm:p-4 border border-[#E6E7E3] mb-6 space-y-3 shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
        <div class="flex flex-wrap gap-2.5 sm:gap-3 items-center">
            <div class="relative w-full sm:flex-1 sm:min-w-[220px]">
                <svg class="w-4 h-4 text-[#7A7D78] absolute left-3.5 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Search vendor name, code, area, or address..."
                       class="w-full pl-10 pr-4 py-2.5 rounded-full bg-[#F5F5F3] border border-transparent focus:border-[#B6F500] focus:bg-white text-xs focus:outline-none transition">
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-between sm:justify-end shrink-0">
                <button type="button"
                        onclick="document.getElementById('vendor-filters-grid').classList.toggle('hidden'); document.getElementById('vendor-filters-grid').classList.toggle('grid');"
                        class="md:hidden inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#F5F5F3] text-[#141513] text-xs font-bold border border-[#E6E7E3]">
                    <span>{{ $hasAdvancedVendorFilter ? 'Filters (Active)' : 'More Filters' }}</span>
                </button>
                <div class="flex items-center gap-2 ml-auto sm:ml-0">
                    <button type="submit" class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-95 transition">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#B6F500]"></span>
                        <span>Filter</span>
                    </button>
                    @if(request()->hasAny(['search', 'tier', 'area_zone', 'mou_status', 'iscc_status', 'compliance_flag']))
                        <a href="{{ route('admin.vendors.index') }}" class="px-2.5 py-2 text-xs font-bold text-[#5D5F5B] hover:text-[#141513] underline">Reset</a>
                    @endif
                </div>
            </div>
        </div>

        <div id="vendor-filters-grid" class="{{ $hasAdvancedVendorFilter ? 'grid' : 'hidden md:grid' }} grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 pt-2.5 border-t border-[#F0F1EE]">
            <select name="tier" class="w-full px-3.5 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                <option value="">All Tiers</option>
                <option value="hotel" @selected(request('tier') === 'hotel')>Hotel</option>
                <option value="restaurant" @selected(request('tier') === 'restaurant')>Restaurant</option>
                <option value="street" @selected(request('tier') === 'street')>Street Vendor</option>
            </select>

            <select name="area_zone" class="w-full px-3.5 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                <option value="">All Areas / Zones</option>
                @foreach($areaZones as $zone)
                    <option value="{{ $zone }}" @selected(request('area_zone') === $zone)>{{ $zone }}</option>
                @endforeach
            </select>

            <select name="mou_status" class="w-full px-3.5 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                <option value="">All MOU / LOI</option>
                <option value="mou_active" @selected(request('mou_status') === 'mou_active')>MOU Active</option>
                <option value="loi" @selected(request('mou_status') === 'loi')>LOI</option>
                <option value="expired" @selected(request('mou_status') === 'expired')>Expired</option>
                <option value="none" @selected(request('mou_status') === 'none')>None</option>
            </select>

            <select name="iscc_status" class="w-full px-3.5 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                <option value="">All ISCC Status</option>
                <option value="active" @selected(request('iscc_status') === 'active')>ISCC Active</option>
                <option value="pending" @selected(request('iscc_status') === 'pending')>ISCC Pending</option>
                <option value="expired" @selected(request('iscc_status') === 'expired')>ISCC Expired</option>
                <option value="none" @selected(request('iscc_status') === 'none')>ISCC None</option>
            </select>

            <select name="compliance_flag" class="w-full px-3.5 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-[#B6F500] col-span-2 sm:col-span-1">
                <option value="">All Flags</option>
                <option value="expiring_attention" @selected(request('compliance_flag') === 'expiring_attention')>Expiring / Expired MOU or ISCC</option>
                <option value="animal_origin" @selected(request('compliance_flag') === 'animal_origin')>Animal Origin Only</option>
                <option value="10_plus_tonnes" @selected(request('compliance_flag') === '10_plus_tonnes')>10+ Tonnes/Mo Only</option>
            </select>
        </div>
    </form>

    <!-- Vendors Directory Card -->
    <x-admin.panel>
        @if($vendors->isEmpty())
            <div class="py-12 text-center text-sm text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                No vendors found. Click "+ Add Vendor" to register a vendor.
            </div>
        @else
            <div class="md:hidden space-y-3">
                @foreach($vendors as $vendor)
                    @php
                        $assignedTiers = $vendor->containers->pluck('qualiplast_tier')->filter()->unique()->values();
                        $atVendorCount = $vendor->containers->where('custody_state', 'at_vendor')->count();
                        $inTransitCount = $vendor->containers->where('custody_state', 'collected')->count();
                        $atDepotCount = $vendor->containers->where('custody_state', 'at_depot')->count();
                    @endphp
                    <div class="rounded-2xl border border-[#E6E7E3] bg-[#FAFBF9] p-4 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                    <span class="w-2 h-2 rounded-full shrink-0 {{ $vendor->is_active ? 'bg-[#B6F500]' : 'bg-red-400' }}"></span>
                                    <span class="font-mono text-xs font-bold text-[#141513]">{{ $vendor->vendor_code }}</span>
                                    <x-admin.badge tone="neutral" class="capitalize">{{ $vendor->tier }}</x-admin.badge>
                                    @if(!$vendor->is_active)
                                        <x-admin.badge tone="red">Inactive</x-admin.badge>
                                    @endif
                                </div>
                                <div class="font-display font-bold text-base text-[#141513] truncate">{{ $vendor->name }}</div>
                                <div class="text-xs text-[#7A7D78] truncate">{{ $vendor->address ?: 'No address recorded' }}</div>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-1.5">
                            @if($vendor->area_zone)
                                <x-admin.badge tone="neutral">{{ $vendor->area_zone }}</x-admin.badge>
                            @endif
                            @if($vendor->assignedCollector)
                                <x-admin.badge tone="dark">Col: {{ $vendor->assignedCollector->name }}</x-admin.badge>
                            @endif
                            @if($vendor->has_animal_origin)
                                <x-admin.badge tone="amber">Animal Origin</x-admin.badge>
                            @endif
                            @if($vendor->produces_10_plus_tonnes_monthly)
                                <x-admin.badge tone="dark">10+ t/mo</x-admin.badge>
                            @endif
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 text-xs bg-white rounded-xl p-3 border border-[#EBECE8]">
                            <div>
                                <div class="text-[10px] font-bold uppercase text-[#7A7D78]">MOU / LOI</div>
                                <div class="mt-0.5 font-semibold">
                                    @if($vendor->isMouExpired())
                                        <span class="text-rose-700">Expired</span>
                                    @elseif($vendor->isMouExpiringSoon())
                                        <span class="text-amber-700">Expiring {{ $vendor->mou_expiry_date?->format('d M') }}</span>
                                    @else
                                        <span class="uppercase">{{ str_replace('_', ' ', $vendor->mou_status) }}</span>
                                    @endif
                                </div>
                            </div>
                            <div>
                                <div class="text-[10px] font-bold uppercase text-[#7A7D78]">ISCC Decl.</div>
                                <div class="mt-0.5 font-semibold">
                                    @if($vendor->isIsccExpired())
                                        <span class="text-rose-700">Expired</span>
                                    @elseif($vendor->isIsccExpiringSoon())
                                        <span class="text-amber-700">Expiring {{ $vendor->iscc_expiry_date?->format('d M') }}</span>
                                    @else
                                        <span class="uppercase">{{ $vendor->iscc_declaration_status }}</span>
                                    @endif
                                </div>
                            </div>
                            <div>
                                <div class="text-[10px] font-bold uppercase text-[#7A7D78]">Expected Vol</div>
                                <div class="mt-0.5 font-bold text-[#141513]">
                                    {{ $vendor->expected_monthly_volume !== null ? number_format($vendor->expected_monthly_volume, 0) . ' ' . ($vendor->expected_volume_unit === 'kg' ? 'kg/mo' : 'L/mo') : '—' }}
                                </div>
                            </div>
                            <div>
                                <div class="text-[10px] font-bold uppercase text-[#7A7D78]">Containers &amp; Docs</div>
                                <div class="mt-0.5 font-semibold text-[#141513]">
                                    {{ $vendor->containers_count }} QR &bull; {{ $vendor->documents_count }} docs
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 pt-1">
                            <a href="{{ route('admin.vendors.edit', $vendor) }}"
                               class="flex-1 text-center px-3.5 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:bg-[#B6F500] hover:text-[#141513] transition">
                                Edit Vendor
                            </a>
                            <a href="{{ route('admin.events.index', ['vendor_id' => $vendor->id]) }}"
                               class="flex-1 text-center px-3.5 py-2 rounded-full bg-white border border-[#E6E7E3] text-[#141513] text-xs font-bold hover:bg-[#F5F5F3] transition">
                                Pickups History
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-[11px] uppercase tracking-wider text-[#7A7D78] bg-[#F5F5F3]">
                        <tr>
                            <th class="py-3 px-3 rounded-l-xl whitespace-nowrap">Code</th>
                            <th class="py-3 px-3 whitespace-nowrap">Vendor &amp; Area</th>
                            <th class="py-3 px-3 whitespace-nowrap">Tier &amp; Flags</th>
                            <th class="py-3 px-3 whitespace-nowrap">MOU / LOI</th>
                            <th class="py-3 px-3 whitespace-nowrap">ISCC Self-Decl.</th>
                            <th class="py-3 px-3 whitespace-nowrap">Expected / Qualiplast</th>
                            <th class="py-3 px-3 whitespace-nowrap">Assets &amp; Docs</th>
                            <th class="py-3 px-3 rounded-r-xl text-right whitespace-nowrap">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($vendors as $vendor)
                            @php
                                $assignedTiers = $vendor->containers->pluck('qualiplast_tier')->filter()->unique()->values();
                                $atVendorCount = $vendor->containers->where('custody_state', 'at_vendor')->count();
                                $inTransitCount = $vendor->containers->where('custody_state', 'collected')->count();
                                $atDepotCount = $vendor->containers->where('custody_state', 'at_depot')->count();
                            @endphp
                            <tr class="hover:bg-[#F5F5F3]/60 transition align-middle">
                                <td class="py-3.5 px-3 font-mono text-xs font-bold whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full shrink-0 {{ $vendor->is_active ? 'bg-[#B6F500]' : 'bg-red-400' }}"></span>
                                        <span>{{ $vendor->vendor_code }}</span>
                                    </div>
                                    @if(!$vendor->is_active)
                                        <div class="mt-1">
                                            <x-admin.badge tone="red">Inactive</x-admin.badge>
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-3 min-w-[200px]">
                                    <div class="flex items-start gap-2.5">
                                        <span class="w-8 h-8 rounded-xl bg-[#B6F500]/25 text-[#141513] flex items-center justify-center shrink-0 mt-0.5">
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                                            </svg>
                                        </span>
                                        <div class="min-w-0">
                                            <div class="font-bold text-[#141513]">{{ $vendor->name }}</div>
                                            <div class="flex flex-wrap items-center gap-1 mt-0.5">
                                                @if($vendor->area_zone)
                                                    <span class="inline-flex items-center gap-1 whitespace-nowrap px-2 py-0.5 rounded-full bg-[#F5F5F3] text-[11px] font-semibold text-[#141513]">
                                                        <svg class="w-3 h-3 text-[#5D5F5B] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                                        <span>{{ $vendor->area_zone }}</span>
                                                    </span>
                                                @endif
                                                @if($vendor->assignedCollector)
                                                    <span class="inline-flex items-center gap-1 whitespace-nowrap px-2 py-0.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-[10px] font-bold">
                                                        Col: {{ $vendor->assignedCollector->name }}
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="text-xs text-[#7A7D78] mt-0.5 truncate max-w-[230px]">{{ $vendor->address ?: 'No address' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <x-admin.badge tone="neutral" class="capitalize">{{ $vendor->tier }}</x-admin.badge>
                                        @if($vendor->has_animal_origin)
                                            <x-admin.badge tone="amber">Animal Origin</x-admin.badge>
                                        @endif
                                        @if($vendor->produces_10_plus_tonnes_monthly)
                                            <x-admin.badge tone="dark">10+ t/mo</x-admin.badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    @if($vendor->isMouExpired())
                                        <x-admin.badge tone="red">Expired</x-admin.badge>
                                    @elseif($vendor->isMouExpiringSoon())
                                        <x-admin.badge tone="amber">Expiring ({{ $vendor->mou_expiry_date?->format('d M') }})</x-admin.badge>
                                    @elseif($vendor->mou_status === 'none')
                                        <x-admin.badge tone="neutral" class="uppercase">None</x-admin.badge>
                                    @else
                                        <x-admin.badge tone="volt-soft" class="uppercase">{{ str_replace('_', ' ', $vendor->mou_status) }}</x-admin.badge>
                                    @endif
                                    @if($vendor->mou_expiry_date)
                                        <div class="text-[11px] text-[#7A7D78] mt-1">Exp: {{ $vendor->mou_expiry_date->format('d M Y') }}</div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    @if($vendor->isIsccExpired())
                                        <x-admin.badge tone="red">Expired</x-admin.badge>
                                    @elseif($vendor->isIsccExpiringSoon())
                                        <x-admin.badge tone="amber">Expiring ({{ $vendor->iscc_expiry_date?->format('d M') }})</x-admin.badge>
                                    @elseif($vendor->iscc_declaration_status === 'active')
                                        <x-admin.badge tone="volt" :dot="true" class="uppercase">Active</x-admin.badge>
                                    @elseif($vendor->iscc_declaration_status === 'pending')
                                        <x-admin.badge tone="amber" class="uppercase">Pending</x-admin.badge>
                                    @else
                                        <x-admin.badge tone="neutral" class="uppercase">None</x-admin.badge>
                                    @endif
                                    @if($vendor->iscc_expiry_date)
                                        <div class="text-[11px] text-[#7A7D78] mt-1">Exp: {{ $vendor->iscc_expiry_date->format('d M Y') }}</div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    <div class="font-bold text-[#141513]">
                                        @if($vendor->expected_monthly_volume !== null)
                                            {{ number_format($vendor->expected_monthly_volume, 0) }} {{ $vendor->expected_volume_unit === 'kg' ? 'kg/mo' : 'L/mo' }}
                                        @else
                                            &mdash;
                                        @endif
                                    </div>
                                    @if($vendor->qualiplast_tier)
                                        <div class="text-[11px] font-semibold text-[#5D5F5B] mt-0.5">{{ $vendor->qualiplast_tier }}</div>
                                    @elseif($assignedTiers->isNotEmpty())
                                        <div class="text-[11px] font-semibold text-[#4B6700] mt-0.5" title="Derived from assigned QR containers">
                                            {{ $assignedTiers->implode(', ') }} (QR)
                                        </div>
                                    @else
                                        <div class="text-[11px] text-[#8E918B] mt-0.5">Tier not set</div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                    <div class="flex flex-wrap items-center gap-1">
                                        <x-admin.badge tone="neutral">{{ $vendor->containers_count }} QR</x-admin.badge>
                                        @if($inTransitCount > 0)
                                            <x-admin.badge tone="amber" title="Collected &amp; in transit">{{ $inTransitCount }} Transit</x-admin.badge>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-[#7A7D78] mt-1">
                                        {{ $atVendorCount }} at site &bull; {{ $atDepotCount }} depot &bull; {{ $vendor->documents_count }} {{ $vendor->documents_count === 1 ? 'doc' : 'docs' }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-2 text-xs font-bold">
                                        <a href="{{ route('admin.vendors.edit', $vendor) }}"
                                           class="px-3.5 py-1.5 rounded-full bg-[#1A1C19] text-white hover:bg-[#B6F500] hover:text-[#141513] transition">
                                            Edit
                                        </a>
                                        <a href="{{ route('admin.events.index', ['vendor_id' => $vendor->id]) }}"
                                           class="px-3.5 py-1.5 rounded-full bg-[#F5F5F3] text-[#141513] hover:bg-[#E6E7E3] transition">
                                            History
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $vendors->links() }}</div>
        @endif
    </x-admin.panel>
@endsection
