<x-layouts.app title="Overview">
    <div class="panel mx-auto mt-10 max-w-lg p-8">
        <h1 class="text-lg font-bold">Akun ini belum terhubung dengan data karyawan</h1>
        <p class="mt-2 leading-relaxed text-muted">Anda berhasil masuk, tetapi belum ada menu yang bisa dibuka. Minta HR menghubungkan akun <b class="text-ink">{{ auth()->user()->username }}</b> dengan data karyawan Anda.</p>
    </div>
</x-layouts.app>
