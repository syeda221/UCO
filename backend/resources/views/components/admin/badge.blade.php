@props([
    'tone' => 'neutral',
    'dot' => false,
])

@php
    $classes = match ($tone) {
        'volt', 'green' => 'bg-[#B6F500] text-[#141513]',
        'volt-soft' => 'bg-[#B6F500]/30 text-[#141513]',
        'dark' => 'bg-[#1A1C19] text-[#B6F500]',
        'amber' => 'bg-amber-100 text-amber-800',
        'orange' => 'bg-orange-100 text-orange-800',
        'red' => 'bg-red-100 text-red-700',
        default => 'bg-[#F5F5F3] text-[#5D5F5B]',
    };
    $dotClass = match ($tone) {
        'volt', 'volt-soft', 'green' => 'bg-[#141513]',
        'dark' => 'bg-[#B6F500]',
        'amber', 'orange' => 'bg-amber-600',
        'red' => 'bg-red-600',
        default => 'bg-[#7A7D78]',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 whitespace-nowrap px-2 py-0.5 rounded-md text-[11px] font-semibold {$classes}"]) }}>
    @if($dot)
        <span class="w-1.5 h-1.5 rounded-full {{ $dotClass }}"></span>
    @endif
    {{ $slot }}
</span>
