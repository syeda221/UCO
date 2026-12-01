@props(['padding' => 'p-4 sm:p-6'])

<div {{ $attributes->merge(['class' => "bg-white rounded-[20px] sm:rounded-[24px] {$padding} border border-[#E6E7E3] shadow-[0_4px_20px_-2px_rgba(26,28,25,0.04)]"]) }}>
    {{ $slot }}
</div>
