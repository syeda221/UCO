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
        ? 'bg-[#B6F500] text-[#141513] border border-[#B6F500] shadow-sm'
        : 'bg-white text-[#141513] border border-[#E6E7E3] shadow-[0_4px_20px_-2px_rgba(26,28,25,0.04)]' . ($href ? ' hover:border-[#B6F500] transition' : '');

    $labelClass = $isVolt ? 'text-[#141513]/75' : 'text-[#7A7D78]';
    $valueClass = $alert && !$isVolt ? 'text-amber-700' : '';
    $iconWrapClass = $isVolt
        ? 'bg-[#1A1C19] text-[#B6F500]'
        : ($alert ? 'bg-amber-100 text-amber-800' : 'bg-[#1A1C19] text-[#B6F500]');
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => "rounded-[20px] p-4 flex items-center justify-between gap-3 {$cardClass}"]) }}>
    <div class="min-w-0">
        <div class="text-[11px] font-bold uppercase tracking-wider {{ $labelClass }}">{{ $label }}</div>
        <div class="font-display font-extrabold text-2xl mt-1 {{ $valueClass }}">{{ $value }}</div>
        @if($sub)
            <div class="text-[11px] font-semibold mt-0.5 {{ $isVolt ? 'text-[#141513]/80' : 'text-[#7A7D78]' }}">{{ $sub }}</div>
        @endif
    </div>
    @isset($icon)
        <span class="w-10 h-10 rounded-2xl {{ $iconWrapClass }} flex items-center justify-center shrink-0">
            {{ $icon }}
        </span>
    @endisset
</{{ $tag }}>
