@props([
    'name',
    'accept' => '.pdf,.jpg,.jpeg,.png',
    'multiple' => false,
    'required' => false,
    'hint' => 'PDF, JPG or PNG · max 10MB',
])

@php
    $inputId = 'file_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $name) . '_' . \Illuminate\Support\Str::random(5);
@endphp

<label for="{{ $inputId }}"
       class="group flex items-center justify-between gap-3 w-full px-3 py-2 rounded-2xl bg-white border border-dashed border-[#CFD3CB] hover:border-[#1A1C19] hover:bg-[#FCFDFB] cursor-pointer transition shadow-[0_1px_2px_rgba(26,28,25,0.03)]">
    <div class="flex items-center gap-2.5 min-w-0">
        <span class="px-3 py-1.5 rounded-full bg-[#1A1C19] text-[#B6F500] text-[11px] font-bold shrink-0 group-hover:bg-[#B6F500] group-hover:text-[#141513] transition inline-flex items-center gap-1.5">
            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
            </svg>
            <span>{{ $multiple ? 'Choose Files' : 'Choose File' }}</span>
        </span>
        <span data-file-label="{{ $inputId }}" class="text-xs text-[#7A7D78] truncate font-medium">
            {{ $multiple ? 'No files chosen' : 'No file chosen' }}
        </span>
    </div>
    <span class="text-[10px] font-semibold text-[#8E918B] shrink-0 hidden sm:inline">{{ $hint }}</span>

    <input id="{{ $inputId }}"
           type="file"
           name="{{ $name }}"
           accept="{{ $accept }}"
           @if($multiple) multiple @endif
           @if($required) required @endif
           onchange="(function(inp){var lbl=document.querySelector('[data-file-label='+inp.id+']'); if(!lbl)return; if(!inp.files||!inp.files.length){lbl.textContent=inp.multiple?'No files chosen':'No file chosen'; lbl.classList.remove('text-[#141513]','font-bold'); lbl.classList.add('text-[#7A7D78]'); return;} lbl.textContent=inp.files.length===1?inp.files[0].name:inp.files.length+' files selected'; lbl.classList.remove('text-[#7A7D78]'); lbl.classList.add('text-[#141513]','font-bold');})(this)"
           class="sr-only">
</label>
