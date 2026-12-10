@extends('layouts.admin')

@section('title', 'Stock Ledger')
@section('heading', 'Storage Stock Ledger & Reconciliation')

@section('header_actions')
    <div class="flex items-center gap-2">
        <a href="{{ route('admin.stock-ledger.export', ['date_from' => $from, 'date_to' => $to]) }}"
           class="px-3.5 py-1.5 rounded-lg bg-[#1A1C19] text-[#B6F500] text-xs font-bold hover:opacity-95 transition">
            Export CSV
        </a>
        <button type="button" onclick="window.print()"
                class="px-3.5 py-1.5 rounded-lg bg-white border border-[#E6E7E3] text-[#141513] text-xs font-bold hover:bg-[#F5F5F3] transition">
            Print Report
        </button>
    </div>
@endsection

@section('content')
    @php
        $totOpening = collect($locationSummary)->sum('opening');
        $totIn = collect($locationSummary)->sum('in');
        $totLosses = collect($locationSummary)->sum('losses');
        $totClosing = collect($locationSummary)->sum('closing');
    @endphp

    <div class="space-y-6">
        <!-- Period Filter -->
        <x-admin.panel class="p-5">
            <form method="GET" action="{{ route('admin.stock-ledger.index') }}" class="flex flex-wrap items-end justify-between gap-4">
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="block text-[10px] font-semibold uppercase text-[#7A7D78] mb-1">Period From</label>
                        <input type="date" name="date_from" value="{{ $from }}" class="px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold uppercase text-[#7A7D78] mb-1">Period To</label>
                        <input type="date" name="date_to" value="{{ $to }}" class="px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                    </div>
                    <button type="submit" class="px-5 py-2 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold">Filter Period</button>
                </div>
                <div class="text-xs text-[#7A7D78]">
                    Formula: <span class="font-mono text-[#141513]">Closing = Opening + In - Losses - Shipped &plusmn; Adjustments</span>
                </div>
            </form>
        </x-admin.panel>

        <!-- Summary KPI Strip -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <x-admin.kpi-card label="Opening Balance" :value="number_format($totOpening, 2) . ' L'" :sub="'Before ' . $from" />
            <x-admin.kpi-card label="Oil Collected In" :value="number_format($totIn, 2) . ' L'" sub="From batches in period" />
            <x-admin.kpi-card label="Recorded Losses" :value="number_format($totLosses, 2) . ' L'" sub="Spillage, handling, sampling" />
            <x-admin.kpi-card label="Book Closing Stock" :value="number_format($totClosing, 2) . ' L'" sub="Across all oil locations" variant="volt" />
        </div>

        <!-- Location Summary Table -->
        <x-admin.panel class="p-5">
            <h3 class="font-display font-bold text-base text-[#141513] mb-3">Period Summary by Storage Location</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F9FAF8] border-y border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px]">
                        <tr>
                            <th class="py-3 px-3">Location</th>
                            <th class="py-3 px-3">Opening</th>
                            <th class="py-3 px-3">In</th>
                            <th class="py-3 px-3">Losses</th>
                            <th class="py-3 px-3">Loss %</th>
                            <th class="py-3 px-3">Adjustments</th>
                            <th class="py-3 px-3">Closing Balance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @forelse($locationSummary as $row)
                            <tr>
                                <td class="py-2.5 px-3 font-semibold text-[#141513]">
                                    <span class="font-mono text-[11px] text-[#7A7D78]">{{ $row['location']->code }}</span> — {{ $row['location']->name }}
                                </td>
                                <td class="py-2.5 px-3 font-mono">{{ number_format($row['opening'], 2) }} L</td>
                                <td class="py-2.5 px-3 font-mono text-emerald-700 font-semibold">+{{ number_format($row['in'], 2) }} L</td>
                                <td class="py-2.5 px-3 font-mono text-red-700">-{{ number_format($row['losses'], 2) }} L</td>
                                <td class="py-2.5 px-3 font-mono">{{ number_format($row['loss_pct'], 2) }}%</td>
                                <td class="py-2.5 px-3 font-mono">{{ $row['adjustments'] >= 0 ? '+' : '' }}{{ number_format($row['adjustments'], 2) }} L</td>
                                <td class="py-2.5 px-3 font-mono font-bold text-[#141513]">{{ number_format($row['closing'], 2) }} L</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-6 text-center text-[#7A7D78]">No oil storage locations configured yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.panel>

        <!-- Actions Row: Record Loss + Period Close -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            <x-admin.panel class="p-5">
                <h3 class="font-display font-bold text-base text-[#141513] mb-3">Record Manual Loss</h3>
                <form method="POST" action="{{ route('admin.stock-ledger.loss.store') }}" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Batch *</label>
                            <select name="batch_id" required class="w-full px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                                @foreach($batches as $b)
                                    <option value="{{ $b->id }}">{{ $b->batch_code }} ({{ $b->currentStatusLabel() }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Entry Date *</label>
                            <input type="date" name="entry_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required
                                   class="w-full px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Category *</label>
                            <select name="category" required class="w-full px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                                @foreach(\App\Models\StockLedgerEntry::LOSS_CATEGORIES as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Quantity *</label>
                            <input type="number" step="0.01" min="0.01" name="quantity" required placeholder="e.g. 5.00"
                                   class="w-full px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Unit *</label>
                            <select name="unit" required class="w-full px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                                <option value="liters">Litres</option>
                                <option value="kg">Kg</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Mandatory Reason *</label>
                        <input type="text" name="reason" required minlength="5" placeholder="Explain loss..."
                               class="w-full px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                    </div>

                    <button type="submit" class="w-full py-2.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-xs font-bold">
                        Save Loss Entry
                    </button>
                </form>
            </x-admin.panel>

            <x-admin.panel class="p-5">
                <h3 class="font-display font-bold text-base text-[#141513] mb-3">Close Period &amp; Reconcile Physical Stock</h3>
                <form method="POST" action="{{ route('admin.stock-ledger.period-close') }}" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Period Start *</label>
                            <input type="date" name="period_start" value="{{ $from }}" required class="w-full px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5D5F5B] mb-1">Period End *</label>
                            <input type="date" name="period_end" value="{{ $to }}" required class="w-full px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                        </div>
                    </div>

                    @if(!empty($locationSummary))
                        <div class="space-y-2 max-h-44 overflow-y-auto pr-1">
                            <div class="text-[11px] font-semibold text-[#5D5F5B]">Physical Count per Location (Litres — leave blank to match book):</div>
                            @foreach($locationSummary as $row)
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="truncate">{{ $row['location']->code }} — {{ $row['location']->name }} <span class="text-[#7A7D78] font-mono">(Book: {{ number_format($row['closing'], 2) }} L)</span></span>
                                    <input type="number" step="0.01" min="0" name="physical[{{ $row['location']->id }}]" placeholder="{{ number_format($row['closing'], 2) }}"
                                           class="w-28 px-2.5 py-1.5 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs font-mono">
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <input type="text" name="notes" placeholder="Optional period close notes" class="w-full px-3 py-2 rounded-xl bg-[#F5F5F3] border border-[#E6E7E3] text-xs">
                    <button type="submit" class="w-full py-2.5 rounded-full bg-[#B6F500] text-[#141513] text-xs font-extrabold">
                        Close Period &amp; Book Variance
                    </button>
                </form>
            </x-admin.panel>
        </div>

        <!-- Ledger Entries Table -->
        <x-admin.panel class="p-5">
            <h3 class="font-display font-bold text-base text-[#141513] mb-3">Append-Only Ledger Entries ({{ $entries->total() }})</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F9FAF8] border-y border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px]">
                        <tr>
                            <th class="py-3 px-3">Date &amp; Type</th>
                            <th class="py-3 px-3">Batch / Location</th>
                            <th class="py-3 px-3">Litres / Kg</th>
                            <th class="py-3 px-3">Reason / Category</th>
                            <th class="py-3 px-3">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#F0F1EE]">
                        @forelse($entries as $e)
                            <tr>
                                <td class="py-2.5 px-3">
                                    <div class="font-semibold">{{ $e->entry_date?->format('d M Y') }}</div>
                                    <x-admin.badge tone="{{ $e->liters >= 0 ? 'green' : 'amber' }}">{{ strtoupper(str_replace('_', ' ', $e->type)) }}</x-admin.badge>
                                </td>
                                <td class="py-2.5 px-3">
                                    @if($e->batch)
                                        <a href="{{ route('admin.batches.show', $e->batch_id) }}" class="font-mono font-bold underline">{{ $e->batch->batch_code }}</a>
                                    @else
                                        <span class="text-[#7A7D78]">Location Adjustment</span>
                                    @endif
                                    <div class="text-[11px] text-[#7A7D78]">{{ $e->storageLocation?->code }} — {{ $e->storageLocation?->name }}</div>
                                </td>
                                <td class="py-2.5 px-3 font-mono font-bold">
                                    {{ $e->liters >= 0 ? '+' : '' }}{{ number_format($e->liters, 2) }} L
                                    <div class="text-[11px] font-normal text-[#7A7D78]">{{ $e->kg >= 0 ? '+' : '' }}{{ number_format($e->kg, 2) }} kg</div>
                                </td>
                                <td class="py-2.5 px-3 text-[#5D5F5B]">
                                    @if($e->category) <span class="font-semibold text-[#141513]">[{{ $e->category }}]</span> @endif
                                    {{ $e->reason }}
                                </td>
                                <td class="py-2.5 px-3">
                                    @if($e->type !== 'reversal' && !$e->reversedBy)
                                        <form method="POST" action="{{ route('admin.stock-ledger.reverse', $e) }}" class="flex items-center gap-1.5">
                                            @csrf
                                            <input type="text" name="reason" required minlength="5" placeholder="Reversal reason..." class="w-32 px-2 py-1 rounded-lg bg-[#F5F5F3] border border-[#E6E7E3] text-[11px]">
                                            <button type="submit" class="px-2.5 py-1 rounded-full bg-white border border-[#E6E7E3] text-[11px] font-bold hover:border-[#1A1C19]">Reverse</button>
                                        </form>
                                    @elseif($e->reversedBy)
                                        <span class="text-[11px] text-[#7A7D78]">Reversed</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-[#7A7D78]">No ledger entries in this period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $entries->links() }}</div>
        </x-admin.panel>

        <!-- Batch-Wise Live Balance + Closed Periods History -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            <x-admin.panel class="p-5">
                <h3 class="font-display font-bold text-base text-[#141513] mb-3">Batch-Wise Live Balance</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F9FAF8] border-y border-[#E6E7E3] text-[#7A7D78] uppercase text-[10px]">
                            <tr>
                                <th class="py-2.5 px-3">Batch</th>
                                <th class="py-2.5 px-3">Status</th>
                                <th class="py-2.5 px-3">Balance (L)</th>
                                <th class="py-2.5 px-3">Balance (kg)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#F0F1EE]">
                            @forelse($batchBalances as $bb)
                                <tr>
                                    <td class="py-2 px-3 font-mono font-bold">
                                        <a href="{{ route('admin.batches.show', $bb['batch']->id) }}" class="underline">{{ $bb['batch']->batch_code }}</a>
                                    </td>
                                    <td class="py-2 px-3"><x-admin.badge tone="slate">{{ $bb['batch']->currentStatusLabel() }}</x-admin.badge></td>
                                    <td class="py-2 px-3 font-mono font-bold">{{ number_format($bb['liters'], 2) }} L</td>
                                    <td class="py-2 px-3 font-mono">{{ number_format($bb['kg'], 2) }} kg</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-4 text-center text-[#7A7D78]">No batches yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-admin.panel>

            <x-admin.panel class="p-5">
                <h3 class="font-display font-bold text-base text-[#141513] mb-3">Closed Periods History ({{ $closedPeriods->count() }})</h3>
                <div class="space-y-2 text-xs">
                    @forelse($closedPeriods as $cp)
                        <div class="p-3 rounded-lg bg-[#F9FAF8] border border-[#E6E7E3] flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="font-bold text-[#141513]">{{ $cp->period_start?->format('d M Y') }} – {{ $cp->period_end?->format('d M Y') }}</div>
                                <div class="text-[11px] text-[#7A7D78]">Closed by {{ $cp->closer?->name ?? 'Admin' }} • {{ $cp->closed_at?->format('d M Y H:i') }}</div>
                            </div>
                            <div class="font-mono text-[11px] text-[#5D5F5B]">
                                {{ $cp->lines->count() }} location(s) reconciled
                            </div>
                        </div>
                    @empty
                        <div class="py-4 text-center text-[#7A7D78]">No periods closed yet.</div>
                    @endforelse
                </div>
            </x-admin.panel>
        </div>
    </div>
@endsection
