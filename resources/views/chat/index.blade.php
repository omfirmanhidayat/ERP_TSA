<x-layouts.app title="Chat">
    <div class="chat" data-chat-app
         data-base="{{ url('chat/data') }}"
         data-me="{{ json_encode($me) }}"
         data-can-broadcast="{{ $canBroadcast ? '1' : '0' }}"
         @if ($open) data-open="{{ $open }}" @endif>
        <section class="chat-side" data-side aria-label="Daftar chat">
            <div class="chat-panel" data-panel="list">
                <header class="chat-bar">
                    <span class="chat-avatar size-10!" style="background: {{ $me['color'] }}">{{ $me['initials'] }}</span>
                    <h1 class="ml-3 text-[19px] font-bold">Chat</h1>
                    <div class="ml-auto flex items-center gap-0.5">
                        <button type="button" class="chat-icon" data-action="new-group" title="Grup baru" aria-label="Grup baru"><x-icon name="users" class="size-5" /></button>
                        @if ($canBroadcast)<button type="button" class="chat-icon" data-action="new-broadcast" title="Broadcast baru" aria-label="Broadcast baru"><x-icon name="megaphone" class="size-5" /></button>@endif
                        <button type="button" class="chat-icon" data-action="new-chat" title="Chat baru" aria-label="Chat baru"><x-icon name="edit" class="size-5" /></button>
                    </div>
                </header>
                <div class="chat-search"><x-icon name="search" class="size-4 text-[var(--wa-muted)]" /><input type="search" data-search placeholder="Cari atau mulai chat baru" aria-label="Cari chat"></div>
                <div class="chat-filters" role="tablist">
                    <button type="button" data-filter="all" aria-pressed="true">Semua</button>
                    <button type="button" data-filter="unread" aria-pressed="false">Belum dibaca</button>
                    <button type="button" data-filter="group" aria-pressed="false">Grup</button>
                    @if ($canBroadcast)<button type="button" data-filter="broadcast" aria-pressed="false">Broadcast</button>@endif
                </div>
                <p class="chat-notify" data-notify hidden><x-icon name="bell" class="size-5 shrink-0" /><span>Dapatkan notifikasi pesan baru di desktop. <button type="button" class="font-semibold underline" data-action="notify">Aktifkan</button></span></p>
                <ul class="chat-list" data-list></ul>
            </div>
            <div class="chat-panel" data-panel="picker" hidden></div>
        </section>

        <section class="chat-main" data-main aria-label="Percakapan">
            <div class="chat-welcome" data-welcome>
                <svg viewBox="0 0 220 140" class="w-64 text-[var(--wa-green)]" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="20" y="20" width="130" height="85" rx="8" class="fill-[var(--wa-panel)]"/><path d="M8 112h154l-8 10H16z" class="fill-[var(--wa-panel)]"/><rect x="140" y="40" width="58" height="92" rx="10" class="fill-[var(--wa-bg)]"/><path d="M152 62h34M152 74h24M152 86h30" stroke-linecap="round"/><path d="M48 52h56M48 66h40" stroke-linecap="round"/></svg>
                <h2 class="mt-6 text-[28px] font-light">{{ $brand->appName() }} Chat</h2>
                <p class="mt-3 max-w-md text-center text-[14px] leading-relaxed text-[var(--wa-muted)]">Kirim pesan ke rekan kerja, buat grup project, dan kirim broadcast ke banyak karyawan sekaligus. Chat juga ada di aplikasi Android.</p>
                <p class="mt-10 flex items-center gap-1.5 text-[13px] text-[var(--wa-muted)]"><x-icon name="lock" class="size-3.5" />Pesan hanya bisa dibaca oleh peserta chat.</p>
            </div>
            <div class="chat-room" data-room hidden></div>
        </section>

        <aside class="chat-info" data-info hidden aria-label="Info chat"></aside>
    </div>
</x-layouts.app>
