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
        ? 'bg-[#B6F500] text-[#141513] border border-[#B6F500] shadow-xs'
        : 'bg-white text-[#141513] border border-[#E6E7E3] shadow-xs' . ($href ? ' hover:border-[#1A1C19] transition' : '');

    $labelClass = $isVolt ? 'text-[#141513]/75' : 'text-[#7A7D78]';
    $valueClass = $alert && !$isVolt ? 'text-amber-700' : '';
    $iconWrapClass = $isVolt
        ? 'bg-[#1A1C19] text-[#B6F500]'
        : ($alert ? 'bg-amber-100 text-amber-800' : 'bg-[#1A1C19] text-[#B6F500]');
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => "rounded-xl p-3 flex items-center justify-between gap-2.5 {$cardClass}"]) }}>
    <div class="min-w-0 flex-1">
        <div class="text-[10px] font-bold uppercase tracking-wider leading-tight {{ $labelClass }}">{{ $label }}</div>
        <div class="font-display font-extrabold text-base sm:text-lg mt-0.5 truncate tabular-nums {{ $valueClass }}">{{ $value }}</div>
        @if($sub)
            <div class="text-[11px] font-medium mt-0.5 leading-snug truncate {{ $isVolt ? 'text-[#141513]/80' : 'text-[#7A7D78]' }}">{{ $sub }}</div>
        @endif
    </div>
    @isset($icon)
        <span class="w-8 h-8 rounded-lg {{ $iconWrapClass }} flex items-center justify-center shrink-0">
            {{ $icon }}
        </span>
    @endisset
</{{ $tag }}>
