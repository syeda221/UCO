@props(['padding' => 'p-3.5 sm:p-4'])

<div {{ $attributes->merge(['class' => "bg-white rounded-lg {$padding} border border-slate-200 shadow-xs"]) }}>
    {{ $slot }}
</div>
