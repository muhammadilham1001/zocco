@php
    $roleName = match ($role) {
        'leader' => 'Leader',
        'supervisor' => 'Supervisor / SPV',
        'manager' => 'Manager',
        'admin' => 'Admin',
        default => 'Staf',
    };
    $accent = match ($role) {
        'leader', 'admin' => 'amber',
        'supervisor' => 'sky',
        'manager' => 'violet',
        default => 'emerald',
    };
    $dashboardRoute = match ($role) {
        'admin' => 'DashboardAdmin',
        'user' => 'dashboard',
        default => $role.'.dashboard',
    };
    $dashboardActive = $activeModule === null;
@endphp

<div x-cloak x-show="sidebarOpen" @click="sidebarOpen = false"
    class="no-print fixed inset-0 z-30 bg-slate-950/60 lg:hidden"></div>

<aside
    class="no-print fixed inset-y-0 left-0 z-40 flex w-72 max-w-[calc(100vw-1rem)] flex-col overflow-hidden bg-slate-950 px-4 py-5 text-white transition-transform duration-200 ease-in-out sm:px-5 sm:py-6 lg:sticky lg:top-0 lg:h-screen lg:self-start lg:translate-x-0"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    @keydown.escape.window="sidebarOpen = false">
    <div class="flex items-center justify-between border-b border-white/10 pb-5">
        <a href="{{ route($dashboardRoute) }}" class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-{{ $accent }}-500 font-bold text-slate-950">Z</span>
            <span>
                <span class="block font-semibold">Zocco Group</span>
                <span class="block text-xs text-slate-400">Panel {{ $roleName }}</span>
            </span>
        </a>
        <button type="button"
            class="flex h-10 w-10 items-center justify-center rounded-lg text-xl text-slate-400 transition hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white lg:hidden"
            @click="sidebarOpen = false" aria-label="Tutup menu">
            ✕
        </button>
    </div>

    <div class="my-5 flex items-center justify-between gap-2 rounded-xl border border-white/10 bg-white/5 p-3">
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold">{{ auth()->user()->name }}</p>
            <p class="mt-1 text-xs text-slate-400">{{ $roleName }}</p>
        </div>
        <button type="button" data-theme-toggle aria-pressed="false" aria-label="Ganti ke tema gelap"
            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400"
            title="Ganti ke tema gelap">
            <svg data-theme-icon="moon" class="hidden h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9 9 0 1020.354 15.354z" />
            </svg>
            <svg data-theme-icon="sun" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364-.707-.707M6.343 6.343l-.707-.707m12.728 0-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
            </svg>
            <span data-theme-toggle-label class="sr-only">Mode terang</span>
        </button>
    </div>

    <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain">
        <a href="{{ route($dashboardRoute) }}"
            @if ($dashboardActive) aria-current="page" @endif
            class="flex items-center rounded-xl px-3 py-3 text-sm font-semibold transition {{ $dashboardActive ? 'bg-'.$accent.'-500/15 text-'.$accent.'-300' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
            Dashboard
        </a>

        <p class="px-3 pb-2 pt-6 text-[10px] font-bold uppercase tracking-[0.2em] text-slate-500">
            Menu {{ $roleName }}
        </p>
        @if ($role === 'supervisor')
            <a href="{{ route('supervisor.menus') }}"
                @if ($activeModule === 'menu-catalog') aria-current="page" @endif
                class="block rounded-xl px-3 py-3 text-sm transition {{ $activeModule === 'menu-catalog' ? 'bg-sky-500 text-slate-950 font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                Daftar Menu Outlet
            </a>
        @endif
        @if ($role === 'manager')
            <a href="{{ route('operations.beans.index') }}"
                @if ($activeModule === 'beans') aria-current="page" @endif
                class="block rounded-xl px-3 py-3 text-sm transition {{ $activeModule === 'beans' ? 'bg-'.$accent.'-500 text-slate-950 font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                Beans &amp; Merchandise
            </a>
        @endif
        @if ($role === 'manager')
            <a href="{{ route('manager.orders.index') }}"
                @if ($activeModule === 'orders') aria-current="page" @endif
                class="block rounded-xl px-3 py-3 text-sm transition {{ $activeModule === 'orders' ? 'bg-'.$accent.'-500 text-slate-950 font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                Pesanan Beans &amp; Merchandise
            </a>
        @endif
        @foreach ($menu as $module => $label)
            @php($active = $activeModule === $module)
            <a href="{{ route('hr.operations.index', ['module' => $module]) }}"
                @if ($active) aria-current="page" @endif
                class="block rounded-xl px-3 py-3 text-sm transition {{ $active ? 'bg-'.$accent.'-500 text-slate-950 font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                {{ $label }}
            </a>
        @endforeach
    </nav>

    <form method="POST" action="{{ route('logout') }}" class="border-t border-white/10 pt-4">
        @csrf
        <button type="submit"
            class="w-full rounded-xl border border-red-400/20 px-3 py-3 text-left text-sm font-medium text-red-300 hover:bg-red-400/10">
            Keluar
        </button>
    </form>
</aside>
