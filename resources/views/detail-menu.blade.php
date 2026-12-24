<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu Lengkap - {{ $outlet->name }}</title>
    <link rel="icon" type="image/png" href="{{ asset('icon.png') }}">
    <link
        href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="{{ asset('css/responsive.css') }}">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        :root {
            color-scheme: dark;
            --menu-bg: #0d182b;
            --menu-surface: #16243a;
            --menu-surface-raised: #1c2d45;
            --menu-gold: #d89a17;
            --menu-gold-light: #f0c767;
            --menu-text: #f5f2ea;
            --menu-muted: #aab3c1;
            --menu-border: rgba(235, 239, 244, 0.12);
            --menu-ease: cubic-bezier(0.22, 1, 0.36, 1);
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            min-height: 100vh;
            overflow-x: hidden;
            background: var(--menu-bg);
            color: var(--menu-text);
            font-family: 'Montserrat', sans-serif;
        }

        [x-cloak] {
            display: none !important;
        }

        .food-menu-page {
            isolation: isolate;
            position: relative;
        }

        .food-menu-page::before {
            position: absolute;
            z-index: -1;
            top: -285px;
            left: -9%;
            width: 72%;
            height: 490px;
            border-radius: 0 0 58% 38%;
            background: linear-gradient(135deg, rgba(216, 154, 23, 0.12), transparent 68%);
            content: '';
            transform: rotate(-8deg);
        }

        .menu-header {
            background: rgba(13, 24, 43, 0.9);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }

        .menu-search {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--menu-border);
            transition: box-shadow 180ms ease, background 180ms ease;
        }

        .menu-search:focus-within {
            background: rgba(255, 255, 255, 0.09);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--menu-gold) 18%, transparent);
        }

        .menu-search input::placeholder {
            color: var(--menu-muted);
        }

        .showcase-area {
            display: flex;
            min-height: min(680px, calc(100svh - 190px));
            flex-direction: column;
            justify-content: center;
            padding: 28px 0 24px;
        }

        .plate-orbit {
            border: 1px solid color-mix(in srgb, var(--menu-gold) 34%, transparent);
        }

        .plate-photo {
            background: var(--menu-surface-raised);
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.34);
            will-change: transform, opacity;
        }

        .featured-slide-stack {
            display: grid;
            width: 100%;
            min-width: 0;
        }

        .featured-slide {
            grid-area: 1 / 1;
            align-self: center;
            grid-template-areas:
                "photo"
                "thumbnails"
                "copy"
                "info";
            grid-template-columns: minmax(0, 1fr);
            row-gap: 20px;
        }

        .featured-photo-stage {
            grid-area: photo;
        }

        .featured-copy {
            grid-area: copy;
        }

        .featured-info {
            grid-area: info;
        }

        .featured-thumbnails {
            grid-area: thumbnails;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-width: 0;
        }

        .featured-thumbnail-list {
            display: flex;
            min-width: 0;
            max-width: 100%;
            align-items: center;
            justify-content: center;
            gap: 8px;
            overflow-x: auto;
            padding: 2px 0;
            scrollbar-width: none;
        }

        .featured-thumbnail-list::-webkit-scrollbar {
            display: none;
        }

        .thumbnail-arrow {
            display: inline-flex;
            width: 30px;
            height: 36px;
            flex: 0 0 auto;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            color: var(--menu-gold-light);
            transition: background-color 180ms ease, color 180ms ease;
        }

        .thumbnail-arrow:hover {
            background: rgba(255, 255, 255, 0.08);
            color: var(--menu-text);
        }

        .thumbnail-arrow:focus-visible {
            outline: 2px solid var(--menu-gold-light);
            outline-offset: 2px;
        }

        @keyframes plateEnterNext {
            from {
                opacity: 0;
                transform: translate(80px, -92px) rotate(25deg) scale(0.78);
            }
            to {
                opacity: 1;
                transform: translate(0, 0) rotate(0) scale(1);
            }
        }

        @keyframes plateExitNext {
            from {
                opacity: 1;
                transform: translate(0, 0) rotate(0) scale(1);
            }
            to {
                opacity: 0;
                transform: translate(-82px, 94px) rotate(-25deg) scale(0.78);
            }
        }

        @keyframes plateEnterPrev {
            from {
                opacity: 0;
                transform: translate(-82px, 94px) rotate(-25deg) scale(0.78);
            }
            to {
                opacity: 1;
                transform: translate(0, 0) rotate(0) scale(1);
            }
        }

        @keyframes plateExitPrev {
            from {
                opacity: 1;
                transform: translate(0, 0) rotate(0) scale(1);
            }
            to {
                opacity: 0;
                transform: translate(80px, -92px) rotate(25deg) scale(0.78);
            }
        }

        .plate-enter-next {
            animation: plateEnterNext 720ms var(--menu-ease) both;
        }

        .plate-exit-next {
            animation: plateExitNext 650ms var(--menu-ease) both;
        }

        .plate-enter-prev {
            animation: plateEnterPrev 720ms var(--menu-ease) both;
        }

        .plate-exit-prev {
            animation: plateExitPrev 650ms var(--menu-ease) both;
        }

        @keyframes menuCopyEnter {
            from {
                opacity: 0;
                transform: translateY(14px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes menuCopyExit {
            from {
                opacity: 1;
                transform: translateY(0);
            }
            to {
                opacity: 0;
                transform: translateY(-12px);
            }
        }

        .menu-copy-enter {
            animation: menuCopyEnter 480ms var(--menu-ease) both;
        }

        .menu-copy-exit {
            animation: menuCopyExit 300ms ease-in both;
        }

        .menu-info-panel {
            background: var(--menu-surface);
            box-shadow: 0 14px 36px rgba(0, 0, 0, 0.24);
        }

        .featured-thumbnail {
            box-shadow: 0 8px 22px rgba(0, 0, 0, 0.2);
        }

        .menu-food-placeholder {
            background:
                radial-gradient(circle at 35% 32%, color-mix(in srgb, var(--menu-gold-light) 20%, transparent), transparent 28%),
                linear-gradient(145deg, #243650, var(--menu-surface) 55%, #101b2e);
        }

        .menu-card-image {
            background:
                radial-gradient(circle at 35% 32%, color-mix(in srgb, var(--menu-gold-light) 16%, transparent), transparent 28%),
                linear-gradient(145deg, #243650, var(--menu-surface) 55%, #101b2e);
        }

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }

        @media (max-width: 640px) {
            .food-menu-page::before {
                top: -310px;
                left: -28%;
                width: 125%;
                height: 430px;
            }

            .showcase-area {
                min-height: auto;
                padding: 20px 0 36px;
            }

            .featured-slide {
                row-gap: 18px;
            }

            .featured-thumbnail-list {
                gap: 6px;
            }

            .featured-thumbnail-item {
                width: 74px;
                padding: 7px;
            }

            #menu-list {
                padding-bottom: 3rem;
            }
        }

        @media (min-width: 1024px) {
            .featured-slide {
                grid-template-areas:
                    "photo copy info"
                    "thumbnails thumbnails thumbnails";
                grid-template-columns: 290px minmax(280px, 1fr) 230px;
                column-gap: 3rem;
                row-gap: 2rem;
            }
        }
    </style>
    @include('layouts.UserTypography')
</head>

<body class="food-menu-page" x-data="{
    search: '',
    featuredMenus: @js($featuredMenuData),
    featuredIndex: 0,
    featuredPreviousIndex: 0,
    featuredTransitioning: false,
    featuredDirection: 'next',
    activeMenu: null,
    infoTab: 'overview',
    isSearching() { return this.search.trim() !== '' },
    selectFeatured(index, direction = null) {
        if (index === this.featuredIndex || this.featuredTransitioning) return;
        this.featuredPreviousIndex = this.featuredIndex;
        this.featuredDirection = direction || (index > this.featuredIndex ? 'next' : 'prev');
        this.featuredIndex = index;
        this.infoTab = 'overview';
        this.featuredTransitioning = true;
        window.setTimeout(() => this.featuredTransitioning = false, 720);
    },
    nextFeatured() {
        if (this.featuredMenus.length) this.selectFeatured((this.featuredIndex + 1) % this.featuredMenus.length, 'next');
    },
    previousFeatured() {
        if (this.featuredMenus.length) this.selectFeatured((this.featuredIndex - 1 + this.featuredMenus.length) % this.featuredMenus.length, 'prev');
    },
    openMenu(menu) {
        this.activeMenu = {
            id: menu.id,
            name: menu.name,
            image: menu.image || '',
            description: menu.description || '',
            price: menu.price,
            category: menu.category || 'Menu',
            available: menu.available === true || menu.available === '1'
        };
        this.infoTab = 'overview';
    },
    hasVisibleMenus(section) {
        const term = this.search.trim().toLowerCase();
        return !term || Array.from(section.querySelectorAll('[data-menu-name]'))
            .some(menu => menu.dataset.menuName.includes(term));
    }
}"
    @keydown.escape.window="activeMenu = null">

    <header class="menu-header sticky top-0 z-50 border-b border-white/10">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-5 py-4">
            <div class="flex min-w-0 items-center gap-3">
                <a href="{{ url('/outlet/' . $outlet->id) }}"
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#d89a17] text-[#101b2d] transition hover:-translate-x-0.5 hover:bg-[#f0c767]"
                    aria-label="Kembali ke outlet">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 18-6-6 6-6" />
                    </svg>
                </a>
                <div class="min-w-0">
                    <p class="text-[9px] font-bold uppercase tracking-[0.22em] text-[#aab3c1]">Daftar menu</p>
                    <h1 class="truncate text-sm font-bold tracking-[0.04em] text-[#f5f2ea]">{{ $outlet->name }}</h1>
                </div>
            </div>

            <label class="menu-search flex w-full items-center gap-3 rounded-full px-4 py-2.5 sm:ml-auto sm:w-[320px]">
                <svg class="h-4 w-4 shrink-0 text-[#d89a17]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="11" cy="11" r="7" stroke-width="1.7"></circle>
                    <path d="m16 16 4 4" stroke-linecap="round" stroke-width="1.7"></path>
                </svg>
                <input x-model="search" type="search" placeholder="Cari menu favorit..."
                    class="w-full border-0 bg-transparent p-0 text-xs text-[#f5f2ea] outline-none placeholder:text-[#909bac] focus:ring-0">
            </label>
        </div>
    </header>

    <main class="px-5">
        @if ($featuredMenuData->isNotEmpty())
            <section class="showcase-area mx-auto max-w-7xl" x-show="!isSearching()" aria-label="Menu unggulan outlet">
                <div class="featured-slide-stack">
                    <template x-for="(menu, index) in featuredMenus" :key="menu.id">
                        <article x-show="featuredIndex === index"
                            x-transition:enter="transition ease-out duration-700"
                            x-transition:enter-start="translate-y-3 opacity-0"
                            x-transition:enter-end="translate-y-0 opacity-100"
                            x-transition:leave="transition ease-in duration-650"
                            x-transition:leave-start="opacity-100"
                            x-transition:leave-end="opacity-0"
                            :class="featuredIndex === index ? 'z-10' : 'z-0'"
                            class="featured-slide grid items-center">
                        <div class="featured-photo-stage relative mx-auto aspect-square w-[min(72vw,290px)]">
                            <div class="plate-orbit absolute inset-[-10px] rounded-full"></div>
                            <div class="plate-photo absolute inset-0 overflow-hidden rounded-full bg-[#1c2d45]"
                                :class="featuredTransitioning && featuredIndex === index ? 'plate-enter-' + featuredDirection : featuredTransitioning && featuredPreviousIndex === index ? 'plate-exit-' + featuredDirection : ''">
                                <img x-show="menu.image" :src="menu.image || null" :alt="menu.name"
                                    @@error="if (menu.image) menu.image = ''"
                                    class="h-full w-full object-cover">
                                <div x-show="!menu.image"
                                    class="menu-food-placeholder absolute inset-0 flex items-center justify-center text-[#d89a17]">
                                    <svg class="h-20 w-20 opacity-75" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9" stroke-width="0.8"></circle>
                                        <path stroke-linecap="round" stroke-width="0.8"
                                            d="M8 3.8v4.4m2-4.4v4.4M6.5 8.2h5M9 8.2V20m9-16v16m0-16c-2.2 1.4-3.1 3.7-3.1 6.1 0 1.4 1.1 2.5 2.5 2.5h.6" />
                                    </svg>
                                </div>
                            </div>
                        </div>

                        <div class="featured-copy text-center lg:text-left"
                            :class="featuredTransitioning && featuredIndex === index ? 'menu-copy-enter' : featuredTransitioning && featuredPreviousIndex === index ? 'menu-copy-exit' : ''">
                            <p class="mb-4 text-[10px] font-semibold uppercase tracking-[0.18em] text-[#aab3c1]">
                                <span x-text="menu.category"></span>
                                <span class="px-1.5 text-[#d7ac49]">/</span>
                                {{ $outlet->name }}
                            </p>
                            <h2 class="break-words text-4xl font-semibold uppercase leading-[1.05] tracking-[-0.06em] text-[#f5f2ea] sm:text-5xl lg:text-[4.25rem]"
                                x-text="menu.name"></h2>
                            <p class="mx-auto mt-4 max-w-lg text-sm font-normal leading-6 text-[#aab3c1] lg:mx-0"
                                x-text="menu.description || 'Sajian pilihan dari outlet ini.'"></p>
                            <div class="mt-6 flex flex-wrap items-center justify-center gap-4 lg:justify-start">
                                <span class="text-xl font-bold tracking-tight text-[#d89a17]">
                                    Rp <span x-text="menu.price"></span>
                                </span>
                                <button type="button" @click="openMenu(menu)"
                                    class="rounded-full bg-[#d89a17] px-5 py-2.5 text-[11px] font-semibold text-[#101b2d] transition hover:bg-[#f0c767]">
                                    Lihat detail
                                </button>
                            </div>
                        </div>

                        <aside class="featured-info menu-info-panel mx-auto w-full max-w-[280px] rounded-[22px] border border-white/10 bg-[#16243a] p-5 sm:p-6">
                            <div class="flex gap-5 border-b border-[#34435a] pb-3" role="tablist" aria-label="Informasi menu">
                                <button type="button" role="tab" :aria-selected="infoTab === 'overview'" @click="infoTab = 'overview'"
                                    :class="infoTab === 'overview' ? 'border-[#d89a17] text-[#f5f2ea]' : 'border-transparent text-[#8993a3]'"
                                    class="border-b-2 pb-2 text-[10px] font-semibold transition-colors">
                                    Ringkasan
                                </button>
                                <button type="button" role="tab" :aria-selected="infoTab === 'details'" @click="infoTab = 'details'"
                                    :class="infoTab === 'details' ? 'border-[#d89a17] text-[#f5f2ea]' : 'border-transparent text-[#8993a3]'"
                                    class="border-b-2 pb-2 text-[10px] font-semibold transition-colors">
                                    Info menu
                                </button>
                            </div>
                            <div x-show="infoTab === 'overview'" role="tabpanel" class="min-h-[128px] pt-4">
                                <p class="text-xs leading-6 text-[#b2bbc9]"
                                    x-text="menu.description || 'Sajian pilihan yang tersedia di outlet ini.'"></p>
                                <div class="mt-5 flex items-center gap-2 text-[10px] font-semibold"
                                    :class="menu.available ? 'text-[#71c79f]' : 'text-[#ef9b8c]'">
                                    <span class="h-1.5 w-1.5 rounded-full"
                                        :class="menu.available ? 'bg-[#71c79f]' : 'bg-[#ef9b8c]'"></span>
                                    <span x-text="menu.available ? 'Tersedia saat ini' : 'Sedang tidak tersedia'"></span>
                                </div>
                            </div>
                            <div x-show="infoTab === 'details'" x-cloak role="tabpanel" class="min-h-[128px] space-y-3 pt-4">
                                <div class="flex items-center justify-between gap-3 text-xs">
                                    <span class="text-[#aab3c1]">Kategori</span>
                                    <span class="text-right font-semibold text-[#e5e9ef]" x-text="menu.category"></span>
                                </div>
                                <div class="flex items-center justify-between gap-3 text-xs">
                                    <span class="text-[#aab3c1]">Harga</span>
                                    <span class="font-semibold text-[#e5e9ef]">Rp <span x-text="menu.price"></span></span>
                                </div>
                                <div class="flex items-center justify-between gap-3 text-xs">
                                    <span class="text-[#aab3c1]">Outlet</span>
                                    <span class="text-right font-semibold text-[#e5e9ef]">{{ $outlet->name }}</span>
                                </div>
                            </div>
                        </aside>

                        <div x-show="featuredMenus.length > 1" class="featured-thumbnails" aria-label="Pilih menu unggulan">
                            <button type="button" @click="previousFeatured()" aria-label="Menu sebelumnya"
                                class="thumbnail-arrow">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 18-6-6 6-6" />
                                </svg>
                            </button>
                            <div class="featured-thumbnail-list">
                                <template x-for="(thumbnail, thumbnailIndex) in featuredMenus" :key="thumbnail.id + '-thumbnail'">
                                    <button type="button" @click="selectFeatured(thumbnailIndex)"
                                        :aria-label="'Tampilkan ' + thumbnail.name"
                                        :aria-pressed="featuredIndex === thumbnailIndex"
                                        :class="featuredIndex === thumbnailIndex ? 'featured-thumbnail bg-[#d89a17]' : 'bg-transparent hover:bg-white/10'"
                                        class="featured-thumbnail-item flex w-[82px] shrink-0 flex-col items-center gap-2 rounded-2xl p-2 transition">
                                        <span class="relative h-12 w-12 overflow-hidden rounded-full bg-[#283850]">
                                            <img x-show="thumbnail.image" :src="thumbnail.image || null" :alt="thumbnail.name"
                                                @@error="if (thumbnail.image) thumbnail.image = ''"
                                                class="h-full w-full object-cover">
                                            <span x-show="!thumbnail.image" class="absolute inset-0 flex items-center justify-center text-[#d7ac49]">
                                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-width="1.5" d="M7 8h10l1 11H6L7 8Zm2 0a3 3 0 0 1 6 0" />
                                                </svg>
                                            </span>
                                        </span>
                                        <span :class="featuredIndex === thumbnailIndex ? 'text-[#101b2d]' : 'text-[#c5ccd6]'"
                                            class="line-clamp-2 text-center text-[9px] font-medium leading-3"
                                            x-text="thumbnail.name"></span>
                                    </button>
                                </template>
                            </div>
                            <button type="button" @click="nextFeatured()" aria-label="Menu berikutnya"
                                class="thumbnail-arrow">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m9 18 6-6-6-6" />
                                </svg>
                            </button>
                        </div>
                        </article>
                    </template>
                </div>

                <div x-show="false" class="hidden mt-8 flex items-center justify-start gap-3 overflow-x-auto py-2 sm:justify-center">
                    <template x-for="(menu, index) in featuredMenus" :key="menu.id + '-thumbnail'">
                        <button type="button" @click="selectFeatured(index)"
                            :aria-label="'Tampilkan ' + menu.name"
                            :aria-pressed="featuredIndex === index"
                            :class="featuredIndex === index ? 'featured-thumbnail bg-[#d89a17]' : 'bg-transparent hover:bg-white/10'"
                            class="flex w-[82px] shrink-0 flex-col items-center gap-2 rounded-2xl p-2 transition">
                            <span class="relative h-12 w-12 overflow-hidden rounded-full bg-[#283850]">
                                <img x-show="menu.image" :src="menu.image || null" :alt="menu.name"
                                    @@error="if (menu.image) menu.image = ''"
                                    class="h-full w-full object-cover">
                                <span x-show="!menu.image" class="absolute inset-0 flex items-center justify-center text-[#d7ac49]">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 8h10l1 11H6L7 8Zm2 0a3 3 0 0 1 6 0" />
                                    </svg>
                                </span>
                            </span>
                            <span :class="featuredIndex === index ? 'text-[#101b2d]' : 'text-[#c5ccd6]'"
                                class="line-clamp-2 text-center text-[9px] font-medium leading-3"
                                x-text="menu.name"></span>
                        </button>
                    </template>
                </div>
            </section>
        @endif

        <section id="menu-list" class="mx-auto max-w-7xl pb-16">
            <div class="menu-list-intro mb-7 flex items-end justify-between gap-4">
                <div>
                    <p class="text-[9px] font-bold uppercase tracking-[0.2em] text-[#d7ac49]">{{ $outlet->name }}</p>
                    <h2 class="mt-1 text-2xl font-semibold tracking-tight text-[#f5f2ea] sm:text-3xl">Menu lainnya</h2>
                </div>
                <p class="hidden text-xs text-[#aab3c1] sm:block">Pilih menu untuk melihat detail</p>
            </div>

            @if ($categories->isNotEmpty())
                <nav class="mb-8 flex gap-2 overflow-x-auto pb-2" x-show="!isSearching()"
                    aria-label="Kategori menu">
                    @foreach ($categories as $cat)
                        <a href="#cat-{{ $cat->id }}"
                            class="shrink-0 rounded-full border border-white/10 bg-[#16243a] px-4 py-2 text-[10px] font-bold uppercase tracking-[0.12em] text-[#aab3c1] transition-colors hover:border-[#d89a17] hover:text-[#f0c767]">
                            {{ $cat->name }}
                        </a>
                    @endforeach
                </nav>
            @endif

            @if ($menus->isEmpty())
                <div class="menu-empty-state rounded-3xl border border-dashed border-white/20 bg-[#16243a] px-6 py-12 text-center">
                    <p class="text-lg font-semibold text-[#f5f2ea]">Menu sedang disiapkan</p>
                    <p class="mt-2 text-sm text-[#aab3c1]">Belum ada menu yang bisa ditampilkan untuk outlet ini.</p>
                </div>
            @else
                @foreach ($categories as $cat)
                    @php $categoryMenus = $menus->where('category_id', $cat->id); @endphp
                    @if ($categoryMenus->isNotEmpty())
                        <section id="cat-{{ $cat->id }}" class="menu-category-group mb-12 scroll-mt-32"
                            x-show="hasVisibleMenus($el)">
                            <div class="menu-category-heading mb-5 flex items-center gap-4" x-show="!isSearching()">
                                <h3 class="text-xs font-bold uppercase tracking-[0.16em] text-[#f0c767]">{{ $cat->name }}</h3>
                                <div class="h-px flex-1 bg-white/15"></div>
                            </div>

                            <div class="menu-category-cards grid grid-cols-2 gap-3 sm:gap-5 xl:grid-cols-3">
                                @foreach ($categoryMenus as $item)
                                    <button type="button" data-id="{{ $item->id }}"
                                        data-name="{{ $item->name }}"
                                        data-image="{{ $item->image_url ? asset('storage/' . $item->image_url) : '' }}"
                                        data-description="{{ $item->description ?? '' }}"
                                        data-price="{{ number_format((float) $item->price, 0, ',', '.') }}"
                                        data-category="{{ $item->category?->name ?? $cat->name }}"
                                        data-available="{{ $item->is_available ? '1' : '0' }}"
                                        data-menu-name="{{ \Illuminate\Support\Str::lower($item->name . ' ' . ($item->description ?? '') . ' ' . $cat->name) }}"
                                        @click="openMenu($el.dataset)"
                                        x-show="!search.trim() || $el.dataset.menuName.includes(search.trim().toLowerCase())"
                                        x-transition
                                        class="group w-full overflow-hidden rounded-[22px] border border-white/10 bg-[#16243a] text-left transition duration-300 hover:-translate-y-1 hover:border-[#d89a17] hover:shadow-lg">
                                        <div class="menu-card-image relative aspect-[4/3] overflow-hidden">
                                            <div class="absolute inset-0 flex items-center justify-center text-[#d7ac49]/70">
                                                <svg class="h-10 w-10" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <circle cx="12" cy="12" r="9" stroke-width="0.8"></circle>
                                                    <path stroke-linecap="round" stroke-width="0.8" d="M8 3.8v4.4m2-4.4v4.4M6.5 8.2h5M9 8.2V20m9-16v16m0-16c-2.2 1.4-3.1 3.7-3.1 6.1" />
                                                </svg>
                                            </div>
                                            @if ($item->image_url)
                                                <img src="{{ asset('storage/' . $item->image_url) }}" alt="{{ $item->name }}"
                                                    onerror="this.remove()"
                                                    class="relative z-10 h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]">
                                            @endif
                                            <span class="absolute left-3 top-3 rounded-full bg-[#101b2d]/90 px-3 py-1 text-[9px] font-semibold text-[#f5f2ea] backdrop-blur">
                                                {{ $cat->name }}
                                            </span>
                                            @if (!$item->is_available)
                                                <span class="absolute right-3 top-3 rounded-full bg-[#d89a17]/90 px-3 py-1 text-[9px] font-semibold text-[#101b2d]">
                                                    Habis
                                                </span>
                                            @endif
                                        </div>
                                        <div class="p-3 sm:p-5">
                                            <div class="flex min-h-12 items-start justify-between gap-3">
                                                <h4 class="text-sm font-semibold leading-snug text-[#f5f2ea] sm:text-base">{{ $item->name }}</h4>
                                                <span class="shrink-0 pt-1 text-[8px] font-semibold sm:text-[9px] {{ $item->is_available ? 'text-[#71c79f]' : 'text-[#ef9b8c]' }}">
                                                    {{ $item->is_available ? 'Tersedia' : 'Habis' }}
                                                </span>
                                            </div>
                                            <p class="mt-2 min-h-10 line-clamp-2 text-[10px] leading-4 text-[#aab3c1] sm:text-xs sm:leading-5">
                                                {{ $item->description ?? 'Sajian pilihan dari ' . $outlet->name . '.' }}
                                            </p>
                                            <div class="mt-3 flex items-center justify-between gap-1 border-t border-white/10 pt-3 sm:mt-4 sm:pt-4">
                                                <span class="text-xs font-bold text-[#d89a17] sm:text-sm">Rp {{ number_format($item->price, 0, ',', '.') }}</span>
                                                <span class="inline-flex items-center gap-0.5 text-[9px] font-semibold text-[#aab3c1] transition-colors group-hover:text-[#f0c767] sm:gap-1 sm:text-[10px]">
                                                    Detail
                                                    <svg class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m9 18 6-6-6-6" />
                                                    </svg>
                                                </span>
                                            </div>
                                        </div>
                                    </button>
                                @endforeach
                            </div>
                        </section>
                    @endif
                @endforeach
            @endif
        </section>
    </main>

    <div x-show="activeMenu" x-cloak x-transition.opacity
        class="fixed inset-0 z-[80] flex items-center justify-center p-4">
        <button type="button" class="absolute inset-0 bg-black/70 backdrop-blur-sm"
            @click="activeMenu = null" aria-label="Tutup detail menu"></button>
        <section role="dialog" aria-modal="true" :aria-label="activeMenu?.name"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="translate-y-6 scale-95 opacity-0"
            x-transition:enter-end="translate-y-0 scale-100 opacity-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="translate-y-0 scale-100 opacity-100"
            x-transition:leave-end="translate-y-4 scale-95 opacity-0"
            class="relative z-10 max-h-[84vh] w-full max-w-[21rem] overflow-y-auto rounded-[20px] border border-white/10 bg-[#16243a] text-[#f5f2ea] shadow-2xl sm:max-h-[90vh] sm:max-w-xl sm:rounded-[26px]">
            <button type="button" @click="activeMenu = null" aria-label="Tutup detail menu"
                class="absolute right-3 top-3 z-20 rounded-full bg-[#d89a17] p-1.5 text-[#101b2d] shadow-sm transition hover:bg-[#f0c767] sm:p-2">
                <svg class="h-4 w-4 sm:h-5 sm:w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12" />
                </svg>
            </button>
            <div class="menu-food-placeholder relative h-44 overflow-hidden sm:h-72">
                <div x-show="!activeMenu?.image" class="absolute inset-0 flex items-center justify-center text-[#d7ac49]/70">
                    <svg class="h-16 w-16" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke-width="0.8"></circle>
                        <path stroke-linecap="round" stroke-width="0.8" d="M8 3.8v4.4m2-4.4v4.4M6.5 8.2h5M9 8.2V20m9-16v16m0-16c-2.2 1.4-3.1 3.7-3.1 6.1" />
                    </svg>
                </div>
                <img x-show="activeMenu && activeMenu.image" :src="activeMenu?.image || null"
                    :alt="activeMenu?.name || ''" @@error="if (activeMenu) activeMenu.image = ''"
                    class="relative z-10 h-full w-full object-cover">
            </div>
            <div class="p-4 sm:p-7">
                <div class="mb-2 flex flex-wrap items-center gap-2 sm:mb-3">
                    <span x-text="activeMenu?.category"
                        class="rounded-full bg-[#3b301b] px-2.5 py-1 text-[9px] font-semibold uppercase tracking-wider text-[#f0c767] sm:px-3 sm:text-[10px]"></span>
                    <span x-show="activeMenu?.available"
                        class="rounded-full bg-[#1d3b36] px-2.5 py-1 text-[9px] font-semibold uppercase tracking-wider text-[#71c79f] sm:px-3 sm:text-[10px]">Tersedia</span>
                    <span x-show="activeMenu && !activeMenu.available"
                        class="rounded-full bg-[#422a30] px-2.5 py-1 text-[9px] font-semibold uppercase tracking-wider text-[#ef9b8c] sm:px-3 sm:text-[10px]">Sedang habis</span>
                </div>
                <h2 x-text="activeMenu?.name" class="text-xl font-semibold tracking-tight sm:text-3xl"></h2>
                <p x-text="activeMenu?.description || 'Menu pilihan dari outlet ini.'"
                    class="mt-2 text-xs leading-5 text-[#aab3c1] sm:mt-3 sm:text-sm sm:leading-6"></p>
                <div class="mt-4 flex items-center justify-between border-t border-white/10 pt-3 sm:mt-5 sm:pt-4">
                    <span class="text-lg font-bold text-[#d89a17] sm:text-xl">Rp <span x-text="activeMenu?.price"></span></span>
                    <span class="text-[10px] font-semibold uppercase tracking-widest text-[#aab3c1]" x-text="activeMenu?.category"></span>
                </div>
            </div>
        </section>
    </div>

    <footer class="border-t border-white/10 py-8 text-center text-[9px] font-semibold uppercase tracking-[0.18em] text-[#aab3c1]">
        © {{ date('Y') }} Zocco Coffee Indonesia
    </footer>

    <script>
        // Smooth scroll untuk navigasi kategori
        document.querySelectorAll('nav a').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                const scrollTarget = target?.querySelector('[data-menu-name]') ?? target;
                if (scrollTarget) window.scrollTo({
                    top: scrollTarget.getBoundingClientRect().top + window.scrollY - 140,
                    behavior: 'smooth'
                });
            });
        });
    </script>
</body>

</html>
