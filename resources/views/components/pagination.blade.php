@if ($paginator->total() > 0)
    <nav class="flex flex-wrap items-center justify-between gap-3 border-t border-line-2 px-4 py-3 text-[13px] text-muted" aria-label="Halaman">
        <p class="num">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }}</p>
        @if ($paginator->hasPages())
            <div class="flex gap-2">
                @if ($paginator->onFirstPage())<span class="btn pointer-events-none opacity-50">Sebelumnya</span>@else<a class="btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a>@endif
                @if ($paginator->hasMorePages())<a class="btn" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a>@else<span class="btn pointer-events-none opacity-50">Berikutnya</span>@endif
            </div>
        @endif
    </nav>
@endif
