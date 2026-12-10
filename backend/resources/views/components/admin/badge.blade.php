@props([
    'tone' => 'neutral',
    'dot' => false,
])

@php
    $classes = match ($tone) {
        'volt', 'green' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
        'volt-soft' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
        'dark' => 'bg-slate-900 text-white',
        'amber' => 'bg-amber-50 text-amber-700 border border-amber-200',
        'orange' => 'bg-orange-50 text-orange-700 border border-orange-200',
        'red' => 'bg-red-50 text-red-700 border border-red-200',
        default => 'bg-slate-100 text-slate-700 border border-slate-200',
    };
    $dotClass = match ($tone) {
        'volt', 'volt-soft', 'green' => 'bg-emerald-600',
        'dark' => 'bg-emerald-400',
        'amber', 'orange' => 'bg-amber-600',
        'red' => 'bg-red-600',
        default => 'bg-slate-500',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md text-[11px] font-semibold {$classes}"]) }}>
    @if($dot)
        <span class="w-1.5 h-1.5 rounded-full {{ $dotClass }}"></span>
    @endif
    {{ $slot }}
</span>
