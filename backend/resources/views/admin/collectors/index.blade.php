@extends('layouts.admin')

@section('title', 'Collectors Management')
@section('heading', 'Collectors')

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Create Collector -->
        <form method="POST" action="{{ route('admin.collectors.store') }}" autocomplete="off"
              class="bg-white rounded-[24px] p-6 border border-[#E6E7E3] space-y-4 h-fit shadow-[0_4px_20px_-2px_rgba(26,28,25,0.04)]">
            @csrf

            <!-- Off-screen trap so browser password manager does not autofill Admin credentials into Collector fields -->
            <div style="position: fixed; left: -9999px; top: -9999px; opacity: 0; pointer-events: none;" aria-hidden="true">
                <input type="text" name="_trap_user" autocomplete="username" tabindex="-1">
                <input type="password" name="_trap_pass" autocomplete="current-password" tabindex="-1">
            </div>

            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-2xl bg-[#B6F500] text-[#141513] flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/>
                    </svg>
                </span>
                <div>
                    <h2 class="font-display font-bold text-base">Create Collector Account</h2>
                    <p class="text-xs text-[#7A7D78]">Active collectors can sign in on the collector app.</p>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Full Name *</label>
                <input type="text" name="name" value="{{ old('name') }}" required autocomplete="off" readonly onfocus="this.removeAttribute('readonly')"
                       placeholder="Collector name"
                       class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Phone (for Login) *</label>
                <input type="tel" name="phone" required autocomplete="off" readonly onfocus="this.removeAttribute('readonly')"
                       placeholder="Phone number"
                       class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Email *</label>
                <input type="email" name="email" required autocomplete="off" readonly onfocus="this.removeAttribute('readonly')"
                       placeholder="collector@example.com"
                       class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#5D5F5B] mb-1">Initial Password (min 8 chars) *</label>
                <input type="password" name="password" required minlength="8" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')"
                       placeholder="Enter initial password"
                       class="w-full px-4 py-2.5 rounded-2xl bg-[#F5F5F3] text-sm focus:outline-none focus:ring-2 focus:ring-[#B6F500]">
            </div>

            <button type="submit" class="w-full py-2.5 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold hover:brightness-95 transition flex items-center justify-center gap-2 shadow-sm">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                <span>Add Collector</span>
            </button>
        </form>

        <!-- Collectors List -->
        <div class="lg:col-span-2 bg-white rounded-[24px] p-6 border border-[#E6E7E3] shadow-[0_4px_20px_-2px_rgba(26,28,25,0.04)]">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <span class="w-9 h-9 rounded-xl bg-[#1A1C19] text-[#B6F500] flex items-center justify-center">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                        </svg>
                    </span>
                    <h2 class="font-display font-bold text-base">Registered Collectors ({{ $collectors->count() }})</h2>
                </div>
            </div>

            @if($collectors->isEmpty())
                <div class="py-12 text-center text-sm text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                    No collectors created yet. Use the form on the left to add your field collectors.
                </div>
            @else
                <div class="space-y-4">
                    @foreach($collectors as $col)
                        <form method="POST" action="{{ route('admin.collectors.update', $col) }}" autocomplete="off"
                              class="p-4 rounded-2xl bg-[#F5F5F3] space-y-3 border border-[#E6E7E3]">
                            @csrf
                            @method('PUT')
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-[#1A1C19] text-[#B6F500] font-display font-bold text-xs flex items-center justify-center">
                                        {{ strtoupper(substr($col->name, 0, 2)) }}
                                    </div>
                                    <div>
                                        <span class="font-bold text-sm text-[#141513]">{{ $col->name }}</span>
                                        <span class="text-xs text-[#7A7D78] ml-1">
                                            &bull; {{ $col->collection_events_count }} pickups ({{ number_format((float) $col->collection_events_sum_volume_liters, 1) }} L)
                                        </span>
                                    </div>
                                </div>
                                <span class="px-2.5 py-1 rounded-full bg-white text-[11px] font-semibold text-[#5D5F5B]">
                                    Last Sync: {{ $col->last_synced_at ? $col->last_synced_at->diffForHumans() : 'Never' }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
                                <input type="text" name="name" value="{{ $col->name }}" required autocomplete="off"
                                       class="px-3 py-2 rounded-xl bg-white text-xs">
                                <input type="tel" name="phone" value="{{ $col->phone }}" required autocomplete="off"
                                       class="px-3 py-2 rounded-xl bg-white text-xs">
                                <input type="email" name="email" value="{{ $col->email }}" required autocomplete="off"
                                       class="px-3 py-2 rounded-xl bg-white text-xs">
                                <input type="password" name="password" value="" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')"
                                       placeholder="New password (optional)"
                                       class="px-3 py-2 rounded-xl bg-white text-xs">
                            </div>

                            <div class="flex items-center justify-between pt-1">
                                <select name="is_active" class="px-3.5 py-1.5 rounded-full bg-white text-xs font-bold">
                                    <option value="1" @selected($col->is_active)>Active</option>
                                    <option value="0" @selected(!$col->is_active)>Deactivated (Revokes App Access)</option>
                                </select>
                                <button type="submit" class="px-4 py-1.5 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:bg-[#B6F500] hover:text-[#141513] transition">
                                    Update Collector
                                </button>
                            </div>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

@endsection
