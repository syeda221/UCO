@props(['padding' => 'p-3.5 sm:p-4'])

<div {{ $attributes->merge(['class' => "bg-white rounded-xl {$padding} border border-[#E6E7E3] shadow-xs"]) }}>
    {{ $slot }}
</div>
