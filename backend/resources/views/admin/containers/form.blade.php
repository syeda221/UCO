@extends('layouts.admin')

@section('title', $isEdit ? 'Edit Container: ' . $container->qr_code : 'Register Containers & QR Batch')
@section('heading', $isEdit ? 'Edit Container: ' . $container->qr_code : 'Register Containers & Generate QR')

@section('header_actions')
    <a href="{{ route('admin.containers.index') }}"
       class="px-4 py-2 rounded-full bg-white border border-[#E6E7E3] text-xs font-semibold hover:bg-[#F5F5F3] transition">
        &larr; Back to Containers
    </a>
@endsection

@section('content')
    @if($isEdit)
        <div class="max-w-4xl space-y-6">
            <x-admin.panel class="space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-4 pb-4 border-b border-[#E6E7E3]">
                    <div class="flex items-center gap-4">
                        <div class="w-16 h-16 p-1.5 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] flex items-center justify-center">
                            {!! \SimpleSoftwareIO\QrCode\Facades\QrCode::size(52)->generate($container->qr_code) !!}
                        </div>
                        <div>
                            <div class="text-xs font-semibold text-[#7A7D78] uppercase tracking-wider">Container QR Code</div>
                            <div class="font-mono font-extrabold text-xl text-[#141513]">{{ $container->qr_code }}</div>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if($container->status === 'active' && $container->custody_state === 'collected')
                            <form method="POST" action="{{ route('admin.containers.mark-at-depot', $container) }}">
                                @csrf
                                <button type="submit"
                                        class="px-4 py-2 rounded-full bg-amber-100 text-amber-900 text-xs font-bold hover:bg-amber-200 transition cursor-pointer">
                                    Check In at Depot
                                </button>
                            </form>
                        @elseif($container->status === 'active' && $container->custody_state === 'at_depot' && $container->assigned_vendor_id)
                            <form method="POST" action="{{ route('admin.containers.return-to-vendor', $container) }}">
                                @csrf
                                <button type="submit"
                                        class="px-4 py-2 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold hover:brightness-95 transition cursor-pointer">
                                    Return to Vendor Site
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('admin.containers.print-qr', ['ids' => $container->id]) }}" target="_blank"
                           class="px-4 py-2 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:bg-[#B6F500] hover:text-[#141513] transition">
                            Print Sticker PDF
                        </a>
                    </div>
                </div>

                @if($container->custody_state === 'collected')
                    <div class="px-4 py-3 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-900 font-semibold">
                        Custody Status: In Transit (Collected). Transferring or unassigning this container is blocked until Depot check-in.
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.containers.update', $container) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Qualiplast Container Tier *</label>
                            <select name="qualiplast_tier" id="edit_tier" required onchange="syncCapacityFromSelect(this, 'edit')"
                                    class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                                @foreach(\App\Models\Container::STANDARD_TIERS as $tierLabel => $tierCap)
                                    <option value="{{ $tierLabel }}" data-cap="{{ $tierCap }}" @selected(old('qualiplast_tier', $container->qualiplast_tier) === $tierLabel)>
                                        {{ $tierLabel }} ({{ $tierCap }}L)
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Capacity (Liters) *</label>
                            <input type="number" step="0.1" min="1" name="capacity_liters" id="edit_cap" value="{{ old('capacity_liters', $container->capacity_liters) }}" required
                                   class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Assigned Vendor</label>
                            <select name="assigned_vendor_id" class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                                <option value="">Unassigned (Depot Stock)</option>
                                @foreach($vendors as $v)
                                    <option value="{{ $v->id }}" @selected(old('assigned_vendor_id', $container->assigned_vendor_id) == $v->id)>
                                        {{ $v->vendor_code }} — {{ $v->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Container Status *</label>
                            <select name="status" required class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                                @foreach(\App\Models\Container::STATUSES as $st)
                                    <option value="{{ $st }}" @selected(old('status', $container->status) === $st)>{{ ucfirst($st) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Transfer / Status Change Note (Optional)</label>
                        <input type="text" name="assignment_notes" value="{{ old('assignment_notes') }}"
                               placeholder="e.g. Washed & reassigned to kitchen or cracked lid retired"
                               class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                    </div>

                    <div class="pt-2 flex flex-col-reverse sm:flex-row justify-end gap-2.5 sm:gap-3">
                        <a href="{{ route('admin.containers.index') }}"
                           class="w-full sm:w-auto text-center px-5 py-2.5 rounded-full bg-[#F5F5F3] text-[#141513] text-xs font-bold">Cancel</a>
                        <button type="submit"
                                class="w-full sm:w-auto px-6 py-2.5 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold hover:brightness-95 transition">
                            Save Container Changes
                        </button>
                    </div>
                </form>
            </x-admin.panel>

            <!-- Container Assignment & Lifecycle History -->
            <x-admin.panel class="space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-[#E6E7E3]">
                    <div>
                        <h3 class="font-display font-bold text-base text-[#141513]">Assignment &amp; Transfer History</h3>
                        <p class="text-xs text-[#7A7D78]">Full custody log tracking vendor assignments, returns to depot, and retirements.</p>
                    </div>
                    <x-admin.badge tone="neutral">{{ $container->assignments->count() }} events</x-admin.badge>
                </div>

                @if($container->assignments->isEmpty())
                    <div class="py-6 text-center text-xs text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                        No transfer or assignment events logged yet. Updates saved above will appear here.
                    </div>
                @else
                    <div class="md:hidden space-y-2.5">
                        @foreach($container->assignments as $asg)
                            @php
                                $tone = match ($asg->action) {
                                    'assigned', 'transferred' => 'volt',
                                    'status_changed' => 'amber',
                                    default => 'neutral',
                                };
                            @endphp
                            <div class="rounded-2xl border border-[#E6E7E3] bg-[#FAFBF9] p-3.5 space-y-2 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <x-admin.badge :tone="$tone">{{ str_replace('_', ' ', strtoupper($asg->action)) }}</x-admin.badge>
                                    <span class="font-mono text-[11px] text-[#7A7D78]">{{ $asg->created_at?->format('d M Y, H:i') }}</span>
                                </div>
                                <div class="text-[#141513]">
                                    <span class="text-[#7A7D78]">From:</span> {{ $asg->fromVendor ? $asg->fromVendor->vendor_code . ' — ' . $asg->fromVendor->name : 'Depot Stock' }}
                                </div>
                                <div class="font-semibold text-[#141513]">
                                    <span class="text-[#7A7D78] font-normal">To:</span> {{ $asg->toVendor ? $asg->toVendor->vendor_code . ' — ' . $asg->toVendor->name : 'Depot Stock' }}
                                </div>
                                <div class="flex flex-wrap justify-between gap-2 text-[11px] text-[#7A7D78]">
                                    <span>By: {{ $asg->assignedBy?->name ?? 'System' }}</span>
                                    @if($asg->notes)
                                        <span class="text-[#5D5F5B]">{{ $asg->notes }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#F5F5F3] text-[#7A7D78] uppercase tracking-wider">
                                <tr>
                                    <th class="py-2.5 px-3 rounded-l-xl">Date</th>
                                    <th class="py-2.5 px-3">Action</th>
                                    <th class="py-2.5 px-3">From</th>
                                    <th class="py-2.5 px-3">To</th>
                                    <th class="py-2.5 px-3">By</th>
                                    <th class="py-2.5 px-3 rounded-r-xl">Notes</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#F0F1EE]">
                                @foreach($container->assignments as $asg)
                                    <tr>
                                        <td class="py-2.5 px-3 font-mono text-[11px] text-[#5D5F5B] whitespace-nowrap">
                                            {{ $asg->created_at?->format('d M Y, H:i') }}
                                        </td>
                                        <td class="py-2.5 px-3 whitespace-nowrap">
                                            @php
                                                $tone = match ($asg->action) {
                                                    'assigned', 'transferred' => 'volt',
                                                    'status_changed' => 'amber',
                                                    default => 'neutral',
                                                };
                                            @endphp
                                            <x-admin.badge :tone="$tone">{{ str_replace('_', ' ', strtoupper($asg->action)) }}</x-admin.badge>
                                        </td>
                                        <td class="py-2.5 px-3">
                                            {{ $asg->fromVendor ? $asg->fromVendor->vendor_code . ' — ' . $asg->fromVendor->name : 'Depot Stock' }}
                                        </td>
                                        <td class="py-2.5 px-3 font-semibold text-[#141513]">
                                            {{ $asg->toVendor ? $asg->toVendor->vendor_code . ' — ' . $asg->toVendor->name : 'Depot Stock' }}
                                        </td>
                                        <td class="py-2.5 px-3 text-[#5D5F5B]">{{ $asg->assignedBy?->name ?? 'System' }}</td>
                                        <td class="py-2.5 px-3 text-[#7A7D78]">{{ $asg->notes ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin.panel>
        </div>

        <script>
            function syncCapacityFromSelect(selectEl, prefix) {
                const opt = selectEl.options[selectEl.selectedIndex];
                const cap = opt ? opt.getAttribute('data-cap') : null;
                const capInput = document.getElementById(prefix + '_cap');
                if (cap && capInput) capInput.value = cap;
            }
        </script>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 max-w-6xl">
            <!-- Batch Generate QR Stickers -->
            <x-admin.panel class="space-y-4">
                <div class="flex items-center gap-3">
                    <span class="w-10 h-10 rounded-2xl bg-[#B6F500] text-[#141513] flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
                            <rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zm4 4h3v3h-3z"/>
                        </svg>
                    </span>
                    <div>
                        <h2 class="font-display font-bold text-base">Batch Generate QR Stickers</h2>
                        <p class="text-xs text-[#7A7D78]">Auto-creates sequential QR codes (`10–25L+` reusable drums &amp; jerrycans).</p>
                    </div>
                </div>

                <!-- Capacity Quick Presets -->
                <div class="flex flex-wrap gap-1.5 pt-1">
                    @foreach([
                        ['10L Jerrycan', 10, 'QP-10L'],
                        ['15L Jerrycan', 15, 'QP-15L'],
                        ['20L Jerrycan', 20, 'QP-20L'],
                        ['25L Jerrycan', 25, 'QP-25L'],
                        ['50L Drum', 50, 'QP-50L'],
                        ['200L Steel Drum', 200, 'DRM-200L'],
                    ] as [$tierLabel, $capVal, $prefixVal])
                        <button type="button"
                                onclick="applyBatchPreset('{{ $tierLabel }}', {{ $capVal }}, '{{ $prefixVal }}')"
                                class="px-3 py-1 rounded-full bg-[#F5F5F3] text-[11px] font-bold text-[#141513] hover:bg-[#B6F500] transition">
                            {{ $capVal }}L
                        </button>
                    @endforeach
                </div>

                <form method="POST" action="{{ route('admin.containers.batch') }}" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">QR Prefix *</label>
                            <input type="text" name="prefix" id="batch_prefix" value="{{ old('prefix', $defaultPrefix ?? 'QP-20L') }}" required
                                   class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm font-mono uppercase focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Quantity (1–1000) *</label>
                            <input type="number" name="quantity" value="{{ old('quantity', 10) }}" min="1" max="1000" required
                                   class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Qualiplast Container Tier *</label>
                            <select name="qualiplast_tier" id="batch_tier" required onchange="syncCapacityFromSelect(this, 'batch')"
                                    class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                                @foreach(\App\Models\Container::STANDARD_TIERS as $tierLabel => $tierCap)
                                    <option value="{{ $tierLabel }}" data-cap="{{ $tierCap }}" @selected(old('qualiplast_tier', $container->qualiplast_tier) === $tierLabel)>
                                        {{ $tierLabel }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Capacity (Liters) *</label>
                            <input type="number" step="0.1" min="1" name="capacity_liters" id="batch_cap" value="{{ old('capacity_liters', $container->capacity_liters) }}" required
                                   class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Assign Batch to Vendor (Optional)</label>
                        <select name="assigned_vendor_id" onchange="syncVendorPreferredTier(this, 'batch')"
                                class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                            <option value="">Leave Unassigned (Depot Stock)</option>
                            @foreach($vendors as $v)
                                <option value="{{ $v->id }}" data-tier="{{ $v->qualiplast_tier }}"
                                        @selected(old('assigned_vendor_id', $selectedVendorId ?? null) == $v->id)>
                                    {{ $v->vendor_code }} — {{ $v->name }}{{ $v->qualiplast_tier ? ' (' . $v->qualiplast_tier . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-[#7A7D78] mt-1">Selecting a vendor automatically applies their preferred Qualiplast Container Tier if configured.</p>
                    </div>

                    <button type="submit" class="w-full py-2.5 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold hover:brightness-95 transition shadow-sm">
                        Generate QR Batch &amp; Save
                    </button>
                </form>
            </x-admin.panel>

            <!-- Register Single Container -->
            <x-admin.panel class="space-y-4">
                <div class="flex items-center gap-3">
                    <span class="w-10 h-10 rounded-2xl bg-[#1A1C19] text-[#B6F500] flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                    </span>
                    <div>
                        <h2 class="font-display font-bold text-base">Register Single Container</h2>
                        <p class="text-xs text-[#7A7D78]">Add one custom QR code tag for a specific jerrycan or drum.</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.containers.store') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Unique QR Code *</label>
                        <input type="text" name="qr_code" value="{{ old('qr_code', $container->qr_code) }}" required
                               placeholder="e.g. QP-20L-001"
                               class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm font-mono uppercase focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Qualiplast Container Tier *</label>
                            <select name="qualiplast_tier" id="single_tier" required onchange="syncCapacityFromSelect(this, 'single')"
                                    class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                                @foreach(\App\Models\Container::STANDARD_TIERS as $tierLabel => $tierCap)
                                    <option value="{{ $tierLabel }}" data-cap="{{ $tierCap }}" @selected(old('qualiplast_tier', $container->qualiplast_tier) === $tierLabel)>
                                        {{ $tierLabel }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Capacity (Liters) *</label>
                            <input type="number" step="0.1" min="1" name="capacity_liters" id="single_cap" value="{{ old('capacity_liters', $container->capacity_liters) }}" required
                                   class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Assign to Vendor (Optional)</label>
                        <select name="assigned_vendor_id" onchange="syncVendorPreferredTier(this, 'single')"
                                class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
                            <option value="">Unassigned (Depot Stock)</option>
                            @foreach($vendors as $v)
                                <option value="{{ $v->id }}" data-tier="{{ $v->qualiplast_tier }}"
                                        @selected(old('assigned_vendor_id', $selectedVendorId ?? null) == $v->id)>
                                    {{ $v->vendor_code }} — {{ $v->name }}{{ $v->qualiplast_tier ? ' (' . $v->qualiplast_tier . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit" class="w-full py-2.5 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:bg-[#B6F500] hover:text-[#141513] transition">
                        + Add Single Container
                    </button>
                </form>
            </x-admin.panel>
        </div>

        <script>
            function syncCapacityFromSelect(selectEl, prefix) {
                const opt = selectEl.options[selectEl.selectedIndex];
                const cap = opt ? opt.getAttribute('data-cap') : null;
                const capInput = document.getElementById(prefix + '_cap');
                const prefixInput = document.getElementById(prefix + '_prefix');
                if (cap && capInput) {
                    const capVal = parseFloat(cap);
                    capInput.value = capVal;
                    if (prefixInput) {
                        prefixInput.value = (capVal >= 100 ? 'DRM-' : 'QP-') + Math.round(capVal) + 'L';
                    }
                }
            }

            function applyBatchPreset(tier, cap, prefix) {
                document.getElementById('batch_tier').value = tier;
                document.getElementById('batch_cap').value = cap;
                document.getElementById('batch_prefix').value = prefix;
            }

            function syncVendorPreferredTier(selectEl, targetPrefix) {
                const opt = selectEl.options[selectEl.selectedIndex];
                const tier = opt ? (opt.getAttribute('data-tier') || '').trim() : '';
                if (!tier) return;

                const tierInput = document.getElementById(targetPrefix + '_tier');
                const capInput = document.getElementById(targetPrefix + '_cap');
                const prefixInput = document.getElementById(targetPrefix + '_prefix');
                if (tierInput) tierInput.value = tier;

                const m = tier.match(/(\d+(?:\.\d+)?)\s*l/i);
                if (m && capInput) {
                    const capVal = parseFloat(m[1]);
                    capInput.value = capVal;
                    if (prefixInput) {
                        prefixInput.value = (capVal >= 100 ? 'DRM-' : 'QP-') + Math.round(capVal) + 'L';
                    }
                }
            }
        </script>
    @endif
@endsection
