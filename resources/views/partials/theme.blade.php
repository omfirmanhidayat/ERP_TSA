{{-- Dipasang sebelum CSS agar halaman tidak berkedip terang saat mode gelap. Pilihan disimpan di perangkat ini. --}}
<script>
    (() => {
        const media = matchMedia('(prefers-color-scheme: dark)');
        const apply = () => {
            const choice = localStorage.getItem('theme') || 'system';
            document.documentElement.dataset.theme = choice === 'system' ? (media.matches ? 'dark' : 'light') : choice;
            document.documentElement.dataset.themeChoice = choice;
            window.dispatchEvent(new Event('themechange'));
        };
        apply();
        media.addEventListener('change', apply);
        window.setTheme = (choice) => {
            localStorage.setItem('theme', choice);
            apply();
        };
    })();
</script>
