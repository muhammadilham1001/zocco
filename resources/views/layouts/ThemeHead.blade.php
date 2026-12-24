@php($themeEnabled = $themeEnabled ?? (auth()->check() && auth()->user()->isAdmin()))
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="{{ asset('css/responsive.css') }}">
<script>
    tailwind.config = Object.assign({}, tailwind.config || {}, { darkMode: 'class' });

    @if ($themeEnabled)
    (() => {
        let savedTheme = null;
        try {
            savedTheme = localStorage.getItem('zocco-panel-theme');
        } catch (error) {
            console.warn('Tema tersimpan tidak dapat dibaca.', error);
        }

        const theme = savedTheme === 'dark' || savedTheme === 'light'
            ? savedTheme
            : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');

        document.documentElement.classList.toggle('dark', theme === 'dark');
        window.zoccoInitialTheme = theme;
    })();
    @endif
</script>
@if ($themeEnabled)
<link rel="stylesheet" href="{{ asset('css/operations-theme.css') }}">
<script defer src="{{ asset('js/theme-toggle.js') }}"></script>
@endif
