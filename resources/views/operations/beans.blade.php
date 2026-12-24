<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Produk | Zocco</title>
    <link rel="icon" type="image/png" href="{{ asset('icon.png') }}">
    @include('layouts.ThemeHead', ['themeEnabled' => true])
    <style>[x-cloak] { display: none !important; }</style>
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body data-theme-scope="operations" class="min-h-screen overflow-x-hidden bg-slate-100 text-slate-900"
    x-data="productManager()">
    <div class="min-h-screen lg:flex lg:h-screen lg:overflow-hidden">
        @include('operations.partials.sidebar', [
            'role' => $role,
            'activeModule' => 'beans',
            'menu' => $menu,
        ])

        <main class="min-w-0 flex-1 p-3 sm:p-5 lg:min-h-0 lg:overflow-y-auto lg:p-8">
            <header class="mb-6 flex items-start gap-3 sm:mb-8 sm:items-center sm:gap-4">
                <button type="button" class="rounded-lg border border-slate-200 bg-white p-2 lg:hidden"
                    @click="sidebarOpen = true" aria-label="Buka menu">☰</button>
                <div>
                    <p class="text-sm font-medium text-slate-500">Zocco Coffee Roastery · Operasional</p>
                    <h1 class="mt-1 text-2xl font-bold sm:text-3xl">Manajemen Produk</h1>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        Kelola katalog beans dan merchandise. Data produk berlaku bersama di katalog Zocco; stok merchandise dicatat per outlet.
                    </p>
                </div>
            </header>

            <section class="mb-5 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                <form method="GET" action="{{ route('operations.beans.index') }}" class="flex w-full gap-2 sm:max-w-lg">
                    <input type="hidden" name="tab" :value="activeTab">
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}"
                        placeholder="Cari nama, asal, atau kategori..."
                        class="min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm outline-none focus:border-sky-600 focus:ring-2 focus:ring-sky-100">
                    <button type="submit"
                        class="rounded-xl bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                        Cari
                    </button>
                </form>
                <button type="button" x-show="activeTab === 'beans'" @click="openCreate()"
                    @disabled($beanCategories->isEmpty())
                    class="rounded-xl bg-sky-700 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-sky-800">
                    + Tambah Beans
                </button>
                <button type="button" x-show="activeTab === 'merchandise'" @click="openCreateMerchandise()"
                    @disabled($outlets->isEmpty())
                    class="rounded-xl bg-sky-700 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-sky-800 disabled:cursor-not-allowed disabled:opacity-50">
                    + Tambah Merchandise
                </button>
            </section>

            <div class="mb-5 inline-flex w-full rounded-xl border border-slate-200 bg-white p-1.5 shadow-sm sm:w-auto">
                <button type="button" @click="setTab('beans')"
                    :class="activeTab === 'beans' ? 'bg-sky-700 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'"
                    class="flex-1 rounded-lg px-5 py-2 text-sm font-bold sm:flex-none">Beans</button>
                <button type="button" @click="setTab('merchandise')"
                    :class="activeTab === 'merchandise' ? 'bg-sky-700 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'"
                    class="flex-1 rounded-lg px-5 py-2 text-sm font-bold sm:flex-none">Merchandise</button>
            </div>

            @if ($outlets->isEmpty())
                <div x-show="activeTab === 'merchandise'" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    Belum ada outlet yang ditugaskan kepada Anda. Minta Manager menetapkan outlet sebelum mengelola merchandise.
                </div>
            @endif

            @if ($role === \App\Models\User::ROLE_MANAGER)
                <section x-show="activeTab === 'beans'" x-cloak
                    class="mb-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-4 py-4 sm:px-6">
                        <h2 class="text-lg font-bold text-slate-900">Kategori Beans</h2>
                        <p class="mt-1 text-sm text-slate-500">Tambah, ubah, atau hapus kategori yang digunakan pada katalog beans.</p>
                    </div>
                    <form method="POST" action="{{ route('operations.beans.categories.store') }}"
                        class="flex flex-col gap-3 p-4 sm:flex-row sm:items-end sm:px-6">
                        @csrf
                        <label class="flex-1 text-sm font-semibold text-slate-700">
                            Nama kategori baru
                            <input type="text" name="name" required maxlength="100" placeholder="Contoh: Arabika"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                        </label>
                        <button type="submit"
                            class="rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-sky-800">
                            Tambah Kategori
                        </button>
                    </form>
                    <div class="divide-y divide-slate-100 border-t border-slate-200">
                        @forelse ($beanCategories as $beanCategory)
                            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:px-6">
                                <form method="POST" action="{{ route('operations.beans.categories.update', $beanCategory->id) }}"
                                    class="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-center">
                                    @csrf
                                    @method('PUT')
                                    <label class="sr-only" for="bean-category-{{ $beanCategory->id }}">Nama kategori</label>
                                    <input id="bean-category-{{ $beanCategory->id }}" type="text" name="name"
                                        value="{{ $beanCategory->name }}" required maxlength="100"
                                        class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                                    <span class="text-xs text-slate-500">{{ $beanCategory->beans_count }} beans</span>
                                    <button type="submit"
                                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                        Simpan
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('operations.beans.categories.destroy', $beanCategory->id) }}"
                                    data-swal-confirm="Hapus kategori {{ $beanCategory->name }}? Kategori yang masih digunakan tidak dapat dihapus.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="w-full rounded-lg bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-100 sm:w-auto">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        @empty
                            <p class="px-4 py-5 text-sm text-slate-500 sm:px-6">Belum ada kategori beans. Tambahkan kategori agar produk dapat dibuat.</p>
                        @endforelse
                    </div>
                </section>
            @endif

            @if ($beanCategories->isEmpty() && $role !== \App\Models\User::ROLE_MANAGER)
                <div x-show="activeTab === 'beans'" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    Belum ada kategori beans. Hubungi Manager untuk menambahkan kategori.
                </div>
            @endif

            <section x-show="activeTab === 'beans'" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[850px] divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3 sm:px-6">Beans</th>
                                <th class="px-4 py-3 sm:px-6">Kategori &amp; Asal</th>
                                <th class="px-4 py-3 sm:px-6">Harga / 250g</th>
                                <th class="px-4 py-3 sm:px-6">Stok Global</th>
                                <th class="px-4 py-3 text-right sm:px-6">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse ($beans as $bean)
                                <tr class="transition-colors hover:bg-slate-50">
                                    <td class="px-4 py-3 sm:px-6">
                                        <div class="flex items-center gap-3">
                                            @if ($bean->image_url)
                                                <img src="{{ asset('storage/'.$bean->image_url) }}" alt=""
                                                    class="h-12 w-12 rounded-lg border border-slate-200 object-cover">
                                            @else
                                                <span class="flex h-12 w-12 items-center justify-center rounded-lg bg-slate-100 text-lg font-bold text-slate-400">
                                                    {{ mb_strtoupper(mb_substr($bean->name, 0, 1)) }}
                                                </span>
                                            @endif
                                            <div>
                                                <p class="font-bold text-slate-900">{{ $bean->name }}</p>
                                                <p class="mt-1 text-xs text-slate-500">
                                                    {{ $bean->outlets->pluck('name')->join(', ') ?: 'Belum terhubung ke outlet' }}
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 sm:px-6">
                                        <p class="font-semibold text-slate-800">{{ $bean->category ?: 'Belum dikategorikan' }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ $bean->origin }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-800 sm:px-6">
                                        Rp {{ number_format((float) $bean->price_250g, 0, ',', '.') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-800 sm:px-6">
                                        {{ number_format((float) $bean->global_stock_kg, 0, ',', '.') }} kg
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right sm:px-6">
                                        <div class="flex justify-end gap-2">
                                            <button type="button"
                                                data-bean="{{ json_encode([
                                                    'id' => $bean->id,
                                                    'name' => $bean->name,
                                                    'origin' => $bean->origin,
                                                    'category' => $bean->category,
                                                    'price' => $bean->price_250g,
                                                    'stock' => $bean->global_stock_kg,
                                                    'image' => $bean->image_url ? asset('storage/'.$bean->image_url) : '',
                                                ]) }}"
                                                @click="openEdit(JSON.parse($event.currentTarget.dataset.bean))"
                                                class="rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-bold uppercase text-indigo-700 hover:bg-indigo-100">
                                                Edit
                                            </button>
                                            <form action="{{ route('operations.beans.destroy', $bean->id) }}"
                                                method="POST" data-swal-confirm="Hapus beans ini dari katalog?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="rounded-lg bg-rose-50 px-3 py-1.5 text-xs font-bold uppercase text-rose-700 hover:bg-rose-100">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center text-sm text-slate-500">
                                        Belum ada beans yang cocok dengan pencarian.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($beans->hasPages())
                    <div class="border-t border-slate-200 px-4 py-3">{{ $beans->links() }}</div>
                @endif
            </section>

            <section x-show="activeTab === 'merchandise'" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3 sm:px-6">Merchandise</th>
                                <th class="px-4 py-3 sm:px-6">Kategori</th>
                                <th class="px-4 py-3 sm:px-6">Outlet</th>
                                <th class="px-4 py-3 sm:px-6">Harga</th>
                                <th class="px-4 py-3 sm:px-6">Stok</th>
                                <th class="px-4 py-3 text-right sm:px-6">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse ($merchandises as $merchandise)
                                <tr class="transition-colors hover:bg-slate-50">
                                    <td class="px-4 py-3 sm:px-6">
                                        <div class="flex items-center gap-3">
                                            @if ($merchandise->image_url)
                                                <img src="{{ asset('storage/'.$merchandise->image_url) }}" alt=""
                                                    class="h-12 w-12 rounded-lg border border-slate-200 object-cover">
                                            @else
                                                <span class="flex h-12 w-12 items-center justify-center rounded-lg bg-slate-100 text-lg font-bold text-slate-400">
                                                    {{ mb_strtoupper(mb_substr($merchandise->name, 0, 1)) }}
                                                </span>
                                            @endif
                                            <span class="font-bold text-slate-900">{{ $merchandise->name }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 font-semibold text-slate-700 sm:px-6">{{ $merchandise->category }}</td>
                                    <td class="px-4 py-3 sm:px-6">
                                        <p class="font-semibold text-slate-800">
                                            {{ $merchandise->outlets->pluck('name')->join(', ') ?: 'Belum terhubung ke outlet' }}
                                        </p>
                                        <p class="mt-1 text-xs text-slate-500">
                                            Stok outlet: {{ $merchandise->managed_stock_unit ?? '-' }} unit
                                        </p>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-800 sm:px-6">
                                        Rp {{ number_format((float) $merchandise->price, 0, ',', '.') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-800 sm:px-6">
                                        {{ number_format((float) $merchandise->global_stock_unit, 0, ',', '.') }} unit
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right sm:px-6">
                                        <div class="flex justify-end gap-2">
                                            <button type="button"
                                                data-merchandise="{{ json_encode([
                                                    'id' => $merchandise->id,
                                                    'name' => $merchandise->name,
                                                    'category' => $merchandise->category,
                                                    'price' => $merchandise->price,
                                                    'stock' => $merchandise->managed_stock_unit ?? $merchandise->global_stock_unit,
                                                    'outlet_id' => $merchandise->managed_outlet_id,
                                                ]) }}"
                                                @click="openEditMerchandise(JSON.parse($event.currentTarget.dataset.merchandise))"
                                                class="rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-bold uppercase text-indigo-700 hover:bg-indigo-100">
                                                Edit
                                            </button>
                                            <form action="{{ route('operations.merchandise.destroy', $merchandise->id) }}"
                                                method="POST" data-swal-confirm="Hapus merchandise dari outlet yang dikelola?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="rounded-lg bg-rose-50 px-3 py-1.5 text-xs font-bold uppercase text-rose-700 hover:bg-rose-100">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-12 text-center text-sm text-slate-500">
                                        Belum ada merchandise untuk outlet yang dikelola.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($merchandises->hasPages())
                    <div class="border-t border-slate-200 px-4 py-3">{{ $merchandises->links() }}</div>
                @endif
            </section>
        </main>
    </div>

    <div x-show="showForm" x-cloak x-transition
        class="fixed inset-0 z-[70] flex items-center justify-center overflow-y-auto bg-slate-950/60 p-4"
        @keydown.escape.window="showForm = false">
        <div class="w-full max-w-xl rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h2 class="text-xl font-bold text-slate-900" x-text="editing ? 'Edit Beans' : 'Tambah Beans'"></h2>
                <button type="button" @click="showForm = false" aria-label="Tutup"
                    class="rounded-lg px-3 py-1 text-2xl leading-none text-slate-500 hover:bg-slate-100">&times;</button>
            </div>
            <form :action="actionUrl" method="POST" enctype="multipart/form-data" class="space-y-4 p-5">
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-semibold text-slate-700">
                        Nama Beans
                        <input type="text" name="name" x-model="form.name" required maxlength="255"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Asal Biji
                        <input type="text" name="origin" x-model="form.origin" required maxlength="255"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Kategori
                        <select name="category" x-model="form.category" required
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                            <option value="">Pilih kategori</option>
                            @foreach ($beanCategories as $beanCategory)
                                <option value="{{ $beanCategory->name }}">{{ $beanCategory->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Harga per 250g (Rp)
                        <input type="number" name="price_250g" x-model="form.price" required min="0" step="1"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Stok Global (kg)
                        <input type="number" name="global_stock_kg" x-model="form.stock" required min="0" step="1"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Foto Beans
                        <input type="file" name="image" accept="image/*"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal">
                        <span class="mt-1 block text-xs font-normal text-slate-500">Opsional, maksimal 10 MB.</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" @click="showForm = false"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit"
                        class="rounded-lg bg-sky-700 px-5 py-2 text-sm font-bold text-white hover:bg-sky-800">
                        Simpan Beans
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div x-show="showMerchandiseForm" x-cloak x-transition
        class="fixed inset-0 z-[70] flex items-center justify-center overflow-y-auto bg-slate-950/60 p-4"
        @keydown.escape.window="showMerchandiseForm = false">
        <div class="w-full max-w-xl rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h2 class="text-xl font-bold text-slate-900" x-text="editingMerchandise ? 'Edit Merchandise' : 'Tambah Merchandise'"></h2>
                <button type="button" @click="showMerchandiseForm = false" aria-label="Tutup"
                    class="rounded-lg px-3 py-1 text-2xl leading-none text-slate-500 hover:bg-slate-100">&times;</button>
            </div>
            <form :action="merchandiseActionUrl" method="POST" enctype="multipart/form-data" class="space-y-4 p-5">
                @csrf
                <template x-if="editingMerchandise"><input type="hidden" name="_method" value="PUT"></template>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-semibold text-slate-700">
                        Nama Merchandise
                        <input type="text" name="name" x-model="merchandiseForm.name" required maxlength="255"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Kategori
                        <input type="text" name="category" x-model="merchandiseForm.category" required maxlength="100"
                            placeholder="Aksesoris, Pakaian, dan lainnya"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Outlet
                        <select name="outlet_id" x-model="merchandiseForm.outlet_id" required
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                            <option value="">Pilih outlet</option>
                            @foreach ($outlets as $outlet)
                                <option value="{{ $outlet->id }}">{{ $outlet->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Harga (Rp)
                        <input type="number" name="price" x-model="merchandiseForm.price" required min="0" step="1"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Stok Outlet (unit)
                        <input type="number" name="global_stock_unit" x-model="merchandiseForm.stock" required min="0" step="1"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-100">
                        <span class="mt-1 block text-xs font-normal text-slate-500">Nilai ini juga memperbarui stok global produk.</span>
                    </label>
                    <label class="text-sm font-semibold text-slate-700">
                        Foto Merchandise
                        <input type="file" name="image" accept="image/*"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal">
                        <span class="mt-1 block text-xs font-normal text-slate-500">Opsional, maksimal 2 MB.</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" @click="showMerchandiseForm = false"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit"
                        class="rounded-lg bg-sky-700 px-5 py-2 text-sm font-bold text-white hover:bg-sky-800">
                        Simpan Merchandise
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function productManager() {
            return {
                sidebarOpen: false,
                activeTab: @json($activeTab),
                showForm: false,
                editing: false,
                actionUrl: @json(route('operations.beans.store')),
                updateUrl: @json(route('operations.beans.update', ['id' => '__BEAN_ID__'])),
                form: { name: '', origin: '', category: '', price: '', stock: '' },
                showMerchandiseForm: false,
                editingMerchandise: false,
                merchandiseActionUrl: @json(route('operations.merchandise.store')),
                merchandiseUpdateUrl: @json(route('operations.merchandise.update', ['id' => '__MERCHANDISE_ID__'])),
                merchandiseForm: { name: '', category: '', outlet_id: '', price: '', stock: '' },
                setTab(tab) {
                    this.activeTab = tab;
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', tab);
                    window.history.replaceState({}, '', url);
                },
                openCreate() {
                    this.editing = false;
                    this.actionUrl = @json(route('operations.beans.store'));
                    this.form = { name: '', origin: '', category: '', price: '', stock: '' };
                    this.showForm = true;
                },
                openEdit(bean) {
                    this.editing = true;
                    this.actionUrl = this.updateUrl.replace('__BEAN_ID__', bean.id);
                    this.form = {
                        name: bean.name,
                        origin: bean.origin,
                        category: bean.category || '',
                        price: bean.price,
                        stock: bean.stock,
                    };
                    this.showForm = true;
                },
                openCreateMerchandise() {
                    this.editingMerchandise = false;
                    this.merchandiseActionUrl = @json(route('operations.merchandise.store'));
                    this.merchandiseForm = { name: '', category: '', outlet_id: '', price: '', stock: '' };
                    this.showMerchandiseForm = true;
                },
                openEditMerchandise(merchandise) {
                    this.editingMerchandise = true;
                    this.merchandiseActionUrl = this.merchandiseUpdateUrl.replace('__MERCHANDISE_ID__', merchandise.id);
                    this.merchandiseForm = {
                        name: merchandise.name,
                        category: merchandise.category,
                        outlet_id: merchandise.outlet_id || '',
                        price: merchandise.price,
                        stock: merchandise.stock,
                    };
                    this.showMerchandiseForm = true;
                },
            };
        }
    </script>
    @include('operations.partials.notifications')
</body>
</html>
