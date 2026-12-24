<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} | Zocco</title>
    <link rel="icon" type="image/png" href="{{ asset('icon.png') }}">
    @include('layouts.ThemeHead', ['themeEnabled' => true])
    @if ($module === 'payroll')
        @vite('resources/js/payroll-image-export.js')
    @endif
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        [x-cloak] { display: none !important; }
        input, select, textarea { max-width: 100%; }
        .overflow-x-auto { -webkit-overflow-scrolling: touch; }
        .schedule-print-only { display: none; }
        @media print {
            @page { size: A4 portrait; margin: 8mm; }
            body { background: white !important; }
            .no-print { display: none !important; }
            @page schedule-page { size: A4 landscape; margin: 10mm; }
            body.schedule-page { page: schedule-page; }
            body.schedule-page main { padding: 0 !important; }
            body.schedule-page header, body.schedule-page .schedule-screen { display: none !important; }
            body.schedule-page .schedule-print-only { display: block !important; }
            body.schedule-page .schedule-print-only table { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
            body.schedule-page .schedule-print-only th, body.schedule-page .schedule-print-only td { border-bottom: 1px solid #cbd5e1; padding: 6px 7px; text-align: left; }
            body.schedule-page .schedule-print-only thead { display: table-header-group; }
            body.schedule-page .schedule-print-only th { color: white; background: #0f172a !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            body.schedule-page .schedule-print-only tbody tr:nth-child(even) { background: #f1f5f9 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            body.schedule-page .schedule-print-only .schedule-print-summary { display: flex; gap: 12px; margin: 16px 0; }
            body.schedule-page .schedule-print-only .schedule-print-stat { flex: 1; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 10px; }
            body.schedule-page .schedule-print-only .schedule-print-stat strong { display: block; font-size: 15pt; }
            body.schedule-page .schedule-print-only tbody tr { break-inside: avoid; }
            .payslip-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8mm; }
            .payroll-entry > summary { display: none; }
            .payroll-detail-content { border: 0 !important; background: white !important; padding: 0 !important; }
            .payslip { break-inside: avoid; border: 1px solid #111827 !important; }
            .payroll-summary { break-inside: avoid; }
        }
    </style>
</head>
<body data-theme-scope="operations" class="min-h-screen overflow-x-hidden bg-slate-100 text-slate-900 {{ $module === 'schedules' ? 'schedule-page' : '' }}" x-data="{ sidebarOpen: false }">
    @php
        $role = auth()->user()->role;
        $navigation = $navigation ?? config("operations.navigation.{$role}", []);
        $periodMonth = $month ?? now()->month;
        $periodYear = $year ?? now()->year;
        $dashboardRoute = match ($role) {
            'admin' => 'DashboardAdmin',
            'user' => 'dashboard',
            default => $role.'.dashboard',
        };
    @endphp
    <div class="min-h-screen lg:flex lg:h-screen lg:overflow-hidden">
        @if ($role === 'admin')
            @include('layouts.SidebarAdmin')
        @else
            @include('operations.partials.sidebar', ['menu' => $navigation, 'activeModule' => $module])
        @endif

        <main class="min-w-0 flex-1 p-3 sm:p-5 lg:min-h-0 lg:overflow-y-auto lg:p-8">
            <header class="no-print mb-5 flex flex-col gap-4 sm:mb-6 sm:flex-row sm:items-end sm:justify-between">
                <div class="flex min-w-0 items-start gap-3 sm:gap-4">
                    <button type="button" class="mt-1 rounded-lg border border-slate-200 bg-white p-2 lg:hidden"
                        @click="sidebarOpen = true" aria-label="Buka menu">☰</button>
                    <div class="min-w-0">
                        <a class="text-sm text-slate-500 hover:underline" href="{{ route($dashboardRoute) }}">← Dashboard</a>
                        <h1 class="mt-2 break-words text-xl font-bold sm:text-2xl">{{ $title }}</h1>
                        <p class="mt-1 text-sm text-slate-500">Zocco Coffee Roastery · Operasional</p>
                    </div>
                </div>
                @if (in_array($module, ['schedules', 'staff-shifts', 'leave', 'maintenance', 'briefings', 'attendance', 'payroll', 'payroll-bonuses', 'spv-schedule']))
                    <form method="GET" data-auto-submit class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:flex-nowrap">
                        <select name="month" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:flex-none">
                            @foreach ($months as $key => $name)
                                <option value="{{ $key }}" @selected($periodMonth === $key)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <input name="year" type="number" value="{{ $periodYear }}" min="2020" max="2100"
                            class="w-20 min-w-0 rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-24">
                        @if ($module === 'schedules')
                            <input type="hidden" name="week" value="{{ $week ?? 1 }}">
                        @endif
                        @if ($module === 'spv-schedule')
                            <select name="outlet_id" aria-label="Filter outlet" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:flex-none">
                                <option value="">Semua outlet</option>
                                @foreach ($scheduleOutlets as $outlet)
                                    <option value="{{ $outlet->id }}" @selected(request('outlet_id') === $outlet->id)>{{ $outlet->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" formaction="{{ route('hr.operations.spv-schedules.export') }}"
                                class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800">
                                Ekspor jadwal Excel
                            </button>
                        @endif
                        @if ($module === 'payroll')
                            <input type="hidden" name="outlet_id" value="{{ request('outlet_id') }}">
                            <input type="hidden" name="payroll_status" value="{{ request('payroll_status', 'all') }}">
                            <input type="hidden" name="employment_status" value="{{ request('employment_status', 'all') }}">
                            <input type="hidden" name="payroll_search" value="{{ request('payroll_search') }}">
                        @elseif ($module !== 'schedules')
                            <button class="rounded-lg bg-slate-800 px-3 py-2 text-sm text-white">Tampilkan</button>
                        @endif
                    </form>
                @endif
            </header>

            @if (session('email_warning'))
                <div role="alert" class="mb-5 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {{ session('email_warning') }}
                </div>
            @endif

            @if ($module === 'employees')
                @if ($role === 'admin' && $employees->contains(fn ($employee) => $employee->employment_status === 'pending_assignment'))
                    <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        Profil hasil import laporan mesin masih berstatus belum ditentukan. Lengkapi outlet, divisi, status kerja, dan gaji harian sebelum staf dijadwalkan atau payroll dihitung.
                    </div>
                @endif
                @if ($role === 'supervisor')
                    <div class="mb-5 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
                        Anda hanya dapat melihat dan mengelola staf pada outlet yang ditugaskan kepada akun SPV. Penambahan dan pemindahan staf dibatasi ke outlet tersebut.
                    </div>
                    @if ($outlets->isEmpty())
                        <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            Belum ada outlet yang ditugaskan ke akun SPV ini. Minta Admin mengatur outlet SPV sebelum mengelola tim.
                        </div>
                    @endif
                @endif
                @if ($role === 'leader')
                    <div class="mb-5 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
                        Anda hanya dapat mengelola anggota divisi sendiri di {{ $leaderProfile->outlet?->name }} · {{ $leaderProfile->division?->name }}. Jabatan staf baru otomatis Crew; jabatan anggota yang sudah ada tidak dapat diubah dari akun Leader.
                    </div>
                @endif
                <section class="grid min-w-0 gap-4 sm:gap-6 xl:grid-cols-[minmax(18rem,1fr)_minmax(0,2fr)]">
                    <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}" data-employee-account-form data-linked-email="" class="min-w-0 space-y-3 rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        @csrf
                        <h2 class="font-semibold">{{ $role === 'leader' ? 'Tambah anggota divisi' : 'Tambah anggota staf' }}</h2>
                        <input name="full_name" required placeholder="Nama lengkap" class="w-full rounded-lg border p-2.5">
                        <input name="employee_number" placeholder="Nomor karyawan" class="w-full rounded-lg border p-2.5">
                        <input name="fingerprint_id" placeholder="ID mesin fingerprint" class="w-full rounded-lg border p-2.5">
                        @if ($role === 'leader')
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">
                                <p><span class="font-medium">Outlet:</span> {{ $leaderProfile->outlet?->name }}</p>
                                <p><span class="font-medium">Divisi:</span> {{ $leaderProfile->division?->name }}</p>
                                <p><span class="font-medium">Jabatan:</span> Crew (ditetapkan otomatis)</p>
                            </div>
                        @else
                        @if (in_array($role, ['admin', 'supervisor', 'manager'], true))
                            <select name="outlet_id" required class="w-full rounded-lg border p-2.5">
                                <option value="">Pilih outlet</option>
                                @foreach ($outlets as $outlet)<option value="{{ $outlet->id }}">{{ $outlet->name }}</option>@endforeach
                            </select>
                            <select name="division_id" required class="w-full rounded-lg border p-2.5">
                                <option value="">Pilih divisi</option>
                                @foreach ($divisions as $division)<option value="{{ $division->id }}">{{ $division->name }}</option>@endforeach
                            </select>
                        @endif
                        @endif
                        @if ($role === 'admin')
                            <select name="user_id" class="w-full rounded-lg border p-2.5">
                                <option value="">Tautkan akun staf (opsional)</option>
                                @foreach ($available_users as $availableUser)<option value="{{ $availableUser->id }}" data-account-email="{{ $availableUser->email }}">{{ $availableUser->name }} · {{ $availableUser->email }}</option>@endforeach
                            </select>
                        @endif
                        @if ($role !== 'leader')
                        <select name="position" data-employee-position class="w-full rounded-lg border p-2.5">
                            <option value="">{{ $role === 'supervisor' ? 'Pilih jabatan (wajib)' : 'Pilih jabatan (opsional)' }}</option>
                            <option value="leader">Leader</option>
                            @if ($role !== 'supervisor')
                                <option value="spv">SPV</option>
                                <option value="manager">Manager</option>
                                <option value="purchasing">Purchasing</option>
                            @endif
                            <option value="crew">Crew</option>
                            @if ($role !== 'supervisor')<option value="roastery">Roastery</option>@endif
                        </select>
                        @endif
                        <div data-leader-account-fields hidden class="space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3">
                            <p class="text-sm font-medium text-amber-900">Akun login Leader</p>
                            <input name="account_email" type="email" data-account-email placeholder="Email akun Leader" class="w-full rounded-lg border p-2.5">
                            <input name="account_password" type="password" data-account-password minlength="8" placeholder="Password (minimal 8 karakter)" autocomplete="new-password" class="w-full rounded-lg border p-2.5">
                            <p class="text-xs text-amber-900">Akun dibuat otomatis saat staf disimpan. Jika menautkan akun yang sudah ada, password tidak perlu diisi. Akun login otomatis dinonaktifkan saat status menjadi resign.</p>
                        </div>
                        <select name="employment_status" required class="w-full rounded-lg border p-2.5">
                            <option value="training">Training</option><option value="contract">Kontrak</option><option value="resigned">Resign</option>
                        </select>
                        <input name="hired_at" type="date" class="w-full rounded-lg border p-2.5">
                        <label class="block text-sm font-medium text-slate-700">
                            Gaji pokok harian (Rp)
                            <input name="daily_base_salary" required type="number" min="0" placeholder="Contoh: 60000" class="mt-1 w-full rounded-lg border p-2.5">
                            <span class="mt-1 block text-xs font-normal text-slate-500">Isi nominal per hari kerja, bukan gaji bulanan. Disimpan di profil dan dipakai otomatis untuk payroll berikutnya.</span>
                        </label>
                        <input name="bank_name" placeholder="Nama bank" class="w-full rounded-lg border p-2.5">
                        <input name="bank_account_number" placeholder="Nomor rekening" class="w-full rounded-lg border p-2.5">
                        <input name="bank_account_holder" placeholder="Nama pemilik rekening" class="w-full rounded-lg border p-2.5">
                        <button class="w-full rounded-lg bg-amber-500 px-4 py-2.5 font-semibold">Simpan staf</button>
                    </form>
                    <div class="min-w-0 overflow-x-auto rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="font-semibold">Daftar tim & anggota divisi</h2>
                            <p class="text-xs text-slate-500">Menampilkan {{ $employeeCount }} dari {{ $employeeTotalCount }} staf</p>
                        </div>
                        <form method="GET" action="{{ route('hr.operations.index', ['module' => 'employees']) }}" data-employee-filters class="mb-4 grid min-w-0 grid-cols-1 gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-2 xl:grid-cols-6">
                            <input type="search" name="employee_search" value="{{ $employeeFilters['search'] }}" placeholder="Cari nama / no. staf / fingerprint" class="min-w-0 rounded-lg border p-2 text-sm sm:col-span-2 xl:col-span-2">
                            @if ($role !== 'leader')
                            <select name="employee_filter_outlet" class="min-w-0 rounded-lg border p-2 text-sm">
                                <option value="">Semua outlet</option>
                                @foreach ($outlets as $outlet)
                                    <option value="{{ $outlet->id }}" @selected($employeeFilters['outlet_id'] === $outlet->id)>{{ $outlet->name }}</option>
                                @endforeach
                            </select>
                            <select name="employee_filter_division" class="min-w-0 rounded-lg border p-2 text-sm">
                                <option value="">Semua divisi</option>
                                @foreach ($divisions as $division)
                                    <option value="{{ $division->id }}" @selected($employeeFilters['division_id'] === $division->id)>{{ $division->name }}</option>
                                @endforeach
                            </select>
                            @endif
                            @if ($role !== 'leader')
                            <select name="employee_filter_position" class="min-w-0 rounded-lg border p-2 text-sm">
                                <option value="">Semua jabatan</option>
                                @foreach ($employeePositions as $position)
                                    <option value="{{ $position }}" @selected($employeeFilters['position'] === $position)>{{ ucfirst($position) }}</option>
                                @endforeach
                            </select>
                            @endif
                            <select name="employee_filter_status" class="min-w-0 rounded-lg border p-2 text-sm">
                                <option value="">Semua status</option>
                                <option value="pending_assignment" @selected($employeeFilters['status'] === 'pending_assignment')>Belum ditentukan</option>
                                <option value="training" @selected($employeeFilters['status'] === 'training')>Training</option>
                                <option value="contract" @selected($employeeFilters['status'] === 'contract')>Kontrak</option>
                                <option value="resigned" @selected($employeeFilters['status'] === 'resigned')>Resign</option>
                            </select>
                            <div class="flex items-center gap-2 sm:col-span-2 xl:col-span-6">
                                <span class="text-xs text-slate-500">Filter diperbarui otomatis</span>
                                <a href="{{ route('hr.operations.index', ['module' => 'employees']) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Reset</a>
                            </div>
                        </form>
                        <table class="w-full min-w-[900px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Nama</th><th class="p-2">Outlet</th><th class="p-2">Divisi</th><th class="p-2">Jabatan</th><th class="p-2">Status</th><th class="p-2">ID Finger</th><th class="p-2">Edit</th></tr></thead>
                            <tbody>@forelse ($employees as $employee)
                                <tr class="border-b">
                                    <td class="p-2 font-medium">{{ $employee->full_name }}</td>
                                    <td class="p-2">{{ $employee->outlet?->name ?? 'Belum ditentukan' }}</td>
                                    <td class="p-2">{{ $employee->division?->name ?? 'Belum ditentukan' }}</td>
                                    <td class="p-2">{{ $employee->position ? ($employee->position === 'spv' ? 'SPV' : ucfirst($employee->position)) : '—' }}</td>
                                    <td class="p-2">{{ $employee->employment_status === 'pending_assignment' ? 'BELUM DITENTUKAN' : strtoupper($employee->employment_status) }}</td>
                                    <td class="p-2">{{ $employee->fingerprint_id ?: '—' }}</td>
                                    <td class="p-2">
                                        <details>
                                            <summary class="cursor-pointer text-amber-700">Ubah</summary>
                                            <form method="POST" action="{{ route('hr.operations.action', ['module' => 'employees', 'id' => $employee->id]) }}" data-employee-account-form data-linked-email="{{ $employee->user?->email }}" class="mt-2 grid min-w-64 gap-2">
                                                @csrf
                                                <input type="hidden" name="action" value="update">
                                                <input name="full_name" value="{{ $employee->full_name }}" required class="rounded border p-1">
                                                <input name="employee_number" value="{{ $employee->employee_number }}" placeholder="No. karyawan" class="rounded border p-1">
                                                <input name="fingerprint_id" value="{{ $employee->fingerprint_id }}" placeholder="ID fingerprint" class="rounded border p-1">
                                                @if ($role === 'leader')
                                                    <p class="rounded border border-slate-200 bg-slate-50 p-2 text-xs text-slate-600">Jabatan tidak dapat diubah oleh Leader · {{ $employee->position ? ucfirst($employee->position) : 'Belum ditentukan' }}</p>
                                                @else
                                                <select name="position" data-employee-position class="rounded border p-1">
                                                    <option value="">{{ $role === 'supervisor' ? 'Pilih jabatan (wajib)' : 'Pilih jabatan (opsional)' }}</option>
                                                    @if ($employee->position && ! in_array($employee->position, \App\Models\Employee::POSITION_OPTIONS, true))
                                                        <option value="{{ $employee->position }}" selected>{{ $employee->position }} (data lama)</option>
                                                    @endif
                                                    <option value="leader" @selected($employee->position === 'leader')>Leader</option>
                                                    @if ($role !== 'supervisor')
                                                        <option value="spv" @selected($employee->position === 'spv')>SPV</option>
                                                        <option value="manager" @selected($employee->position === 'manager')>Manager</option>
                                                        <option value="purchasing" @selected($employee->position === 'purchasing')>Purchasing</option>
                                                    @endif
                                                    <option value="crew" @selected($employee->position === 'crew')>Crew</option>
                                                    @if ($role !== 'supervisor')<option value="roastery" @selected($employee->position === 'roastery')>Roastery</option>@endif
                                                </select>
                                                @endif
                                                @if (in_array($role, ['admin', 'supervisor', 'manager'], true))
                                                    <select name="outlet_id" class="rounded border p-1">
                                                        <option value="">Pilih outlet</option>
                                                        @foreach ($outlets as $outlet)<option value="{{ $outlet->id }}" @selected($employee->outlet_id === $outlet->id)>{{ $outlet->name }}</option>@endforeach
                                                    </select>
                                                    <select name="division_id" class="rounded border p-1">
                                                        <option value="">Pilih divisi</option>
                                                        @foreach ($divisions as $division)<option value="{{ $division->id }}" @selected($employee->division_id === $division->id)>{{ $division->name }}</option>@endforeach
                                                    </select>
                                                @endif
                                                @if ($role === 'admin')
                                                    <select name="user_id" class="rounded border p-1">
                                                        <option value="">Tanpa akun login</option>
                                                        @if ($employee->user)<option value="{{ $employee->user->id }}" data-account-email="{{ $employee->user->email }}" selected>{{ $employee->user->name }} · {{ $employee->user->email }}</option>@endif
                                                        @foreach ($available_users as $availableUser)<option value="{{ $availableUser->id }}" data-account-email="{{ $availableUser->email }}">{{ $availableUser->name }} · {{ $availableUser->email }}</option>@endforeach
                                                    </select>
                                                @endif
                                                @if ($employee->user)
                                                    <p class="text-xs {{ $employee->user->is_active ? 'text-emerald-700' : 'text-red-700' }}">
                                                        {{ $employee->user->is_active ? 'Akun login aktif.' : 'Akun login dinonaktifkan karena status resign.' }}
                                                    </p>
                                                @endif
                                                <div data-leader-account-fields hidden class="space-y-2 rounded border border-amber-200 bg-amber-50 p-2">
                                                    <p class="text-xs font-medium text-amber-900">Akun login Leader</p>
                                                    <input name="account_email" type="email" data-account-email placeholder="Email akun Leader" class="w-full rounded border p-1">
                                                    <input name="account_password" type="password" data-account-password minlength="8" placeholder="Password baru (opsional untuk akun yang ada)" autocomplete="new-password" class="w-full rounded border p-1">
                                                    <p class="text-xs text-amber-900">Jika belum ada akun, email dan password wajib untuk membuatnya otomatis. Akun login otomatis dinonaktifkan saat status menjadi resign.</p>
                                                </div>
                                                <select name="employment_status" class="rounded border p-1">
                                                    @foreach (($role === 'supervisor' ? ['training','contract','resigned'] : ['pending_assignment','training','contract','resigned']) as $status)
                                                        <option value="{{ $status }}" @selected($employee->employment_status === $status)>{{ $status === 'pending_assignment' ? 'Belum ditentukan' : strtoupper($status) }}</option>
                                                    @endforeach
                                                </select>
                                                <label class="text-xs font-medium text-slate-600">Gaji pokok harian (Rp)
                                                    <input name="daily_base_salary" type="number" min="0" value="{{ $employee->daily_base_salary }}" class="mt-1 w-full rounded border p-1">
                                                </label>
                                                <input name="bank_name" value="{{ $employee->bank_name }}" placeholder="Bank" class="rounded border p-1">
                                                <input name="bank_account_number" value="{{ $employee->bank_account_number }}" placeholder="No. rekening" class="rounded border p-1">
                                                <input name="bank_account_holder" value="{{ $employee->bank_account_holder }}" placeholder="Nama pemilik rekening" class="rounded border p-1">
                                                <button class="rounded bg-slate-800 px-2 py-1 text-white">Simpan perubahan</button>
                                            </form>
                                            @if ($role === 'admin')
                                                <form method="POST" action="{{ route('hr.operations.action', ['module' => 'employees', 'id' => $employee->id]) }}" class="mt-2"
                                                    data-swal-confirm="Hapus data {{ $employee->full_name }}? Riwayat yang sudah tercatat harus dipertahankan dengan status resign.">
                                                    @csrf
                                                    <input type="hidden" name="action" value="delete">
                                                    <button class="rounded bg-red-700 px-2 py-1 text-white">Hapus staf</button>
                                                </form>
                                            @endif
                                        </details>
                                    </td>
                                </tr>
                            @empty<tr><td colspan="7" class="p-4 text-center text-slate-500">Tidak ada staf yang cocok dengan filter.</td></tr>@endforelse</tbody>
                        </table>
                    </div>
                </section>
            @elseif ($module === 'staff-shifts')
                <section class="space-y-5">
                    <form method="GET" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-2xl bg-white p-4 shadow-sm">
                        <input type="hidden" name="month" value="{{ $periodMonth }}">
                        <input type="hidden" name="year" value="{{ $periodYear }}">
                        <label class="min-w-0 text-sm font-medium text-slate-600">Outlet
                            <select name="outlet_id" @change="$el.form.requestSubmit()" class="mt-1 block min-w-56 rounded-lg border border-slate-300 bg-white p-2.5 text-sm">
                                <option value="">Semua outlet</option>
                                @foreach ($staffShiftOutlets as $outlet)
                                    <option value="{{ $outlet->id }}" @selected(request('outlet_id') === $outlet->id)>{{ $outlet->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <p class="text-xs text-slate-500">Rekap hanya-baca seluruh outlet untuk {{ $months[$periodMonth] }} {{ $periodYear }}.</p>
                    </form>
                    <div class="overflow-x-auto rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        <h2 class="mb-3 font-semibold">Ringkasan shift per outlet</h2>
                        <table class="w-full min-w-[480px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Outlet</th><th class="p-2 text-right">Staf terjadwal</th><th class="p-2 text-right">Total jadwal</th></tr></thead>
                            <tbody>
                                @forelse ($staffShiftSummary as $summary)
                                    <tr class="border-b last:border-0"><td class="p-2">{{ $summary->name }}</td><td class="p-2 text-right">{{ number_format($summary->scheduled_employees) }}</td><td class="p-2 text-right font-semibold">{{ number_format($summary->scheduled_shifts) }}</td></tr>
                                @empty
                                    <tr><td colspan="3" class="p-4 text-center text-slate-500">Belum ada data outlet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="overflow-x-auto rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="font-semibold">Detail jadwal shift staf</h2>
                            <p class="text-xs text-slate-500">{{ $staffShiftRows->total() }} jadwal · 100 per halaman</p>
                        </div>
                        <table class="w-full min-w-[900px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Tanggal</th><th class="p-2">Staf</th><th class="p-2">Outlet</th><th class="p-2">Divisi</th><th class="p-2">Shift</th><th class="p-2">Kasir</th><th class="p-2">Piket</th><th class="p-2">Catatan</th></tr></thead>
                            <tbody>
                                @forelse ($staffShiftRows as $schedule)
                                    <tr class="border-b align-top"><td class="whitespace-nowrap p-2">{{ $schedule->work_date }}</td><td class="p-2">{{ $schedule->full_name }}</td><td class="p-2">{{ $schedule->outlet_name }}</td><td class="p-2">{{ $schedule->division_name ?: '—' }}</td><td class="p-2">{{ $schedule->shift_code }}</td><td class="p-2">{{ $schedule->cashier_count ?: '—' }}</td><td class="p-2">{{ $schedule->warehouse_duty ? 'Ya' : 'Tidak' }}</td><td class="whitespace-pre-wrap p-2">{{ $schedule->notes ?: '—' }}</td></tr>
                                @empty
                                    <tr><td colspan="8" class="p-4 text-center text-slate-500">Tidak ada jadwal staf pada periode dan filter ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        <div class="mt-4">{{ $staffShiftRows->links() }}</div>
                    </div>
                </section>
            @elseif ($module === 'schedules')
                @php
                    $scheduleOptions = [
                        '1' => 'Shift 1',
                        '1|1' => 'Shift 1K',
                        '2' => 'Shift 2',
                        '2|2' => 'Shift 2K',
                        'MIDDLE' => 'MIDDLE',
                        'OFF' => 'OFF',
                        'IZIN' => 'IZIN',
                        'CUTI' => 'CUTI',
                    ];
                    $scheduleWeekStart = \Carbon\Carbon::create($periodYear, $periodMonth, 1)
                        ->startOfWeek(\Carbon\Carbon::MONDAY)
                        ->addWeeks(($week ?? 1) - 1);
                @endphp
                <section class="schedule-screen space-y-5">
                    <form method="GET" data-auto-submit class="no-print flex flex-wrap items-center gap-2 rounded-xl bg-white p-3 sm:w-fit sm:flex-nowrap sm:p-4">
                        <input type="hidden" name="month" value="{{ $periodMonth }}"><input type="hidden" name="year" value="{{ $periodYear }}">
                        <label class="text-sm">Minggu ke</label>
                        <select name="week" class="rounded-lg border p-2">@for ($w = 1; $w <= $weekCount; $w++)<option value="{{ $w }}" @selected(($week ?? 1) === $w)>{{ $w }}</option>@endfor</select>
                    </form>
                    <div class="no-print flex flex-wrap gap-2">
                        <a href="{{ route('hr.operations.schedules.export', ['month' => $periodMonth, 'year' => $periodYear]) }}"
                            class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Ekspor Excel</a>
                        <button type="button" onclick="window.print()" class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white">Cetak / Simpan PDF</button>
                    </div>
                    <div class="overflow-x-auto rounded-2xl bg-white p-3 shadow-sm sm:p-4">
                        <p class="mb-3 text-sm font-medium text-slate-700">
                            Jadwal {{ $scheduleWeekStart->format('d/m/Y') }} – {{ $scheduleWeekStart->copy()->addDays(6)->format('d/m/Y') }}
                        </p>
                        <table class="w-full min-w-[1000px] border-collapse text-center text-xs">
                            <thead>
                                <tr class="bg-slate-900 text-white">
                                    <th class="p-3 text-left">NAMA / DIVISI</th>
                                    @for ($day = 1; $day <= 7; $day++)
                                        @php $columnDate = $scheduleWeekStart->copy()->addDays($day - 1); @endphp
                                        <th class="px-2 py-2.5">
                                            <span class="block">{{ ['SEN','SEL','RAB','KAM','JUM','SAB','MIN'][$day-1] }}</span>
                                            <span class="mt-1 block text-[11px] font-normal {{ $columnDate->month === $periodMonth ? 'text-slate-300' : 'text-slate-500' }}">{{ $columnDate->format('d/m') }}</span>
                                        </th>
                                    @endfor
                                </tr>
                            </thead>
                            <tbody>@foreach ($employees->groupBy(fn ($employee) => $employee->division?->name ?? 'Divisi belum ditentukan') as $divisionName => $team)
                                <tr class="bg-slate-100"><th colspan="8" class="p-2 text-left uppercase">{{ $divisionName }}</th></tr>
                                @foreach ($team as $employee)<tr class="border-b"><th class="p-3 text-left">{{ $employee->full_name }}</th>
                                    @for ($day = 1; $day <= 7; $day++)
                                        @php
                                            $date = $scheduleWeekStart->copy()->addDays($day - 1);
                                            $record = $schedules->first(fn ($schedule) => (string) $schedule->employee_id === (string) $employee->id && substr((string) $schedule->work_date, 0, 10) === $date->toDateString());
                                            $class = in_array($record?->shift_code, ['OFF', 'IZIN', 'CUTI']) ? 'bg-red-100 text-red-800' : '';
                                            $approvalLabel = match ($record?->approval_status) {
                                                'draft' => 'Draft · belum diajukan',
                                                'pending' => 'Menunggu SPV',
                                                'rejected' => 'Ditolak · perbaiki',
                                                default => null,
                                            };
                                        @endphp
                                        <td class="p-1 {{ $class }}">
                                            @if ($date->month === $periodMonth)
                                                <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="space-y-1">
                                                    @csrf
                                                    <input type="hidden" name="employee_id" value="{{ $employee->id }}">
                                                    <input type="hidden" name="work_date" value="{{ $date->toDateString() }}">
                                                    @php
                                                        $selectedScheduleOption = $record?->shift_code
                                                            ? $record->shift_code.((int) $record->cashier_count > 0 ? '|'.$record->cashier_count : '')
                                                            : '';
                                                    @endphp
                                                    <select name="schedule_option" onchange="this.form.submit()" aria-label="Jadwal dan kasir {{ $employee->full_name }} {{ $date->toDateString() }}"
                                                        @disabled($record?->approval_status === 'pending')
                                                        class="w-full rounded border-0 bg-transparent p-1 text-center text-xs focus:ring-amber-500 disabled:cursor-not-allowed disabled:opacity-70">
                                                        <option value="">—</option>
                                                        @foreach ($scheduleOptions as $value => $label)
                                                            <option value="{{ $value }}" @selected($selectedScheduleOption === (string) $value)>{{ $date->format('d') }} · {{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                    <input type="hidden" name="warehouse_duty" value="0">
                                                    <label class="flex items-center justify-center gap-1 text-[10px]">
                                                        <input type="checkbox" name="warehouse_duty" value="1" @checked($record?->warehouse_duty) @disabled($record?->approval_status === 'pending') onchange="this.form.submit()">
                                                        Piket
                                                    </label>
                                                    @if ($approvalLabel)
                                                        <span class="block text-[9px] font-semibold {{ $record->approval_status === 'rejected' ? 'text-red-700' : 'text-amber-700' }}">{{ $approvalLabel }}</span>
                                                    @endif
                                                    @if ($record?->approval_status === 'rejected' && $record?->submission_decision_note)
                                                        <span class="block max-w-32 whitespace-normal text-[9px] font-medium text-red-700" title="{{ $record->submission_decision_note }}">Alasan: {{ $record->submission_decision_note }}</span>
                                                    @endif
                                                    @if ($record?->overtime_shift_code)
                                                        <span class="block text-[10px] font-semibold text-amber-700">
                                                            Shift tambahan {{ $record->overtime_shift_code }}{{ $record->overtime_replacement_name ? ' · menggantikan '.$record->overtime_replacement_name : '' }}
                                                        </span>
                                                    @endif
                                                </form>
                                            @else
                                                <span class="text-slate-300">—</span>
                                            @endif
                                        </td>
                                    @endfor
                                </tr>@endforeach
                            @endforeach</tbody>
                        </table>
                    </div>
                    <p class="text-xs text-slate-500">Atur shift langsung dari sel pada matriks. Pilihan 1K / 2K mencakup jumlah kasir; piket ditandai terpisah. Staf berstatus resign tidak ditampilkan.</p>
                    @if ($role === 'leader')
                        <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="no-print flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-200 bg-sky-50 p-4">
                            @csrf
                            <input type="hidden" name="schedule_action" value="submit-week">
                            <input type="hidden" name="week_start" value="{{ $scheduleWeekStart->toDateString() }}">
                            <input type="hidden" name="week_end" value="{{ $scheduleWeekStart->copy()->addDays(6)->toDateString() }}">
                            <p class="max-w-3xl text-sm leading-5 text-sky-950">
                                Ajukan jadwal draft/ditolak untuk minggu {{ $scheduleWeekStart->format('d/m/Y') }}–{{ $scheduleWeekStart->copy()->addDays(6)->format('d/m/Y') }}. Jadwal masuk ke data bulanan yang sama; minggu berikutnya akan memperbarui pengajuan bulan itu, bukan membuat pengajuan baru.
                            </p>
                            <button class="rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-sky-800">Ajukan minggu ini ke SPV</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="no-print grid min-w-0 gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-4">
                        @csrf
                        <label class="block text-sm font-medium">Staf yang bertugas sebagai pengganti
                            <select name="employee_id" required class="mt-1 w-full rounded-lg border p-2.5 font-normal"><option value="">Pilih staf pengganti</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->full_name }}</option>@endforeach</select>
                        </label>
                        <label class="block text-sm font-medium">Tanggal penugasan
                            <input type="date" name="work_date" required class="mt-1 w-full rounded-lg border p-2.5 font-normal">
                        </label>
                        <label class="block text-sm font-medium">Shift yang dikerjakan pengganti
                            <select name="overtime_shift_code" class="mt-1 w-full rounded-lg border p-2.5 font-normal">
                                <option value="">Pilih shift tambahan</option>
                                <option value="1">Shift 1 · 06.30–14.30</option>
                                <option value="2">Shift 2 · 14.00–22.00</option>
                                <option value="MIDDLE">Middle · 10.00–18.00</option>
                            </select>
                        </label>
                        <label class="block text-sm font-medium">Staf yang jadwalnya digantikan
                            <select name="overtime_replacement_employee_id" class="mt-1 w-full rounded-lg border p-2.5 font-normal"><option value="">Pilih staf yang digantikan</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->full_name }}</option>@endforeach</select>
                        </label>
                        <button class="rounded-lg bg-amber-600 px-4 py-2.5 font-semibold text-white sm:col-span-2 xl:col-span-4">Simpan lembur pershift</button>
                    </form>
                    <p class="rounded-lg bg-amber-50 p-3 text-xs leading-5 text-amber-950">Pengganti adalah staf yang masuk untuk menggantikan staf lain. Pilih shift milik staf pengganti dan nama staf yang jadwalnya ditutup. Jadi, “Shift tambahan 2” berarti pengganti bekerja pada Shift 2, bukan dua orang atau 2K. Perhitungan lembur memakai gaji harian staf yang digantikan. Jika penugasan tidak diisi, sistem hanya menebak pengganti saat ada tepat satu rekan satu divisi dengan jadwal shift tersebut tanpa log presensi.</p>
                    <p class="text-xs text-slate-500">Jadwal OFF dibatasi 4 hari per bulan. Cuti kontrak maksimal 6 hari per periode kontrak, diajukan minimal 1 bulan sebelumnya, dan wajib memiliki pengganti. Persetujuan cuti kontrak akan mengisi jadwal CUTI dan tidak dihitung sebagai hari kerja. 1 = 06.30–14.30, 2 = 14.00–22.00 (Mad Baker 13.00–21.00), Middle = 10.00–18.00.</p>
                </section>
                <section class="schedule-print-only">
                    <div class="flex items-end justify-between border-b-2 border-slate-800 pb-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">Zocco Coffee Roastery · Operasional</p>
                            <h1 class="mt-1 text-2xl font-bold">Jadwal Shift</h1>
                        </div>
                        <div class="text-right">
                            <p class="text-xs text-slate-500">Periode</p>
                            <p class="text-lg font-semibold">{{ $months[$periodMonth] }} {{ $periodYear }}</p>
                        </div>
                    </div>
                    <div class="schedule-print-summary">
                        <div class="schedule-print-stat"><span class="text-xs text-slate-500">Total jadwal</span><strong>{{ $schedules->count() }}</strong></div>
                        <div class="schedule-print-stat"><span class="text-xs text-slate-500">Shift kerja</span><strong>{{ $schedules->whereNotIn('shift_code', ['OFF', 'IZIN', 'CUTI'])->count() }}</strong></div>
                        <div class="schedule-print-stat"><span class="text-xs text-slate-500">OFF / izin / cuti</span><strong>{{ $schedules->whereIn('shift_code', ['OFF', 'IZIN', 'CUTI'])->count() }}</strong></div>
                        <div class="schedule-print-stat"><span class="text-xs text-slate-500">Piket</span><strong>{{ $schedules->where('warehouse_duty', true)->count() }}</strong></div>
                    </div>
                    <table>
                        <thead>
                            <tr><th>Nama staf</th><th>Outlet</th><th>Divisi</th><th>Tanggal</th><th>Hari</th><th>Jadwal</th><th>Kasir</th><th>Piket</th><th>Catatan</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($schedules as $schedule)
                                @php
                                    $scheduleDate = \Carbon\Carbon::parse($schedule->work_date);
                                    $scheduleShiftLabel = match ([$schedule->shift_code, (int) $schedule->cashier_count]) {
                                        ['1', 1] => 'Shift 1K',
                                        ['2', 2] => 'Shift 2K',
                                        default => $schedule->shift_code,
                                    };
                                @endphp
                                <tr>
                                    <td class="font-semibold">{{ $employees->firstWhere('id', $schedule->employee_id)?->full_name }}</td>
                                    <td>{{ $employees->firstWhere('id', $schedule->employee_id)?->outlet?->name }}</td>
                                    <td>{{ $employees->firstWhere('id', $schedule->employee_id)?->division?->name }}</td>
                                    <td>{{ $scheduleDate->format('Y-m-d') }}</td>
                                    <td>{{ $scheduleDate->locale('id')->isoFormat('dddd') }}</td>
                                    <td>{{ $scheduleShiftLabel }}</td>
                                    <td class="text-center">{{ $schedule->cashier_count ? $schedule->cashier_count.'K' : '—' }}</td>
                                    <td class="text-center">{{ $schedule->warehouse_duty ? 'Ya' : '—' }}</td>
                                    <td>{{ $schedule->notes ?: '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="py-8 text-center text-slate-500">Belum ada jadwal pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <p class="mt-3 text-xs text-slate-500">Dokumen operasional · Dicetak {{ now()->format('d/m/Y H:i') }}</p>
                </section>
            @elseif ($module === 'leave')
                <section class="space-y-4 sm:space-y-6">
                    @if (auth()->user()->employee)
                        @php
                            $showAttendanceExceptionForm = old('request_type') === 'attendance_exception'
                                || $errors->hasAny(['employee_id', 'work_date', 'exception_type', 'exception_type_detail', 'evidence']);
                        @endphp
                        <div data-leave-form-switcher data-active-form="{{ $showAttendanceExceptionForm ? 'exception' : 'leave' }}" class="mx-auto w-full max-w-3xl rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                            <div class="relative mx-auto mb-6 grid max-w-xl grid-cols-2 rounded-xl bg-slate-200/70 p-1.5" role="group" aria-label="Pilih jenis pengajuan">
                                <span data-leave-form-indicator class="pointer-events-none absolute inset-y-1.5 left-1.5 w-[calc(50%-0.375rem)] rounded-lg bg-white shadow-sm ring-1 ring-slate-200/80 transition-transform duration-200 {{ $showAttendanceExceptionForm ? 'translate-x-full' : '' }}"></span>
                                <button type="button" data-leave-form-tab="leave" aria-pressed="{{ $showAttendanceExceptionForm ? 'false' : 'true' }}" class="relative z-10 min-h-16 rounded-lg px-3 py-2 text-center transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-500 {{ $showAttendanceExceptionForm ? 'text-slate-500' : 'text-slate-900' }}">
                                    <span class="block text-sm font-semibold">Izin / Libur</span>
                                    <span class="mt-0.5 block text-xs font-normal opacity-75">Ajukan hari libur atau cuti</span>
                                </button>
                                <button type="button" data-leave-form-tab="exception" aria-pressed="{{ $showAttendanceExceptionForm ? 'true' : 'false' }}" class="relative z-10 min-h-16 rounded-lg px-3 py-2 text-center transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-500 {{ $showAttendanceExceptionForm ? 'text-slate-900' : 'text-slate-500' }}">
                                    <span class="block text-sm font-semibold">Pengecualian shift</span>
                                    <span class="mt-0.5 block text-xs font-normal opacity-75">Izin kuliah atau kondisi khusus</span>
                                </button>
                            </div>
                            <div data-leave-form-panel="leave" @if ($showAttendanceExceptionForm) hidden @endif>
                                <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="space-y-4">
                                    @csrf
                                    <div>
                                        <h2 class="text-base font-semibold text-slate-900">Ajukan izin / libur</h2>
                                        <p class="mt-1 text-sm text-slate-500">Isi tanggal dan alasan pengajuan Anda.</p>
                                    </div>
                                    <label class="block text-sm font-medium text-slate-700">Jenis pengajuan
                                        <select name="request_type" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white p-2.5 font-normal"><option value="off">Izin / OFF H-2</option><option value="contract_leave">Cuti kontrak H-1 bulan</option></select>
                                    </label>
                                    <label class="block text-sm font-medium text-slate-700">Tanggal izin / libur
                                        <input name="requested_date" type="date" required class="mt-1.5 w-full rounded-lg border border-slate-300 p-2.5 font-normal">
                                    </label>
                                    <label class="block text-sm font-medium text-slate-700">Staf pengganti <span class="font-normal text-slate-500">(jika ada)</span>
                                        <select name="replacement_employee_id" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white p-2.5 font-normal"><option value="">Pilih staf pengganti</option>@foreach ($replacementEmployees as $employee)<option value="{{ $employee->id }}">{{ $employee->full_name }}</option>@endforeach</select>
                                    </label>
                                    <label class="block text-sm font-medium text-slate-700">Alasan
                                        <textarea name="reason" required rows="3" placeholder="Jelaskan alasan pengajuan" class="mt-1.5 w-full rounded-lg border border-slate-300 p-2.5 font-normal placeholder:text-slate-400"></textarea>
                                    </label>
                                    <button class="w-full rounded-lg bg-amber-500 px-4 py-2.5 font-semibold text-slate-950 transition hover:bg-amber-600">Kirim pengajuan</button>
                                    <p class="rounded-lg bg-amber-50 p-3 text-xs leading-5 text-amber-900">Pengajuan izin / OFF minimal H-2 dan hanya pada weekday. Pengajuan cuti kontrak minimal H-1 bulan; cantumkan pengganti sesuai SOP cuti.</p>
                                </form>
                            </div>
                            <div data-leave-form-panel="exception" @if (! $showAttendanceExceptionForm) hidden @endif>
                                <form method="POST" enctype="multipart/form-data" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="space-y-4">
                                    @csrf
                                    <input type="hidden" name="request_type" value="attendance_exception">
                                    <div>
                                        <h2 class="text-base font-semibold text-slate-900">Pengecualian sebelum shift</h2>
                                        <p class="mt-1 text-sm text-slate-500">Untuk izin kuliah atau kondisi musibah.</p>
                                    </div>
                                    @if ($role === 'leader')
                                        <label class="block text-sm font-medium text-slate-700">Nama karyawan
                                            <select name="employee_id" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white p-2.5 font-normal">
                                                <option value="">Pilih karyawan</option>
                                                @foreach ($attendanceExceptionEmployees as $exceptionEmployee)
                                                    <option value="{{ $exceptionEmployee->id }}" @selected(old('employee_id') === $exceptionEmployee->id)>{{ $exceptionEmployee->full_name }}</option>
                                                @endforeach
                                            </select>
                                            @error('employee_id')<span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>@enderror
                                        </label>
                                    @endif
                                    <label class="block text-sm font-medium text-slate-700">Tanggal shift
                                        <input name="work_date" type="date" required value="{{ old('work_date') }}" class="mt-1.5 w-full rounded-lg border border-slate-300 p-2.5 font-normal">
                                        @error('work_date')<span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>@enderror
                                    </label>
                                    <label class="block text-sm font-medium text-slate-700">Jenis pengecualian
                                        <select name="exception_type" data-attendance-exception-type class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white p-2.5 font-normal">
                                            <option value="college" @selected(old('exception_type', 'college') === 'college')>Izin kuliah</option>
                                            <option value="disaster" @selected(old('exception_type') === 'disaster')>Musibah</option>
                                            <option value="other" @selected(old('exception_type') === 'other')>Lainnya</option>
                                        </select>
                                    </label>
                                    <label data-attendance-exception-detail class="block text-sm font-medium text-slate-700" @if (old('exception_type', 'college') !== 'other') hidden @endif>
                                        Jenis lainnya
                                        <input name="exception_type_detail" type="text" maxlength="100" value="{{ old('exception_type_detail') }}" class="mt-1.5 w-full rounded-lg border border-slate-300 p-2.5 font-normal" @if (old('exception_type', 'college') !== 'other') disabled @else required @endif>
                                        @error('exception_type_detail')<span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>@enderror
                                    </label>
                                    <label class="block text-sm font-medium text-slate-700">Bukti pendukung <span class="font-normal text-red-600">(wajib)</span>
                                        <input name="evidence" type="file" accept="image/*,.heic,.heif" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white p-2 text-sm font-normal file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:font-medium">
                                    </label>
                                    <label class="block text-sm font-medium text-slate-700">Keterangan
                                        <textarea name="reason" required rows="3" placeholder="Jelaskan pengecualian dan unggah bukti foto" class="mt-1.5 w-full rounded-lg border border-slate-300 p-2.5 font-normal placeholder:text-slate-400"></textarea>
                                    </label>
                                    <button class="w-full rounded-lg bg-sky-700 px-4 py-2.5 font-semibold text-white transition hover:bg-sky-800">Ajukan konfirmasi SPV</button>
                                    <p class="rounded-lg bg-sky-50 p-3 text-xs leading-5 text-sky-900">Pilih tanggal yang sudah memiliki jadwal kerja. Permohonan harus diajukan sebelum shift dimulai; keterlambatan yang disetujui menjadi jam pengganti.</p>
                                </form>
                            </div>
                        </div>
                    @endif
                    <div class="min-w-0 overflow-x-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:col-span-2 sm:p-6">
                        <div class="mb-4">
                            <h2 class="font-semibold text-slate-900">Pengajuan izin / libur</h2>
                            <p class="mt-1 text-sm text-slate-500">Periode {{ $months[$periodMonth] }} {{ $periodYear }}</p>
                        </div>
                        <table class="w-full min-w-[600px] text-left text-sm">
                            <thead><tr class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><th class="p-3">Staf</th><th class="p-3">Tanggal</th><th class="p-3">Alasan</th><th class="p-3">Status / Aksi</th></tr></thead>
                            <tbody>
                                @forelse ($requests as $item)
                                    <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50">
                                        <td class="p-3 font-medium text-slate-800">{{ $employees->firstWhere('id', $item->employee_id)?->full_name ?? 'Staf' }}</td>
                                        <td class="whitespace-nowrap p-3 text-slate-600">{{ $item->requested_date }}</td>
                                        <td class="max-w-xl whitespace-normal p-3 text-slate-600">{{ $item->reason }}</td>
                                        <td class="p-3">
                                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $item->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($item->status === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') }}">{{ strtoupper($item->status) }}</span>
                                            @if ($item->status === 'rejected' && $item->decision_note)
                                                <p class="mt-2 max-w-xs rounded-lg bg-red-50 p-2 text-xs leading-5 text-red-800"><span class="font-semibold">Alasan penolakan:</span> {{ $item->decision_note }}</p>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="p-8 text-center text-sm text-slate-500">Belum ada pengajuan pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="min-w-0 overflow-x-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:col-span-2 sm:p-6">
                        <div class="mb-4">
                            <h2 class="font-semibold text-slate-900">Pengajuan pengecualian presensi</h2>
                            <p class="mt-1 text-sm text-slate-500">Riwayat permohonan izin sebelum shift.</p>
                        </div>
                        <table class="w-full min-w-[700px] text-left text-sm">
                            <thead><tr class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><th class="p-3">Nama karyawan</th><th class="p-3">Tanggal shift</th><th class="p-3">Jenis</th><th class="p-3">Alasan</th><th class="p-3">Bukti</th><th class="p-3">Status</th></tr></thead>
                            <tbody>
                                @forelse ($exception_requests as $item)
                                    <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50">
                                        <td class="p-3 font-medium text-slate-800">{{ $item->full_name }}</td>
                                        <td class="whitespace-nowrap p-3 text-slate-600">{{ $item->work_date }}</td>
                                        <td class="p-3 font-medium text-slate-800">{{ $item->exception_type === 'other' ? 'LAINNYA · '.$item->exception_type_detail : strtoupper($item->exception_type) }}</td>
                                        <td class="max-w-xl whitespace-normal p-3 text-slate-600">{{ $item->reason }}</td>
                                        <td class="p-3">@if ($item->evidence_path)<a class="font-medium text-sky-700 underline hover:text-sky-900" href="{{ asset('storage/'.$item->evidence_path) }}" target="_blank" rel="noopener noreferrer">Lihat bukti</a>@else<span class="text-slate-400">—</span>@endif</td>
                                        <td class="p-3">
                                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $item->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($item->status === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') }}">{{ strtoupper($item->status) }}</span>
                                            @if ($item->status === 'rejected' && $item->decision_note)
                                                <p class="mt-2 max-w-xs rounded-lg bg-red-50 p-2 text-xs leading-5 text-red-800"><span class="font-semibold">Alasan penolakan:</span> {{ $item->decision_note }}</p>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="p-8 text-center text-sm text-slate-500">Tidak ada pengajuan pengecualian presensi.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @elseif ($module === 'maintenance')
                <section class="space-y-6">
                    <form method="POST" enctype="multipart/form-data" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="grid gap-3 rounded-2xl bg-white p-5 shadow-sm md:grid-cols-3">
                        @csrf
                        @if ($role === 'admin')
                            <select name="outlet_id" required class="rounded-lg border p-2.5"><option value="">Outlet</option>@foreach ($outlets as $outlet)<option value="{{ $outlet->id }}">{{ $outlet->name }}</option>@endforeach</select>
                            <select name="division_id" required class="rounded-lg border p-2.5"><option value="">Divisi</option>@foreach ($divisions as $division)<option value="{{ $division->id }}">{{ $division->name }}</option>@endforeach</select>
                        @endif
                        <input name="item_name" required placeholder="Nama item/fasilitas" class="rounded-lg border p-2.5">
                        <input name="reported_at" required type="date" class="rounded-lg border p-2.5">
                        <select name="progress" class="rounded-lg border p-2.5"><option value="pending">Pending</option><option value="process">Proses</option><option value="completed">Selesai</option></select>
                        <textarea name="details" required placeholder="Keterangan kerusakan / tindakan" class="rounded-lg border p-2.5 md:col-span-3"></textarea>
                        <label class="text-sm font-medium text-slate-700 md:col-span-3">Foto kerusakan / kondisi (opsional, maks. 5 MB)
                            <input name="photo" type="file" accept="image/*" class="mt-1 block w-full rounded-lg border p-2.5 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:font-medium">
                        </label>
                        <button class="rounded-lg bg-amber-500 px-4 py-2.5 font-semibold md:col-span-3">Kirim laporan</button>
                    </form>
                    <div class="overflow-x-auto rounded-2xl bg-white p-5 shadow-sm"><table class="w-full min-w-[900px] text-left text-sm"><thead><tr class="border-b text-xs uppercase"><th class="p-2">Item</th><th class="p-2">Tanggal</th><th class="p-2">Keterangan / foto</th><th class="p-2">Progress</th><th class="p-2">ACC</th></tr></thead><tbody>
                        @forelse ($forms as $form)
                            @php
                                $progressClass = match ($form->progress) {
                                    'completed' => 'bg-emerald-100 text-emerald-800',
                                    'process' => 'bg-sky-100 text-sky-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                                $approvalClass = match ($form->approval_status) {
                                    'approved' => 'bg-emerald-100 text-emerald-800',
                                    'rejected' => 'bg-red-100 text-red-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                            @endphp
                            <tr class="border-b">
                                <td class="p-2 font-medium">{{ $form->item_name }}</td>
                                <td class="p-2">{{ $form->reported_at }}</td>
                                <td class="p-2">{{ $form->details }}@if ($form->photo_path)<a class="mt-2 block text-sky-700 underline" target="_blank" rel="noopener noreferrer" href="{{ asset('storage/'.$form->photo_path) }}">Lihat foto</a><a target="_blank" rel="noopener noreferrer" href="{{ asset('storage/'.$form->photo_path) }}"><img src="{{ asset('storage/'.$form->photo_path) }}" alt="Foto maintenance {{ $form->item_name }}" loading="lazy" class="mt-2 h-20 w-20 rounded-lg border object-cover"></a>@endif</td>
                                <td class="p-2"><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $progressClass }}">{{ strtoupper($form->progress) }}</span>@if ($role === 'leader' && $form->progress !== 'completed')<form method="POST" action="{{ route('hr.operations.action', ['module' => 'maintenance', 'id' => $form->id]) }}">@csrf<button name="action" value="complete" class="mt-1 rounded bg-emerald-600 px-2 py-1 text-xs text-white">Tandai selesai</button></form>@endif</td>
                                <td class="p-2">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $approvalClass }}">{{ strtoupper($form->approval_status) }}</span>
                                    @if ($form->approval_status === 'rejected' && $form->decision_note)
                                        <p class="mt-2 max-w-xs rounded-lg bg-red-50 p-2 text-xs leading-5 text-red-800"><span class="font-semibold">Alasan penolakan:</span> {{ $form->decision_note }}</p>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-4 text-center text-slate-500">Belum ada laporan.</td></tr>
                        @endforelse
                    </tbody></table></div>
                </section>
            @elseif ($module === 'briefings')
                <section class="space-y-6">
                    <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                        Briefing dikirim satu kali per pekan untuk setiap outlet dan divisi. Periode Senin–Sabtu ditutup pada Minggu pukul 00.00.
                    </p>
                    <form method="POST" enctype="multipart/form-data" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="grid gap-3 rounded-2xl bg-white p-5 shadow-sm md:grid-cols-2">
                        @csrf
                        @if ($role === 'admin')
                            <select name="outlet_id" required class="rounded-lg border p-2.5"><option value="">Outlet</option>@foreach ($outlets as $outlet)<option value="{{ $outlet->id }}">{{ $outlet->name }}</option>@endforeach</select>
                            <select name="division_id" required class="rounded-lg border p-2.5"><option value="">Divisi</option>@foreach ($divisions as $division)<option value="{{ $division->id }}">{{ $division->name }}</option>@endforeach</select>
                        @endif
                        <label class="text-sm font-medium text-slate-700">Tanggal/periode briefing
                            <input name="period_date" required type="date" value="{{ old('period_date') }}" class="mt-1 w-full rounded-lg border p-2.5">
                            @error('period_date')<span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>@enderror
                        </label>
                        <input name="photo" type="file" accept="image/*" class="rounded-lg border p-2.5">
                        <div id="briefing-points-input" class="space-y-2 md:col-span-2">
                            @foreach ([1, 2] as $pointNumber)
                                <div class="briefing-point-row flex gap-2">
                                    <textarea name="point_items[]" required maxlength="2000" rows="2" placeholder="Poin {{ $pointNumber }}" class="min-w-0 flex-1 rounded-lg border p-2.5"></textarea>
                                    <button type="button" class="remove-briefing-point rounded-lg border px-3 text-slate-600" aria-label="Hapus poin">Hapus</button>
                                </div>
                            @endforeach
                        </div>
                        <button type="button" id="add-briefing-point" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium md:col-span-2">+ Tambah poin</button>
                        <textarea name="notes" placeholder="Keterangan" class="rounded-lg border p-2.5 md:col-span-2"></textarea>
                        <button class="rounded-lg bg-amber-500 px-4 py-2.5 font-semibold md:col-span-2">Simpan briefing</button>
                    </form>
                    <div class="space-y-4">
                        @forelse ($briefings as $index => $briefing)
                            @php $items = $briefingItems[$briefing->id] ?? collect(); @endphp
                            <article class="rounded-2xl bg-white p-5 shadow-sm">
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="font-semibold">Briefing {{ $index + 1 }} · {{ $briefing->period_date }}</h3>
                                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium">{{ strtoupper($briefing->approval_status) }} · {{ $briefing->leader_progress }}</span>
                                </div>
                                @if ($briefing->approval_status === 'rejected' && $briefing->decision_note)
                                    <p class="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-800"><span class="font-semibold">Alasan penolakan:</span> {{ $briefing->decision_note }}</p>
                                @endif
                                <ol class="space-y-3">
                                    @foreach ($items as $item)
                                        <li class="rounded-xl border p-3">
                                            <div class="flex items-start gap-2">
                                                <span class="font-semibold">{{ $loop->iteration }}.</span>
                                                <span class="flex-1">{{ $item->item_text }}</span>
                                                <span class="shrink-0 rounded-full px-2 py-1 text-xs {{ $item->is_completed ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $item->is_completed ? 'Selesai' : 'Belum selesai' }}</span>
                                            </div>
                                            @if ($item->progress_note)<p class="mt-2 text-sm text-slate-600">Progres: {{ $item->progress_note }}</p>@endif
                                            @if ($role === 'leader')
                                                <form method="POST" action="{{ route('hr.operations.action', ['module' => 'briefings', 'id' => $briefing->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-[auto_minmax(0,1fr)_auto] sm:items-center">
                                                    @csrf
                                                    <input type="hidden" name="action" value="update-progress">
                                                    <input type="hidden" name="item_id" value="{{ $item->id }}">
                                                    <input type="hidden" name="is_completed" value="0">
                                                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_completed" value="1" @checked($item->is_completed)> Sudah selesai</label>
                                                    <input name="progress_note" value="{{ $item->progress_note }}" maxlength="5000" placeholder="Catatan progres (opsional)" class="rounded-lg border p-2 text-sm">
                                                    <button class="rounded-lg bg-slate-700 px-3 py-2 text-sm text-white">Simpan</button>
                                                </form>
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                                @if ($briefing->photo_path)<p class="mt-3 text-sm">Bukti: <a class="text-sky-700 underline" target="_blank" href="{{ asset('storage/'.$briefing->photo_path) }}">Lihat foto</a></p>@endif
                                @if ($briefing->notes)<p class="mt-2 text-sm text-slate-600">Keterangan: {{ $briefing->notes }}</p>@endif
                            </article>
                        @empty
                            <p class="rounded-2xl bg-white p-5 text-center text-slate-500 shadow-sm">Belum ada briefing.</p>
                        @endforelse
                    </div>
                    <script>
                        (() => {
                            const list = document.getElementById('briefing-points-input');
                            const addButton = document.getElementById('add-briefing-point');
                            if (!list || !addButton) return;
                            const refresh = () => {
                                list.querySelectorAll('.briefing-point-row').forEach((row, index) => {
                                    row.querySelector('textarea').placeholder = `Poin ${index + 1}`;
                                    row.querySelector('button').disabled = list.children.length <= 2;
                                });
                            };
                            addButton.addEventListener('click', () => {
                                const row = document.createElement('div');
                                row.className = 'briefing-point-row flex gap-2';
                                row.innerHTML = '<textarea name="point_items[]" required maxlength="2000" rows="2" class="min-w-0 flex-1 rounded-lg border p-2.5"></textarea><button type="button" class="remove-briefing-point rounded-lg border px-3 text-slate-600" aria-label="Hapus poin">Hapus</button>';
                                list.append(row);
                                refresh();
                            });
                            list.addEventListener('click', (event) => {
                                if (event.target instanceof Element && event.target.closest('.remove-briefing-point')) {
                                    event.target.closest('.briefing-point-row').remove();
                                    refresh();
                                }
                            });
                            refresh();
                        })();
                    </script>
                </section>
            @elseif ($module === 'spv-assignments')
                <section class="space-y-5">
                    <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm leading-6 text-sky-900 sm:p-5">
                        Buat dan kelola akun SPV serta outlet tanggung jawabnya. Menonaktifkan akun akan memblokir login tanpa menghapus jadwal, presensi, dan riwayat operasional.
                    </div>
                    <form method="POST" action="{{ route('hr.operations.store', ['module' => 'spv-assignments']) }}" class="space-y-4 rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        @csrf
                        <input type="hidden" name="account_action" value="create">
                        <h2 class="font-semibold">Tambah akun SPV</h2>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="text-sm font-medium">Nama
                                <input name="name" required maxlength="255" autocomplete="name" class="mt-1 w-full rounded-lg border p-2.5">
                            </label>
                            <label class="text-sm font-medium">Email login
                                <input name="email" type="email" required maxlength="255" autocomplete="email" class="mt-1 w-full rounded-lg border p-2.5">
                            </label>
                            <label class="text-sm font-medium">Password awal
                                <input name="password" type="password" required minlength="8" autocomplete="new-password" class="mt-1 w-full rounded-lg border p-2.5">
                            </label>
                            <label class="text-sm font-medium">Ulangi password
                                <input name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" class="mt-1 w-full rounded-lg border p-2.5">
                            </label>
                        </div>
                        <fieldset class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            <legend class="mb-2 text-sm font-medium text-slate-700">Outlet tanggung jawab · pilih minimal satu</legend>
                            @foreach ($outlets as $outlet)
                                <label class="flex min-w-0 items-start gap-2 rounded-lg border border-slate-200 p-3 text-sm">
                                    <input type="checkbox" name="outlet_ids[]" value="{{ $outlet->id }}" class="mt-0.5 rounded border-slate-300 text-amber-500 focus:ring-amber-500">
                                    <span class="min-w-0 break-words">{{ $outlet->name }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <button class="w-full rounded-lg bg-amber-500 px-4 py-2.5 font-semibold sm:w-auto">Buat akun SPV</button>
                    </form>
                    <div class="grid min-w-0 gap-4 xl:grid-cols-2">
                        @forelse ($supervisors as $supervisor)
                            @php
                                $assignedOutletIds = $assignments->get($supervisor->id, []);
                            @endphp
                            <article class="min-w-0 space-y-4 rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                                <form method="POST" action="{{ route('hr.operations.store', ['module' => 'spv-assignments']) }}" class="space-y-4">
                                    @csrf
                                    <input type="hidden" name="account_action" value="update">
                                    <input type="hidden" name="user_id" value="{{ $supervisor->id }}">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h2 class="break-words font-semibold">{{ $supervisor->name }}</h2>
                                            <p class="mt-1 break-all text-xs text-slate-500">{{ $supervisor->email }}</p>
                                        </div>
                                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $supervisor->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">
                                            {{ $supervisor->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </div>
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <label class="text-sm font-medium">Nama
                                            <input name="name" required maxlength="255" value="{{ $supervisor->name }}" class="mt-1 w-full rounded-lg border p-2.5">
                                        </label>
                                        <label class="text-sm font-medium">Email login
                                            <input name="email" type="email" required maxlength="255" value="{{ $supervisor->email }}" class="mt-1 w-full rounded-lg border p-2.5">
                                        </label>
                                        <label class="text-sm font-medium">Password baru <span class="font-normal text-slate-500">(opsional)</span>
                                            <input name="password" type="password" minlength="8" autocomplete="new-password" class="mt-1 w-full rounded-lg border p-2.5">
                                        </label>
                                        <label class="text-sm font-medium">Ulangi password baru
                                            <input name="password_confirmation" type="password" minlength="8" autocomplete="new-password" class="mt-1 w-full rounded-lg border p-2.5">
                                        </label>
                                    </div>
                                    <fieldset class="grid gap-2 sm:grid-cols-2">
                                        <legend class="mb-2 text-sm font-medium text-slate-700">Outlet tanggung jawab · pilih minimal satu</legend>
                                        @foreach ($outlets as $outlet)
                                            <label class="flex min-w-0 items-start gap-2 rounded-lg border border-slate-200 p-3 text-sm">
                                                <input type="checkbox" name="outlet_ids[]" value="{{ $outlet->id }}" @checked(in_array($outlet->id, $assignedOutletIds, true)) class="mt-0.5 rounded border-slate-300 text-amber-500 focus:ring-amber-500">
                                                <span class="min-w-0 break-words">{{ $outlet->name }}</span>
                                            </label>
                                        @endforeach
                                    </fieldset>
                                    <button class="w-full rounded-lg bg-slate-800 px-4 py-2.5 font-semibold text-white">Simpan perubahan akun & outlet</button>
                                </form>
                                <form method="POST" action="{{ route('hr.operations.action', ['module' => 'spv-assignments', 'id' => $supervisor->id]) }}"
                                    data-swal-confirm="{{ $supervisor->is_active ? 'Nonaktifkan akun SPV ini? Riwayat tidak akan dihapus.' : 'Aktifkan kembali akun SPV ini?' }}">
                                    @csrf
                                    <input type="hidden" name="action" value="{{ $supervisor->is_active ? 'deactivate-user' : 'activate-user' }}">
                                    <button class="w-full rounded-lg border px-4 py-2.5 font-semibold {{ $supervisor->is_active ? 'border-red-200 text-red-700 hover:bg-red-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">
                                        {{ $supervisor->is_active ? 'Nonaktifkan akun SPV' : 'Aktifkan kembali akun SPV' }}
                                    </button>
                                </form>
                            </article>
                        @empty
                            <p class="rounded-xl bg-white p-5 text-sm text-slate-500">Belum ada akun Supervisor. Jalankan seeder akun untuk membuat akun SPV demo.</p>
                        @endforelse
                    </div>
                </section>
            @elseif ($module === 'spv-schedule')
                <section class="space-y-6" x-data="{ selectedSchedule: null }">
                    <p class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
                        Aktivitas harian dan jadwal OFF seluruh SPV/manager terlihat bersama. Setiap akun hanya dapat mengubah atau menghapus jadwal miliknya sendiri.
                    </p>
                    @php
                        $daysInPeriod = \Illuminate\Support\Carbon::create($periodYear, $periodMonth, 1)->daysInMonth;
                        $schedulesByPersonAndDate = $schedules->keyBy(
                            fn ($schedule) => $schedule->user_id.'|'.$schedule->work_date,
                        );
                    @endphp
                    <article class="overflow-hidden rounded-2xl bg-white shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-4 sm:px-5">
                            <div>
                                <h2 class="font-semibold">Ringkasan jadwal bulanan</h2>
                                <p class="mt-1 text-xs text-slate-500">Bandingkan jadwal masuk dan OFF per tanggal.</p>
                            </div>
                            <p class="text-xs text-slate-500">
                                <span class="font-semibold text-emerald-700">Hijau: Masuk</span>
                                <span class="mx-1">·</span>
                                <span class="font-semibold text-red-700">Merah: OFF</span>
                                <span class="mx-1">·</span>
                                —: Belum diatur
                            </p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[760px] text-left text-sm">
                                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                                    <tr>
                                        <th class="sticky left-0 z-20 min-w-28 bg-slate-50 px-3 py-3">Tanggal</th>
                                        @foreach ($people as $person)
                                            <th class="min-w-40 px-3 py-3">
                                                <span class="block normal-case text-slate-800">{{ $person->name }}</span>
                                                <span class="mt-1 block text-[10px]">{{ strtoupper($person->role) }}</span>
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @for ($day = 1; $day <= $daysInPeriod; $day++)
                                        @php
                                            $matrixDate = \Illuminate\Support\Carbon::create($periodYear, $periodMonth, $day);
                                            $matrixDateKey = $matrixDate->toDateString();
                                        @endphp
                                        <tr class="border-t border-slate-100 align-top">
                                            <th class="sticky left-0 z-10 whitespace-nowrap bg-white px-3 py-3 text-left">
                                                <span class="block font-semibold">{{ $matrixDate->format('d') }}</span>
                                                <span class="text-[10px] font-normal uppercase text-slate-500">{{ $matrixDate->locale('id')->isoFormat('ddd') }}</span>
                                            </th>
                                            @foreach ($people as $person)
                                                @php
                                                    $daySchedule = $schedulesByPersonAndDate->get($person->id.'|'.$matrixDateKey);
                                                @endphp
                                                <td class="border-l border-slate-100 px-3 py-2">
                                                    @if (! $daySchedule)
                                                        <span class="text-xs text-slate-300">—</span>
                                                    @else
                                                        @php
                                                            $scheduleDetail = [
                                                                'date' => $matrixDate->locale('id')->isoFormat('dddd, D MMMM YYYY'),
                                                                'person' => $person->name,
                                                                'role' => strtoupper($person->role),
                                                                'daily_activity' => $daySchedule->daily_activity,
                                                                'is_off' => (bool) $daySchedule->is_off,
                                                                'shifts' => $daySchedule->shifts->map(fn ($shift) => [
                                                                    'outlet_name' => $shift->outlet_name,
                                                                    'is_off' => (bool) $shift->is_off,
                                                                    'start_time' => $shift->start_time ? substr($shift->start_time, 0, 5) : null,
                                                                    'end_time' => $shift->end_time ? substr($shift->end_time, 0, 5) : null,
                                                                ])->values()->all(),
                                                            ];
                                                        @endphp
                                                        <button type="button" @click="selectedSchedule = @js($scheduleDetail)"
                                                            class="group w-full rounded-lg px-1 py-1 text-left transition hover:bg-sky-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                                                            @if ($daySchedule->shifts->isEmpty())
                                                                @if ($daySchedule->is_off)
                                                                    <span class="inline-flex rounded-md bg-red-100 px-2 py-1 text-xs font-semibold text-red-800">OFF</span>
                                                                @else
                                                                    <span class="text-xs text-slate-400">Belum diatur</span>
                                                                @endif
                                                            @else
                                                                <div class="space-y-2">
                                                                    @foreach ($daySchedule->shifts as $shift)
                                                                        <div class="leading-tight">
                                                                            @if ($shift->is_off)
                                                                                <span class="inline-flex rounded-md bg-red-100 px-2 py-1 text-xs font-semibold text-red-800">OFF</span>
                                                                            @else
                                                                                <span class="inline-flex rounded-md bg-emerald-100 px-2 py-1 text-xs font-semibold text-emerald-800">Masuk</span>
                                                                            @endif
                                                                            <p class="mt-1 text-[11px] text-slate-500">
                                                                                {{ $shift->outlet_name }}
                                                                                @if (! $shift->is_off)
                                                                                    · {{ substr($shift->start_time, 0, 5) }}–{{ substr($shift->end_time, 0, 5) }}
                                                                                @endif
                                                                            </p>
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @endif
                                                            @if ($daySchedule->daily_activity)
                                                                <p class="mt-1 truncate text-[11px] text-slate-600">{{ \Illuminate\Support\Str::limit($daySchedule->daily_activity, 38) }}</p>
                                                            @endif
                                                            <span class="mt-1 block text-[10px] font-semibold text-sky-700 group-hover:underline">Lihat detail</span>
                                                        </button>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>
                    </article>
                    <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}"
                        x-data="scheduleEditor(@js($scheduleUserOutletIds), @js($scheduleOutlets->pluck('name', 'id')), @js($role === 'admin' ? '' : auth()->id()), [{ outlet_id: '', is_off: '0', start_time: '', end_time: '' }])"
                        class="space-y-4 rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        @csrf
                        @if ($role === 'admin')
                            <select name="user_id" x-model="selectedUser" @change="resetShifts()" required class="w-full rounded-lg border p-2.5 sm:max-w-md"><option value="">Pilih SPV / Manager</option>@foreach ($people as $person)<option value="{{ $person->id }}">{{ $person->name }} ({{ strtoupper($person->role) }})</option>@endforeach</select>
                        @else
                            <p class="rounded-lg bg-slate-50 p-2.5 text-sm font-medium text-slate-700">Jadwal untuk akun: {{ auth()->user()->name }} ({{ strtoupper($role) }})</p>
                        @endif
                        <label class="block space-y-1 text-sm font-medium">Tanggal
                            <input name="work_date" required type="date" class="w-full rounded-lg border p-2.5 sm:max-w-md">
                        </label>
                        <div class="space-y-3">
                            <template x-for="(shift, index) in shifts" :key="index">
                                <div class="grid min-w-0 gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-2 xl:grid-cols-[minmax(12rem,1.3fr)_minmax(9rem,1fr)_minmax(8rem,0.8fr)_minmax(9rem,1fr)_auto] xl:items-end">
                                    <label class="min-w-0 space-y-1 text-sm font-medium">Outlet
                                        <select :name="`shifts[${index}][outlet_id]`" x-model="shift.outlet_id" required class="w-full min-w-0 rounded-lg border p-2.5 font-normal">
                                            <option value="">Pilih outlet</option>
                                            <template x-for="outletId in allowedOutletIds()" :key="outletId">
                                                <option :value="outletId" x-text="outletNames[outletId]" :disabled="!outletAvailable(outletId, index)"></option>
                                            </template>
                                        </select>
                                    </label>
                                    <label class="min-w-0 space-y-1 text-sm font-medium">Status
                                        <select :name="`shifts[${index}][is_off]`" x-model="shift.is_off" class="w-full min-w-0 rounded-lg border p-2.5 font-normal">
                                            <option value="0">Masuk kerja</option>
                                            <option value="1">OFF</option>
                                        </select>
                                    </label>
                                    <label class="min-w-0 space-y-1 text-sm font-medium">Jam mulai
                                        <input :name="`shifts[${index}][start_time]`" x-model="shift.start_time" type="time" :required="shift.is_off !== '1'" :disabled="shift.is_off === '1'" class="w-full min-w-0 rounded-lg border p-2.5 font-normal disabled:bg-slate-100">
                                    </label>
                                    <label class="min-w-0 space-y-1 text-sm font-medium">Jam selesai
                                        <input :name="`shifts[${index}][end_time]`" x-model="shift.end_time" type="time" :required="shift.is_off !== '1'" :disabled="shift.is_off === '1'" class="w-full min-w-0 rounded-lg border p-2.5 font-normal disabled:bg-slate-100">
                                    </label>
                                    <button type="button" @click="removeShift(index)" :disabled="shifts.length === 1" class="rounded-lg border border-red-200 px-3 py-2.5 text-sm text-red-700 disabled:cursor-not-allowed disabled:opacity-40">Hapus baris</button>
                                </div>
                            </template>
                            <button type="button" @click="addShift()" class="rounded-lg border border-sky-200 px-4 py-2 text-sm font-medium text-sky-700 hover:bg-sky-50">+ Tambah outlet</button>
                        </div>
                        <textarea name="daily_activity" rows="3" placeholder="List daily activity" class="w-full rounded-lg border p-2.5"></textarea>
                        <button class="w-full rounded-lg bg-amber-500 px-4 py-2.5 font-semibold">Simpan jadwal harian</button>
                    </form>
                    <div class="min-w-0 overflow-x-auto rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        <table class="w-full min-w-[800px] text-left text-sm">
                            <thead>
                                <tr class="border-b text-xs uppercase">
                                    <th class="p-2">Tanggal</th>
                                    <th class="p-2">Personel</th>
                                    <th class="p-2">Jadwal outlet</th>
                                    <th class="p-2">Daily activity</th>
                                    <th class="p-2">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($schedules as $schedule)
                                    @php
                                        $hasOffShift = (bool) $schedule->is_off
                                            || $schedule->shifts->contains(fn ($shift) => (bool) $shift->is_off);
                                        $schedulePerson = $people->firstWhere('id', $schedule->user_id);
                                        $scheduleDetail = [
                                            'date' => \Illuminate\Support\Carbon::parse($schedule->work_date)->locale('id')->isoFormat('dddd, D MMMM YYYY'),
                                            'person' => $schedulePerson?->name ?? 'Personel',
                                            'role' => strtoupper($schedulePerson?->role ?? ''),
                                            'daily_activity' => $schedule->daily_activity,
                                            'is_off' => (bool) $schedule->is_off,
                                            'shifts' => $schedule->shifts->map(fn ($shift) => [
                                                'outlet_name' => $shift->outlet_name,
                                                'is_off' => (bool) $shift->is_off,
                                                'start_time' => $shift->start_time ? substr($shift->start_time, 0, 5) : null,
                                                'end_time' => $shift->end_time ? substr($shift->end_time, 0, 5) : null,
                                            ])->values()->all(),
                                        ];
                                    @endphp
                                    <tr class="border-b align-top {{ $hasOffShift ? 'bg-red-50 text-red-800' : '' }}">
                                        <td class="whitespace-nowrap p-2">{{ $schedule->work_date }}</td>
                                        <td class="p-2">{{ $schedulePerson?->name }}</td>
                                        <td class="p-2">
                                            <div class="space-y-1">
                                                @forelse ($schedule->shifts as $shift)
                                                    <div class="whitespace-nowrap">
                                                        {{ $shift->outlet_name }}:
                                                        @if ($shift->is_off)
                                                            <span class="rounded-md bg-red-100 px-2 py-0.5 font-semibold text-red-800">OFF</span>
                                                        @else
                                                            {{ substr($shift->start_time, 0, 5).' - '.substr($shift->end_time, 0, 5) }}
                                                        @endif
                                                    </div>
                                                @empty
                                                    —
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="max-w-sm whitespace-pre-wrap p-2">
                                            <button type="button" @click="selectedSchedule = @js($scheduleDetail)"
                                                class="text-left hover:text-sky-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                                                <span>{{ $schedule->daily_activity ?: 'Belum ada aktivitas' }}</span>
                                                <span class="mt-1 block text-xs font-semibold text-sky-700">Lihat detail</span>
                                            </button>
                                        </td>
                                        <td class="p-2">
                                            @if ($role === 'admin' || $schedule->user_id === auth()->id())
                                            <details class="min-w-64">
                                                <summary class="cursor-pointer font-medium text-sky-700">Ubah</summary>
                                                @php
                                                    $initialShifts = $schedule->shifts->map(fn ($shift) => [
                                                        'outlet_id' => $shift->outlet_id,
                                                        'is_off' => (bool) $shift->is_off ? '1' : '0',
                                                        'start_time' => $shift->start_time ? substr($shift->start_time, 0, 5) : '',
                                                        'end_time' => $shift->end_time ? substr($shift->end_time, 0, 5) : '',
                                                    ])->values()->all();
                                                    if ($initialShifts === []) {
                                                        $initialShifts = [['outlet_id' => '', 'is_off' => '0', 'start_time' => '', 'end_time' => '']];
                                                    }
                                                    $scheduleEditUserOutletIds = $scheduleUserOutletIds;
                                                    $scheduleEditUserOutletIds[$schedule->user_id] = array_values(array_unique([
                                                        ...($scheduleUserOutletIds[$schedule->user_id] ?? []),
                                                        ...$schedule->shifts->pluck('outlet_id')->all(),
                                                    ]));
                                                @endphp
                                                <form method="POST" action="{{ route('hr.operations.action', ['module' => $module, 'id' => $schedule->id]) }}"
                                                    x-data="scheduleEditor(@js($scheduleEditUserOutletIds), @js($scheduleOutlets->pluck('name', 'id')), @js($schedule->user_id), @js($initialShifts))"
                                                    class="mt-2 space-y-3 rounded-lg border border-slate-200 bg-white p-3 text-slate-900">
                                                    @csrf
                                                    <input type="hidden" name="action" value="update">
                                                    <label class="text-xs">Tanggal<input name="work_date" required type="date" value="{{ $schedule->work_date }}" class="mt-1 w-full rounded border p-2 text-sm"></label>
                                                    <template x-for="(shift, index) in shifts" :key="index">
                                                        <div class="grid gap-2 border-t pt-3 sm:grid-cols-2">
                                                            <label class="space-y-1 text-xs font-medium">Outlet
                                                                <select :name="`shifts[${index}][outlet_id]`" x-model="shift.outlet_id" required class="w-full rounded border p-2 text-sm font-normal">
                                                                    <option value="">Pilih outlet</option>
                                                                    <template x-for="outletId in allowedOutletIds()" :key="outletId">
                                                                        <option :value="outletId" x-text="outletNames[outletId]" :disabled="!outletAvailable(outletId, index)"></option>
                                                                    </template>
                                                                </select>
                                                            </label>
                                                            <label class="space-y-1 text-xs font-medium">Status
                                                                <select :name="`shifts[${index}][is_off]`" x-model="shift.is_off" class="w-full rounded border p-2 text-sm font-normal"><option value="0">Masuk kerja</option><option value="1">OFF</option></select>
                                                            </label>
                                                            <label class="space-y-1 text-xs font-medium">Jam mulai
                                                                <input :name="`shifts[${index}][start_time]`" x-model="shift.start_time" type="time" :required="shift.is_off !== '1'" :disabled="shift.is_off === '1'" class="w-full rounded border p-2 text-sm font-normal disabled:bg-slate-100">
                                                            </label>
                                                            <label class="space-y-1 text-xs font-medium">Jam selesai
                                                                <input :name="`shifts[${index}][end_time]`" x-model="shift.end_time" type="time" :required="shift.is_off !== '1'" :disabled="shift.is_off === '1'" class="w-full rounded border p-2 text-sm font-normal disabled:bg-slate-100">
                                                            </label>
                                                            <button type="button" @click="removeShift(index)" :disabled="shifts.length === 1" class="rounded border border-red-200 px-3 py-2 text-left text-xs text-red-700 disabled:opacity-40">Hapus baris</button>
                                                        </div>
                                                    </template>
                                                    <button type="button" @click="addShift()" class="rounded border border-sky-200 px-3 py-2 text-xs font-medium text-sky-700">+ Tambah outlet</button>
                                                    <textarea name="daily_activity" rows="3" placeholder="List daily activity" class="min-w-0 rounded border p-2">{{ $schedule->daily_activity }}</textarea>
                                                    <button class="rounded bg-slate-800 px-3 py-2 text-white">Simpan perubahan</button>
                                                </form>
                                                <form method="POST" action="{{ route('hr.operations.action', ['module' => $module, 'id' => $schedule->id]) }}"
                                                    class="mt-2" data-swal-confirm="Hapus jadwal tanggal {{ $schedule->work_date }}?">
                                                    @csrf
                                                    <input type="hidden" name="action" value="delete">
                                                    <button class="w-full rounded border border-red-200 px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50">Hapus jadwal</button>
                                                </form>
                                            </details>
                                            @else
                                                <span class="text-xs text-slate-500">Hanya lihat</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="p-4 text-center text-slate-500">Belum ada jadwal untuk periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div x-cloak x-show="selectedSchedule" x-transition.opacity
                        @click.self="selectedSchedule = null"
                        @keydown.escape.window="selectedSchedule = null"
                        class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/60 p-4"
                        role="dialog" aria-modal="true" aria-labelledby="schedule-detail-title">
                        <article @click.stop class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-6">
                            <header class="flex items-start justify-between gap-4 border-b border-slate-100 pb-4">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wider text-sky-700">Detail jadwal & aktivitas</p>
                                    <h2 id="schedule-detail-title" class="mt-1 text-xl font-bold text-slate-900" x-text="selectedSchedule?.person"></h2>
                                    <p class="mt-1 text-sm text-slate-500"><span x-text="selectedSchedule?.role"></span> · <span x-text="selectedSchedule?.date"></span></p>
                                </div>
                                <button type="button" @click="selectedSchedule = null"
                                    class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                    aria-label="Tutup detail">✕</button>
                            </header>
                            <section class="mt-5">
                                <h3 class="text-sm font-semibold text-slate-800">Jadwal outlet</h3>
                                <div class="mt-2 space-y-2">
                                    <template x-for="(shift, index) in (selectedSchedule?.shifts || [])" :key="index">
                                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 p-3">
                                            <div>
                                                <p class="font-medium text-slate-800" x-text="shift.outlet_name"></p>
                                                <p x-show="!shift.is_off" class="mt-1 text-xs text-slate-500"
                                                    x-text="`${shift.start_time || '--:--'} - ${shift.end_time || '--:--'}`"></p>
                                            </div>
                                            <span class="rounded-md px-2.5 py-1 text-xs font-semibold"
                                                :class="shift.is_off ? 'bg-red-100 text-red-800' : 'bg-emerald-100 text-emerald-800'"
                                                x-text="shift.is_off ? 'OFF' : 'Masuk'"></span>
                                        </div>
                                    </template>
                                    <p x-show="selectedSchedule?.shifts?.length === 0"
                                        class="rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-800"
                                        x-text="selectedSchedule?.is_off ? 'OFF' : 'Belum ada detail outlet.'"></p>
                                </div>
                            </section>
                            <section class="mt-5">
                                <h3 class="text-sm font-semibold text-slate-800">Daily activity</h3>
                                <p class="mt-2 min-h-20 whitespace-pre-wrap rounded-xl bg-slate-50 p-4 text-sm leading-6 text-slate-700"
                                    x-text="selectedSchedule?.daily_activity || 'Belum ada aktivitas yang dicatat.'"></p>
                            </section>
                        </article>
                    </div>
                </section>
            @elseif ($module === 'attendance')
                <section class="space-y-6">
                    @if ($role === 'leader')
                        <p class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                            Rekap presensi ini hanya dapat dilihat. Konfirmasi shift dan hitung ulang hanya dapat dilakukan oleh SPV.
                        </p>
                    @endif
                    @if ($showAufaAttendanceNotice)
                        <p class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                            Untuk aturan toleransi buka outlet, waktu juru kunci menjadi acuan per outlet dan tanggal. Data shift yang tidak cocok dan tidak dapat dipastikan dari punch menunggu konfirmasi sebelum dihitung lembur.
                        </p>
                    @endif
                    @if (auth()->user()->hasRole('supervisor', 'admin'))
                    <form data-attendance-import data-preview-url="{{ route('hr.operations.attendance.preview') }}" method="POST" enctype="multipart/form-data" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="grid min-w-0 grid-cols-1 gap-3 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-2 sm:p-5 xl:grid-cols-5">
                        @csrf
                        <input data-attendance-file name="file" required type="file" accept=".txt,.csv,.xlsx,.xls" class="min-w-0 rounded-lg border p-2.5 sm:col-span-2 xl:col-span-2">
                        <select data-attendance-month name="period_month" required class="rounded-lg border p-2.5">@foreach ($months as $key => $name)<option value="{{ $key }}" @selected($periodMonth === $key)>{{ $name }}</option>@endforeach</select>
                        <input data-attendance-year name="period_year" required type="number" value="{{ $periodYear }}" class="rounded-lg border p-2.5">
                        <select name="import_outlet_id" required class="min-w-0 rounded-lg border p-2.5">
                            <option value="">Pilih outlet file presensi</option>
                            @foreach ($attendanceOutlets as $outlet)
                                <option value="{{ $outlet->id }}" @selected((old('import_outlet_id') ?: (request('import_outlet_id') ?: (request('outlet_id') ?: (request('employee_filter_outlet') ?: $defaultImportOutletId)))) === $outlet->id)>{{ $outlet->name }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs leading-5 text-slate-500 sm:col-span-2 xl:col-span-4">Mendukung log mentah mesin (.txt), punch log biasa (CSV), serta workbook bulanan/ekspor mesin (XLS/XLSX), termasuk rekap dengan tanggal sebagai kolom dan beberapa jam punch dalam satu sel. Pilih bulan/tahun periode agar tanggal 26–31 dipetakan ke bulan sebelumnya. Semua format menampilkan preview matriks. Staf yang sudah ada di outlet pilihan dicocokkan; nama dari file yang belum memiliki profil akan dibuat sebagai profil sementara di outlet pilihan saat impor. Profil yang sudah terdaftar di outlet lain tetap dilewati dan tidak dipindahkan. Profil dengan payroll periode yang telah disetujui/dibayar tetap dilindungi.</p>
                        <div data-attendance-preview hidden class="sm:col-span-2 xl:col-span-5">
                            <p data-attendance-preview-message role="status" class="mb-2 text-sm text-slate-600"></p>
                            <div data-attendance-preview-table class="overflow-x-auto rounded-lg border border-slate-200"></div>
                        </div>
                        <button class="rounded-lg bg-amber-500 px-4 py-2.5 font-semibold">Import log presensi</button>
                    </form>
                    <script>
                        (() => {
                            const form = document.querySelector('[data-attendance-import]');
                            if (!form) return;

                            const fileInput = form.querySelector('[data-attendance-file]');
                            const monthInput = form.querySelector('[data-attendance-month]');
                            const yearInput = form.querySelector('[data-attendance-year]');
                            const outletInput = form.querySelector('[name="import_outlet_id"]');
                            const preview = form.querySelector('[data-attendance-preview]');
                            const message = form.querySelector('[data-attendance-preview-message]');
                            const tableContainer = form.querySelector('[data-attendance-preview-table]');
                            let employees = [];
                            let schedules = {};
                            let outletCode = null;
                            let parsedPunches = null;
                            let parseError = null;
                            let previewRequest = null;

                            const normalizeId = (value) => {
                                const id = String(value ?? '').trim();
                                return /^\d+$/.test(id) ? id.replace(/^0+(?=\d)/, '') : id.toLocaleLowerCase();
                            };
                            const normalizeName = (value) => String(value ?? '').toLocaleLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
                            const dateKey = (date) => [
                                date.getFullYear(),
                                String(date.getMonth() + 1).padStart(2, '0'),
                                String(date.getDate()).padStart(2, '0'),
                            ].join('-');
                            const cell = (tag, text, className = '') => {
                                const element = document.createElement(tag);
                                element.textContent = text;
                                element.className = className;
                                return element;
                            };

                            const resolveEmployee = (punch) => {
                                const matches = employees.filter((employee) =>
                                    normalizeId(employee.fingerprint_id) === punch.employeeId
                                    || normalizeId(employee.employee_number) === punch.employeeId
                                );
                                const punchName = punch.employeeId === '11' && normalizeName(punch.employeeName) === 'zilong'
                                    ? 'zein'
                                    : normalizeName(punch.employeeName);
                                const named = employees.filter((employee) => normalizeName(employee.full_name) === punchName);
                                if (matches.length === 1) return matches[0];
                                if (matches.length > 1) return named.length === 1 && matches.some((employee) => employee.id === named[0].id) ? named[0] : null;
                                return named.length === 1 ? named[0] : null;
                            };

                            const renderPreview = () => {
                                preview.hidden = false;
                                tableContainer.replaceChildren();
                                if (parseError) {
                                    message.className = 'mb-2 text-sm text-red-700';
                                    message.textContent = parseError;
                                    return;
                                }
                                if (!parsedPunches) {
                                    message.className = 'mb-2 text-sm text-slate-600';
                                    message.textContent = 'Pilih file presensi untuk melihat preview matriks.';
                                    return;
                                }

                                const month = Number(monthInput.value);
                                const year = Number(yearInput.value);
                                if (!month || !year) {
                                    message.className = 'mb-2 text-sm text-red-700';
                                    message.textContent = 'Pilih periode yang valid untuk menampilkan preview.';
                                    return;
                                }
                                const start = new Date(year, month - 2, 26);
                                const end = new Date(year, month - 1, 25);
                                const dates = [];
                                for (const date = new Date(start); date <= end; date.setDate(date.getDate() + 1)) {
                                    dates.push(new Date(date));
                                }

                                const people = new Map();
                                const logsByEmployee = new Map();
                                let matchedPunchOutsidePeriod = false;
                                parsedPunches.forEach((punch) => {
                                    const employee = resolveEmployee(punch);
                                    if (!employee) return;
                                    if (punch.date < dateKey(start) || punch.date > dateKey(end)) {
                                        matchedPunchOutsidePeriod = true;
                                        return;
                                    }
                                    const name = employee?.full_name || punch.employeeName;
                                    if (!name.trim()) return;
                                    const personKey = employee.id;
                                    if (!people.has(personKey)) {
                                        people.set(personKey, {
                                            employee,
                                            name,
                                            id: punch.employeeId,
                                        });
                                    }
                                    const key = `${personKey}|${punch.date}`;
                                    if (!logsByEmployee.has(key)) logsByEmployee.set(key, []);
                                    logsByEmployee.get(key).push(punch.time);
                                });
                                const sortedPeople = [...people.entries()].sort((left, right) =>
                                    left[1].name.localeCompare(right[1].name, 'id')
                                );
                                if (!sortedPeople.length) {
                                    message.className = 'mb-2 text-sm text-slate-600';
                                    const examples = [...new Map(parsedPunches.map((punch) => [
                                        `${punch.employeeId}|${punch.employeeName}`,
                                        `No ${punch.employeeId}${punch.employeeName ? ` (${punch.employeeName})` : ''}`,
                                    ]).values())].slice(0, 5).join(', ');
                                    message.textContent = matchedPunchOutsidePeriod
                                        ? `Profil karyawan cocok, tetapi tanggal punch berada di luar periode ${dateKey(start)} s.d. ${dateKey(end)}. Periksa bulan dan tahun yang dipilih.`
                                        : `Tidak ada punch dengan nama yang dapat diprofilkan untuk outlet ini. Profil tersedia: ${employees.length}. Contoh dari file: ${examples || 'ID/nama kosong'}. Baris tanpa nama tidak dibuat otomatis, dan staf yang profilnya sudah berada di outlet lain tidak dipindahkan.`;
                                    return;
                                }

                                const table = document.createElement('table');
                                table.className = 'min-w-max text-left text-xs';
                                const thead = document.createElement('thead');
                                const headerRow = document.createElement('tr');
                                headerRow.append(cell('th', 'Nama / Baris', 'sticky left-0 z-10 bg-slate-100 p-2'));
                                dates.forEach((date) => {
                                    const weekday = date.toLocaleDateString('id-ID', { weekday: 'short' });
                                    headerRow.append(cell('th', `${weekday} ${date.getDate()}/${date.getMonth() + 1}`, 'min-w-16 border-l p-2 text-center'));
                                });
                                thead.append(headerRow);
                                table.append(thead);

                                const tbody = document.createElement('tbody');
                                sortedPeople.forEach(([personKey, person]) => {
                                    ['Masuk', 'Pulang'].forEach((rowName, rowIndex) => {
                                        const row = document.createElement('tr');
                                        row.className = rowIndex === 0 ? 'border-t' : 'border-b';
                                        row.append(cell('th', `${person.name} · ${rowName}`, 'sticky left-0 z-10 min-w-36 bg-white p-2 text-left font-medium'));
                                        dates.forEach((date) => {
                                            const dateString = dateKey(date);
                                            const taps = (logsByEmployee.get(`${personKey}|${dateString}`) || []).sort();
                                            let value = '';
                                            let className = 'border-l p-2 text-center';
                                            let isLate = false;
                                            if (!taps.length) {
                                                value = rowIndex === 0 ? 'OFF' : '';
                                                className += rowIndex === 0 ? ' bg-slate-100 text-slate-500' : '';
                                            } else {
                                                const first = taps[0];
                                                const last = taps[taps.length - 1];
                                                const firstSeconds = first.split(':').reduce((total, part) => total * 60 + Number(part), 0);
                                                const lastSeconds = last.split(':').reduce((total, part) => total * 60 + Number(part), 0);
                                                const firstText = first.slice(0, 5).replace(':', '.');
                                                const lastText = last.slice(0, 5).replace(':', '.');
                                                if (lastSeconds - firstSeconds >= 1800) {
                                                    value = rowIndex === 0 ? firstText : lastText;
                                                } else if (firstSeconds < 16 * 3600) {
                                                    value = rowIndex === 0 ? firstText : 'TIDAK FINGER';
                                                } else {
                                                    value = rowIndex === 0 ? 'TIDAK FINGER' : lastText;
                                                }
                                                if (value === 'TIDAK FINGER') {
                                                    className += ' bg-red-100 font-semibold text-red-800';
                                                } else if (rowIndex === 0 && value) {
                                                    const employeeId = person.employee?.id;
                                                    const shift = employeeId ? schedules[`${employeeId}|${dateString}`] : null;
                                                    const shiftStart = shift === '1' ? '06:30'
                                                        : shift === '2' ? (outletCode === 'MAD_BAKER' ? '13:00' : '14:00')
                                                            : shift === 'MIDDLE' ? '10:00' : null;
                                                    isLate = shiftStart !== null && first.slice(0, 5) > shiftStart;
                                                    if (isLate) className += ' bg-amber-100 font-semibold text-amber-900';
                                                }
                                            }
                                            const dataCell = cell('td', value, className);
                                            if (isLate) dataCell.title = 'Jam masuk melewati waktu mulai shift terjadwal';
                                            row.append(dataCell);
                                        });
                                        tbody.append(row);
                                    });
                                });
                                table.append(tbody);
                                tableContainer.append(table);
                                message.className = 'mb-2 text-sm text-slate-600';
                                const selectedOutlet = outletInput.selectedOptions[0]?.textContent.trim();
                                message.textContent = `Preview untuk outlet ${selectedOutlet || 'terpilih'}: ${sortedPeople.length} karyawan · ${dates.length} hari · periode ${dateKey(start)} s.d. ${dateKey(end)}. Staf baru akan dibuat sebagai profil sementara di outlet ini saat impor; profil outlet lain tidak diproses. Sel merah: TIDAK FINGER; sel kuning: masuk setelah waktu mulai shift.`;
                            };

                            const refreshPreview = async () => {
                                const file = fileInput.files?.[0];
                                parsedPunches = null;
                                parseError = null;
                                previewRequest?.abort();
                                if (!file) {
                                    preview.hidden = true;
                                    tableContainer.replaceChildren();
                                    return;
                                }
                                preview.hidden = false;
                                message.className = 'mb-2 text-sm text-slate-600';
                                message.textContent = 'Membaca dan menyiapkan matriks preview...';
                                previewRequest = new AbortController();
                                try {
                                    const response = await fetch(form.dataset.previewUrl, {
                                        method: 'POST',
                                        headers: {
                                            Accept: 'application/json',
                                            'X-Requested-With': 'XMLHttpRequest',
                                        },
                                        body: new FormData(form),
                                        signal: previewRequest.signal,
                                    });
                                    const result = await response.json();
                                    if (!response.ok) {
                                        const validationMessage = Object.values(result.errors || {}).flat()[0];
                                        throw new Error(validationMessage || result.message || 'Preview file tidak dapat dibuat.');
                                    }
                                    parsedPunches = result.punches.map((punch) => ({
                                        employeeId: normalizeId(punch.fingerprint_id),
                                        employeeName: punch.employee_name || '',
                                        date: punch.date,
                                        time: punch.time,
                                    }));
                                    employees = result.employees;
                                    schedules = result.schedules;
                                    outletCode = result.outlet_code;
                                } catch (error) {
                                    if (error.name === 'AbortError') return;
                                    parseError = error instanceof Error ? error.message : 'File presensi tidak dapat diproses.';
                                }
                                renderPreview();
                            };

                            fileInput.addEventListener('change', refreshPreview);
                            monthInput.addEventListener('change', refreshPreview);
                            yearInput.addEventListener('change', refreshPreview);
                            outletInput.addEventListener('change', refreshPreview);
                        })();
                    </script>
                    @endif
                    @if (auth()->user()->hasRole('supervisor', 'admin'))
                        <section class="space-y-4 rounded-2xl border border-sky-200 bg-sky-50/60 p-4 shadow-sm sm:p-5">
                            <div>
                                <h2 class="font-semibold text-slate-900">Toleransi juru kunci</h2>
                                <p class="mt-1 text-sm leading-6 text-slate-700">Waktu juru kunci dibaca otomatis dari fingerprint. SPV dapat mengoreksi jam secara manual per outlet dan tanggal bila fingerprint tidak tercatat. Jika jam manual menunjukkan juru kunci terlambat, keterlambatan staf shift 1 pada tanggal itu tidak dihitung sebagai telat dan alasannya ditampilkan di riwayat presensi.</p>
                            </div>
                            <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="grid gap-3 rounded-xl bg-white p-4 sm:grid-cols-2 xl:grid-cols-4">
                                @csrf
                                <input type="hidden" name="request_type" value="keyholder_tolerance">
                                <input type="hidden" name="tolerance_action" value="save">
                                <label class="text-sm font-medium text-slate-700">Outlet
                                    <select name="tolerance_outlet_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2.5 font-normal">
                                        <option value="">Pilih outlet</option>
                                        @foreach ($attendanceOutlets as $outlet)
                                            <option value="{{ $outlet->id }}" @selected(old('tolerance_outlet_id', $defaultImportOutletId) === $outlet->id)>{{ $outlet->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('tolerance_outlet_id')<span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm font-medium text-slate-700">Tanggal toleransi
                                    <input name="work_date" type="date" required value="{{ old('work_date') }}" class="mt-1 block w-full rounded-lg border border-slate-300 p-2.5 font-normal">
                                    @error('work_date')<span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm font-medium text-slate-700">Jam juru kunci manual <span class="font-normal text-slate-500">(opsional)</span>
                                    <input name="manual_punch_time" type="time" value="{{ old('manual_punch_time') }}" class="mt-1 block w-full rounded-lg border border-slate-300 p-2.5 font-normal">
                                    @error('manual_punch_time')<span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>@enderror
                                </label>
                                <div class="flex items-end">
                                    <button class="w-full rounded-lg bg-sky-700 px-4 py-2.5 font-semibold text-white hover:bg-sky-800">Simpan tanggal</button>
                                </div>
                            </form>
                            @if ($keyholderToleranceRules->isNotEmpty())
                                <div class="space-y-2">
                                    @foreach ($keyholderToleranceRules as $rule)
                                        <div class="grid items-end gap-2 rounded-xl bg-white p-3 sm:grid-cols-[1fr_1.2fr_1fr_auto]">
                                            <p class="text-sm font-medium text-slate-800">{{ $rule->outlet_name }} · {{ \Carbon\Carbon::parse($rule->work_date)->locale('id')->translatedFormat('d F Y') }}</p>
                                            <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="contents">
                                                @csrf
                                                <input type="hidden" name="request_type" value="keyholder_tolerance">
                                                <input type="hidden" name="tolerance_action" value="save">
                                                <input type="hidden" name="tolerance_outlet_id" value="{{ $rule->outlet_id }}">
                                                <input type="hidden" name="work_date" value="{{ $rule->work_date }}">
                                                <label class="text-xs font-medium text-slate-600">Jam juru kunci manual
                                                    <input name="manual_punch_time" type="time" value="{{ $rule->manual_punch_time ? substr($rule->manual_punch_time, 0, 5) : '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 p-2 text-sm font-normal">
                                                </label>
                                                <button class="rounded-lg border border-sky-300 px-3 py-2 text-sm font-semibold text-sky-800 hover:bg-sky-50">Perbarui</button>
                                            </form>
                                            <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}"
                                                data-swal-confirm="Hapus toleransi tanggal ini?">
                                                @csrf
                                                <input type="hidden" name="request_type" value="keyholder_tolerance">
                                                <input type="hidden" name="tolerance_action" value="delete">
                                                <input type="hidden" name="tolerance_outlet_id" value="{{ $rule->outlet_id }}">
                                                <input type="hidden" name="work_date" value="{{ $rule->work_date }}">
                                                <button class="rounded-lg border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Hapus</button>
                                            </form>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <p class="rounded-lg bg-white p-3 text-sm text-slate-500">Belum ada tanggal toleransi untuk periode ini.</p>
                            @endif
                        </section>
                    @endif
                    <form x-ref="attendanceFilters" method="GET" action="{{ route('hr.operations.index', ['module' => 'attendance']) }}" class="grid min-w-0 grid-cols-1 gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 sm:p-5 xl:grid-cols-12">
                        <input type="hidden" name="month" value="{{ $month }}">
                        <input type="hidden" name="year" value="{{ $year }}">
                        @if ($attendanceExportOutletId)
                            <input type="hidden" name="import_outlet_id" value="{{ $attendanceExportOutletId }}">
                        @endif
                        <label class="min-w-0 text-xs font-medium text-slate-600 sm:col-span-2 xl:col-span-3">Cari nama / ID
                            <input name="attendance_search" type="search" value="{{ $attendanceFilters['search'] }}" placeholder="Ketik nama, no. karyawan..." autocomplete="off"
                                @input.debounce.400ms="$refs.attendanceFilters.requestSubmit()"
                                class="mt-1 block w-full min-w-0 rounded-lg border border-slate-300 p-2.5 text-sm">
                        </label>
                        <label class="min-w-0 text-xs font-medium text-slate-600 xl:col-span-2">Dari tanggal
                            <input name="date_from" type="date" value="{{ $attendanceFilters['date_from'] }}" @change="$refs.attendanceFilters.requestSubmit()" class="mt-1 block w-full min-w-0 rounded-lg border border-slate-300 p-2.5 text-sm">
                        </label>
                        <label class="min-w-0 text-xs font-medium text-slate-600 xl:col-span-2">Sampai tanggal
                            <input name="date_to" type="date" value="{{ $attendanceFilters['date_to'] }}" @change="$refs.attendanceFilters.requestSubmit()" class="mt-1 block w-full min-w-0 rounded-lg border border-slate-300 p-2.5 text-sm">
                        </label>
                        <label class="min-w-0 text-xs font-medium text-slate-600 xl:col-span-2">Status presensi
                            <select name="attendance_status" @change="$refs.attendanceFilters.requestSubmit()" class="mt-1 block w-full min-w-0 rounded-lg border border-slate-300 bg-white p-2.5 text-sm">
                                <option value="">Semua status</option>
                                <option value="present" @selected($attendanceFilters['status'] === 'present')>Hadir</option>
                                <option value="forgot_finger" @selected($attendanceFilters['status'] === 'forgot_finger')>Lupa fingerprint</option>
                                <option value="late" @selected($attendanceFilters['status'] === 'late')>Terlambat</option>
                            </select>
                        </label>
                        @if (in_array($role, ['admin', 'manager', 'supervisor'], true))
                            <label class="min-w-0 text-xs font-medium text-slate-600 xl:col-span-2">Outlet
                                <select name="attendance_outlet_id" @change="$refs.attendanceFilters.requestSubmit()" class="mt-1 block w-full min-w-0 rounded-lg border border-slate-300 bg-white p-2.5 text-sm">
                                    <option value="">Semua outlet</option>
                                    @foreach ($attendanceOutlets as $outlet)
                                        <option value="{{ $outlet->id }}" @selected($attendanceFilters['outlet_id'] === $outlet->id)>{{ $outlet->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        <div class="flex min-w-0 items-end xl:col-span-1">
                            <a href="{{ route('hr.operations.index', ['module' => 'attendance', 'month' => $month, 'year' => $year]) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-center text-sm text-slate-700">Reset</a>
                        </div>
                        <p class="text-xs text-slate-500 sm:col-span-2 xl:col-span-12">Filter diterapkan otomatis saat nilainya diubah.</p>
                    </form>
                    @if ($role === 'manager')
                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><p class="text-sm text-slate-500">Log ditampilkan oleh filter</p><p class="mt-1 text-2xl font-bold">{{ number_format((int) $attendanceSummary['total']) }}</p></article>
                            <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><p class="text-sm text-slate-500">Staf tercatat</p><p class="mt-1 text-2xl font-bold">{{ number_format((int) $attendanceSummary['employees']) }}</p></article>
                            <article class="rounded-xl border border-amber-200 bg-amber-50 p-4 shadow-sm"><p class="text-sm text-amber-800">Log terlambat</p><p class="mt-1 text-2xl font-bold text-amber-900">{{ number_format((int) $attendanceSummary['late']) }}</p></article>
                            <article class="rounded-xl border border-rose-200 bg-rose-50 p-4 shadow-sm"><p class="text-sm text-rose-800">Finger tidak lengkap</p><p class="mt-1 text-2xl font-bold text-rose-900">{{ number_format((int) $attendanceSummary['incomplete']) }}</p></article>
                        </div>
                    @endif
                    <div class="rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="font-semibold">Log presensi</h2>
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-xs text-slate-500">{{ $logs->total() }} catatan · maksimal 50 per halaman</p>
                                @if (in_array($role, ['admin', 'manager', 'supervisor'], true))
                                    @if ($attendanceExportOutletId)
                                        <a href="{{ route('hr.operations.attendance.export', [
                                            'month' => $month,
                                            'year' => $year,
                                            'outlet_id' => $attendanceExportOutletId,
                                            'date_from' => $attendanceFilters['date_from'],
                                            'date_to' => $attendanceFilters['date_to'],
                                        ]) }}" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">
                                            Ekspor semua presensi (Excel) · {{ $attendanceOutlets->firstWhere('id', $attendanceExportOutletId)?->name ?? 'outlet terpilih' }}
                                        </a>
                                        <p class="w-full text-right text-[11px] text-slate-500">Mencakup semua staf dan seluruh halaman; pencarian nama/status tidak membatasi ekspor.</p>
                                    @else
                                        <span class="rounded-lg border border-slate-200 px-3 py-2 text-xs text-slate-500">Pilih outlet untuk ekspor semua presensi</span>
                                    @endif
                                @endif
                            </div>
                        </div>
                        @if ($role === 'supervisor')
                            <div class="space-y-3">
                                @forelse ($logs as $log)
                                    @php
                                        $punchTimes = collect(json_decode($log->punches, true) ?: [])
                                            ->map(fn ($time) => substr((string) $time, 0, 8))
                                            ->filter()
                                            ->values();
                                        $shiftMismatch = $log->shift_mismatch;
                                    @endphp
                                    <article class="rounded-xl border border-slate-200 p-4 {{ $log->late_minutes > 0 ? 'border-l-4 border-l-amber-400 bg-amber-50/40' : 'bg-white' }}">
                                        <div class="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <h3 class="font-semibold text-slate-900">{{ $log->full_name }}</h3>
                                                <p class="mt-1 text-sm text-slate-500">{{ \Carbon\Carbon::parse($log->work_date)->locale('id')->translatedFormat('l, d F Y') }}</p>
                                            </div>
                                            <div class="flex flex-wrap gap-2">
                                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $log->absence_status === 'forgot_finger' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800' }}">
                                                    {{ $log->absence_status === 'forgot_finger' ? 'Finger tidak lengkap · 4 jam' : 'Hadir' }}
                                                </span>
                                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $log->exception_type === 'keyholder_delay' && $log->exception_confirmed ? 'bg-rose-100 text-rose-800' : ($log->late_minutes > 0 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700') }}">
                                                    @if ($log->exception_type === 'keyholder_delay' && $log->exception_confirmed)
                                                        Telat dikecualikan · juru kunci
                                                    @else
                                                        Telat {{ $log->late_minutes }} menit
                                                    @endif
                                                </span>
                                            </div>
                                        </div>
                                        <div class="mt-4 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
                                            <div>
                                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Punch masuk / pulang</p>
                                                <div class="mt-2 flex flex-wrap gap-1.5">
                                                    @forelse ($punchTimes as $time)
                                                        <span class="rounded-md bg-slate-100 px-2 py-1 font-mono text-xs text-slate-700">{{ $time }}</span>
                                                    @empty
                                                        <span class="text-sm text-slate-400">Tidak ada data punch</span>
                                                    @endforelse
                                                </div>
                                            </div>
                                            <div>
                                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Jam kerja & shift</p>
                                                <p class="mt-2 text-sm font-medium text-slate-800">Durasi tercatat: {{ $log->work_hours }} jam</p>
                                                @if ($log->overtime_shift_code)
                                                    <p class="mt-1 text-sm text-slate-700">Shift pengganti yang ditugaskan: Shift {{ $log->overtime_shift_code }}</p>
                                                    @if ($log->overtime_replacement_name)
                                                        <p class="mt-1 text-sm text-amber-800">Menggantikan: {{ $log->overtime_replacement_name }}</p>
                                                    @endif
                                                    <p class="mt-1 text-xs text-slate-500">Jadwal pribadi: {{ $log->scheduled_shift_code ?: 'belum diatur' }}</p>
                                                @else
                                                    <p class="mt-1 text-sm text-slate-700">Rencana dari jadwal Leader: {{ $log->scheduled_shift_code ? 'Shift '.$log->scheduled_shift_code : 'belum diatur' }}</p>
                                                @endif
                                                <p class="mt-1 text-[11px] text-slate-500">Hasil fingerprint dicocokkan dari jam punch masuk dan pulang.</p>
                                                @if ($log->worked_shift_code)
                                                    <p class="mt-1 text-xs {{ $shiftMismatch ? 'font-semibold text-amber-700' : 'text-emerald-700' }}">
                                                        Hasil fingerprint: Shift {{ $log->worked_shift_code }} · {{ $log->verified_shift_code ? 'dikonfirmasi SPV' : 'terdeteksi otomatis' }}
                                                    </p>
                                                    @if ($shiftMismatch)
                                                        <p class="mt-1 text-xs font-medium text-amber-700">
                                                            Hasil fingerprint berbeda dari {{ $log->overtime_shift_code ? 'shift pengganti yang ditugaskan' : 'rencana Leader' }}.
                                                        </p>
                                                    @endif
                                                @elseif ($log->shift_review_required)
                                                    <p class="mt-1 text-xs font-medium text-amber-700">Hasil fingerprint belum dapat dipastikan; lembur menunggu konfirmasi SPV.</p>
                                                    <form method="POST" action="{{ route('hr.operations.action', ['module' => 'attendance', 'id' => $log->id]) }}" class="mt-2 flex flex-wrap items-center gap-2">
                                                        @csrf
                                                        <input type="hidden" name="action" value="verify-work-shift">
                                                        <select name="verified_shift_code" required class="min-w-0 rounded-lg border border-amber-300 bg-white p-2 text-sm">
                                                            <option value="">Pilih hasil shift fingerprint</option>
                                                            <option value="1">Shift 1</option>
                                                            <option value="MIDDLE">Middle</option>
                                                            <option value="2">Shift 2</option>
                                                        </select>
                                                        <button class="rounded-lg bg-amber-500 px-3 py-2 text-xs font-semibold text-white">Simpan & hitung ulang</button>
                                                    </form>
                                                @else
                                                    <p class="mt-1 text-xs text-slate-500">
                                                        @if ($log->scheduled_shift_code)
                                                            Shift fingerprint belum dapat ditentukan (butuh minimal 2 punch).
                                                        @else
                                                            Jadwal Leader untuk staf dan tanggal ini belum diatur, jadi perbandingan shift belum tersedia.
                                                        @endif
                                                    </p>
                                                @endif
                                            </div>
                                        </div>
                                        @if ($log->manual_adjusted_at)
                                            <p class="mt-3 rounded-lg bg-violet-50 px-3 py-2 text-xs text-violet-900">
                                                Dikoreksi manual{{ $log->manual_adjustment_reason ? ': '.$log->manual_adjustment_reason : '' }}
                                            </p>
                                        @endif
                                        <details class="mt-3 rounded-xl border border-sky-200 bg-sky-50/60 p-3">
                                            <summary class="cursor-pointer text-sm font-semibold text-sky-900">Koreksi manual presensi</summary>
                                            <form method="POST" action="{{ route('hr.operations.action', ['module' => 'attendance', 'id' => $log->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-2">
                                                @csrf
                                                <input type="hidden" name="action" value="manual-correction">
                                                <label class="text-xs font-medium text-slate-700">Jam masuk
                                                    <input name="punch_in" type="time" value="{{ $punchTimes->first() ? substr($punchTimes->first(), 0, 5) : '' }}" class="mt-1 w-full rounded-lg border p-2 text-sm">
                                                </label>
                                                <label class="text-xs font-medium text-slate-700">Jam pulang
                                                    <input name="punch_out" type="time" value="{{ $punchTimes->last() ? substr($punchTimes->last(), 0, 5) : '' }}" class="mt-1 w-full rounded-lg border p-2 text-sm">
                                                </label>
                                                <label class="text-xs font-medium text-slate-700">Jam kerja
                                                    <input name="work_hours" type="number" min="0" max="24" step="0.25" required value="{{ $log->work_hours }}" class="mt-1 w-full rounded-lg border p-2 text-sm">
                                                </label>
                                                <label class="text-xs font-medium text-slate-700">Menit terlambat
                                                    <input name="late_minutes" type="number" min="0" max="1440" required value="{{ $log->late_minutes }}" class="mt-1 w-full rounded-lg border p-2 text-sm">
                                                </label>
                                                <label class="text-xs font-medium text-slate-700">Status fingerprint
                                                    <select name="absence_status" required class="mt-1 w-full rounded-lg border bg-white p-2 text-sm">
                                                        <option value="present" @selected($log->absence_status === 'present')>Lengkap / hadir</option>
                                                        <option value="forgot_finger" @selected($log->absence_status === 'forgot_finger')>Fingerprint tidak lengkap</option>
                                                    </select>
                                                </label>
                                                <label class="text-xs font-medium text-slate-700 sm:col-span-2">Alasan koreksi
                                                    <textarea name="adjustment_reason" required maxlength="2000" rows="2" class="mt-1 w-full rounded-lg border p-2 text-sm">{{ $log->manual_adjustment_reason }}</textarea>
                                                </label>
                                                <p class="rounded-lg bg-white p-2 text-xs leading-5 text-slate-600 sm:col-span-2">Perubahan dicatat di riwayat audit dan tidak ditimpa saat file fingerprint diimpor ulang. Presensi yang payroll-nya sudah disetujui/dibayar terkunci.</p>
                                                <button class="rounded-lg bg-sky-700 px-3 py-2 text-sm font-semibold text-white sm:col-span-2">Simpan koreksi & hitung ulang payroll</button>
                                            </form>
                                        </details>
                                        @if (in_array($log->exception_type, ['opening_delay', 'keyholder_delay'], true) || $log->exception_confirmed || $log->warning_suggestion)
                                            <div class="mt-4 grid gap-3 border-t border-slate-100 pt-3 sm:grid-cols-2">
                                                <div>
                                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pengecualian</p>
                                                    <p class="mt-1 text-sm text-slate-700">
                                                        @if ($log->exception_type === 'keyholder_delay')
                                                            @if ($log->exception_confirmed)
                                                                Keterlambatan juru kunci terkonfirmasi; telat staf shift 1 tidak dihitung.
                                                            @else
                                                                Toleransi shift 1 berdasarkan waktu juru kunci{{ $log->exception_confirmed ? ' · masih dalam batas 06.45' : ' · keterlambatan setelah 06.45 tetap dievaluasi' }}
                                                            @endif
                                                        @elseif ($log->exception_type === 'opening_delay')
                                                            Toleransi buka outlet berdasarkan punch juru kunci{{ $log->exception_confirmed ? ' · dikonfirmasi' : ' · keterlambatan setelah toleransi tetap dievaluasi' }}
                                                        @elseif ($log->exception_confirmed)
                                                            {{ strtoupper($log->exception_type) }} · Ganti {{ $log->makeup_minutes }} menit
                                                        @else
                                                            —
                                                        @endif
                                                    </p>
                                                </div>
                                                <div>
                                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Saran SP</p>
                                                    <p class="mt-1 text-sm text-slate-700">{{ $log->warning_suggestion ?: '—' }}</p>
                                                </div>
                                            </div>
                                        @endif
                                    </article>
                                @empty
                                    <p class="rounded-lg bg-slate-50 p-4 text-center text-sm text-slate-500">Tidak ada log yang cocok dengan filter.</p>
                                @endforelse
                            </div>
                        @else
                        <table class="w-full min-w-[1200px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase"><th class="p-2">Staf</th>@if ($role === 'manager')<th class="p-2">Outlet</th>@endif<th class="p-2">Tanggal</th><th class="p-2">Punch</th><th class="p-2">Telat (menit)</th><th class="p-2">Jam kerja</th><th class="p-2">Status</th><th class="p-2">Pengecualian</th><th class="p-2">Saran SP</th></tr></thead>
                            <tbody>
                                @forelse ($logs as $log)
                                    @php
                                        $shiftMismatch = $log->shift_mismatch;
                                    @endphp
                                    <tr class="border-b {{ $log->late_minutes > 0 ? 'bg-amber-50' : '' }}">
                                        <td class="p-2">{{ $log->full_name }}</td>@if ($role === 'manager')<td class="p-2">{{ $log->outlet_name ?: '—' }}</td>@endif<td class="p-2">{{ $log->work_date }}</td><td class="p-2">{{ implode(', ', json_decode($log->punches, true) ?: []) }}</td>                                        <td class="p-2">
                                            @if ($log->exception_type === 'keyholder_delay' && $log->exception_confirmed)
                                                Dikecualikan · juru kunci
                                            @else
                                                {{ $log->late_minutes }}
                                            @endif
                                        </td>
                                        <td class="p-2">
                                            <div>{{ $log->work_hours }} jam tercatat</div>
                                            @if ($log->overtime_shift_code)
                                                <div class="mt-1 text-xs text-slate-700">Shift pengganti yang ditugaskan: Shift {{ $log->overtime_shift_code }}</div>
                                                @if ($log->overtime_replacement_name)
                                                    <div class="mt-1 text-xs text-amber-800">Menggantikan: {{ $log->overtime_replacement_name }}</div>
                                                @endif
                                                <div class="mt-1 text-xs text-slate-500">Jadwal pribadi: {{ $log->scheduled_shift_code ?: 'belum diatur' }}</div>
                                            @else
                                                <div class="mt-1 text-xs text-slate-600">Rencana Leader: {{ $log->scheduled_shift_code ? 'Shift '.$log->scheduled_shift_code : 'belum diatur' }}</div>
                                            @endif
                                            @if ($log->worked_shift_code)
                                                <div class="mt-1 text-xs {{ $shiftMismatch ? 'font-semibold text-amber-700' : 'text-emerald-700' }}">
                                                    Hasil fingerprint: Shift {{ $log->worked_shift_code }} · {{ $log->verified_shift_code ? 'dikonfirmasi SPV' : 'terdeteksi otomatis' }}
                                                </div>
                                                @if ($shiftMismatch)
                                                    <div class="mt-1 text-xs font-medium text-amber-700">
                                                        Hasil fingerprint berbeda dari {{ $log->overtime_shift_code ? 'shift pengganti yang ditugaskan' : 'rencana Leader' }}.
                                                    </div>
                                                @endif
                                            @elseif ($log->shift_review_required)
                                                <div class="mt-1 text-xs font-medium text-amber-700">Hasil fingerprint belum dapat dipastikan; lembur menunggu konfirmasi SPV.</div>
                                            @else
                                                <div class="mt-1 text-xs text-slate-500">
                                                    @if ($log->scheduled_shift_code)
                                                        Shift fingerprint belum dapat ditentukan (butuh minimal 2 punch).
                                                    @else
                                                        Jadwal Leader untuk staf dan tanggal ini belum diatur, jadi perbandingan shift belum tersedia.
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td class="p-2">{{ $log->absence_status === 'forgot_finger' ? 'Finger tidak lengkap · dihitung 4 jam' : 'Hadir' }}</td>
                                        <td class="p-2">
                                            @if ($log->exception_type === 'keyholder_delay' && $log->exception_confirmed)
                                                Keterlambatan juru kunci terkonfirmasi; telat staf shift 1 tidak dihitung.
                                            @elseif ($log->exception_type === 'keyholder_delay')
                                                Toleransi shift 1 berdasarkan waktu juru kunci{{ $log->exception_confirmed ? ' · masih dalam batas 06.45' : ' · keterlambatan setelah 06.45 tetap dievaluasi' }}
                                            @elseif ($log->exception_type === 'opening_delay')
                                                Toleransi buka outlet berdasarkan punch juru kunci{{ $log->exception_confirmed ? ' · dikonfirmasi' : ' · keterlambatan setelah toleransi tetap dievaluasi' }}
                                            @elseif ($log->exception_confirmed)
                                                {{ strtoupper($log->exception_type) }} · Ganti {{ $log->makeup_minutes }} menit
                                            @else
                                                —
                                            @endif
                                        </td><td class="p-2">{{ $log->warning_suggestion ?: '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ $role === 'manager' ? 9 : 8 }}" class="p-4 text-center text-slate-500">Tidak ada log yang cocok dengan filter.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        @endif
                        <div class="mt-4 overflow-x-auto">{{ $logs->links() }}</div>
                    </div>
                    <div class="rounded-2xl bg-white p-5 shadow-sm">
                        <h2 class="mb-3 font-semibold">Riwayat import</h2>
                        @forelse ($imports as $import)
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b py-2 text-sm">
                                <span>{{ $import->original_name }} · {{ $import->outlet_name ?: 'Outlet lama tidak tercatat' }} · {{ $months[$import->period_month] }} {{ $import->period_year }} · {{ $import->rows_total }} catatan harian</span>
                                <a class="font-medium text-sky-700 hover:underline"
                                    href="{{ route('hr.operations.index', ['module' => 'attendance', 'month' => $import->period_month, 'year' => $import->period_year, 'import_outlet_id' => $import->outlet_id]) }}">
                                    Tampilkan data
                                </a>
                            </div>
                        @empty
                            <p class="text-sm text-slate-500">Belum ada import.</p>
                        @endforelse
                    </div>
                </section>
            @elseif ($module === 'approvals')
                <form method="GET" data-auto-submit class="mb-6 grid gap-2 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-7">
                    <input type="date" name="approval_date_from" value="{{ $approvalFilters['date_from'] }}" aria-label="Tanggal mulai" class="min-w-0 rounded-lg border p-2 text-sm">
                    <input type="date" name="approval_date_to" value="{{ $approvalFilters['date_to'] }}" aria-label="Tanggal akhir" class="min-w-0 rounded-lg border p-2 text-sm">
                    <select name="approval_outlet_id" class="min-w-0 rounded-lg border p-2 text-sm"><option value="">Semua outlet</option>@foreach ($approvalOutlets as $outlet)<option value="{{ $outlet->id }}" @selected($approvalFilters['outlet_id'] === $outlet->id)>{{ $outlet->name }}</option>@endforeach</select>
                    <select name="approval_division_id" class="min-w-0 rounded-lg border p-2 text-sm"><option value="">Semua divisi</option>@foreach ($approvalDivisions as $division)<option value="{{ $division->id }}" @selected($approvalFilters['division_id'] === $division->id)>{{ $division->name }}</option>@endforeach</select>
                    <select name="approval_status" class="min-w-0 rounded-lg border p-2 text-sm">
                        <option value="all" @selected($approvalFilters['status'] === 'all')>Semua status</option>
                        <option value="pending" @selected($approvalFilters['status'] === 'pending')>Menunggu</option>
                        <option value="approved" @selected($approvalFilters['status'] === 'approved')>Disetujui</option>
                        <option value="rejected" @selected($approvalFilters['status'] === 'rejected')>Ditolak</option>
                    </select>
                    <input type="search" name="approval_search" value="{{ $approvalFilters['search'] }}" placeholder="Cari nama, outlet, divisi, atau detail laporan" class="min-w-0 rounded-lg border p-2 text-sm">
                    <div class="flex items-center justify-between gap-2 xl:col-span-7">
                        <span class="text-xs text-slate-500">Filter berlaku untuk jadwal shift, maintenance, briefing, libur, dan pengecualian presensi.</span>
                        <a href="{{ route('hr.operations.index', ['module' => 'approvals']) }}" class="shrink-0 rounded-lg border px-3 py-2 text-sm">Reset</a>
                    </div>
                </form>
                <section class="mb-6 space-y-4 rounded-2xl bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold">Pengajuan jadwal shift bulanan</h2>
                        <span class="text-sm text-slate-500">{{ $scheduleSubmissions->total() }} pengajuan</span>
                    </div>
                    @forelse ($scheduleSubmissions as $submission)
                        @php
                            $submissionStatusClass = match ($submission->status) {
                                'approved' => 'bg-emerald-100 text-emerald-800',
                                'rejected' => 'bg-red-100 text-red-800',
                                default => 'bg-amber-100 text-amber-800',
                            };
                        @endphp
                        <article class="rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                            <header class="flex flex-col gap-4 border-b border-slate-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="text-sm font-medium uppercase tracking-wide text-slate-500">Periode jadwal</p>
                                    <h3 class="mt-1 text-xl font-bold text-slate-900">
                                        @if ($submission->period_type === 'weekly')
                                            Mingguan · {{ \Carbon\Carbon::parse($submission->period_start)->format('d/m/Y') }}–{{ \Carbon\Carbon::parse($submission->period_end)->format('d/m/Y') }}
                                        @else
                                            Bulanan · {{ $months[$submission->period_month] }} {{ $submission->period_year }}
                                        @endif
                                    </h3>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full px-3 py-1.5 text-sm font-bold {{ $submissionStatusClass }}">{{ strtoupper($submission->status) }}</span>
                                    @if ($submission->status === 'pending')
                                        <form method="POST" action="{{ route('hr.operations.action', ['module' => 'approvals', 'id' => $submission->id]) }}">
                                            @csrf
                                            <input type="hidden" name="type" value="staff_schedule_submissions">
                                            <button name="action" value="approve" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">ACC jadwal</button>
                                        </form>
                                        <details class="relative">
                                            <summary class="cursor-pointer rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Tolak</summary>
                                            <form method="POST" action="{{ route('hr.operations.action', ['module' => 'approvals', 'id' => $submission->id]) }}" class="mt-2 w-80 max-w-full space-y-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                                                @csrf
                                                <input type="hidden" name="type" value="staff_schedule_submissions">
                                                <label class="block text-sm font-medium text-slate-700">Alasan penolakan
                                                    <textarea name="decision_note" required maxlength="2000" rows="3" placeholder="Jelaskan bagian jadwal yang perlu diperbaiki" class="mt-1 w-full rounded-lg border border-slate-300 p-2 text-sm"></textarea>
                                                </label>
                                                <button name="action" value="reject" class="w-full rounded-lg bg-red-600 px-3 py-2 text-sm font-semibold text-white">Kirim penolakan</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            </header>
                            @if ($submission->status === 'rejected' && $submission->decision_note)
                                <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900">
                                    <span class="font-semibold">Alasan penolakan:</span> {{ $submission->decision_note }}
                                </div>
                            @endif
                            <dl class="grid gap-4 py-4 text-base sm:grid-cols-2 2xl:grid-cols-3">
                                <div>
                                    <dt class="text-sm font-medium text-slate-500">Pengaju</dt>
                                    <dd class="mt-1 font-semibold text-slate-900">{{ $submission->submitter_name }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-slate-500">Outlet</dt>
                                    <dd class="mt-1 font-semibold text-slate-900">{{ $submission->outlet_name }}</dd>
                                </div>
                                <div>
                                    <dt class="text-sm font-medium text-slate-500">Divisi · jumlah jadwal</dt>
                                    <dd class="mt-1 font-semibold text-slate-900">{{ $submission->division_name }} · {{ $submission->schedule_count }} jadwal</dd>
                                </div>
                            </dl>
                            <details open class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                                <summary class="cursor-pointer bg-slate-100 px-4 py-3 text-base font-semibold text-slate-800">
                                    Tampilan jadwal per staf · {{ $submission->schedule_count }} shift
                                </summary>
                                @php
                                    $submissionPeriodStart = \Carbon\Carbon::parse($submission->period_start);
                                    $submissionDayCount = (int) $submissionPeriodStart->diffInDays(\Carbon\Carbon::parse($submission->period_end)) + 1;
                                    $submissionWeekdays = [1 => 'SEN', 2 => 'SEL', 3 => 'RAB', 4 => 'KAM', 5 => 'JUM', 6 => 'SAB', 7 => 'MIN'];
                                    $submissionEmployees = collect($scheduleSubmissionRows[$submission->id] ?? [])
                                        ->groupBy('employee_id')
                                        ->sortBy(fn ($rows) => mb_strtolower($rows->first()->full_name));
                                @endphp
                                <div class="overflow-x-auto">
                                    <table class="w-max min-w-full border-collapse text-center text-xs">
                                        <thead>
                                            <tr class="bg-slate-900 text-white">
                                                <th class="sticky left-0 z-20 min-w-[12rem] bg-slate-900 p-3 text-left">NAMA / DIVISI</th>
                                                @for ($dayOffset = 0; $dayOffset < $submissionDayCount; $dayOffset++)
                                                    @php $columnDate = $submissionPeriodStart->copy()->addDays($dayOffset); @endphp
                                                    <th class="min-w-[5.5rem] px-2 py-2.5">
                                                        <span class="block">{{ $submissionWeekdays[$columnDate->dayOfWeekIso] }}</span>
                                                        <span class="mt-1 block text-[11px] font-normal text-slate-300">{{ $columnDate->format('d/m') }}</span>
                                                    </th>
                                                @endfor
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-200 bg-white">
                                            <tr class="bg-slate-100">
                                                <th colspan="{{ $submissionDayCount + 1 }}" class="p-2 text-left font-bold uppercase text-slate-800">{{ $submission->division_name }}</th>
                                            </tr>
                                            @foreach ($submissionEmployees as $employeeScheduleRows)
                                                @php
                                                    $employeeSchedule = $employeeScheduleRows->first();
                                                    $employeeSchedulesByDate = $employeeScheduleRows->keyBy(fn ($row) => \Carbon\Carbon::parse($row->work_date)->toDateString());
                                                @endphp
                                                <tr class="text-slate-800">
                                                    <th class="sticky left-0 z-10 min-w-[12rem] border-r border-slate-200 bg-white p-3 text-left font-semibold">{{ $employeeSchedule->full_name }}</th>
                                                    @for ($dayOffset = 0; $dayOffset < $submissionDayCount; $dayOffset++)
                                                        @php
                                                            $columnDate = $submissionPeriodStart->copy()->addDays($dayOffset);
                                                            $scheduleItem = $employeeSchedulesByDate->get($columnDate->toDateString());
                                                            $shiftLabel = $scheduleItem ? match ($scheduleItem->shift_code) {
                                                                '1' => 'Shift 1',
                                                                '2' => 'Shift 2',
                                                                'MIDDLE' => 'Middle',
                                                                'OFF' => 'OFF',
                                                                'IZIN' => 'IZIN',
                                                                'CUTI' => 'CUTI',
                                                                default => $scheduleItem->shift_code,
                                                            } : null;
                                                            $isUnavailable = in_array($scheduleItem?->shift_code, ['OFF', 'IZIN', 'CUTI'], true);
                                                        @endphp
                                                        <td class="min-w-[5.5rem] border-b border-slate-200 p-1.5 {{ $isUnavailable ? 'bg-red-100 text-red-800' : '' }}">
                                                            @if ($scheduleItem)
                                                                <span class="block whitespace-nowrap font-medium">{{ $shiftLabel }}</span>
                                                                @if ((int) $scheduleItem->cashier_count > 0)
                                                                    <span class="mt-0.5 block text-[10px]">{{ $scheduleItem->cashier_count }} kasir</span>
                                                                @endif
                                                                @if ($scheduleItem->warehouse_duty)
                                                                    <span class="mt-0.5 block text-[10px] font-medium">Piket</span>
                                                                @endif
                                                                @if ($scheduleItem->notes)
                                                                    <span class="mt-0.5 block max-w-24 truncate text-[10px]" title="{{ $scheduleItem->notes }}">{{ $scheduleItem->notes }}</span>
                                                                @endif
                                                            @else
                                                                <span class="text-slate-300">—</span>
                                                            @endif
                                                        </td>
                                                    @endfor
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        </article>
                    @empty
                        <p class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-base text-slate-500">Belum ada pengajuan jadwal shift yang cocok dengan filter.</p>
                    @endforelse
                    <div class="mt-4">{{ $scheduleSubmissions->links() }}</div>
                </section>
                @foreach (['maintenance' => 'Riwayat laporan maintenance', 'briefings' => 'Riwayat briefing · progres dan bukti', 'leave_requests' => 'Riwayat pengajuan libur'] as $type => $label)
                    <section class="mb-6 overflow-x-auto rounded-2xl bg-white p-5 shadow-sm">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="font-semibold">{{ $label }}</h2>
                            <span class="text-xs text-slate-500">{{ $type === 'maintenance' ? $maintenance->total() : ($type === 'briefings' ? $briefings->total() : $leave_requests->total()) }} catatan</span>
                        </div>
                        <table class="w-full min-w-[900px] text-left text-sm"><thead><tr class="border-b text-xs uppercase"><th class="p-2">Tanggal</th><th class="p-2">Pengaju / staf</th><th class="p-2">Outlet / divisi</th><th class="p-2">Detail / progres</th><th class="p-2">Aksi / status</th></tr></thead><tbody>
                        @php $records = ${$type}; @endphp
                        @forelse (${$type} as $item)
                            @php
                                $detail = $type === 'maintenance' ? $item->item_name.' · '.$item->details : ($type === 'briefings' ? $item->point_brief : $item->reason);
                                $date = $type === 'leave_requests' ? $item->requested_date : ($type === 'briefings' ? $item->period_date : $item->reported_at);
                                $briefingItemsForApproval = $type === 'briefings' ? ($briefingItems[$item->id] ?? collect()) : collect();
                                $status = $type === 'leave_requests' ? $item->status : $item->approval_status;
                                $statusClass = match ($status) {
                                    'approved' => 'bg-emerald-100 text-emerald-800',
                                    'rejected' => 'bg-red-100 text-red-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                            @endphp
                            <tr class="border-b">
                                <td class="p-2">{{ $date }}</td>
                                <td class="p-2">{{ $type === 'leave_requests' ? $item->full_name : $item->submitter_name }}</td>
                                <td class="p-2">{{ $item->outlet_name }}<span class="block text-xs text-slate-500">{{ $item->division_name ?: 'Divisi belum diatur' }}</span></td>
                                <td class="p-2">
                                    @if ($type === 'maintenance')
                                        <span class="font-medium">{{ $item->item_name }}</span>
                                        @php
                                            $progressClass = match ($item->progress) {
                                                'completed' => 'bg-emerald-100 text-emerald-800',
                                                'process' => 'bg-sky-100 text-sky-800',
                                                default => 'bg-amber-100 text-amber-800',
                                            };
                                        @endphp
                                        <span class="mt-1 inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $progressClass }}">{{ strtoupper($item->progress) }}</span>
                                        <span class="mt-1 block">{{ $item->details }}</span>
                                        @if ($item->photo_path)
                                            <a class="mt-2 inline-block text-sky-700 underline" target="_blank" rel="noopener noreferrer" href="{{ asset('storage/'.$item->photo_path) }}">Lihat foto maintenance</a>
                                            <a class="mt-2 block w-fit" target="_blank" rel="noopener noreferrer" href="{{ asset('storage/'.$item->photo_path) }}"><img src="{{ asset('storage/'.$item->photo_path) }}" alt="Foto maintenance {{ $item->item_name }}" loading="lazy" class="h-24 w-24 rounded-lg border object-cover"></a>
                                        @endif
                                    @elseif ($type === 'briefings')
                                        <ol class="list-inside list-decimal space-y-2">
                                            @foreach ($briefingItemsForApproval as $point)
                                                <li>{{ $point->item_text }} <span class="text-xs font-medium {{ $point->is_completed ? 'text-emerald-700' : 'text-amber-700' }}">({{ $point->is_completed ? 'Selesai' : 'Belum selesai' }})</span>
                                                    @if ($point->progress_note)<div class="ml-5 text-xs text-slate-600">Progres: {{ $point->progress_note }}</div>@endif
                                                    @if (in_array($role, ['supervisor', 'manager', 'admin'], true))
                                                        <form method="POST" action="{{ route('hr.operations.action', ['module' => 'approvals', 'id' => $item->id]) }}" class="ml-5 mt-2 grid gap-2 sm:grid-cols-[auto_minmax(0,1fr)_auto] sm:items-center">
                                                            @csrf
                                                            <input type="hidden" name="type" value="briefing_points">
                                                            <input type="hidden" name="action" value="update-progress">
                                                            <input type="hidden" name="item_id" value="{{ $point->id }}">
                                                            <input type="hidden" name="is_completed" value="0">
                                                            <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="is_completed" value="1" @checked($point->is_completed)> Sudah selesai</label>
                                                            <input name="progress_note" value="{{ $point->progress_note }}" maxlength="5000" placeholder="Catatan progres (opsional)" class="rounded-lg border p-2 text-xs">
                                                            <button class="rounded-lg bg-slate-700 px-3 py-2 text-xs text-white">Simpan progres</button>
                                                        </form>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ol>
                                        <p class="mt-2 text-xs text-slate-600">Ringkasan: {{ $item->leader_progress }}</p>
                                        @if ($item->photo_path)<a class="mt-2 inline-block text-sky-700 underline" target="_blank" href="{{ asset('storage/'.$item->photo_path) }}">Lihat bukti foto</a>@endif
                                        @if ($item->notes)<p class="mt-1 text-xs text-slate-600">Keterangan: {{ $item->notes }}</p>@endif
                                    @else
                                        {{ strtoupper($item->request_type) }} · {{ $detail }}
                                        @if ($item->replacement_name)<span class="mt-1 block text-xs text-slate-500">Pengganti: {{ $item->replacement_name }}</span>@endif
                                    @endif
                                </td>
                                <td class="min-w-52 space-y-2 p-2">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ strtoupper($status) }}</span>
                                    @if ($status === 'rejected' && $item->decision_note)
                                        <p class="max-w-xs rounded-lg bg-red-50 p-2 text-xs leading-5 text-red-800"><span class="font-semibold">Alasan penolakan:</span> {{ $item->decision_note }}</p>
                                    @endif
                                    @if ($status === 'pending' && ($type !== 'leave_requests' || $role === 'supervisor'))
                                        <form method="POST" action="{{ route('hr.operations.action', ['module' => 'approvals', 'id' => $item->id]) }}">
                                            @csrf
                                            <input type="hidden" name="type" value="{{ $type === 'maintenance' ? 'maintenance_forms' : ($type === 'briefings' ? 'briefing_points' : 'leave_requests') }}">
                                            <button name="action" value="approve" class="rounded bg-emerald-600 px-3 py-1.5 text-white">ACC</button>
                                        </form>
                                        <details class="relative">
                                            <summary class="w-fit cursor-pointer list-none rounded bg-red-600 px-3 py-1.5 text-white">Tolak</summary>
                                            <form method="POST" action="{{ route('hr.operations.action', ['module' => 'approvals', 'id' => $item->id]) }}" class="mt-2 w-72 max-w-full space-y-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                                                @csrf
                                                <input type="hidden" name="type" value="{{ $type === 'maintenance' ? 'maintenance_forms' : ($type === 'briefings' ? 'briefing_points' : 'leave_requests') }}">
                                                <label class="block text-xs font-medium text-slate-700">Alasan penolakan
                                                    <textarea name="decision_note" required maxlength="2000" rows="3" placeholder="Jelaskan alasan pengajuan ditolak" class="mt-1 w-full rounded-lg border border-slate-300 p-2 text-sm"></textarea>
                                                </label>
                                                <button name="action" value="reject" class="w-full rounded bg-red-600 px-3 py-1.5 font-semibold text-white">Kirim penolakan</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @empty<tr><td colspan="5" class="p-3 text-slate-500">Tidak ada riwayat yang cocok dengan filter.</td></tr>@endforelse
                        </tbody></table>
                        <div class="mt-4">{{ $records->links() }}</div>
                    </section>
                @endforeach
                <section class="mb-6 overflow-x-auto rounded-2xl bg-white p-5 shadow-sm">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold">Riwayat pengecualian presensi</h2>
                        <span class="text-xs text-slate-500">{{ $exception_requests->total() }} catatan</span>
                    </div>
                    <table class="w-full min-w-[900px] text-left text-sm">
                        <thead><tr class="border-b text-xs uppercase"><th class="p-2">Tanggal shift</th><th class="p-2">Nama staf</th><th class="p-2">Outlet / divisi</th><th class="p-2">Jenis / alasan</th><th class="p-2">Bukti</th><th class="p-2">Aksi / status</th></tr></thead>
                        <tbody>
                            @forelse ($exception_requests as $item)
                                <tr class="border-b">
                                    <td class="p-2">{{ $item->work_date }}</td>
                                    <td class="p-2">{{ $item->full_name }}</td>
                                    <td class="p-2">{{ $item->outlet_name }}<span class="block text-xs text-slate-500">{{ $item->division_name ?: 'Divisi belum diatur' }}</span></td>
                                    <td class="p-2">{{ $item->exception_type === 'other' ? 'LAINNYA · '.$item->exception_type_detail : strtoupper($item->exception_type) }} · {{ $item->reason }}</td>
                                    <td class="p-2">@if ($item->evidence_path)<a class="text-sky-700 underline" target="_blank" href="{{ asset('storage/'.$item->evidence_path) }}">Lihat bukti</a>@else—@endif</td>
                                    <td class="p-2">
                                        @if ($item->status === 'pending')
                                            <form method="POST" action="{{ route('hr.operations.action', ['module' => 'approvals', 'id' => $item->id]) }}" class="mb-2">
                                                @csrf
                                                <input type="hidden" name="type" value="attendance_exceptions">
                                                <button name="action" value="approve" class="rounded bg-emerald-600 px-3 py-1.5 text-white">ACC</button>
                                            </form>
                                            <details class="relative">
                                                <summary class="w-fit cursor-pointer list-none rounded bg-red-600 px-3 py-1.5 text-white">Tolak</summary>
                                                <form method="POST" action="{{ route('hr.operations.action', ['module' => 'approvals', 'id' => $item->id]) }}" class="mt-2 w-72 max-w-full space-y-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                                                    @csrf
                                                    <input type="hidden" name="type" value="attendance_exceptions">
                                                    <label class="block text-xs font-medium text-slate-700">Alasan penolakan
                                                        <textarea name="decision_note" required maxlength="2000" rows="3" placeholder="Jelaskan alasan pengajuan ditolak" class="mt-1 w-full rounded-lg border border-slate-300 p-2 text-sm"></textarea>
                                                    </label>
                                                    <button name="action" value="reject" class="w-full rounded bg-red-600 px-3 py-1.5 font-semibold text-white">Kirim penolakan</button>
                                                </form>
                                            </details>
                                        @else
                                            <span class="text-xs font-semibold">{{ strtoupper($item->status) }}</span>
                                            @if ($item->status === 'rejected' && $item->decision_note)
                                                <p class="mt-2 max-w-xs rounded-lg bg-red-50 p-2 text-xs leading-5 text-red-800"><span class="font-semibold">Alasan penolakan:</span> {{ $item->decision_note }}</p>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="p-3 text-slate-500">Tidak ada riwayat yang cocok dengan filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="mt-4">{{ $exception_requests->links() }}</div>
                </section>
            @elseif ($module === 'warnings')
                <section class="grid min-w-0 gap-4 sm:gap-6 xl:grid-cols-[minmax(18rem,22rem)_minmax(0,1fr)]">
                    <form method="POST" enctype="multipart/form-data" action="{{ route('hr.operations.store', ['module' => $module]) }}" class="space-y-3 rounded-2xl bg-white p-5 shadow-sm">
                        @csrf
                        <h2 class="font-semibold">{{ $role === 'supervisor' ? 'Ajukan Surat Peringatan' : 'Terbitkan Surat Peringatan' }}</h2>
                        <p class="text-sm text-slate-600">Level SP ditentukan otomatis dan berurutan. @if ($role === 'supervisor') Pengajuan, perubahan, dan pencabutan SP menunggu persetujuan Manajer. @else SP yang diterbitkan langsung memengaruhi payroll. @endif Untuk pelanggaran pencurian/penggelapan, pilih kategori SP3.</p>
                        <label class="block text-sm font-medium">Nama karyawan
                            <select name="employee_id" required class="mt-1 w-full rounded-lg border p-2.5">
                                <option value="">Pilih staf</option>
                                @foreach ($employees as $employee)
                                    <option value="{{ $employee->id }}">{{ $employee->full_name }} · {{ $employee->outlet?->name }} · {{ $employee->division?->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-sm font-medium">Jenis pelanggaran
                            <select name="reason_type" required class="mt-1 w-full rounded-lg border p-2.5">
                                <option value="lateness">Pelanggaran presensi / keterlambatan</option>
                                <option value="repeated_violation">Mengulangi pelanggaran setelah evaluasi</option>
                                <option value="other">Pelanggaran lainnya</option>
                                <option value="theft">Pencurian / penggelapan · SP3 langsung</option>
                            </select>
                        </label>
                        <label class="block text-sm font-medium">Tanggal diterbitkan
                            <input name="issued_at" required type="date" value="{{ now()->toDateString() }}" class="mt-1 w-full rounded-lg border p-2.5">
                        </label>
                        <textarea name="reason" required rows="4" placeholder="Uraian pelanggaran dan hasil evaluasi" class="w-full rounded-lg border p-2.5"></textarea>
                        <label class="block text-sm font-medium">Form SP yang sudah ditandatangani (opsional)
                            <input name="signed_form" type="file" accept=".jpg,.jpeg,.png,.pdf" class="mt-1 w-full rounded-lg border p-2.5 text-sm">
                            <span class="mt-1 block text-xs font-normal text-slate-500">Foto/PDF maks. 10 MB.</span>
                        </label>
                        <button class="w-full rounded-lg bg-amber-500 px-4 py-2.5 font-semibold">{{ $role === 'supervisor' ? 'Kirim pengajuan ke Manajer' : 'Terbitkan SP & sinkronkan payroll' }}</button>
                    </form>
                    <div class="min-w-0 overflow-x-auto rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="font-semibold">Riwayat SP & evaluasi</h2>
                            <span class="text-xs text-slate-500">Menampilkan {{ $warnings->count() }} dari {{ $warnings->total() }} SP</span>
                        </div>
                        <form method="GET" action="{{ route('hr.operations.index', ['module' => 'warnings']) }}" data-auto-submit class="mb-4 grid min-w-0 grid-cols-1 gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-2 xl:grid-cols-6">
                            <p class="text-sm font-semibold text-slate-700 sm:col-span-2 xl:col-span-6">Filter riwayat SP</p>
                            <input type="search" name="warning_search" value="{{ $warningFilters['search'] }}" placeholder="Cari nama, no. staf, atau alasan" class="min-w-0 rounded-lg border p-2 text-sm sm:col-span-2">
                            <select name="warning_level" class="min-w-0 rounded-lg border p-2 text-sm">
                                <option value="all" @selected($warningFilters['level'] === 'all')>Semua level SP</option>
                                @foreach ([1, 2, 3] as $level)
                                    <option value="{{ $level }}" @selected($warningFilters['level'] === (string) $level)>SP {{ $level }}</option>
                                @endforeach
                            </select>
                            <select name="warning_status" class="min-w-0 rounded-lg border p-2 text-sm">
                                <option value="all" @selected($warningFilters['status'] === 'all')>Semua status</option>
                                <option value="pending" @selected($warningFilters['status'] === 'pending')>Menunggu persetujuan</option>
                                <option value="active" @selected($warningFilters['status'] === 'active')>Aktif / SP3</option>
                                <option value="expired" @selected($warningFilters['status'] === 'expired')>Kedaluwarsa</option>
                                <option value="rejected" @selected($warningFilters['status'] === 'rejected')>Ditolak</option>
                                <option value="revoked" @selected($warningFilters['status'] === 'revoked')>Dicabut</option>
                            </select>
                            <input type="date" name="warning_date_from" value="{{ $warningFilters['date_from'] }}" aria-label="Tanggal SP dari" class="min-w-0 rounded-lg border p-2 text-sm">
                            <input type="date" name="warning_date_to" value="{{ $warningFilters['date_to'] }}" aria-label="Tanggal SP sampai" class="min-w-0 rounded-lg border p-2 text-sm">
                            <div class="flex items-center justify-between gap-2 sm:col-span-2 xl:col-span-6">
                                <span class="text-xs text-slate-500">Filter berlaku otomatis saat nilainya diubah.</span>
                                <a href="{{ route('hr.operations.index', ['module' => 'warnings']) }}" class="shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700">Reset filter</a>
                            </div>
                        </form>
                        <table class="w-full min-w-[1100px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase"><th class="p-2">Karyawan</th><th class="p-2">Outlet / divisi</th><th class="p-2">SP</th><th class="p-2">Alasan</th><th class="p-2">Masa berlaku</th><th class="p-2">Status</th><th class="p-2">Dokumen / aksi</th></tr></thead>
                            <tbody>
                                @forelse ($warnings as $warning)
                                    @php
                                        $isActive = $warning->status === 'issued' && ($warning->level === 3 || $warning->expires_at >= now()->toDateString());
                                        $statusLabel = $warning->status === 'pending'
                                            ? 'Menunggu persetujuan Manajer'
                                            : ($warning->status === 'rejected'
                                                ? 'Ditolak'
                                                : ($warning->status === 'revoked'
                                                    ? 'Dicabut'
                                                    : ($warning->level === 3
                                                        ? 'SP3 · DIBERHENTIKAN'
                                                        : ($isActive ? 'Diterbitkan · Aktif' : 'Kedaluwarsa'))));
                                    @endphp
                                    <tr class="border-b align-top">
                                        <td class="p-2 font-medium">{{ $warning->full_name }}<span class="block text-xs text-slate-500">{{ $warning->issuer_name ?: ($warning->created_by ? 'Pengajuan SPV' : 'Sistem · otomatis') }}</span></td>
                                        <td class="p-2">{{ $warning->outlet_name ?: '—' }}<span class="block text-xs text-slate-500">{{ $warning->division_name ?: '—' }}</span></td>
                                        <td class="p-2">SP {{ $warning->level }}<span class="block text-xs text-slate-500">{{ $warning->source === 'attendance' ? 'Otomatis · presensi' : 'Manual' }}</span></td>
                                        <td class="p-2">{{ $warning->reason }}<span class="mt-1 block text-xs text-slate-500">Dibuat: {{ str_replace('_', ' ', $warning->reason_type) }}</span></td>
                                        <td class="p-2">{{ $warning->issued_at }}<span class="block text-xs text-slate-500">{{ $warning->level === 3 ? 'Efektif pemberhentian' : 's.d. '.$warning->expires_at }}</span></td>
                                        <td class="p-2"><span class="font-semibold {{ $isActive ? 'text-emerald-700' : 'text-slate-600' }}">{{ $statusLabel }}</span></td>
                                        <td class="space-y-2 p-2">
                                            <button type="button" onclick="printWarningForm('{{ $warning->id }}')" class="rounded bg-slate-700 px-2 py-1 text-xs text-white">Cetak form SP</button>
                                            @if ($warning->signed_form_path)
                                                <a class="block text-sky-700 underline" target="_blank" href="{{ asset('storage/'.$warning->signed_form_path) }}">Lihat form bertanda tangan</a>
                                            @endif
                                            @if ($warning->status === 'issued' && ! $warning->signed_form_path)
                                                <form method="POST" enctype="multipart/form-data" action="{{ route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]) }}" class="space-y-1">
                                                    @csrf
                                                    <input type="hidden" name="action" value="upload-signed-form">
                                                    <input type="file" name="signed_form" accept=".jpg,.jpeg,.png,.pdf" required class="block w-48 text-xs">
                                                    <button class="rounded bg-emerald-700 px-2 py-1 text-xs text-white">Unggah bukti tanda tangan</button>
                                                </form>
                                            @endif
                                            @if ($warning->status === 'pending' && $role !== 'supervisor')
                                                <form method="POST" action="{{ route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]) }}" class="flex flex-wrap gap-1">
                                                    @csrf
                                                    <button name="action" value="issue" class="rounded bg-amber-600 px-2 py-1 text-white">Setujui & terbitkan</button>
                                                    <button name="action" value="reject-warning" class="rounded bg-slate-700 px-2 py-1 text-white">Tolak usulan</button>
                                                </form>
                                            @endif
                                            @if ($warning->status === 'pending' && $role === 'supervisor' && $warning->created_by === auth()->id())
                                                <details class="max-w-64">
                                                    <summary class="cursor-pointer text-xs font-medium text-sky-700">Ubah pengajuan</summary>
                                                    <form method="POST" action="{{ route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]) }}" class="mt-2 space-y-2 rounded border p-2">
                                                        @csrf
                                                        <input type="hidden" name="action" value="edit-pending">
                                                        <label class="block text-xs">Karyawan
                                                            <select name="employee_id" required class="mt-1 w-full rounded border p-1.5">
                                                                @foreach ($employees as $employee)
                                                                    <option value="{{ $employee->id }}" @selected($warning->employee_id === $employee->id)>{{ $employee->full_name }} · {{ $employee->outlet?->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        </label>
                                                        <label class="block text-xs">Jenis pelanggaran
                                                            <select name="reason_type" required class="mt-1 w-full rounded border p-1.5">
                                                                <option value="lateness" @selected($warning->reason_type === 'lateness')>Presensi / keterlambatan</option>
                                                                <option value="repeated_violation" @selected($warning->reason_type === 'repeated_violation')>Pelanggaran berulang</option>
                                                                <option value="other" @selected($warning->reason_type === 'other')>Lainnya</option>
                                                                <option value="theft" @selected($warning->reason_type === 'theft')>Pencurian / penggelapan · SP3</option>
                                                            </select>
                                                        </label>
                                                        <label class="block text-xs">Tanggal
                                                            <input name="issued_at" required type="date" value="{{ $warning->issued_at }}" class="mt-1 w-full rounded border p-1.5">
                                                        </label>
                                                        <label class="block text-xs">Alasan
                                                            <textarea name="reason" required rows="3" maxlength="5000" class="mt-1 w-full rounded border p-1.5">{{ $warning->reason }}</textarea>
                                                        </label>
                                                        <button class="rounded bg-sky-700 px-2 py-1 text-xs text-white">Simpan pengajuan</button>
                                                    </form>
                                                </details>
                                                <form method="POST" action="{{ route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]) }}"
                                                    data-swal-confirm="Hapus pengajuan SP ini?">
                                                    @csrf
                                                    <button name="action" value="delete-pending" class="rounded bg-rose-700 px-2 py-1 text-xs text-white">Hapus pengajuan</button>
                                                </form>
                                            @endif
                                            @if ($warning->status === 'issued' && $warning->pending_change_request_id)
                                                <span class="inline-flex rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Perubahan menunggu persetujuan Manajer</span>
                                            @endif
                                            @if ($warning->status === 'issued' && ! $warning->pending_change_request_id)
                                                <details class="max-w-64">
                                                    <summary class="cursor-pointer text-xs font-medium text-sky-700">{{ $role === 'supervisor' ? 'Ajukan edit SP' : 'Edit alasan / tanggal' }}</summary>
                                                    <form method="POST" action="{{ route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]) }}" class="mt-2 space-y-2 rounded border p-2">
                                                        @csrf
                                                        <input type="hidden" name="action" value="{{ $role === 'supervisor' ? 'request-issued-change' : 'edit-issued' }}">
                                                        @if ($role === 'supervisor')
                                                            <input type="hidden" name="request_type" value="update">
                                                        @endif
                                                        <label class="block text-xs">Jenis pelanggaran
                                                            <select name="reason_type" required class="mt-1 w-full rounded border p-1.5">
                                                                <option value="lateness" @selected($warning->reason_type === 'lateness')>Presensi / keterlambatan</option>
                                                                <option value="repeated_violation" @selected($warning->reason_type === 'repeated_violation')>Pelanggaran berulang</option>
                                                                <option value="other" @selected($warning->reason_type === 'other')>Lainnya</option>
                                                                @if ((int) $warning->level === 3)
                                                                    <option value="theft" @selected($warning->reason_type === 'theft')>Pencurian / penggelapan</option>
                                                                @endif
                                                                @if ($warning->reason_type === 'attendance')
                                                                    <option value="attendance" selected>Otomatis · presensi</option>
                                                                @endif
                                                                @if ($warning->reason_type === 'manual')
                                                                    <option value="manual" selected>Manual</option>
                                                                @endif
                                                            </select>
                                                        </label>
                                                        <label class="block text-xs">Tanggal diterbitkan
                                                            <input name="issued_at" required type="date" value="{{ $warning->issued_at }}" class="mt-1 w-full rounded border p-1.5">
                                                        </label>
                                                        <label class="block text-xs">Alasan
                                                            <textarea name="reason" required rows="3" maxlength="5000" class="mt-1 w-full rounded border p-1.5">{{ $warning->reason }}</textarea>
                                                        </label>
                                                        <p class="text-xs text-slate-500">Karyawan dan level SP tetap. Payroll yang sudah disetujui/dibayar terkunci; perubahan supervisor menunggu persetujuan Manajer.</p>
                                                        <button class="rounded bg-sky-700 px-2 py-1 text-xs text-white">{{ $role === 'supervisor' ? 'Ajukan perubahan' : 'Simpan perubahan' }}</button>
                                                    </form>
                                                </details>
                                                @if ($role === 'supervisor')
                                                    <form method="POST" action="{{ route('hr.operations.action', ['module' => 'warnings', 'id' => $warning->id]) }}"
                                                        data-swal-confirm="Ajukan pencabutan SP ini kepada Manajer?">
                                                        @csrf
                                                        <input type="hidden" name="action" value="request-issued-change">
                                                        <input type="hidden" name="request_type" value="delete">
                                                        <button class="rounded bg-rose-700 px-2 py-1 text-xs text-white">Ajukan hapus SP</button>
                                                    </form>
                                                @endif
                                            @endif
                                            <div id="warning-form-{{ $warning->id }}" class="hidden">
                                                <h1>FORM SURAT PERINGATAN KARYAWAN</h1>
                                                <h2>SURAT PERINGATAN {{ $warning->level }}</h2>
                                                <p>Nama karyawan: {{ $warning->full_name }}</p>
                                                <p>Outlet: {{ $warning->outlet_name ?: '—' }} · Divisi: {{ $warning->division_name ?: '—' }}</p>
                                                <p>Tanggal diterbitkan: {{ $warning->issued_at }}</p>
                                                <p>Masa berlaku: {{ $warning->level === 3 ? 'Pemberhentian efektif '.$warning->issued_at : $warning->issued_at.' sampai '.$warning->expires_at }}</p>
                                                <p>Alasan dan evaluasi: {{ $warning->reason }}</p>
                                                <p>Ketentuan: @if ($warning->level === 1) Tidak mendapat bonus selama masa berlaku SP1. @elseif ($warning->level === 2) Tidak mendapat bonus selama masa berlaku SP2 dan dikenakan potongan gaji Rp 200.000. @else Pemberhentian dari outlet efektif pada tanggal penerbitan SP3. @endif</p>
                                                <p>Surat telah dijelaskan dan diketahui bersama oleh pihak outlet dan karyawan.</p>
                                                <div class="mt-16 flex justify-between gap-12 text-center">
                                                    <div class="w-1/2">Pihak Outlet / Penerbit<br><br><br><u>{{ $warning->issuer_name ?: 'Pihak outlet' }}</u></div>
                                                    <div class="w-1/2">Karyawan<br><br><br><u>{{ $warning->full_name }}</u></div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="p-4 text-center text-slate-500">Tidak ada riwayat SP yang cocok dengan filter.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        <div class="mt-4">{{ $warnings->links() }}</div>
                    </div>
                </section>
                @if ($warningChangeRequests->isNotEmpty())
                    <section class="mt-5 overflow-x-auto rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                        <h2 class="mb-3 font-semibold">Permintaan perubahan SP</h2>
                        <table class="w-full min-w-[800px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase"><th class="p-2">Karyawan / pemohon</th><th class="p-2">SP</th><th class="p-2">Perubahan diminta</th><th class="p-2">Aksi</th></tr></thead>
                            <tbody>
                                @foreach ($warningChangeRequests as $changeRequest)
                                    <tr class="border-b align-top">
                                        <td class="p-2 font-medium">{{ $changeRequest->full_name }}<span class="block text-xs text-slate-500">{{ $changeRequest->requester_name ?: 'SPV' }}</span></td>
                                        <td class="p-2">SP {{ $changeRequest->level }}</td>
                                        <td class="p-2">
                                            @if ($changeRequest->request_type === 'delete')
                                                Pencabutan SP {{ $changeRequest->level }}
                                            @else
                                                {{ $changeRequest->reason }}<span class="block text-xs text-slate-500">{{ str_replace('_', ' ', $changeRequest->reason_type) }} · tanggal {{ $changeRequest->issued_at }}</span>
                                            @endif
                                        </td>
                                        <td class="space-y-1 p-2">
                                            @if ($role === 'manager' || $role === 'admin')
                                                <form method="POST" action="{{ route('hr.operations.action', ['module' => 'warnings', 'id' => $changeRequest->id]) }}" class="flex flex-wrap gap-1">
                                                    @csrf
                                                    <button name="action" value="approve-warning-change" class="rounded bg-emerald-700 px-2 py-1 text-xs text-white">Setujui</button>
                                                    <button name="action" value="reject-warning-change" class="rounded bg-slate-700 px-2 py-1 text-xs text-white">Tolak</button>
                                                </form>
                                            @elseif ($role === 'supervisor' && $changeRequest->requested_by === auth()->id())
                                                @if ($changeRequest->request_type === 'update')
                                                    <details>
                                                        <summary class="cursor-pointer text-xs font-medium text-sky-700">Ubah permintaan</summary>
                                                        <form method="POST" action="{{ route('hr.operations.action', ['module' => 'warnings', 'id' => $changeRequest->id]) }}" class="mt-2 space-y-2 rounded border p-2">
                                                            @csrf
                                                            <input type="hidden" name="action" value="edit-warning-change">
                                                            <label class="block text-xs">Jenis pelanggaran
                                                                <select name="reason_type" required class="mt-1 w-full rounded border p-1.5">
                                                                    <option value="lateness" @selected($changeRequest->reason_type === 'lateness')>Presensi / keterlambatan</option>
                                                                    <option value="repeated_violation" @selected($changeRequest->reason_type === 'repeated_violation')>Pelanggaran berulang</option>
                                                                    <option value="other" @selected($changeRequest->reason_type === 'other')>Lainnya</option>
                                                                    @if ((int) $changeRequest->level === 3)
                                                                        <option value="theft" @selected($changeRequest->reason_type === 'theft')>Pencurian / penggelapan</option>
                                                                    @endif
                                                                    @if ($changeRequest->reason_type === 'attendance')
                                                                        <option value="attendance" selected>Otomatis · presensi</option>
                                                                    @endif
                                                                    @if ($changeRequest->reason_type === 'manual')
                                                                        <option value="manual" selected>Manual</option>
                                                                    @endif
                                                                </select>
                                                            </label>
                                                            <label class="block text-xs">Tanggal
                                                                <input name="issued_at" required type="date" value="{{ $changeRequest->issued_at }}" class="mt-1 w-full rounded border p-1.5">
                                                            </label>
                                                            <label class="block text-xs">Alasan
                                                                <textarea name="reason" required rows="3" maxlength="5000" class="mt-1 w-full rounded border p-1.5">{{ $changeRequest->reason }}</textarea>
                                                            </label>
                                                            <button class="rounded bg-sky-700 px-2 py-1 text-xs text-white">Simpan permintaan</button>
                                                        </form>
                                                    </details>
                                                @endif
                                                <form method="POST" action="{{ route('hr.operations.action', ['module' => 'warnings', 'id' => $changeRequest->id]) }}"
                                                    data-swal-confirm="Batalkan permintaan ini?">
                                                    @csrf
                                                    <button name="action" value="cancel-warning-change" class="rounded bg-rose-700 px-2 py-1 text-xs text-white">Batalkan permintaan</button>
                                                </form>
                                            @else
                                                Menunggu keputusan Manajer
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                @endif
                <script>
                    function printWarningForm(id) {
                        const content = document.getElementById(`warning-form-${id}`);
                        if (!content) return;
                        const printWindow = window.open('', '_blank', 'width=800,height=900');
                        if (!printWindow) return;
                        printWindow.document.write(`<html><head><title>Form Surat Peringatan</title><style>body{font-family:Arial,sans-serif;padding:40px;color:#111;line-height:1.6}h1,h2{text-align:center}p{margin:14px 0}.mt-16{margin-top:64px}.flex{display:flex}.justify-between{justify-content:space-between}.gap-12{gap:48px}.gap-12>div{width:50%}.text-center{text-align:center}</style></head><body>${content.innerHTML}</body></html>`);
                        printWindow.document.close();
                        printWindow.focus();
                        printWindow.print();
                    }
                </script>
            @elseif ($module === 'payroll')
                <section class="no-print mb-5 overflow-hidden rounded-2xl border border-violet-200 bg-white shadow-sm">
                    <div class="border-b border-violet-100 bg-gradient-to-r from-violet-50 to-white px-4 py-4 sm:px-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <span class="inline-flex items-center gap-2 text-base font-bold text-slate-900">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-violet-100 text-sm text-violet-700">KPI</span>
                                    Impor penilaian
                                </span>
                                <p class="mt-1 text-sm text-slate-600">Unggah ekspor respons Google Forms untuk memperbarui skor KPI payroll.</p>
                            </div>
                            <div class="flex flex-wrap gap-1.5 text-xs font-medium">
                                <span class="rounded-full bg-white px-2.5 py-1 text-slate-600 ring-1 ring-slate-200">Crew · 30 poin</span>
                                <span class="rounded-full bg-white px-2.5 py-1 text-slate-600 ring-1 ring-slate-200">Leader · 35 poin</span>
                                <span class="rounded-full bg-white px-2.5 py-1 text-slate-600 ring-1 ring-slate-200">SPV · 25 poin</span>
                            </div>
                        </div>
                    </div>
                    <form method="POST" enctype="multipart/form-data" action="{{ route('hr.operations.store', ['module' => 'payroll']) }}" class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-4">
                        @csrf
                        <input type="hidden" name="request_type" value="kpi_import">
                        <label class="text-xs font-semibold text-slate-700">JENIS PENILAIAN
                            <select name="evaluation_type" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm font-normal text-slate-900 focus:border-violet-500 focus:outline-none focus:ring-2 focus:ring-violet-100">
                                <option value="crew">Crew dinilai Leader</option>
                                <option value="leader">Leader dinilai SPV</option>
                                <option value="spv">SPV dinilai Tim</option>
                            </select>
                        </label>
                        <label class="text-xs font-semibold text-slate-700">OUTLET
                            <select name="import_outlet_id" required class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm font-normal text-slate-900 focus:border-violet-500 focus:outline-none focus:ring-2 focus:ring-violet-100">
                                <option value="">Pilih outlet</option>
                                @foreach ($outlets as $outlet)
                                    <option value="{{ $outlet->id }}" @selected(request('outlet_id') === $outlet->id)>{{ $outlet->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="text-xs font-semibold text-slate-700 lg:col-span-1">FILE RESPONS
                            <input name="kpi_file" type="file" required accept=".csv,.xls,.xlsx" class="mt-1.5 block w-full cursor-pointer rounded-lg border border-slate-300 bg-white p-1.5 text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                            <span class="mt-1 block font-normal text-slate-500">Format CSV, XLS, XLSX · maks. 20 MB</span>
                        </label>
                        <button class="self-end rounded-lg bg-violet-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-violet-800 focus:outline-none focus:ring-2 focus:ring-violet-300 focus:ring-offset-2">Impor & hitung KPI</button>
                        <label class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs leading-5 text-amber-950 sm:col-span-2 lg:col-span-4">
                            <input name="create_missing_profiles" type="checkbox" value="1" checked class="mt-1 shrink-0 rounded border-amber-400 text-violet-700 focus:ring-violet-500">
                            <span><strong>Buat profil sementara jika nama Crew belum ada.</strong> Profil akan memakai divisi dari file, status “belum ditentukan”, dan gaji Rp0. Profil tidak masuk payroll sampai dilengkapi.</span>
                        </label>
                        <details class="text-sm text-slate-600 sm:col-span-2 lg:col-span-4">
                            <summary class="w-fit cursor-pointer font-medium text-violet-700 hover:text-violet-900">Cara kerja dan ketentuan impor</summary>
                            <div class="mt-2 grid gap-2 rounded-lg bg-slate-50 p-3 text-xs leading-5 sm:grid-cols-2">
                                <p>Skor payroll memakai rata-rata seluruh respons dalam periode tanggal 26–25 dan dibulatkan ke bilangan terdekat.</p>
                                <p>Impor menggantikan respons aktif untuk jenis penilaian dan outlet yang sama. Skor hanya diperbarui pada payroll draft yang sudah ada; payroll disetujui/dibayar tidak diubah.</p>
                            </div>
                        </details>
                    </form>
                    @if ($kpiImports->isNotEmpty())
                        <div class="border-t border-slate-100 px-4 py-4 sm:px-5">
                            <div class="mb-3 flex items-center justify-between gap-3">
                                <h3 class="text-sm font-semibold text-slate-800">Impor aktif</h3>
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-600">{{ $kpiImports->count() }} file</span>
                            </div>
                            <div class="grid gap-2 md:grid-cols-2 xl:grid-cols-3">
                                    @foreach ($kpiImports as $kpiImport)
                                        <article class="min-w-0 rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <p class="truncate text-sm font-semibold text-slate-800">{{ $kpiImport->outlet_name }}</p>
                                                    <p class="mt-0.5 text-xs text-slate-500">{{ ['crew' => 'Crew oleh Leader', 'leader' => 'Leader oleh SPV', 'spv' => 'SPV oleh Tim'][$kpiImport->evaluation_type] ?? strtoupper($kpiImport->evaluation_type) }}</p>
                                                </div>
                                                <span class="shrink-0 rounded-full bg-emerald-100 px-2 py-1 text-[11px] font-semibold text-emerald-800">{{ $kpiImport->rows_imported }} respons</span>
                                            </div>
                                            <p class="mt-3 truncate text-xs text-slate-700" title="{{ $kpiImport->original_name }}">{{ $kpiImport->original_name }}</p>
                                            <p class="mt-1 text-[11px] text-slate-500">Diimpor {{ \Carbon\Carbon::parse($kpiImport->updated_at)->format('d/m/Y H:i') }} · {{ $kpiImport->uploader_name }}</p>
                                        </article>
                                    @endforeach
                            </div>
                        </div>
                    @endif
                </section>
                <section class="no-print mb-5 space-y-3">
                    <form method="GET" data-auto-submit class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                        <input type="hidden" name="month" value="{{ $periodMonth }}"><input type="hidden" name="year" value="{{ $periodYear }}">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-semibold text-slate-800">Filter payroll</h2>
                                <p class="text-xs text-slate-500">Hasil diperbarui otomatis saat filter diubah.</p>
                            </div>
                            <a href="{{ route('hr.operations.index', ['module' => 'payroll', 'month' => $periodMonth, 'year' => $periodYear]) }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">Reset filter</a>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                            <select name="outlet_id" aria-label="Filter outlet" class="min-w-0 rounded-lg border border-slate-300 p-2.5 text-sm"><option value="">Semua outlet</option>@foreach ($outlets as $outlet)<option value="{{ $outlet->id }}" @selected(request('outlet_id') === $outlet->id)>{{ strtoupper($outlet->name) }}</option>@endforeach</select>
                            <select name="payroll_status" aria-label="Filter status pembayaran" class="min-w-0 rounded-lg border border-slate-300 p-2.5 text-sm">
                                <option value="all" @selected(request('payroll_status', 'all') === 'all')>Semua status pembayaran</option>
                                <option value="unpaid" @selected(request('payroll_status') === 'unpaid')>Belum dibayar</option>
                                <option value="draft" @selected(request('payroll_status') === 'draft')>Draft</option>
                                <option value="approved" @selected(request('payroll_status') === 'approved')>Disetujui · belum dibayar</option>
                                <option value="paid" @selected(request('payroll_status') === 'paid')>Sudah dibayar</option>
                            </select>
                            <select name="employment_status" aria-label="Filter status staf" class="min-w-0 rounded-lg border border-slate-300 p-2.5 text-sm">
                                <option value="all" @selected(request('employment_status', 'all') === 'all')>Semua status staf</option>
                                <option value="training" @selected(request('employment_status') === 'training')>Training</option>
                                <option value="contract" @selected(request('employment_status') === 'contract')>Kontrak</option>
                                <option value="resigned" @selected(request('employment_status') === 'resigned')>Resign</option>
                            </select>
                            <input type="search" name="payroll_search" value="{{ request('payroll_search') }}" placeholder="Cari nama / no. staf / fingerprint" aria-label="Cari karyawan payroll" class="min-w-0 rounded-lg border border-slate-300 p-2.5 text-sm">
                        </div>
                    </form>
                    <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                        <form method="POST" action="{{ route('hr.operations.store', ['module' => $module]) }}">@csrf<input type="hidden" name="period_month" value="{{ $periodMonth }}"><input type="hidden" name="period_year" value="{{ $periodYear }}"><button class="w-full rounded-lg bg-amber-500 px-4 py-2.5 text-sm font-semibold text-amber-950 shadow-sm hover:bg-amber-400 sm:w-auto">Sinkronkan dari absensi</button></form>
                        <button onclick="printPayrollSlips()" class="w-full rounded-lg bg-slate-800 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-slate-700 sm:w-auto">Ekspor PDF / Cetak slip</button>
                    </div>
                </section>
                <details class="no-print mb-5 rounded-xl border border-sky-200 bg-sky-50 text-sm text-sky-950">
                    <summary class="cursor-pointer px-4 py-3 font-semibold">Panduan perhitungan payroll & pemeriksaan SOP</summary>
                    <p class="border-t border-sky-200/70 px-4 py-3 leading-6">
                        Payroll baru memakai 27 hari kerja sebagai nilai default yang dapat diedit. Cross-check SOP membandingkan jadwal kerja dan OFF (maksimal 4 per bulan), cuti kontrak (maksimal 6 per kontrak), presensi sampai tanggal tutup buku (25), tier keterlambatan, finger tidak lengkap (dihitung 4 jam), SP aktif, status training/kontrak, kelayakan THR, dan potongan payroll. Impor laporan bulanan menyinkronkan kode jadwal dari sheet Shift pada tanggal yang terisi; tanggal kosong tidak menghapus jadwal yang sudah ada. Lembur per jam dihitung dari clock-out setelah akhir shift yang cocok dengan fingerprint masuk, dikurangi menit makeup yang disetujui. Perbedaan punch masuk dengan jadwal ditandai untuk review agar tidak dihitung sebagai lembur palsu. Tarifnya gaji harian ÷ 8 jam. Shift pengganti memakai gaji harian staf yang digantikan. Bonus, potongan bahan, dan kasbon tetap perlu diverifikasi sebelum ACC; KPI dihitung otomatis dari hasil impor.
                    </p>
                </details>
                @if ($pendingAttendanceEmployees > 0)
                    <p class="no-print mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900">
                        Ada {{ $pendingAttendanceEmployees }} staf dengan presensi yang belum dialokasikan. Minta Admin melengkapi outlet, divisi, status kerja, dan gaji harian di Data Karyawan; slip akan dibuat otomatis setelah profilnya siap.
                    </p>
                @endif
                <p class="no-print mb-3 text-sm text-slate-600">Menampilkan {{ $payrollCount }} slip sesuai filter.</p>
                <section class="payslip-grid grid gap-3">
                    @forelse ($payrolls as $payroll)
                        @php
                            $employmentLabel = match ($payroll->employment_status) {
                                'training' => 'TRAINING',
                                'contract' => 'KONTRAK',
                                'resigned' => 'RESIGN',
                                default => strtoupper($payroll->employment_status),
                            };
                            $payrollStatusLabel = match ($payroll->status) {
                                'draft' => 'DRAFT · BELUM DISETUJUI',
                                'approved' => 'DISETUJUI · MENUNGGU PEMBAYARAN',
                                'paid' => 'SUDAH DIBAYAR',
                                default => strtoupper($payroll->status),
                            };
                            $basePay = (int) $payroll->work_days * (int) $payroll->daily_salary;
                            $overtimeManual = (bool) ($payroll->overtime_manual ?? false);
                            $overtimeMinutes = (int) ($payroll->overtime_minutes ?? 0);
                            $automaticOvertimePay = $overtimeMinutes > 0
                                ? (int) round($overtimeMinutes * (int) $payroll->daily_salary / 480)
                                : (int) round((float) $payroll->overtime_hours * floor((int) $payroll->daily_salary / 8));
                            $shiftOvertimePay = (int) ($payroll->overtime_shift_pay ?? 0);
                            if ($shiftOvertimePay === 0) {
                                $shiftOvertimePay = (int) $payroll->overtime_shifts * (int) $payroll->overtime_shift_rate;
                            }
                            $overtimePay = $shiftOvertimePay + $automaticOvertimePay;
                        @endphp
                        <details class="payroll-entry rounded-xl border bg-white shadow-sm">
                            <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-3 p-4">
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold">{{ $payroll->full_name }}</span>
                                    <span class="mt-1 block text-xs text-slate-500">{{ $payroll->outlet_name }} · {{ $payroll->division_name ?: $payroll->position ?: 'Divisi belum diatur' }}</span>
                                </span>
                                <span class="text-right">
                                    <span class="block text-xs font-medium text-slate-600">{{ $payrollStatusLabel }}</span>
                                    <span class="mt-1 block font-semibold">Rp {{ number_format($payroll->net_total, 0, ',', '.') }}</span>
                                </span>
                                <span aria-hidden="true" class="text-slate-400">⌄</span>
                            </summary>
                            <div class="payroll-detail-content border-t bg-slate-50 p-3 sm:p-4">
                        <div class="no-print mb-3 flex flex-wrap justify-end gap-2" data-payroll-image-actions>
                            <a href="{{ route('hr.operations.payroll.export', ['id' => $payroll->id]) }}" class="rounded-lg border border-emerald-300 bg-white px-3 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Ekspor slip karyawan (Excel)</a>
                            <button type="button"
                                data-payroll-image-export
                                data-payroll-image-target="payroll-slip-{{ $payroll->id }}"
                                data-payroll-image-filename="slip-gaji-{{ \Illuminate\Support\Str::slug($payroll->full_name) }}-{{ $payroll->period_year }}-{{ str_pad((string) $payroll->period_month, 2, '0', STR_PAD_LEFT) }}.png"
                                class="rounded-lg border border-sky-300 bg-white px-3 py-2 text-sm font-semibold text-sky-800 hover:bg-sky-50 disabled:cursor-wait disabled:opacity-60">
                                Unduh slip karyawan (PNG)
                            </button>
                            <span data-payroll-image-status class="sr-only" aria-live="polite"></span>
                        </div>
                        <article id="payroll-slip-{{ $payroll->id }}" class="payslip rounded-xl border-2 border-slate-900 bg-white p-4 text-xs">
                            <div class="text-center font-bold">SLIP GAJI STAF {{ strtoupper($payroll->outlet_name) }}<br>{{ strtoupper($payroll->division_name ?: $payroll->position ?: 'DIVISI') }}{{ $payroll->position ? ' · '.strtoupper($payroll->position) : '' }}<br>PERIODE {{ strtoupper($months[$payroll->period_month]) }} {{ $payroll->period_year }}</div>
                            <div class="my-3 bg-slate-950 p-2 text-center font-bold text-white">{{ strtoupper($payroll->full_name) }} ({{ $employmentLabel }})</div>
                            @if ($payroll->hired_at || $payroll->training_ends_at || $payroll->contract_starts_at || $payroll->contract_ends_at)
                                <p class="mb-1 text-[10px]">
                                    @if ($payroll->hired_at) MULAI KERJA: {{ \Carbon\Carbon::parse($payroll->hired_at)->format('d/m/Y') }} @endif
                                    @if ($payroll->training_ends_at) · TRAINING SAMPAI: {{ \Carbon\Carbon::parse($payroll->training_ends_at)->format('d/m/Y') }} @endif
                                    @if ($payroll->contract_starts_at) · KONTRAK: {{ \Carbon\Carbon::parse($payroll->contract_starts_at)->format('d/m/Y') }} @endif
                                    @if ($payroll->contract_ends_at) – {{ \Carbon\Carbon::parse($payroll->contract_ends_at)->format('d/m/Y') }} @endif
                                </p>
                            @endif
                            <p>NOREK: {{ $payroll->bank_account_number ?: '—' }}</p>
                            <div class="my-3 space-y-1 border-y py-2">
                                <p>GAJI POKOK: {{ $payroll->work_days }} × Rp {{ number_format($payroll->daily_salary, 0, ',', '.') }} = Rp {{ number_format($basePay, 0, ',', '.') }}</p>
                                @if ($overtimeMinutes > 0 || ! $payroll->overtime_hours)
                                    <p>{{ $overtimeManual ? 'LEMBUR PER JAM · MANUAL SPV' : 'LEMBUR OTOMATIS PER JAM' }}: {{ $overtimeMinutes }} menit ({{ number_format($overtimeMinutes / 60, 2, ',', '.') }} jam) = Rp {{ number_format($automaticOvertimePay, 0, ',', '.') }}</p>
                                @else
                                    <p>LEMBUR PER JAM{{ $overtimeManual ? ' · MANUAL SPV' : '' }}: {{ $payroll->overtime_hours }} × Rp {{ number_format((int) floor($payroll->daily_salary / 8), 0, ',', '.') }}</p>
                                @endif
                                @if ((int) $payroll->overtime_shifts > 0)
                                    <p>LEMBUR SHIFT: {{ $payroll->overtime_shifts }} shift = Rp {{ number_format($shiftOvertimePay, 0, ',', '.') }}{{ $overtimeManual ? ' · MANUAL SPV' : '' }}</p>
                                @endif
                                <p>SUBTOTAL GAJI + LEMBUR: Rp {{ number_format($basePay + $overtimePay, 0, ',', '.') }}</p>
                                <p>BONUS: Rp {{ number_format($payroll->bonus_held ? 0 : $payroll->bonus, 0, ',', '.') }}{{ $payroll->bonus_held ? ' (ditahan karena SP'.$payroll->active_warning_level.' aktif)' : '' }}</p>
                                <p class="border-t pt-1 font-semibold">TOTAL PENDAPATAN: Rp {{ number_format($payroll->gross_total, 0, ',', '.') }}</p>
                            </div>
                            <div class="bg-red-700 p-1 font-bold text-white">POTONGAN</div>
                            <p>*FINGER: {{ $payroll->finger_violations }} · Rp {{ number_format($payroll->finger_deduction, 0, ',', '.') }}</p>
                            <p>*TERLAMBAT: {{ $payroll->late_count }} · Rp {{ number_format($payroll->late_deduction, 0, ',', '.') }}</p>
                            <p>*BAHAN MINUS {{ strtoupper($payroll->division_code ?: $payroll->division_name ?: 'OUTLET') }}: Rp {{ number_format($payroll->material_deduction, 0, ',', '.') }}</p>
                            <p>*CASHBON: Rp {{ number_format($payroll->cash_advance, 0, ',', '.') }}</p>
                            <p>*SP 2: Rp {{ number_format($payroll->warning_deduction, 0, ',', '.') }}</p>
                            <p class="mt-2 border-t pt-1 text-right">TOTAL POTONGAN: Rp {{ number_format($payroll->deduction_total, 0, ',', '.') }}</p>
                            <p class="border-t-2 border-slate-900 pt-2 text-right font-bold">TOTAL GAJI DITERIMA: Rp {{ number_format($payroll->net_total, 0, ',', '.') }}</p>
                            <p class="mt-2 text-red-700">KETERANGAN: {{ $payroll->notes ?: '—' }}</p>
                            <p class="mt-1">PEROLEHAN POINT KPI: {{ $payroll->kpi_score ?? '—' }} / {{ $payroll->kpi_max_score ?? 35 }}</p>
                            <details open class="mt-2 rounded border border-slate-200 bg-slate-50 p-2 text-xs">
                                <summary class="cursor-pointer font-semibold">Cross-check SOP otomatis · {{ count($payroll->sop_checks) }} pemeriksaan</summary>
                                <div class="mt-2 space-y-1.5">
                                    @foreach ($payroll->sop_checks as $check)
                                        <div class="flex flex-wrap justify-between gap-2 border-t border-slate-200 pt-1.5">
                                            <span>{{ $check['label'] }}</span>
                                            <span class="{{ $check['status'] === 'alert' ? 'font-semibold text-red-700' : ($check['status'] === 'review' ? 'font-semibold text-amber-700' : 'text-emerald-700') }}">
                                                {{ $check['value'] }} · {{ $check['status'] === 'alert' ? 'PERLU TINDAKAN' : ($check['status'] === 'review' ? 'PERLU DICEK' : 'SESUAI') }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                                <p class="mt-2 text-slate-500">Pemeriksaan memakai jadwal sebulan penuh dan presensi sampai tanggal tutup buku (25); periode berjalan tidak menghitung jadwal masa depan sebagai alpha.</p>
                            </details>
                            <p class="mt-1 border-t pt-1 text-right font-semibold">STATUS PAYROLL: {{ $payrollStatusLabel }}</p>
                            @if ($payroll->status === 'draft')
                                <form data-payroll-overtime-form class="no-print mt-3 grid grid-cols-1 gap-2 border-t pt-3 sm:grid-cols-2" method="POST" action="{{ route('hr.operations.store', ['module' => 'payroll']) }}">
                                    @csrf<input type="hidden" name="payroll_id" value="{{ $payroll->id }}">
                                    <label class="sm:col-span-2">Mode perhitungan lembur
                                        <select name="overtime_manual" class="mt-1 w-full rounded border p-2">
                                            <option value="0" @selected(! $overtimeManual)>Otomatis dari presensi dan jadwal</option>
                                            <option value="1" @selected($overtimeManual)>Manual oleh SPV</option>
                                        </select>
                                    </label>
                                    <label>Jumlah lembur per shift<input name="overtime_shifts" type="number" min="0" max="100" required value="{{ $payroll->overtime_shifts }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Tarif per shift (Rp)<input name="overtime_shift_rate" type="number" min="0" required value="{{ $payroll->overtime_shift_rate }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Lembur per jam (jam)<input name="overtime_hours" type="number" min="0" max="744" step="0.25" required value="{{ $payroll->overtime_hours }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Hari kerja<input name="work_days" type="number" min="0" max="100" required value="{{ $payroll->work_days }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Gaji per hari (Rp)<input name="daily_salary" type="number" min="0" required value="{{ $payroll->daily_salary }}" class="mt-1 w-full rounded border p-2"></label>
                                    <p class="rounded bg-sky-50 p-2 text-sm text-slate-900 sm:col-span-2">Mode otomatis menghitung lembur dari presensi dan jadwal. Mengubah jumlah shift, tarif per shift, atau jam lembur otomatis mengaktifkan mode Manual SPV; nilai manual tetap digunakan saat payroll disinkronkan ulang.</p>
                                    @if ($payroll->bonus_held)
                                        <p class="rounded bg-amber-50 p-2 text-sm text-amber-900 sm:col-span-2">Bonus tidak dibayarkan karena SP {{ $payroll->active_warning_level }} masih aktif.</p>
                                    @endif
                                    <label>Bonus (Rp)<input name="bonus" type="number" min="0" required value="{{ $payroll->bonus }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Jumlah pelanggaran fingerprint<input name="finger_violations" type="number" min="0" max="100" required value="{{ $payroll->finger_violations }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Potongan fingerprint (Rp)<input name="finger_deduction" type="number" min="0" required value="{{ $payroll->finger_deduction }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Jumlah terlambat<input name="late_count" type="number" min="0" max="100" required value="{{ $payroll->late_count }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Potongan terlambat (Rp)<input name="late_deduction" type="number" min="0" required value="{{ $payroll->late_deduction }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Potongan bahan (Rp)<input name="material_deduction" type="number" min="0" required value="{{ $payroll->material_deduction }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Kasbon (Rp)<input name="cash_advance" type="number" min="0" required value="{{ $payroll->cash_advance }}" class="mt-1 w-full rounded border p-2"></label>
                                    <label>Potongan SP 2 (Rp)<input name="warning_deduction" type="number" min="0" required value="{{ $payroll->warning_deduction }}" class="mt-1 w-full rounded border p-2"></label>
                                    <p class="rounded bg-violet-50 p-2 text-sm text-violet-900 sm:col-span-2">KPI otomatis dari hasil impor: {{ $payroll->kpi_score ?? 'belum ada data' }} / {{ $payroll->kpi_max_score ?? (in_array(mb_strtolower((string) $payroll->position), ['spv'], true) ? 25 : (str_starts_with(mb_strtolower((string) $payroll->position), 'leader') ? 35 : 30)) }} poin.</p>
                                    <textarea name="notes" placeholder="Keterangan payroll" class="rounded border p-2 sm:col-span-2">{{ $payroll->notes }}</textarea>
                                    <button class="rounded bg-slate-700 px-3 py-2 text-white sm:col-span-2">Simpan perubahan & hitung ulang total</button>
                                </form>
                            @endif
                            @if ($payroll->status === 'draft')
                                <form class="no-print mt-2 text-right" method="POST" action="{{ route('hr.operations.action', ['module' => 'payroll', 'id' => $payroll->id]) }}">@csrf<button name="action" value="approve" class="rounded bg-emerald-600 px-3 py-1 text-white">ACC payroll</button></form>
                            @elseif ($payroll->status === 'approved')
                                <form class="no-print mt-2 text-right" method="POST" action="{{ route('hr.operations.action', ['module' => 'payroll', 'id' => $payroll->id]) }}">@csrf<button name="action" value="mark-paid" class="rounded bg-emerald-800 px-3 py-1 text-white">Tandai dibayar</button></form>
                            @endif
                        </article>
                            </div>
                        </details>
                    @empty<div class="rounded-xl bg-white p-6 text-slate-500 md:col-span-2">Belum ada slip payroll yang siap untuk periode ini. Pastikan data presensi sudah diimpor sampai tanggal 25 dan seluruh staf telah dialokasikan ke outlet, divisi, status kerja, serta gaji harian.</div>@endforelse
                </section>
                @if ($payrolls->isNotEmpty())
                    <section class="payroll-summary mx-auto mt-6 w-full max-w-3xl rounded-xl border-2 border-slate-900 bg-white p-5 text-sm">
                        <h2 class="mb-3 bg-slate-950 p-2 text-center font-bold text-white">RINGKASAN PAYROLL {{ strtoupper($months[$periodMonth]) }} {{ $periodYear }}</h2>
                        <p class="mb-3 text-xs text-slate-500">Ringkasan untuk {{ $payrollCount }} slip yang sedang ditampilkan.</p>
                        <div class="grid gap-x-8 gap-y-1 sm:grid-cols-2">
                            <p>TOTAL GAJI POKOK <span class="float-right">Rp {{ number_format($payrollSummary['base_salary'], 0, ',', '.') }}</span></p>
                            <p>TOTAL LEMBUR <span class="float-right">Rp {{ number_format($payrollSummary['overtime'], 0, ',', '.') }}</span></p>
                            <p>TOTAL BONUS <span class="float-right">Rp {{ number_format($payrollSummary['bonus'], 0, ',', '.') }}</span></p>
                            <p class="font-bold">TOTAL PENDAPATAN <span class="float-right">Rp {{ number_format($payrollSummary['gross'], 0, ',', '.') }}</span></p>
                            <p>POTONGAN FINGERPRINT <span class="float-right">Rp {{ number_format($payrollSummary['finger_deduction'], 0, ',', '.') }}</span></p>
                            <p>POTONGAN KETERLAMBATAN <span class="float-right">Rp {{ number_format($payrollSummary['late_deduction'], 0, ',', '.') }}</span></p>
                            <p>POTONGAN BAHAN / KERUSAKAN <span class="float-right">Rp {{ number_format($payrollSummary['material_deduction'], 0, ',', '.') }}</span></p>
                            <p>POTONGAN SP <span class="float-right">Rp {{ number_format($payrollSummary['warning_deduction'], 0, ',', '.') }}</span></p>
                            <p>TOTAL KASBON <span class="float-right">Rp {{ number_format($payrollSummary['cash_advance'], 0, ',', '.') }}</span></p>
                            <p class="font-bold">TOTAL POTONGAN <span class="float-right">Rp {{ number_format($payrollSummary['deductions'], 0, ',', '.') }}</span></p>
                            <p class="border-t-2 border-slate-900 pt-2 text-base font-bold sm:col-span-2">TOTAL GAJI DITERIMA <span class="float-right">Rp {{ number_format($payrollSummary['net'], 0, ',', '.') }}</span></p>
                        </div>
                    </section>
                @endif
            @elseif ($module === 'payroll-bonuses')
                <section class="space-y-5">
                    <p class="rounded-xl border border-violet-200 bg-violet-50 p-4 text-sm leading-6 text-violet-950">
                        Atur bonus default per karyawan dan bonus khusus untuk periode {{ $months[$periodMonth] }} {{ $periodYear }}. Bonus default dipakai otomatis jika tidak ada nilai khusus periode; halaman ini tidak menampilkan rincian gaji.
                    </p>
                    <form method="GET" data-auto-submit class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <input type="hidden" name="month" value="{{ $periodMonth }}">
                        <input type="hidden" name="year" value="{{ $periodYear }}">
                        <label class="block max-w-sm text-sm font-medium text-slate-700">Filter outlet
                            <select name="outlet_id" class="mt-1 w-full rounded-lg border p-2.5">
                                <option value="">Semua outlet</option>
                                @foreach ($outlets as $outlet)
                                    <option value="{{ $outlet->id }}" @selected(request('outlet_id') === $outlet->id)>{{ $outlet->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </form>
                    <div class="overflow-x-auto rounded-2xl bg-white shadow-sm">
                        <table class="w-full min-w-[850px] text-left text-sm">
                            <thead class="bg-slate-100 text-xs uppercase text-slate-600">
                                <tr><th class="p-3">Karyawan</th><th class="p-3">Outlet</th><th class="p-3">Bonus default (Rp)</th><th class="p-3">Bonus periode (Rp)</th><th class="p-3">Aksi</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($bonusEmployees as $employee)
                                    @php($periodOverride = $bonusOverrides->get($employee->id))
                                    <tr class="border-t align-top">
                                        <td class="p-3 font-medium">{{ $employee->full_name }}<span class="mt-1 block text-xs font-normal text-slate-500">{{ $employee->division?->name ?: $employee->position ?: 'Divisi belum diatur' }}</span></td>
                                        <td class="p-3">{{ $employee->outlet?->name ?: '—' }}</td>
                                        <td colspan="3" class="p-3">
                                            <form method="POST" action="{{ route('hr.operations.store', ['module' => 'payroll-bonuses']) }}" class="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                                                @csrf
                                                <input type="hidden" name="employee_id" value="{{ $employee->id }}">
                                                <input type="hidden" name="period_month" value="{{ $periodMonth }}">
                                                <input type="hidden" name="period_year" value="{{ $periodYear }}">
                                                <label class="text-xs font-medium text-slate-600">Default tiap periode
                                                    <input name="default_bonus" type="number" min="0" max="1000000000" required value="{{ old('default_bonus', $employee->default_bonus) }}" class="mt-1 w-full rounded-lg border p-2.5 text-sm">
                                                </label>
                                                <label class="text-xs font-medium text-slate-600">Override periode ini
                                                    <input name="period_bonus" type="number" min="0" max="1000000000" value="{{ old('period_bonus', $periodOverride?->amount) }}" placeholder="Gunakan default" class="mt-1 w-full rounded-lg border p-2.5 text-sm">
                                                </label>
                                                <div class="flex flex-col justify-end gap-2">
                                                    @if ($periodOverride)
                                                        <label class="flex items-center gap-2 text-xs text-slate-600"><input name="clear_period_bonus" type="checkbox" value="1" class="rounded border-slate-300"> Hapus override</label>
                                                    @endif
                                                    <button class="rounded-lg bg-violet-700 px-3 py-2.5 text-sm font-semibold text-white hover:bg-violet-800">Simpan bonus</button>
                                                </div>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="p-5 text-center text-slate-500">Tidak ada karyawan aktif untuk filter outlet ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </main>
    </div>
    <script>
        document.querySelectorAll('[data-leave-form-switcher]').forEach((switcher) => {
            const tabs = switcher.querySelectorAll('[data-leave-form-tab]');
            const panels = switcher.querySelectorAll('[data-leave-form-panel]');
            const indicator = switcher.querySelector('[data-leave-form-indicator]');

            tabs.forEach((tab) => {
                tab.addEventListener('click', () => {
                    const activeForm = tab.dataset.leaveFormTab;
                    switcher.dataset.activeForm = activeForm;
                    indicator?.classList.toggle('translate-x-full', activeForm === 'exception');

                    tabs.forEach((item) => {
                        const isActive = item === tab;
                        item.setAttribute('aria-pressed', String(isActive));
                        item.classList.toggle('text-slate-900', isActive);
                        item.classList.toggle('text-slate-500', !isActive);
                    });
                    panels.forEach((panel) => {
                        panel.hidden = panel.dataset.leaveFormPanel !== activeForm;
                    });
                });
            });
        });

        document.querySelectorAll('[data-employee-account-form]').forEach((form) => {
            const position = form.querySelector('[data-employee-position]');
            const userSelect = form.querySelector('select[name="user_id"]');
            const accountFields = form.querySelector('[data-leader-account-fields]');
            const accountEmail = form.querySelector('[data-account-email]');
            const accountPassword = form.querySelector('[data-account-password]');
            if (!position || !accountFields || !accountEmail || !accountPassword) {
                return;
            }

            const updateAccountFields = () => {
                const isLeader = position.value === 'leader';
                const selectedUser = userSelect?.selectedOptions[0];
                const hasExistingAccount = Boolean(selectedUser?.value || form.dataset.linkedEmail);
                accountFields.hidden = !isLeader;
                accountEmail.required = isLeader && !hasExistingAccount;
                accountPassword.required = isLeader && !hasExistingAccount;
                accountPassword.placeholder = hasExistingAccount
                    ? 'Password baru (kosongkan jika tidak diubah)'
                    : 'Password (minimal 8 karakter)';

                if (isLeader && selectedUser?.dataset.accountEmail) {
                    accountEmail.value = selectedUser.dataset.accountEmail;
                } else if (isLeader && !userSelect && form.dataset.linkedEmail) {
                    accountEmail.value = form.dataset.linkedEmail;
                } else if (userSelect && !selectedUser?.value) {
                    accountEmail.value = '';
                }
            };

            position.addEventListener('change', updateAccountFields);
            userSelect?.addEventListener('change', updateAccountFields);
            updateAccountFields();
        });

        document.querySelectorAll('form[data-auto-submit]').forEach((form) => {
            let submitTimeout;
            form.addEventListener('change', (event) => {
                if (event.target instanceof HTMLSelectElement) {
                    window.clearTimeout(submitTimeout);
                    form.requestSubmit();
                } else if (event.target instanceof HTMLInputElement && event.target.type !== 'search') {
                    window.clearTimeout(submitTimeout);
                    form.requestSubmit();
                }
            });
            form.addEventListener('input', (event) => {
                if (event.target instanceof HTMLInputElement && ['search', 'number'].includes(event.target.type)) {
                    window.clearTimeout(submitTimeout);
                    submitTimeout = window.setTimeout(() => form.requestSubmit(), 400);
                }
            });
        });

        document.querySelectorAll('[data-attendance-exception-type]').forEach((typeSelect) => {
            const detailField = typeSelect.closest('form')?.querySelector('[data-attendance-exception-detail]');
            const detailInput = detailField?.querySelector('input[name="exception_type_detail"]');
            if (!detailField || !detailInput) return;

            const updateDetailField = () => {
                const isOther = typeSelect.value === 'other';
                detailField.hidden = !isOther;
                detailInput.disabled = !isOther;
                detailInput.required = isOther;
            };

            typeSelect.addEventListener('change', updateDetailField);
            updateDetailField();
        });

        document.querySelectorAll('[data-payroll-overtime-form]').forEach((form) => {
            const overtimeMode = form.querySelector('select[name="overtime_manual"]');
            form.querySelectorAll('input[name="overtime_shifts"], input[name="overtime_shift_rate"], input[name="overtime_hours"]')
                .forEach((input) => {
                    input.addEventListener('input', () => {
                        overtimeMode.value = '1';
                    });
                });
        });

        const employeeFilters = document.querySelector('[data-employee-filters]');
        if (employeeFilters) {
            let employeeSearchTimeout;
            employeeFilters.addEventListener('change', (event) => {
                if (event.target instanceof HTMLSelectElement) {
                    window.clearTimeout(employeeSearchTimeout);
                    employeeFilters.requestSubmit();
                }
            });
            employeeFilters.addEventListener('input', (event) => {
                if (event.target.name === 'employee_search') {
                    window.clearTimeout(employeeSearchTimeout);
                    employeeSearchTimeout = window.setTimeout(() => employeeFilters.requestSubmit(), 400);
                }
            });
        }

        function printPayrollSlips() {
            document.querySelectorAll('.payroll-entry').forEach((entry) => {
                entry.dataset.wasOpen = entry.open ? '1' : '0';
                entry.open = true;
            });
            window.print();
        }

        window.addEventListener('afterprint', () => {
            document.querySelectorAll('.payroll-entry').forEach((entry) => {
                entry.open = entry.dataset.wasOpen === '1';
                delete entry.dataset.wasOpen;
            });
        });

        window.scheduleEditor = (userOutletIds, outletNames, selectedUser, shifts) => ({
            userOutletIds,
            outletNames,
            selectedUser,
            shifts,
            allowedOutletIds() {
                return this.userOutletIds[this.selectedUser] || [];
            },
            outletAvailable(outletId, index) {
                return !this.shifts.some((shift, shiftIndex) =>
                    shiftIndex !== index && String(shift.outlet_id) === String(outletId)
                );
            },
            addShift() {
                const usedOutletIds = this.shifts.map((shift) => String(shift.outlet_id));
                const nextOutletId = this.allowedOutletIds().find((outletId) =>
                    !usedOutletIds.includes(String(outletId))
                );
                this.shifts.push({
                    outlet_id: nextOutletId ? String(nextOutletId) : '',
                    is_off: '0',
                    start_time: '',
                    end_time: '',
                });
            },
            resetShifts() {
                this.shifts = [{
                    outlet_id: '',
                    is_off: '0',
                    start_time: '',
                    end_time: '',
                }];
            },
            removeShift(index) {
                if (this.shifts.length > 1) {
                    this.shifts.splice(index, 1);
                }
            },
        });
    </script>
    @include('operations.partials.notifications')
</body>
</html>
