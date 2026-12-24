<!DOCTYPE html>
<html lang="id">

@include('layouts.HeadAdmin', ['userTypography' => true])

<style>
    @keyframes bean-card-reveal {
        from {
            opacity: 0;
            transform: translateY(16px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes product-image-reveal {
        from {
            opacity: 0.6;
            transform: scale(1.08);
        }

        to {
            opacity: 1;
            transform: scale(1);
        }
    }

    @keyframes product-info-reveal {
        from {
            opacity: 0;
            transform: translateY(10px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .bean-card-reveal {
        animation: bean-card-reveal 500ms cubic-bezier(0.2, 0.7, 0.2, 1) both;
        animation-delay: calc(var(--card-index, 0) * 55ms);
    }

    .product-image-reveal {
        animation: product-image-reveal 650ms cubic-bezier(0.2, 0.7, 0.2, 1) both;
    }

    .product-info-reveal {
        animation: product-info-reveal 420ms ease-out both;
        animation-delay: var(--detail-delay, 0ms);
    }

    @media (prefers-reduced-motion: reduce) {
        .bean-card-reveal,
        .product-image-reveal,
        .product-info-reveal {
            animation: none;
        }

        .bean-product,
        .bean-product img,
        .product-detail-panel {
            transition-duration: 0.01ms !important;
        }
    }
</style>

<body class="bg-slate-900 font-poppins text-gray-200 transition-colors duration-500 ease-in-out"
    x-data="{
        tab: 'beans',
        search: '',
        beanCategory: 'all',
        activeProduct: null,
        openProduct(product) {
            this.activeProduct = {
                id: product.id,
                type: product.type,
                name: product.name,
                image: product.image,
                category: product.category,
                origin: product.origin,
                description: product.description,
                price: product.price,
                stock: product.stock,
                stockUnit: product.stockUnit
            };
        }
    }"
    @keydown.escape.window="activeProduct = null">

    <nav class="sticky top-0 z-50 border-b border-white/10 bg-slate-900 shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-3 h-20 items-center">

                <div class="flex items-center space-x-4">
                    <a href="{{ route('dashboard') }}"
                        class="rounded-full p-2 text-gray-400 transition hover:bg-white/5 hover:text-yellow-500">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                    </a>
                    <span
                        class="hidden text-xl font-bold tracking-tight text-white lg:block">KATALOG</span>
                </div>

                <div class="relative w-full">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3">
                        <svg class="h-5 w-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                    </span>
                    <input x-model="search" type="text" placeholder="Cari kopi atau merchandise..."
                        class="block w-full rounded-2xl border border-white/10 bg-slate-950 py-2.5 pl-10 pr-3 text-white shadow-sm outline-none transition-all placeholder:text-gray-500 focus:border-yellow-600 focus:ring-2 focus:ring-yellow-600/30">
                </div>

                <div class="flex items-center justify-end space-x-3">
                    @auth
                        @php
                            $cartCount = \App\Models\CartItem::where('user_id', Auth::id())->sum('quantity');
                        @endphp
                        <a href="{{ route('cart.index') }}" data-cart-entry
                            class="relative rounded-full p-2 text-gray-400 transition hover:bg-white/5 hover:text-yellow-500 {{ $cartCount === 0 ? 'hidden' : '' }}">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z"></path>
                            </svg>
                            <span class="cart-item-count absolute -right-1 -top-1 flex h-5 w-5 items-center justify-center rounded-full bg-yellow-600 text-[10px] font-bold text-white {{ $cartCount === 0 ? 'hidden' : '' }}">{{ $cartCount }}</span>
                        </a>
                    @endauth
                </div>

            </div>
        </div>
    </nav>

    <main class="min-h-screen w-full bg-slate-900 p-4 sm:p-6 md:p-8">
        <div class="mb-8 text-center">
            <p class="mb-2 text-xs font-bold uppercase tracking-[0.25em] text-yellow-500">Zocco Coffee Roastery</p>
            <h1 class="font-serif text-3xl font-bold italic tracking-tight text-white sm:text-4xl">Katalog Produk</h1>
            <p class="mt-2 text-sm text-gray-400">Temukan beans dan merchandise favoritmu.</p>
        </div>

        {{-- Tab Switcher --}}
        <div
            class="mx-auto mb-8 flex w-fit justify-center space-x-2 rounded-2xl border border-white/10 bg-slate-950 p-1.5">
            <button @click="tab = 'beans'"
                :class="tab === 'beans' ? 'bg-yellow-600 text-white shadow-md shadow-yellow-950/30' : 'text-gray-400 hover:text-white'"
                class="rounded-xl px-6 py-2.5 font-bold transition-all duration-300 sm:px-8">
                Coffee Beans
            </button>
            <button @click="tab = 'merch'"
                :class="tab === 'merch' ? 'bg-yellow-600 text-white shadow-md shadow-yellow-950/30' : 'text-gray-400 hover:text-white'"
                class="rounded-xl px-6 py-2.5 font-bold transition-all duration-300 sm:px-8">
                Merchandise
            </button>
        </div>

        {{-- Grid Coffee Beans --}}
        <div x-show="tab === 'beans'" x-transition>
            <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="font-serif text-xl font-bold italic text-white">Coffee Beans</h2>
                    <p class="mt-1 text-xs text-gray-400">Pilih kategori beans favoritmu.</p>
                </div>
                <div class="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Filter kategori beans">
                    <button type="button" @click="beanCategory = 'all'"
                        :class="beanCategory === 'all' ? 'border-yellow-600 bg-yellow-600 text-white shadow-md shadow-yellow-950/30' : 'border-white/10 bg-slate-950 text-gray-300 hover:border-yellow-600 hover:text-yellow-400'"
                        class="shrink-0 rounded-full border px-4 py-2 text-xs font-bold transition">
                        Semua <span class="ml-1 opacity-75">{{ $beans->count() }}</span>
                    </button>
                    @foreach ($beanCategories as $category)
                        <button type="button" data-category="{{ \Illuminate\Support\Str::lower($category->name) }}"
                            @click="beanCategory = $el.dataset.category"
                            :class="beanCategory === $el.dataset.category ? 'border-yellow-600 bg-yellow-600 text-white shadow-md shadow-yellow-950/30' : 'border-white/10 bg-slate-950 text-gray-300 hover:border-yellow-600 hover:text-yellow-400'"
                            class="shrink-0 rounded-full border px-4 py-2 text-xs font-bold transition">
                            {{ $category->name }} <span class="ml-1 opacity-75">{{ $category->beans_count }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="mx-auto grid max-w-3xl grid-cols-2 gap-3 sm:gap-5">
            @foreach ($beans as $bean)
                <button type="button" data-id="{{ $bean->id }}" data-type="bean"
                    data-name="{{ $bean->name }}" data-image="{{ $bean->image_url ? asset('storage/' . $bean->image_url) : '' }}"
                    data-category="{{ $bean->category ?? '' }}" data-origin="{{ $bean->origin ?? '' }}"
                    data-description="{{ $bean->description ?? '' }}"
                    data-price="{{ number_format($bean->price_250g, 0, ',', '.') }}"
                    data-stock="{{ $bean->global_stock_kg }}" data-stock-unit="kg"
                    data-search="{{ \Illuminate\Support\Str::lower($bean->name.' '.$bean->origin.' '.$bean->description.' '.$bean->category) }}"
                    data-bean-category="{{ \Illuminate\Support\Str::lower($bean->category ?? '') }}"
                    @click="openProduct($el.dataset)"
                    x-show="(search.trim() === '' || $el.dataset.search.includes(search.trim().toLowerCase())) && (beanCategory === 'all' || $el.dataset.beanCategory === beanCategory)"
                    style="--card-index: {{ min($loop->index, 8) }}"
                    class="bean-product bean-card-reveal group w-full overflow-hidden rounded-2xl border border-white/5 bg-slate-950 text-left shadow-xl transition-all duration-300 hover:-translate-y-1 hover:border-yellow-600/30 hover:shadow-2xl hover:shadow-yellow-950/20 focus:outline-none focus:ring-2 focus:ring-yellow-600">
                    <div class="relative w-full overflow-hidden bg-gradient-to-br from-slate-800 via-slate-900 to-amber-950" style="aspect-ratio: 4 / 3;">
                        <div class="absolute inset-0 flex flex-col items-center justify-center gap-1 text-yellow-600/70" aria-hidden="true">
                            <svg class="h-8 w-8 sm:h-10 sm:w-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4" d="M7 8c0-2 2-4 5-4s5 2 5 4v1a3 3 0 013 3v3a5 5 0 01-5 5H9a5 5 0 01-5-5v-3a3 3 0 013-3V8zM9 13h.01M15 13h.01M9 16c1.5 1 4.5 1 6 0" />
                            </svg>
                            <span class="text-[8px] font-bold uppercase tracking-[0.2em] sm:text-[10px]">Zocco Coffee</span>
                        </div>
                        @if ($bean->image_url)
                            <img src="{{ asset('storage/' . $bean->image_url) }}" alt="{{ $bean->name }}"
                                onerror="this.remove()"
                                class="relative z-10 h-full w-full object-cover transition duration-500 group-hover:scale-105">
                        @endif
                        <div class="pointer-events-none absolute inset-0 z-20 bg-gradient-to-tr from-yellow-500/10 via-transparent to-white/15 opacity-0 transition-opacity duration-500 group-hover:opacity-100"></div>
                        @if ($bean->category)
                            <div
                                class="absolute left-2 top-2 z-30 rounded-full bg-yellow-600 px-2 py-1 text-[8px] font-bold uppercase text-white shadow-sm sm:left-3 sm:top-3 sm:px-3 sm:text-[10px]">
                                {{ $bean->category }}
                            </div>
                        @endif
                        <div
                            class="absolute bottom-2 left-2 z-30 rounded-full border border-white/10 bg-slate-900/90 px-2 py-1 text-[8px] font-bold uppercase text-white shadow-sm backdrop-blur sm:bottom-3 sm:left-3 sm:px-3 sm:text-[10px]">
                            {{ $bean->origin }}
                        </div>
                    </div>
                    <div class="p-3 sm:p-4">
                        <h3 class="line-clamp-2 min-h-10 font-serif text-sm font-bold italic text-white sm:text-base">{{ $bean->name }}</h3>
                        <div class="mt-2 flex items-center justify-between gap-1">
                            <span class="text-xs font-black text-yellow-500 sm:text-base">Rp {{ number_format($bean->price_250g, 0, ',', '.') }}</span>
                            <span class="text-[8px] font-bold uppercase tracking-wider text-gray-500 sm:text-[10px]">{{ $bean->global_stock_kg }} kg</span>
                        </div>
                        <span class="mt-3 inline-flex items-center gap-1 text-[10px] font-semibold text-yellow-500 sm:text-xs">
                            Lihat detail
                            <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                            </svg>
                        </span>
                    </div>
                </button>
            @endforeach
            </div>
            <div x-show="!Array.from($el.parentElement.querySelectorAll('.bean-product')).some(card => (search.trim() === '' || card.dataset.search.includes(search.trim().toLowerCase())) && (beanCategory === 'all' || card.dataset.category === beanCategory))"
                class="mt-8 rounded-2xl border border-dashed border-white/10 bg-slate-950/60 px-6 py-10 text-center text-sm text-gray-400">
                Belum ada beans yang cocok. Coba pilih kategori lain atau ubah kata pencarian.
            </div>
        </div>

        {{-- Grid Merchandise --}}
        <div x-show="tab === 'merch'" x-transition>
            <div class="mx-auto grid max-w-3xl grid-cols-2 gap-3 sm:gap-5">
            @foreach ($merchandises as $merch)
                <button type="button" data-id="{{ $merch->id }}" data-type="merch"
                    data-name="{{ $merch->name }}" data-image="{{ $merch->image_url ? asset('storage/' . $merch->image_url) : '' }}"
                    data-category="{{ $merch->category ?? '' }}" data-origin=""
                    data-description="{{ $merch->description ?? '' }}"
                    data-price="{{ number_format($merch->price, 0, ',', '.') }}"
                    data-stock="{{ $merch->global_stock_unit }}" data-stock-unit="unit"
                    data-search="{{ \Illuminate\Support\Str::lower($merch->name.' '.$merch->category) }}"
                    @click="openProduct($el.dataset)"
                    x-show="search.trim() === '' || $el.dataset.search.includes(search.trim().toLowerCase())"
                    class="merch-product group w-full overflow-hidden rounded-2xl border border-white/5 bg-slate-950 text-left shadow-xl transition-all duration-300 hover:-translate-y-1 hover:border-yellow-600/30 focus:outline-none focus:ring-2 focus:ring-yellow-600">
                    <div class="relative w-full overflow-hidden bg-gradient-to-br from-slate-800 via-slate-900 to-amber-950" style="aspect-ratio: 4 / 3;">
                        <div class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-yellow-600/70" aria-hidden="true">
                            <svg class="h-8 w-8 sm:h-10 sm:w-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4" d="M7 8c0-2 2-4 5-4s5 2 5 4v1a3 3 0 013 3v3a5 5 0 01-5 5H9a5 5 0 01-5-5v-3a3 3 0 013-3V8zM9 13h.01M15 13h.01M9 16c1.5 1 4.5 1 6 0" />
                            </svg>
                            <span class="text-[8px] font-bold uppercase tracking-[0.2em] sm:text-[10px]">Zocco Coffee</span>
                        </div>
                        @if ($merch->image_url)
                            <img src="{{ asset('storage/' . $merch->image_url) }}" alt="{{ $merch->name }}"
                                onerror="this.remove()"
                                class="relative z-10 h-full w-full object-cover transition duration-500 group-hover:scale-105">
                        @endif
                        <div
                            class="absolute right-2 top-2 rounded-full bg-yellow-600 px-2 py-1 text-[8px] font-bold uppercase text-white shadow-lg sm:right-3 sm:top-3 sm:px-3 sm:text-[10px]">
                            {{ $merch->category }}
                        </div>
                    </div>
                    <div class="p-3 sm:p-4">
                        <h3 class="line-clamp-2 min-h-10 font-serif text-sm font-bold italic text-white sm:text-base">{{ $merch->name }}</h3>
                        <div class="mt-2 flex items-center justify-between gap-1">
                            <span class="text-xs font-black text-yellow-500 sm:text-base">Rp {{ number_format($merch->price, 0, ',', '.') }}</span>
                            <span class="text-[8px] font-bold uppercase tracking-wider text-gray-500 sm:text-[10px]">{{ $merch->global_stock_unit }} unit</span>
                        </div>
                        <span class="mt-3 inline-flex items-center gap-1 text-[10px] font-semibold text-yellow-500 sm:text-xs">
                            Lihat detail
                            <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                            </svg>
                        </span>
                    </div>
                </button>
            @endforeach
            </div>
            <div x-show="!Array.from($el.parentElement.querySelectorAll('.merch-product')).some(card => search.trim() === '' || card.dataset.search.includes(search.trim().toLowerCase()))"
                class="mt-8 rounded-2xl border border-dashed border-white/10 bg-slate-950/60 px-6 py-10 text-center text-sm text-gray-400">
                Produk merchandise belum ditemukan. Coba kata pencarian yang lain.
            </div>
        </div>

    </main>

    <div x-show="activeProduct" x-cloak x-transition.opacity
        class="fixed inset-0 z-[80] flex items-center justify-center p-4">
        <button type="button" class="absolute inset-0 bg-slate-950/85 backdrop-blur-sm"
            @click="activeProduct = null" aria-label="Tutup detail produk"></button>
        <section role="dialog" aria-modal="true" :aria-label="activeProduct?.name"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="translate-y-8 scale-95 opacity-0"
            x-transition:enter-end="translate-y-0 scale-100 opacity-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="translate-y-0 scale-100 opacity-100"
            x-transition:leave-end="translate-y-6 scale-95 opacity-0"
            class="product-detail-panel relative z-10 max-h-[90vh] w-full max-w-xl origin-bottom overflow-y-auto rounded-3xl border border-white/10 bg-slate-900 shadow-2xl shadow-black/50 sm:origin-center">
            <button type="button" @click="activeProduct = null"
                class="absolute right-3 top-3 z-20 rounded-full border border-white/10 bg-slate-950/80 p-2 text-gray-300 transition hover:text-yellow-400"
                aria-label="Tutup detail produk">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
            <div class="relative h-48 overflow-hidden bg-gradient-to-br from-slate-800 via-slate-900 to-amber-950 sm:h-64">
                <div x-show="!activeProduct?.image"
                    class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-yellow-600/70" aria-hidden="true">
                    <svg class="h-12 w-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4" d="M7 8c0-2 2-4 5-4s5 2 5 4v1a3 3 0 013 3v3a5 5 0 01-5 5H9a5 5 0 01-5-5v-3a3 3 0 013-3V8zM9 13h.01M15 13h.01M9 16c1.5 1 4.5 1 6 0" />
                    </svg>
                    <span class="text-[10px] font-bold uppercase tracking-[0.2em]">Zocco Coffee</span>
                </div>
                <img x-show="activeProduct && activeProduct.image" :src="activeProduct ? activeProduct.image : ''"
                    :alt="activeProduct ? activeProduct.name : ''"
                    @@error="if (activeProduct) activeProduct.image = ''"
                    :class="activeProduct ? 'product-image-reveal' : ''"
                    class="relative z-10 h-full w-full object-cover">
            </div>
            <div class="p-5 sm:p-7">
                <div class="mb-3 flex flex-wrap gap-2" :class="activeProduct ? 'product-info-reveal' : ''" style="--detail-delay: 60ms">
                    <span x-text="activeProduct?.type === 'bean' ? 'Coffee Beans' : 'Merchandise'"
                        class="rounded-full bg-yellow-600/15 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-yellow-400"></span>
                    <span x-show="activeProduct?.category" x-text="activeProduct?.category"
                        class="rounded-full border border-white/10 bg-slate-950 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-gray-300"></span>
                    <span x-show="activeProduct?.origin" x-text="activeProduct?.origin"
                        class="rounded-full border border-white/10 bg-slate-950 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-gray-300"></span>
                </div>
                <h2 x-text="activeProduct?.name" :class="activeProduct ? 'product-info-reveal' : ''" style="--detail-delay: 110ms" class="font-serif text-2xl font-bold italic text-white"></h2>
                <p x-text="activeProduct?.description || 'Produk pilihan dari Zocco Coffee.'"
                    :class="activeProduct ? 'product-info-reveal' : ''" style="--detail-delay: 160ms"
                    class="mt-3 text-sm leading-6 text-gray-400"></p>
                <div :class="activeProduct ? 'product-info-reveal' : ''" style="--detail-delay: 210ms" class="mt-5 flex items-center justify-between border-t border-white/10 pt-4">
                    <span class="text-xl font-black text-yellow-500">Rp <span x-text="activeProduct?.price"></span></span>
                    <span class="text-xs font-bold uppercase tracking-widest text-gray-400">
                        Stok <span x-text="activeProduct?.stock"></span> <span x-text="activeProduct?.stockUnit"></span>
                    </span>
                </div>
                @auth
                    <form action="{{ route('cart.add') }}" method="POST" data-cart-ajax class="mt-5 flex items-center gap-3">
                        @csrf
                        <input type="hidden" name="product_type" :value="activeProduct?.type">
                        <input type="hidden" name="product_id" :value="activeProduct?.id">
                        <label class="sr-only" for="catalogProductQuantity">Jumlah</label>
                        <input id="catalogProductQuantity" type="number" name="quantity" value="1" min="1" max="99"
                            class="w-16 rounded-lg border border-white/10 bg-slate-800 py-2 text-center text-sm text-white">
                        <button type="submit"
                            class="flex-1 rounded-lg bg-yellow-600 px-4 py-3 text-sm font-bold text-white shadow-md transition hover:bg-yellow-500">
                            + Keranjang
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}"
                        class="mt-5 block w-full rounded-lg border border-white/10 bg-slate-800 px-4 py-3 text-center text-sm font-semibold text-gray-300 transition hover:border-yellow-600 hover:text-yellow-400">
                        Login untuk belanja
                    </a>
                @endauth
            </div>
        </section>
    </div>

    @include('partials.cart-quick-access')
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    @include('layouts.JsAdmin')
</body>

</html>
