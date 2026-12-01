<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UCO Delivery Verification — UCO Trace</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F5F5F3] text-[#141513] min-h-screen py-8 px-4">
    <div class="max-w-lg mx-auto space-y-5">
        <div class="bg-[#1A1C19] text-white rounded-[28px] p-6 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-[#B6F500] text-[#141513] flex items-center justify-center font-display font-extrabold">
                        UCO
                    </div>
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-widest text-[#B6F500]">Digital Delivery Receipt</div>
                        <h1 class="font-display font-extrabold text-lg">UCO Traceability Receipt</h1>
                    </div>
                </div>
                @if($confirmation->status === 'confirmed')
                    <span class="px-3 py-1 rounded-full bg-[#B6F500] text-[#141513] text-xs font-bold">Confirmed</span>
                @elseif($confirmation->status === 'disputed')
                    <span class="px-3 py-1 rounded-full bg-rose-500 text-white text-xs font-bold">Disputed</span>
                @elseif($expired)
                    <span class="px-3 py-1 rounded-full bg-amber-400 text-[#141513] text-xs font-bold">Expired</span>
                @else
                    <span class="px-3 py-1 rounded-full bg-white/15 text-white text-xs font-bold">Awaiting Reply</span>
                @endif
            </div>
        </div>

        @if(session('status'))
            <div class="px-5 py-3.5 rounded-2xl bg-[#B6F500]/25 border border-[#B6F500] text-sm font-semibold text-[#141513]">
                {{ session('status') }}
            </div>
        @endif

        @if(session('error'))
            <div class="px-5 py-3.5 rounded-2xl bg-rose-50 border border-rose-300 text-sm font-semibold text-rose-800">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="px-5 py-3.5 rounded-2xl bg-rose-50 border border-rose-300 text-sm text-rose-800">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="bg-white rounded-[26px] border border-[#E6E7E3] p-6 space-y-4 shadow-[0_4px_20px_-2px_rgba(26,28,25,0.05)]">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-[#7A7D78]">Vendor / Supplier</div>
                <div class="text-lg font-extrabold text-[#141513]">{{ $event->vendor->name ?? 'Unknown Vendor' }}</div>
                <div class="text-xs text-[#7A7D78]">{{ $event->vendor->vendor_code ?? '' }} &bull; {{ $event->collected_at?->format('d M Y, H:i') }} UTC</div>
            </div>

            <div class="grid grid-cols-2 gap-3 pt-2 border-t border-[#F0F1EE]">
                <div class="p-3.5 rounded-2xl bg-[#F5F5F3]">
                    <div class="text-[11px] font-bold uppercase text-[#7A7D78]">Volume Collected</div>
                    <div class="text-xl font-extrabold text-[#141513] mt-0.5">{{ number_format($event->volume_liters, 1) }} L</div>
                    <div class="text-xs text-[#5D5F5B]">{{ number_format($event->computedKg(), 2) }} kg</div>
                </div>
                <div class="p-3.5 rounded-2xl bg-[#F5F5F3]">
                    <div class="text-[11px] font-bold uppercase text-[#7A7D78]">Payment Recorded</div>
                    <div class="text-xl font-extrabold text-[#141513] mt-0.5">GHS {{ number_format($event->payment_amount, 2) }}</div>
                    <div class="text-xs text-[#5D5F5B] uppercase">{{ $event->payment_method }}</div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 text-xs pt-1">
                <div>
                    <span class="text-[#7A7D78]">Collector:</span>
                    <span class="font-bold text-[#141513]">{{ $event->collector->name ?? 'Unknown' }}</span>
                </div>
                <div>
                    <span class="text-[#7A7D78]">Container:</span>
                    <span class="font-mono font-bold text-[#141513]">{{ $event->container->qr_code ?? '-' }}</span>
                    <span class="uppercase text-[10px] font-bold px-1.5 py-0.5 rounded bg-[#F5F5F3]">{{ $event->handling_mode ?? 'swap' }}</span>
                </div>
                @if($event->field_ffa_percent !== null)
                    <div>
                        <span class="text-[#7A7D78]">Field FFA:</span>
                        <span class="font-bold text-[#141513]">{{ number_format($event->field_ffa_percent, 2) }}%</span>
                    </div>
                @endif
                <div>
                    <span class="text-[#7A7D78]">Receipt Ref:</span>
                    <span class="font-mono text-[#141513]">#EV-{{ $event->id }}</span>
                </div>
            </div>
        </div>

        @if($confirmation->status === 'confirmed')
            <div class="bg-[#B6F500]/20 border border-[#B6F500] rounded-[24px] p-5 text-sm text-[#141513] space-y-1">
                <div class="font-extrabold">Delivery Confirmed &amp; Locked</div>
                <div class="text-xs text-[#5D5F5B]">Confirmed on {{ $confirmation->responded_at?->format('d M Y, H:i') }} UTC. Thank you for verifying this collection.</div>
            </div>
        @elseif($confirmation->status === 'disputed')
            <div class="bg-rose-50 border border-rose-300 rounded-[24px] p-5 text-sm text-rose-900 space-y-1.5">
                <div class="font-extrabold">Discrepancy Reported &amp; Locked</div>
                <div class="text-xs text-rose-700">Reported on {{ $confirmation->responded_at?->format('d M Y, H:i') }} UTC.</div>
                @if($confirmation->dispute_reason)
                    <div class="text-xs bg-white/80 rounded-xl p-3 border border-rose-200 font-medium">Reason: {{ $confirmation->dispute_reason }}</div>
                @endif
            </div>
        @elseif($expired)
            <div class="bg-amber-50 border border-amber-300 rounded-[24px] p-5 text-sm text-amber-900">
                <div class="font-extrabold">Verification Window Expired</div>
                <div class="text-xs mt-1">This confirmation link expired on {{ $confirmation->expires_at?->format('d M Y') }}. Contact support if an amendment is needed.</div>
            </div>
        @else
            <div class="bg-white rounded-[26px] border border-[#E6E7E3] p-6 space-y-4 shadow-[0_4px_20px_-2px_rgba(26,28,25,0.05)]">
                <div class="text-sm font-bold text-[#141513]">Does this match the UCO volume and payment handed over?</div>

                <form method="POST" action="{{ route('confirm.respond', $confirmation->token) }}">
                    @csrf
                    <input type="hidden" name="decision" value="confirm">
                    <button type="submit"
                            class="w-full py-3.5 rounded-full bg-[#B6F500] hover:brightness-95 text-[#141513] font-extrabold text-sm shadow-sm transition cursor-pointer">
                        Confirm Delivery
                    </button>
                </form>

                <button type="button"
                        onclick="document.getElementById('dispute-form').classList.toggle('hidden')"
                        class="w-full py-3 rounded-full bg-[#F5F5F3] hover:bg-rose-50 text-rose-700 font-bold text-xs border border-[#E6E7E3] transition cursor-pointer">
                    Report Incorrect Details
                </button>

                <form id="dispute-form" method="POST" action="{{ route('confirm.respond', $confirmation->token) }}"
                      class="{{ old('decision') === 'dispute' ? '' : 'hidden' }} space-y-3 pt-2 border-t border-[#F0F1EE]">
                    @csrf
                    <input type="hidden" name="decision" value="dispute">
                    <label class="block text-xs font-bold text-[#5D5F5B]">What needs correction?</label>
                    <textarea name="dispute_reason" rows="3" required maxlength="500"
                              placeholder="e.g. Only 20L was picked up, not 25L, or cash payment not received."
                              class="w-full rounded-2xl bg-[#F5F5F3] border border-[#D4D6D0] px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-rose-400">{{ old('dispute_reason') }}</textarea>
                    <button type="submit"
                            class="w-full py-3 rounded-full bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm transition cursor-pointer">
                        Submit Discrepancy Report
                    </button>
                </form>
            </div>
        @endif
    </div>
</body>
</html>
