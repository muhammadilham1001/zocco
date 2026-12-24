(() => {
    const root = document.documentElement;
    const initialTheme = window.zoccoInitialTheme || (root.classList.contains('dark') ? 'dark' : 'light');

    const syncChartTheme = () => {
        const chartApi = window.Chart;
        if (!chartApi) return;

        const isDark = root.classList.contains('dark');
        const textColor = isDark ? '#c1ccda' : '#475569';
        const gridColor = isDark ? '#34445b' : '#e2e8f0';

        chartApi.defaults.color = textColor;
        chartApi.defaults.borderColor = gridColor;
        if (chartApi.defaults.scale?.grid) {
            chartApi.defaults.scale.grid.color = gridColor;
        }

        Object.values(chartApi.instances || {}).forEach((chart) => {
            chart.options.color = textColor;
            chart.options.borderColor = gridColor;

            Object.values(chart.options.scales || {}).forEach((axis) => {
                axis.ticks = { ...axis.ticks, color: textColor };
                axis.grid = { ...axis.grid, color: gridColor };
                axis.border = { ...axis.border, color: gridColor };
            });

            const legendLabels = chart.options.plugins?.legend?.labels;
            if (legendLabels) legendLabels.color = textColor;

            chart.update('none');
        });
    };

    const applyTheme = (theme) => {
        const isDark = theme === 'dark';
        root.classList.toggle('dark', isDark);
        document.body.classList.toggle('dark-mode', isDark);

        document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
            const label = button.querySelector('[data-theme-toggle-label]');
            const moonIcon = button.querySelector('[data-theme-icon="moon"]');
            const sunIcon = button.querySelector('[data-theme-icon="sun"]');

            button.setAttribute('aria-pressed', String(isDark));
            button.setAttribute('aria-label', isDark ? 'Ganti ke tema terang' : 'Ganti ke tema gelap');
            button.setAttribute('title', isDark ? 'Ganti ke tema terang' : 'Ganti ke tema gelap');
            label.textContent = isDark ? 'Mode gelap' : 'Mode terang';
            moonIcon.classList.toggle('hidden', !isDark);
            sunIcon.classList.toggle('hidden', isDark);
        });

        syncChartTheme();
    };

    if (document.body) {
        applyTheme(initialTheme);
    } else {
        document.addEventListener('DOMContentLoaded', () => applyTheme(initialTheme), { once: true });
    }

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-theme-toggle]');
        if (!button) return;

        const nextTheme = root.classList.contains('dark') ? 'light' : 'dark';
        applyTheme(nextTheme);

        try {
            localStorage.setItem('zocco-panel-theme', nextTheme);
        } catch (error) {
            console.error('Preferensi tema tidak dapat disimpan.', error);
        }
    });
})();
