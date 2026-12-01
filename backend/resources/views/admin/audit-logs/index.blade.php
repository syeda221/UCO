@extends('layouts.admin')

@section('title', 'Immutable Audit Trail')
@section('heading', 'Audit Logs')

@section('content')
    <!-- Stitch KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-admin.kpi-card label="Total Audit Entries" :value="$summary['total']" variant="volt">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Logged Today" :value="$summary['today']" sub="Append-only records">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Custody Corrections" :value="$summary['corrections']" sub="Linked superseding entries">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>

        <x-admin.kpi-card label="Auth &amp; Access" :value="$summary['security']" sub="Logins &amp; status updates">
            <x-slot:icon>
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
            </x-slot:icon>
        </x-admin.kpi-card>
    </div>

    <!-- Filter Bar -->
    @php
        $hasAdvancedAuditFilter = request()->hasAny(['action', 'entity_type', 'actor_user_id', 'date_from', 'date_to']);
    @endphp
    <form method="GET" action="{{ route('admin.audit-logs.index') }}"
          class="bg-white rounded-[20px] sm:rounded-[22px] p-3.5 sm:p-4 border border-[#E6E7E3] mb-6 space-y-3 shadow-[0_2px_12px_rgba(26,28,25,0.03)]">
        <div class="flex flex-wrap gap-2.5 sm:gap-3 items-center">
            <div class="relative w-full sm:flex-1 sm:min-w-[220px]">
                <svg class="w-4 h-4 text-[#7A7D78] absolute left-3.5 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Search action, entity ID, actor name, or IP..."
                       class="w-full pl-10 pr-4 py-2.5 rounded-full bg-[#F5F5F3] border border-transparent focus:border-[#B6F500] focus:bg-white text-xs focus:outline-none transition">
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-between sm:justify-end shrink-0">
                <button type="button"
                        onclick="document.getElementById('audit-filters-grid').classList.toggle('hidden'); document.getElementById('audit-filters-grid').classList.toggle('grid');"
                        class="md:hidden inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-[#F5F5F3] text-[#141513] text-xs font-bold border border-[#E6E7E3]">
                    <span>{{ $hasAdvancedAuditFilter ? 'Filters (Active)' : 'More Filters' }}</span>
                </button>
                <div class="flex items-center gap-2 ml-auto sm:ml-0">
                    <button type="submit" class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-full bg-[#1A1C19] text-white text-xs font-bold hover:opacity-95 transition">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#B6F500]"></span>
                        <span>Filter Trail</span>
                    </button>
                    @if(request()->hasAny(['search', 'action', 'entity_type', 'actor_user_id', 'date_from', 'date_to']))
                        <a href="{{ route('admin.audit-logs.index') }}" class="px-2.5 py-2 text-xs font-bold text-[#5D5F5B] hover:text-[#141513] underline">Reset</a>
                    @endif
                </div>
            </div>
        </div>

        <div id="audit-filters-grid" class="{{ $hasAdvancedAuditFilter ? 'grid' : 'hidden md:grid' }} grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 pt-2.5 border-t border-[#F0F1EE]">
            <select name="action" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none">
                <option value="">All Actions</option>
                @foreach($actions as $act)
                    <option value="{{ $act }}" @selected(request('action') === $act)>{{ ucwords(str_replace('_', ' ', $act)) }}</option>
                @endforeach
            </select>

            <select name="entity_type" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none">
                <option value="">All Entities</option>
                @foreach($entityTypes as $et)
                    <option value="{{ $et }}" @selected(request('entity_type') === $et)>{{ ucwords(str_replace('_', ' ', $et)) }}</option>
                @endforeach
            </select>

            <select name="actor_user_id" class="w-full px-3 py-2 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70 text-xs font-medium focus:outline-none">
                <option value="">All Users</option>
                @foreach($actors as $actor)
                    <option value="{{ $actor->id }}" @selected((string) request('actor_user_id') === (string) $actor->id)>
                        {{ $actor->name }} ({{ ucfirst($actor->role) }})
                    </option>
                @endforeach
            </select>

            <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70">
                <span class="text-[11px] font-semibold text-[#7A7D78] shrink-0">From</span>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="w-full bg-transparent text-xs focus:outline-none">
            </div>

            <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#F5F5F3] border border-[#E6E7E3]/70">
                <span class="text-[11px] font-semibold text-[#7A7D78] shrink-0">To</span>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="w-full bg-transparent text-xs focus:outline-none">
            </div>
        </div>
    </form>

    <!-- Audit Table -->
    <x-admin.panel>
        @if($logs->isEmpty())
            <div class="py-12 text-center text-sm text-[#7A7D78] bg-[#F5F5F3] rounded-2xl">
                No audit events matched your current filters.
            </div>
        @else
            <div class="md:hidden space-y-3">
                @foreach($logs as $log)
                    @php
                        $entityUrl = match ($log->entity_type) {
                            'collection_event' => $log->entity_id ? route('admin.events.show', $log->entity_id) : null,
                            'vendor' => $log->entity_id ? route('admin.vendors.edit', $log->entity_id) : null,
                            'container' => $log->entity_id ? route('admin.containers.edit', $log->entity_id) : null,
                            'user' => ($log->entity_id && in_array($log->entity_id, $collectorIds, true))
                                ? route('admin.collectors.edit', $log->entity_id)
                                : null,
                            default => null,
                        };
                        $tone = match (true) {
                            str_contains($log->action, 'corrected') => 'amber',
                            str_contains($log->action, 'created'), str_contains($log->action, 'synced'), str_contains($log->action, 'uploaded') => 'volt',
                            str_contains($log->action, 'expired') => 'red',
                            default => 'neutral',
                        };
                    @endphp
                    <div class="rounded-2xl border border-[#E6E7E3] bg-[#FAFBF9] p-4 space-y-2.5 text-xs">
                        <div class="flex items-start justify-between gap-2">
                            <x-admin.badge :tone="$tone">{{ str_replace('_', ' ', strtoupper($log->action)) }}</x-admin.badge>
                            <span class="font-mono text-[11px] text-[#7A7D78]">{{ $log->created_at?->format('d M Y, H:i:s') }}</span>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-bold text-[#141513]">{{ $log->actor?->name ?? 'System' }}</span>
                                @if($log->actor?->role)
                                    <span class="text-[10px] uppercase font-bold text-[#7A7D78] ml-1">({{ $log->actor->role }})</span>
                                @endif
                            </div>
                            <div class="font-semibold capitalize text-[#5D5F5B]">
                                {{ str_replace('_', ' ', $log->entity_type) }}
                                @if($log->entity_id)
                                    @if($entityUrl)
                                        <a href="{{ $entityUrl }}" class="font-mono font-bold text-[#4B6700] underline ml-1">#{{ $log->entity_id }} &rarr;</a>
                                    @else
                                        <span class="font-mono ml-1">#{{ $log->entity_id }}</span>
                                    @endif
                                @endif
                            </div>
                        </div>
                        @if(!empty($log->metadata_json))
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                @foreach($log->metadata_json as $k => $v)
                                    <span class="inline-block px-2 py-0.5 rounded-md bg-white border border-[#E6E7E3] font-mono text-[10px] text-[#141513] break-all">
                                        <span class="text-[#7A7D78]">{{ $k }}:</span>
                                        {{ is_bool($v) ? ($v ? 'true' : 'false') : (is_array($v) ? json_encode($v) : $v) }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                        @if($log->ip_address)
                            <div class="font-mono text-[10px] text-[#7A7D78] pt-0.5">IP: {{ $log->ip_address }}</div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="uppercase tracking-wider text-[#7A7D78] bg-[#F5F5F3]">
                        <tr>
                            <th class="py-3 px-3 rounded-l-xl">Timestamp</th>
                            <th class="py-3 px-3">Actor</th>
                            <th class="py-3 px-3">Action</th>
                            <th class="py-3 px-3">Entity</th>
                            <th class="py-3 px-3">Details / Metadata</th>
                            <th class="py-3 px-3 rounded-r-xl text-right">IP Address</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @foreach($logs as $log)
                            @php
                                $entityUrl = match ($log->entity_type) {
                                    'collection_event' => $log->entity_id ? route('admin.events.show', $log->entity_id) : null,
                                    'vendor' => $log->entity_id ? route('admin.vendors.edit', $log->entity_id) : null,
                                    'container' => $log->entity_id ? route('admin.containers.edit', $log->entity_id) : null,
                                    'user' => ($log->entity_id && in_array($log->entity_id, $collectorIds, true))
                                        ? route('admin.collectors.edit', $log->entity_id)
                                        : null,
                                    default => null,
                                };
                            @endphp
                            <tr class="hover:bg-[#F5F5F3]/60 transition align-top">
                                <td class="py-3 px-3 whitespace-nowrap text-[#5D5F5B] font-mono text-[11px]">
                                    <div>{{ $log->created_at?->format('d M Y') }}</div>
                                    <div class="text-[#7A7D78]">{{ $log->created_at?->format('H:i:s') }}</div>
                                </td>
                                <td class="py-3 px-3">
                                    <div class="font-bold text-[#141513]">{{ $log->actor?->name ?? 'System' }}</div>
                                    @if($log->actor?->role)
                                        <span class="text-[10px] uppercase font-bold text-[#7A7D78]">{{ $log->actor->role }}</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    @php
                                        $tone = match (true) {
                                            str_contains($log->action, 'corrected') => 'amber',
                                            str_contains($log->action, 'created'), str_contains($log->action, 'synced'), str_contains($log->action, 'uploaded') => 'volt',
                                            str_contains($log->action, 'expired') => 'red',
                                            default => 'neutral',
                                        };
                                    @endphp
                                    <x-admin.badge :tone="$tone">{{ str_replace('_', ' ', strtoupper($log->action)) }}</x-admin.badge>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <div class="font-semibold text-[#141513] capitalize">{{ str_replace('_', ' ', $log->entity_type) }}</div>
                                    @if($log->entity_id)
                                        @if($entityUrl)
                                            <a href="{{ $entityUrl }}" class="font-mono font-bold text-[11px] text-[#4B6700] underline">#{{ $log->entity_id }} &rarr;</a>
                                        @else
                                            <span class="font-mono text-[11px] text-[#7A7D78]">#{{ $log->entity_id }}</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="py-3 px-3 max-w-md">
                                    @if(!empty($log->metadata_json))
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach($log->metadata_json as $k => $v)
                                                <span class="inline-block px-2 py-0.5 rounded-md bg-[#F5F5F3] border border-[#E6E7E3] font-mono text-[10px] text-[#141513]">
                                                    <span class="text-[#7A7D78]">{{ $k }}:</span>
                                                    {{ is_bool($v) ? ($v ? 'true' : 'false') : (is_array($v) ? json_encode($v) : $v) }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-[#7A7D78]">&mdash;</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-right font-mono text-[11px] text-[#7A7D78] whitespace-nowrap">
                                    {{ $log->ip_address ?: '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $logs->links() }}</div>
        @endif
    </x-admin.panel>
@endsection
