{{-- Heading in the top right corner of the chart board, as on the printed charts, and the size buttons on the left. --}}
<div class="org-board-mark" aria-hidden="true">{{ $brand->companyShort() }}</div>
<div class="relative z-10 flex items-start justify-between gap-6 px-5 pt-4">
    <div class="flex flex-col items-start gap-2.5">
        <img src="{{ $brand->logoUrl() }}" alt="" class="h-9 w-auto rounded bg-white/90 p-1">
        <div class="org-zoom" data-org-zoom role="group" aria-label="Ukuran bagan">
            <button type="button" data-zoom="out" aria-label="Perkecil">−</button>
            <button type="button" data-zoom="fit">Muat layar</button>
            <button type="button" data-zoom="in" aria-label="Perbesar">+</button>
        </div>
    </div>
    <div class="text-right leading-none uppercase">
        <p class="text-xs font-extrabold tracking-[0.2em] text-white/85">Struktur organisasi</p>
        <p class="mt-1 text-xl font-black tracking-tight sm:text-3xl">{{ $brand->company() }}</p>
        <p class="mt-1.5 text-xs font-extrabold tracking-wider text-white/85">{{ $subtitle }}</p>
    </div>
</div>
