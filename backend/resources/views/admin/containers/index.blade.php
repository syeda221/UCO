@extends('layouts.admin')

@section('title', 'Containers & QR Registry')
@section('heading', 'Containers & QR Stickers')

@section('header_actions')
    <a href="{{ route('admin.containers.print-qr', request()->only(['search', 'status', 'vendor_id', 'capacity_liters'])) }}" target="_blank"
       class="px-4 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-semibold flex items-center gap-2 hover:opacity-90">
        <span class="w-2 h-2 rounded-full bg-[#B6F500]"></span>
        <span>Print QR Stickers (PDF)</span>
    </a>
    <a href="{{ route('admin.containers.create') }}"
       class="px-4 py-2 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold flex items-center gap-2 shadow-sm hover:brightness-95 transition">
        <span class="w-5 h-5 rounded-full bg-[#1A1C19] text-[#B6F500] flex items-center justify-center">
            <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
        </span>
        <span>Register / Batch QR</span>
    </a>
@endsection

@section('content')
    <!-- Stitch Stats Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-admin.kpi-card label="Total Containers" :value="$stats['total']">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
                    <rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zm4 4h3v3h-3z"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Active QR Units" :value="$stats['active']" variant="volt">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Collected (In Transit)" :value="$stats['in_transit']" sub="{{ $stats['at_depot'] }} currently at Depot">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Damaged / Retired" :value="$stats['damaged']" :alert="$stats['damaged'] > 0">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                    <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('admin.containers.index') }}" class="bg-white rounded-[20px] sm:rounded-[22px] p-3.5 sm:p-4 border border-[#E6E7E3] mb-6 grid grid-cols-1 sm:grid-cols-2 lg:flex lg:flex-wrap gap-2.5 sm:gap-3 items-center shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
        <div class="relative w-full sm:col-span-2 lg:flex-1 lg:min-w-[200px]">
            <svg class="w-4 h-4 text-[#7A7D78] absolute left-3.5 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search QR code or tier..."
                   class="w-full pl-10 pr-4 py-2 rounded-full bg-[#F5F5F3] text-xs focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
        </div>

        <select name="status" class="w-full lg:w-auto px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
            <option value="">All Statuses</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="damaged" @selected(request('status') === 'damaged')>Damaged</option>
            <option value="retired" @selected(request('status') === 'retired')>Retired</option>
        </select>

        <select name="custody_state" class="w-full lg:w-auto px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
            <option value="">All Custody States</option>
            <option value="at_vendor" @selected(request('custody_state') === 'at_vendor')>At Vendor Site</option>
            <option value="collected" @selected(request('custody_state') === 'collected')>Collected (In Transit)</option>
            <option value="at_depot" @selected(request('custody_state') === 'at_depot')>At Depot</option>
        </select>

        <select name="vendor_id" class="w-full lg:w-auto px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
            <option value="">All Vendors</option>
            <option value="unassigned" @selected(request('vendor_id') === 'unassigned')>Unassigned (Depot Stock)</option>
            @foreach($vendors as $v)
                <option value="{{ $v->id }}" @selected((string) request('vendor_id') === (string) $v->id)>{{ $v->vendor_code }} — {{ $v->name }}</option>
            @endforeach
        </select>

        <select name="capacity_liters" class="w-full lg:w-auto px-3.5 py-2 rounded-full bg-[#F5F5F3] text-xs font-medium focus:outline-none">
            <option value="">All Capacities</option>
            @foreach([10, 15, 20, 25, 50, 200] as $cap)
                <option value="{{ $cap }}" @selected((string) request('capacity_liters') === (string) $cap)>{{ $cap }}L</option>
            @endforeach
        </select>

        <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-1 justify-end">
            <button type="submit" class="inline-flex items-center justify-center gap-1.5 px-5 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-95 flex-1 sm:flex-none">
                <span class="w-1.5 h-1.5 rounded-full bg-[#B6F500]"></span>
                <span>Filter</span>
            </button>
            @if(request()->hasAny(['search', 'status', 'custody_state', 'vendor_id', 'capacity_liters']))
                <a href="{{ route('admin.containers.index') }}" class="text-xs font-bold text-[#5D5F5B] underline px-2">Reset</a>
            @endif
        </div>
    </form>

    <!-- Containers Directory -->
    <x-admin.panel>
        @if($containers->isEmpty())
            <div class="py-12 text-center text-sm text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                No containers registered yet. Click "+ Register / Batch QR" above to create QR containers.
            </div>
        @else
            <div class="md:hidden space-y-3">
                @foreach($containers as $container)
                    <div class="rounded-2xl border border-[#E6E7E3] bg-[#FAFBF9] p-4 space-y-3">
                        <div class="flex items-start gap-3">
                            <div class="w-12 h-12 p-1 rounded-xl bg-white border border-[#E6E7E3] flex items-center justify-center shrink-0">
                                {!! \SimpleSoftwareIO\QrCode\Facades\QrCode::size(38)->generate($container->qr_code) !!}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="font-mono text-xs font-bold text-[#141513] break-all">{{ $container->qr_code }}</div>
                                <div class="text-xs text-[#5D5F5B] mt-0.5">{{ $container->qualiplast_tier }} &bull; {{ number_format($container->capacity_liters, 0) }} L</div>
                                <div class="text-[11px] text-[#7A7D78] mt-0.5 truncate">
                                    {{ $container->assignedVendor ? $container->assignedVendor->name . ' (' . $container->assignedVendor->vendor_code . ')' : 'Depot Stock (Unassigned)' }}
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="flex flex-wrap items-center gap-1.5">
                                @if($container->status === 'active')
                                    <x-admin.badge tone="volt" :dot="true">Active</x-admin.badge>
                                @elseif($container->status === 'damaged')
                                    <x-admin.badge tone="amber">Damaged</x-admin.badge>
                                @else
                                    <x-admin.badge tone="red">Retired</x-admin.badge>
                                @endif
                                @if($container->custody_state === 'collected')
                                    <x-admin.badge tone="amber">In Transit</x-admin.badge>
                                @elseif($container->custody_state === 'at_depot')
                                    <x-admin.badge tone="dark">At Depot</x-admin.badge>
                                @elseif($container->custody_state === 'at_vendor')
                                    <x-admin.badge tone="volt-soft">At Vendor</x-admin.badge>
                                @endif
                            </div>
                            <span class="text-[11px] text-[#7A7D78]">
                                {{ $container->last_scanned_at ? $container->last_scanned_at->format('d M, H:i') : 'Never scanned' }}
                            </span>
                        </div>

                        <div class="flex flex-wrap gap-2 pt-1 text-xs font-bold">
                            @if($container->status === 'active' && $container->custody_state === 'collected')
                                <form method="POST" action="{{ route('admin.containers.mark-at-depot', $container) }}" class="flex-1">
                                    @csrf
                                    <button type="submit" class="w-full px-3 py-2 rounded-full bg-amber-100 text-amber-900 hover:bg-amber-200 transition cursor-pointer">
                                        Check In Depot
                                    </button>
                                </form>
                            @elseif($container->status === 'active' && $container->custody_state === 'at_depot' && $container->assigned_vendor_id)
                                <form method="POST" action="{{ route('admin.containers.return-to-vendor', $container) }}" class="flex-1">
                                    @csrf
                                    <button type="submit" class="w-full px-3 py-2 rounded-full bg-[#B6F500]/40 text-[#141513] hover:bg-[#B6F500] transition cursor-pointer">
                                        Return to Vendor
                                    </button>
                                </form>
                            @endif
                            <a href="{{ route('admin.containers.edit', $container) }}"
                               class="flex-1 text-center px-3 py-2 rounded-full bg-[#1A1C19] text-white hover:bg-[#B6F500] hover:text-[#141513] transition">
                                Edit
                            </a>
                            <a href="{{ route('admin.containers.print-qr', ['ids' => $container->id]) }}" target="_blank"
                               class="flex-1 text-center px-3 py-2 rounded-full bg-white border border-[#E6E7E3] text-[#141513] hover:bg-[#E6E7E3] transition">
                                Print QR
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase tracking-wider text-[#7A7D78] bg-[#F5F5F3]">
                        <tr>
                            <th class="py-3 px-3 rounded-l-xl">QR</th>
                            <th class="py-3 px-3">QR Code</th>
                            <th class="py-3 px-3">Container Tier &amp; Capacity</th>
                            <th class="py-3 px-3">Assigned Vendor</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3">Last Scanned</th>
                            <th class="py-3 px-3 rounded-r-xl text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($containers as $container)
                            <tr class="hover:bg-[#F5F5F3]/60 transition">
                                <td class="py-3 px-3">
                                    <div class="w-12 h-12 p-1 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] flex items-center justify-center">
                                        {!! \SimpleSoftwareIO\QrCode\Facades\QrCode::size(38)->generate($container->qr_code) !!}
                                    </div>
                                </td>
                                <td class="py-3 px-3 font-mono text-xs font-bold text-[#141513]">{{ $container->qr_code }}</td>
                                <td class="py-3 px-3 text-xs">
                                    <div class="font-bold text-[#141513]">{{ $container->qualiplast_tier }}</div>
                                    <div class="text-[11px] text-[#7A7D78]">{{ number_format($container->capacity_liters, 0) }} Liters</div>
                                </td>
                                <td class="py-3 px-3 text-xs">
                                    @if($container->assignedVendor)
                                        <div class="font-semibold text-[#141513]">{{ $container->assignedVendor->name }}</div>
                                        <div class="text-[11px] text-[#7A7D78]">
                                            {{ $container->assignedVendor->vendor_code }}
                                            @if($container->assignedVendor->area_zone)
                                                &bull; {{ $container->assignedVendor->area_zone }}
                                            @endif
                                        </div>
                                    @else
                                        <x-admin.badge tone="neutral">Depot Stock (Unassigned)</x-admin.badge>
                                    @endif
                                </td>
                                <td class="py-3 px-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @if($container->status === 'active')
                                            <x-admin.badge tone="volt" :dot="true">Active</x-admin.badge>
                                        @elseif($container->status === 'damaged')
                                            <x-admin.badge tone="amber">Damaged</x-admin.badge>
                                        @else
                                            <x-admin.badge tone="red">Retired</x-admin.badge>
                                        @endif

                                        @if($container->custody_state === 'collected')
                                            <x-admin.badge tone="amber">In Transit</x-admin.badge>
                                        @elseif($container->custody_state === 'at_depot')
                                            <x-admin.badge tone="dark">At Depot</x-admin.badge>
                                        @elseif($container->custody_state === 'at_vendor')
                                            <x-admin.badge tone="volt-soft">At Vendor</x-admin.badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3 px-3 text-xs text-[#7A7D78]">
                                    {{ $container->last_scanned_at ? $container->last_scanned_at->format('d M Y, H:i') : 'Never' }}
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-1.5 text-xs font-bold">
                                        @if($container->status === 'active' && $container->custody_state === 'collected')
                                            <form method="POST" action="{{ route('admin.containers.mark-at-depot', $container) }}" class="inline">
                                                @csrf
                                                <button type="submit"
                                                        class="px-3 py-1.5 rounded-full bg-amber-100 text-amber-900 hover:bg-amber-200 transition cursor-pointer">
                                                    Check In Depot
                                                </button>
                                            </form>
                                        @elseif($container->status === 'active' && $container->custody_state === 'at_depot' && $container->assigned_vendor_id)
                                            <form method="POST" action="{{ route('admin.containers.return-to-vendor', $container) }}" class="inline">
                                                @csrf
                                                <button type="submit"
                                                        class="px-3 py-1.5 rounded-full bg-[#B6F500]/40 text-[#141513] hover:bg-[#B6F500] transition cursor-pointer">
                                                    Return to Vendor
                                                </button>
                                            </form>
                                        @endif
                                        <a href="{{ route('admin.containers.edit', $container) }}"
                                           class="px-3 py-1.5 rounded-full bg-[#1A1C19] text-white hover:bg-[#B6F500] hover:text-[#141513] transition">
                                            Edit
                                        </a>
                                        <a href="{{ route('admin.containers.print-qr', ['ids' => $container->id]) }}" target="_blank"
                                           class="px-3 py-1.5 rounded-full bg-[#F5F5F3] text-[#141513] hover:bg-[#E6E7E3] transition">
                                            Print QR
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $containers->links() }}</div>
        @endif
    </x-admin.panel>
@endsection
