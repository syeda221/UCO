@extends('layouts.admin')

@section('title', 'Lab Results')
@section('heading', 'Laboratory & Quality Results')

@section('content')
    <div class="space-y-6">
        <x-admin.panel>
            <form method="GET" action="{{ route('admin.lab-results.index') }}" class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Target Type</label>
                    <select name="target_type" class="px-3.5 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-medium">
                        <option value="">All (Batches &amp; Collections)</option>
                        <option value="batch" @selected(request('target_type') === 'batch')>Batches Only</option>
                        <option value="collection" @selected(request('target_type') === 'collection')>Collections Only</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Test Source</label>
                    <select name="test_source" class="px-3.5 py-2 rounded-2xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-medium">
                        <option value="">All Sources</option>
                        <option value="gsa" @selected(request('test_source') === 'gsa')>GSA</option>
                        <option value="private_lab" @selected(request('test_source') === 'private_lab')>Private Lab</option>
                        <option value="in_house" @selected(request('test_source') === 'in_house')>In-house (Karl Fischer)</option>
                    </select>
                </div>
                <button type="submit" class="px-5 py-2 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold">Filter</button>
                <a href="{{ route('admin.lab-results.index') }}" class="px-4 py-2 rounded-full bg-[#F5F5F3] text-[#5D5F5B] text-xs font-semibold">Reset</a>
            </form>
        </x-admin.panel>

        <x-admin.panel>
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-[#E6E7E3] mb-4">
                <div>
                    <h3 class="font-display font-bold text-base text-[#141513]">Lab Result History ({{ $results->total() }})</h3>
                    <p class="text-xs text-[#7A7D78]">Strictly append-only lab records. Open any Batch or Collection to record or supersede a lab result.</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F9FAF8] border-y border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px]">
                        <tr>
                            <th class="py-3 px-3">Date &amp; Target</th>
                            <th class="py-3 px-3">Source</th>
                            <th class="py-3 px-3">FFA %</th>
                            <th class="py-3 px-3">MIU %</th>
                            <th class="py-3 px-3">Karl Fischer %</th>
                            <th class="py-3 px-3">Certificate</th>
                            <th class="py-3 px-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @forelse($results as $res)
                            <tr class="{{ $res->isSuperseded() ? 'opacity-60 bg-[#F5F5F3]/50' : '' }}">
                                <td class="py-3 px-3">
                                    <div class="font-semibold text-[#141513]">{{ $res->test_date?->format('d M Y') }}</div>
                                    @if($res->batch)
                                        <a href="{{ route('admin.batches.show', $res->batch_id) }}" class="font-mono text-[11px] font-bold text-[#141513] underline">
                                            Batch {{ $res->batch->batch_code }}
                                        </a>
                                    @elseif($res->collectionEvent)
                                        <a href="{{ route('admin.events.show', $res->collection_event_id) }}" class="font-mono text-[11px] font-bold text-[#141513] underline">
                                            Collection #{{ $res->collection_event_id }} ({{ $res->collectionEvent->vendor?->vendor_code }})
                                        </a>
                                    @endif
                                </td>
                                <td class="py-3 px-3">
                                    <div class="font-semibold">{{ $res->sourceLabel() }}</div>
                                    @if($res->lab_name)
                                        <div class="text-[11px] text-[#7A7D78]">{{ $res->lab_name }}</div>
                                    @endif
                                </td>
                                <td class="py-3 px-3 font-mono tabular-nums">{{ $res->ffa_percent !== null ? number_format($res->ffa_percent, 2) . '%' : '—' }}</td>
                                <td class="py-3 px-3 font-mono tabular-nums">{{ $res->miu_percent !== null ? number_format($res->miu_percent, 2) . '%' : '—' }}</td>
                                <td class="py-3 px-3 font-mono tabular-nums">{{ $res->karl_fischer_percent !== null ? number_format($res->karl_fischer_percent, 2) . '%' : '—' }}</td>
                                <td class="py-3 px-3">
                                    @if($res->certificate_path)
                                        <a href="{{ route('admin.lab-results.certificate', $res) }}" class="text-xs font-bold underline text-[#141513]">Download</a>
                                    @else
                                        <span class="text-[#7A7D78]">No certificate</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3">
                                    @if($res->isSuperseded())
                                        <x-admin.badge tone="amber">Superseded</x-admin.badge>
                                    @else
                                        <x-admin.badge tone="green">Current</x-admin.badge>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-[#7A7D78]">No lab results recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $results->links() }}</div>
        </x-admin.panel>
    </div>
@endsection
