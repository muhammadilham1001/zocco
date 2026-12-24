<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} | Zocco</title>
    <link rel="icon" type="image/png" href="{{ asset('icon.png') }}">
    @include('layouts.ThemeHead', ['themeEnabled' => true])
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body data-theme-scope="operations" class="min-h-screen overflow-x-hidden bg-slate-100 text-slate-900" x-data="{ sidebarOpen: false }">
    @php
        $roleName = match ($role) {
            'leader' => 'Leader',
            'supervisor' => 'Supervisor / SPV',
            'manager' => 'Manager',
        };
        $accent = match ($role) {
            'leader' => 'amber',
            'supervisor' => 'sky',
            'manager' => 'violet',
        };
    @endphp
    <div class="min-h-screen lg:flex lg:h-screen lg:overflow-hidden">
        @include('operations.partials.sidebar', ['activeModule' => null])

        <main class="min-w-0 flex-1 p-3 sm:p-5 lg:min-h-0 lg:overflow-y-auto lg:p-8">
            <header class="mb-6 flex items-start gap-3 sm:mb-8 sm:items-center sm:gap-4">
                <button type="button" class="rounded-lg border border-slate-200 bg-white p-2 lg:hidden"
                    @click="sidebarOpen = true" aria-label="Buka menu">☰</button>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-slate-500">Zocco Coffee Roastery · Operasional</p>
                    <h1 class="mt-1 break-words text-2xl font-bold sm:text-3xl">{{ $title }}</h1>
                    <p class="mt-2 text-sm leading-6 text-slate-600">{{ $description }}</p>
                </div>
            </header>

            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 lg:p-8">
                <span class="inline-flex rounded-full bg-{{ $accent }}-100 px-3 py-1 text-xs font-semibold text-{{ $accent }}-800">
                    {{ $roleName }}
                </span>
                <h2 class="mt-4 break-words text-xl font-semibold">Selamat datang, {{ auth()->user()->name }}</h2>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">
                    Anda masuk ke panel khusus {{ $roleName }}. Menu yang terlihat dibatasi sesuai role akun Anda.
                    Pilih modul di samping untuk mengelola pekerjaan sesuai hak akses role Anda.
                </p>
            </section>

            @if ($role === 'supervisor')
                <section class="mt-6">
                    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h2 class="text-xl font-bold">Ringkasan Presensi · {{ $attendanceMonth }}</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                Data mengikuti outlet yang ditugaskan kepada Anda. Finger tidak lengkap berarti hanya ada satu catatan fingerprint.
                            </p>
                        </div>
                        <form method="GET" action="{{ route('supervisor.dashboard') }}" class="flex items-end gap-2">
                            <label class="text-sm font-medium text-slate-700">Bulan
                                <input type="month" name="dashboard_month" value="{{ $dashboardMonth }}" class="mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2">
                            </label>
                            <button class="rounded-lg bg-sky-700 px-4 py-2 font-semibold text-white">Tampilkan</button>
                        </form>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        @foreach ($attendanceSummary['labels'] as $index => $label)
                            @php
                                $cardStyles = [
                                    'border-emerald-500 text-emerald-700',
                                    'border-amber-500 text-amber-700',
                                    'border-rose-500 text-rose-700',
                                ];
                            @endphp
                            <article class="rounded-2xl border border-slate-200 border-l-4 bg-white p-4 shadow-sm sm:p-5 {{ $cardStyles[$index] }}">
                                <p class="text-sm font-medium text-slate-500">{{ $label }}</p>
                                <p class="mt-2 text-3xl font-bold">{{ number_format($attendanceSummary['values'][$index]) }}</p>
                                <p class="mt-1 text-xs text-slate-500">Log fingerprint periode terpilih</p>
                            </article>
                        @endforeach
                    </div>
                    <div class="mt-4 grid gap-4 xl:grid-cols-2">
                        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                            <h3 class="font-semibold">Komposisi log presensi</h3>
                            <div class="relative mx-auto mt-4 h-64 max-w-md">
                                <canvas id="attendanceSummaryChart" aria-label="Grafik komposisi log presensi periode terpilih"></canvas>
                            </div>
                        </article>
                        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                            <h3 class="font-semibold">Tren presensi harian · {{ $attendanceMonth }}</h3>
                            <div class="relative mt-4 h-64">
                                <canvas id="attendanceTrendChart" aria-label="Grafik tren presensi harian periode terpilih"></canvas>
                            </div>
                        </article>
                    </div>
                    <p class="mt-3 text-xs leading-5 text-slate-500">
                        Grafik menghitung log yang sudah diimpor. Staf yang sama sekali tidak muncul di file fingerprint tidak otomatis dihitung sebagai absen.
                    </p>
                    <article class="mt-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                        <div class="mb-3">
                            <h3 class="font-semibold">Grafik Reservasi Bulanan</h3>
                            <p class="mt-1 text-sm text-slate-500">Jumlah reservasi pada outlet yang ditugaskan kepada Anda · {{ $reservationYear }}</p>
                        </div>
                        <div class="relative h-72">
                            <canvas id="supervisorReservationChart" aria-label="Grafik jumlah reservasi bulanan untuk outlet SPV"></canvas>
                        </div>
                        @if (array_sum($reservationCounts) === 0)
                            <p class="mt-2 text-center text-sm text-slate-500">Belum ada reservasi pada tahun ini.</p>
                        @endif
                    </article>
                </section>
            @elseif ($role === 'manager')
                <section class="mt-6">
                    <div class="mb-4">
                        <h2 class="text-xl font-bold">Penjualan Beans</h2>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ $salesPeriod }} · hanya pesanan yang sudah dibayar, diproses, dikirim, atau selesai.
                        </p>
                    </div>
                    <div class="grid gap-4 xl:grid-cols-2">
                        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                            <h3 class="font-semibold">Omzet beans per bulan</h3>
                            <div class="relative mt-4 h-72">
                                <canvas id="beanSalesTrendChart" aria-label="Grafik omzet beans per bulan"></canvas>
                            </div>
                        </article>
                        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                            <h3 class="font-semibold">Beans terlaris · 6 bulan terakhir</h3>
                            <div class="relative mt-4 h-72">
                                <canvas id="topBeansChart" aria-label="Grafik beans terlaris berdasarkan jumlah terjual"></canvas>
                            </div>
                            @if (empty($topBeans['labels']))
                                <p class="mt-2 text-center text-sm text-slate-500">Belum ada penjualan beans pada periode ini.</p>
                            @endif
                        </article>
                    </div>
                </section>
                <section class="mt-8 space-y-5">
                    <div>
                        <h2 class="text-xl font-bold">Operasional Multi-Outlet · {{ $attendanceMonth }}</h2>
                        <p class="mt-1 text-sm text-slate-600">Ringkasan seluruh log presensi outlet, aktivitas harian SPV, dan jadwal shift SPV/Manager.</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ($managerAttendanceSummary['labels'] as $index => $label)
                            @php
                                $cardStyles = [
                                    'border-emerald-500 text-emerald-700',
                                    'border-amber-500 text-amber-700',
                                    'border-rose-500 text-rose-700',
                                ];
                            @endphp
                            <article class="rounded-2xl border border-slate-200 border-l-4 bg-white p-4 shadow-sm {{ $cardStyles[$index] }}">
                                <p class="text-sm font-medium text-slate-500">{{ $label }}</p>
                                <p class="mt-2 text-3xl font-bold">{{ number_format($managerAttendanceSummary['values'][$index]) }}</p>
                                <p class="mt-1 text-xs text-slate-500">Log fingerprint bulan ini</p>
                            </article>
                        @endforeach
                        <article class="rounded-2xl border border-slate-200 border-l-4 border-violet-500 bg-white p-4 shadow-sm">
                            <p class="text-sm font-medium text-slate-500">SPV terpantau</p>
                            <p class="mt-2 text-3xl font-bold text-violet-700">{{ $supervisorPerformance->count() }}</p>
                            <p class="mt-1 text-xs text-slate-500">Kinerja dilihat dari laporan daily activity</p>
                        </article>
                    </div>
                    <article class="overflow-x-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <h3 class="mb-3 font-semibold">Rekap presensi per outlet · bulan ini</h3>
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Outlet</th><th class="p-2 text-right">Total log</th><th class="p-2 text-right">Terlambat</th><th class="p-2 text-right">Finger tidak lengkap</th></tr></thead>
                            <tbody>
                                @forelse ($managerAttendanceByOutlet as $outlet)
                                    <tr class="border-b last:border-0"><td class="p-2">{{ $outlet->name }}</td><td class="p-2 text-right">{{ number_format($outlet->total) }}</td><td class="p-2 text-right">{{ number_format($outlet->late) }}</td><td class="p-2 text-right">{{ number_format($outlet->incomplete) }}</td></tr>
                                @empty
                                    <tr><td colspan="4" class="p-3 text-center text-slate-500">Belum ada data outlet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </article>
                    <div class="grid gap-4 xl:grid-cols-2">
                        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                            <h3 class="font-semibold">Tren presensi semua outlet · 14 hari</h3>
                            <div class="relative mt-4 h-64">
                                <canvas id="managerAttendanceTrendChart" aria-label="Grafik tren presensi seluruh outlet"></canvas>
                            </div>
                        </article>
                        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
                            <h3 class="font-semibold">Kelengkapan daily activity SPV · bulan ini</h3>
                            <div class="relative mt-4 h-64">
                                <canvas id="supervisorPerformanceChart" aria-label="Grafik kelengkapan laporan daily activity SPV"></canvas>
                            </div>
                            <p class="mt-2 text-xs text-slate-500">Persentase = hari yang memiliki laporan daily activity dibanding hari yang dijadwalkan. Ini indikator kelengkapan laporan, bukan penilaian kualitas kerja.</p>
                        </article>
                    </div>
                    <div class="grid gap-4 xl:grid-cols-2">
                        <article class="overflow-x-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                            <h3 class="mb-3 font-semibold">Rekap jadwal shift SPV/Manager per outlet</h3>
                            <p class="mb-3 text-xs text-slate-500">Jumlah shift kerja terjadwal bulan ini, tidak termasuk OFF.</p>
                            <table class="w-full min-w-[480px] text-left text-sm">
                                <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Outlet</th><th class="p-2 text-right">Shift SPV/Manager</th><th class="p-2 text-right">Shift staf</th></tr></thead>
                                <tbody>
                                    @forelse ($outletShiftSummary as $outlet)
                                        <tr class="border-b last:border-0"><td class="p-2">{{ $outlet->name }}</td><td class="p-2 text-right font-semibold">{{ number_format($outlet->shift_count) }}</td><td class="p-2 text-right font-semibold">{{ number_format($outlet->staff_shift_count) }}</td></tr>
                                    @empty
                                        <tr><td colspan="3" class="p-3 text-center text-slate-500">Belum ada data outlet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </article>
                        <article class="overflow-x-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                            <h3 class="mb-3 font-semibold">Kinerja pelaporan SPV</h3>
                            <table class="w-full min-w-[440px] text-left text-sm">
                                <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">SPV</th><th class="p-2 text-right">Jadwal</th><th class="p-2 text-right">Aktivitas terisi</th><th class="p-2 text-right">Kelengkapan</th></tr></thead>
                                <tbody>
                                    @forelse ($supervisorPerformance as $supervisor)
                                        <tr class="border-b last:border-0"><td class="p-2">{{ $supervisor->name }}</td><td class="p-2 text-right">{{ $supervisor->scheduled_days }}</td><td class="p-2 text-right">{{ $supervisor->activity_days }}</td><td class="p-2 text-right font-semibold">{{ $supervisor->activity_rate }}%</td></tr>
                                    @empty
                                        <tr><td colspan="4" class="p-3 text-center text-slate-500">Belum ada akun Supervisor.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </article>
                    </div>
                    <article class="overflow-x-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-semibold">Daily activity terbaru · Manager & SPV</h3>
                            <a href="{{ route('hr.operations.index', ['module' => 'spv-schedule']) }}" class="text-sm font-medium text-violet-700 hover:underline">Buka semua jadwal</a>
                        </div>
                        <table class="w-full min-w-[600px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Tanggal</th><th class="p-2">Nama</th><th class="p-2">Aktivitas</th></tr></thead>
                            <tbody>
                                @forelse ($recentActivities as $activity)
                                    <tr class="border-b last:border-0"><td class="whitespace-nowrap p-2">{{ $activity->work_date }}</td><td class="p-2">{{ $activity->person_name }}</td><td class="whitespace-pre-wrap p-2">{{ $activity->daily_activity ?: 'Belum diisi' }}</td></tr>
                                @empty
                                    <tr><td colspan="3" class="p-3 text-center text-slate-500">Belum ada jadwal atau daily activity bulan ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </article>
                </section>
            @endif

            <section class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($menu as $index => $item)
                    <article class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <p class="text-xs font-semibold uppercase tracking-wide text-{{ $accent }}-700">
                            Modul {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}
                        </p>
                        <h3 class="mt-3 break-words font-semibold">{{ $item }}</h3>
                        <a href="{{ route('hr.operations.index', ['module' => $index]) }}"
                            class="mt-2 inline-flex text-sm font-medium text-{{ $accent }}-700 hover:underline">
                            Buka modul
                        </a>
                    </article>
                @endforeach
            </section>
        </main>
    </div>
    @if ($role === 'supervisor')
        <script>
            const attendanceColors = ['#10b981', '#f59e0b', '#f43f5e'];
            new Chart(document.getElementById('attendanceSummaryChart'), {
                type: 'doughnut',
                data: {
                    labels: @json($attendanceSummary['labels']),
                    datasets: [{
                        data: @json($attendanceSummary['values']),
                        backgroundColor: attendanceColors,
                        borderWidth: 0,
                    }],
                },
                options: {
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom' } },
                },
            });
            new Chart(document.getElementById('attendanceTrendChart'), {
                type: 'line',
                data: {
                    labels: @json($attendanceTrend['labels']),
                    datasets: [
                        {
                            label: 'Tepat waktu',
                            data: @json($attendanceTrend['punctual']),
                            borderColor: attendanceColors[0],
                            backgroundColor: attendanceColors[0],
                            tension: 0.3,
                        },
                        {
                            label: 'Telat',
                            data: @json($attendanceTrend['late']),
                            borderColor: attendanceColors[1],
                            backgroundColor: attendanceColors[1],
                            tension: 0.3,
                        },
                        {
                            label: 'Finger tidak lengkap',
                            data: @json($attendanceTrend['incomplete']),
                            borderColor: attendanceColors[2],
                            backgroundColor: attendanceColors[2],
                            tension: 0.3,
                        },
                    ],
                },
                options: {
                    maintainAspectRatio: false,
                    interaction: { intersect: false, mode: 'index' },
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                },
            });
            new Chart(document.getElementById('supervisorReservationChart'), {
                type: 'bar',
                data: {
                    labels: @json($reservationLabels),
                    datasets: [{
                        label: 'Total Reservasi',
                        data: @json($reservationCounts),
                        backgroundColor: 'rgba(59, 130, 246, 0.5)',
                        borderColor: '#3b82f6',
                        borderWidth: 2,
                        borderRadius: 6,
                    }],
                },
                options: {
                    maintainAspectRatio: false,
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                    plugins: { legend: { position: 'top' } },
                },
            });
        </script>
    @elseif ($role === 'manager')
        <script>
            const rupiah = value => new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                maximumFractionDigits: 0,
            }).format(value);
            new Chart(document.getElementById('beanSalesTrendChart'), {
                type: 'bar',
                data: {
                    labels: @json($beanSalesTrend['labels']),
                    datasets: [{
                        label: 'Omzet',
                        data: @json($beanSalesTrend['values']),
                        backgroundColor: '#8b5cf6',
                        borderRadius: 6,
                    }],
                },
                options: {
                    maintainAspectRatio: false,
                    scales: { y: { beginAtZero: true, ticks: { callback: value => rupiah(value) } } },
                    plugins: { tooltip: { callbacks: { label: context => rupiah(context.raw) } } },
                },
            });
            new Chart(document.getElementById('topBeansChart'), {
                type: 'bar',
                data: {
                    labels: @json($topBeans['labels']),
                    datasets: [{
                        label: 'Paket terjual',
                        data: @json($topBeans['quantities']),
                        backgroundColor: '#a78bfa',
                        borderRadius: 6,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    maintainAspectRatio: false,
                    scales: { x: { beginAtZero: true, ticks: { precision: 0 } } },
                    plugins: { legend: { display: false } },
                },
            });
            const managerAttendanceColors = ['#10b981', '#f59e0b', '#f43f5e'];
            new Chart(document.getElementById('managerAttendanceTrendChart'), {
                type: 'line',
                data: {
                    labels: @json($managerAttendanceTrend['labels']),
                    datasets: [
                        { label: 'Tepat waktu', data: @json($managerAttendanceTrend['punctual']), borderColor: managerAttendanceColors[0], tension: 0.3 },
                        { label: 'Telat', data: @json($managerAttendanceTrend['late']), borderColor: managerAttendanceColors[1], tension: 0.3 },
                        { label: 'Finger tidak lengkap', data: @json($managerAttendanceTrend['incomplete']), borderColor: managerAttendanceColors[2], tension: 0.3 },
                    ],
                },
                options: { maintainAspectRatio: false, interaction: { intersect: false, mode: 'index' }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
            });
            new Chart(document.getElementById('supervisorPerformanceChart'), {
                type: 'bar',
                data: {
                    labels: @json($supervisorPerformance->pluck('name')),
                    datasets: [{
                        label: 'Aktivitas terisi (%)',
                        data: @json($supervisorPerformance->pluck('activity_rate')),
                        backgroundColor: '#8b5cf6',
                        borderRadius: 6,
                    }],
                },
                options: { maintainAspectRatio: false, scales: { y: { beginAtZero: true, max: 100, ticks: { callback: value => `${value}%` } } }, plugins: { legend: { display: false } } },
            });
        </script>
    @endif
    @include('operations.partials.notifications')
</body>
</html>
