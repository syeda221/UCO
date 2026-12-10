@props([
    'label',
    'value',
    'sub' => null,
    'variant' => 'default',
    'href' => null,
    'alert' => false,
])

@php
    $isVolt = $variant === 'volt';
    $cardClass = $isVolt
        ? 'bg-slate-900 text-white border border-slate-900 shadow-xs'
        : 'bg-white text-slate-900 border border-slate-200 shadow-xs' . ($href ? ' hover:border-slate-400 transition' : '');

    $labelClass = $isVolt ? 'text-slate-300' : 'text-slate-500';
    $valueClass = $alert && !$isVolt ? 'text-amber-700' : '';
    $iconWrapClass = $isVolt
        ? 'bg-emerald-500/20 text-emerald-400'
        : ($alert ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-700');
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => "rounded-lg p-3 flex items-center justify-between gap-2.5 {$cardClass}"]) }}>
    <div class="min-w-0 flex-1">
        <div class="text-[10px] font-semibold uppercase tracking-wider leading-tight {{ $labelClass }}">{{ $label }}</div>
        <div class="font-display font-bold text-base sm:text-lg mt-0.5 truncate tabular-nums {{ $valueClass }}">{{ $value }}</div>
        @if($sub)
            <div class="text-[11px] font-medium mt-0.5 leading-snug truncate {{ $isVolt ? 'text-slate-300' : 'text-slate-500' }}">{{ $sub }}</div>
        @endif
    </div>
    @isset($icon)
        <span class="w-8 h-8 rounded-md {{ $iconWrapClass }} flex items-center justify-center shrink-0">
            {{ $icon }}
        </span>
    @endisset
</{{ $tag }}>
