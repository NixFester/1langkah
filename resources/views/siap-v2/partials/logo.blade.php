@props(['light' => false])

<div class="flex shrink-0 items-center gap-3" aria-label="SIAP 1Langkah">
    <span class="text-[24px] font-black tracking-[-.065em] {{ $light ? 'text-white' : 'text-[var(--ink)]' }}">
        SIAP<span class="text-[var(--brand)]">.</span>
    </span>
    <span class="h-7 w-px {{ $light ? 'bg-white/15' : 'bg-slate-200' }}"></span>
    <div class="flex flex-col items-start">
        <span class="text-[7px] font-semibold uppercase tracking-[.17em] text-slate-400">
            Didukung oleh
        </span>
        <img src="{{ asset('brand/1langkah-' . ($light ? 'light' : 'dark') . '.svg') }}"
             width="90" height="27" alt="1Langkah">
    </div>
</div>
