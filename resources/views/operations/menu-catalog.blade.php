<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Menu Outlet | Zocco</title>
    <link rel="icon" type="image/png" href="{{ asset('icon.png') }}">
    @include('layouts.ThemeHead', ['themeEnabled' => true])
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body data-theme-scope="operations" class="min-h-screen overflow-x-hidden bg-slate-100 text-slate-900" x-data="{ sidebarOpen: false }">
    <div class="min-h-screen lg:flex lg:h-screen lg:overflow-hidden">
        @include('operations.partials.sidebar', [
            'role' => 'supervisor',
            'activeModule' => 'menu-catalog',
            'menu' => config('operations.navigation.supervisor', []),
        ])

        <main class="min-w-0 flex-1 p-3 sm:p-5 lg:min-h-0 lg:overflow-y-auto lg:p-8">
            <header class="mb-6 flex items-start gap-3 sm:mb-8 sm:items-center sm:gap-4">
                <button type="button" class="rounded-lg border border-slate-200 bg-white p-2 lg:hidden"
                    @click="sidebarOpen = true" aria-label="Buka menu">☰</button>
                <div>
                    <p class="text-sm font-medium text-slate-500">Zocco Coffee Roastery · Operasional</p>
                    <h1 class="mt-1 text-2xl font-bold sm:text-3xl">Daftar Menu Outlet</h1>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        Lihat menu dan ketersediaan produk pada outlet yang ditugaskan kepada Anda.
                    </p>
                </div>
            </header>

            <div class="mb-6 flex flex-col items-start justify-between gap-4 lg:flex-row lg:items-center">
                <div class="inline-flex w-full rounded-xl border border-slate-200 bg-white p-1.5 shadow-sm lg:w-auto">
                    <span class="flex-1 rounded-lg bg-sky-700 px-6 py-2 text-center text-sm font-bold text-white shadow-md lg:flex-none">
                        Daftar Produk
                    </span>
                    <button type="button" onclick="openCreateMenuModal()" @disabled($outlets->isEmpty())
                        class="flex-1 whitespace-nowrap rounded-lg px-6 py-2 text-sm font-bold text-slate-600 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-50 lg:flex-none">
                        + Tambah Produk
                    </button>
                </div>

                <form method="GET" action="{{ route('supervisor.menus') }}"
                    class="flex w-full flex-col items-center gap-3 sm:flex-row lg:w-auto">
                    <div class="relative w-full sm:w-64">
                        <input type="search" name="search" value="{{ $filters['search'] ?? '' }}"
                            placeholder="Cari nama menu..."
                            class="w-full rounded-xl border border-slate-300 bg-white py-2 pl-10 pr-4 text-sm outline-none focus:ring-2 focus:ring-sky-500">
                        <svg class="absolute left-3 top-2.5 h-4 w-4 text-slate-400" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <select name="outlet_id" onchange="this.form.submit()"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 outline-none focus:ring-2 focus:ring-sky-500 sm:w-auto">
                        <option value="">Semua Outlet</option>
                        @foreach ($outlets as $outlet)
                            <option value="{{ $outlet->id }}" @selected(($filters['outlet_id'] ?? '') === $outlet->id)>
                                {{ $outlet->name }}
                            </option>
                        @endforeach
                    </select>
                    <button type="submit"
                        class="w-full rounded-lg bg-sky-700 px-5 py-2 font-semibold text-white hover:bg-sky-800 sm:w-auto">
                        Tampilkan
                    </button>
                </form>
            </div>

            @if ($outlets->isEmpty())
                <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    Anda belum memiliki penugasan outlet. Minta Manager menetapkan outlet sebelum menambah menu.
                </div>
            @endif

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3 sm:px-6">Gambar</th>
                                <th class="px-4 py-3 sm:px-6">Nama &amp; Deskripsi</th>
                                <th class="px-4 py-3 sm:px-6">Status</th>
                                <th class="px-4 py-3 sm:px-6">Outlet</th>
                                <th class="px-4 py-3 sm:px-6">Harga</th>
                                <th class="px-4 py-3 text-right sm:px-6">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse ($menus as $menu)
                                <tr class="transition-colors hover:bg-slate-50">
                                    <td class="px-4 py-3 sm:px-6">
                                        @if ($menu->image_url)
                                            <img src="{{ asset('storage/' . $menu->image_url) }}" alt=""
                                                class="h-14 w-14 rounded-xl border border-slate-200 object-cover shadow-sm"
                                                onerror="this.onerror=null;this.src='{{ asset('icon.png') }}'">
                                        @else
                                            <span class="flex h-14 w-14 items-center justify-center rounded-xl border border-slate-200 bg-slate-100 text-lg font-bold text-slate-400">
                                                {{ mb_strtoupper(mb_substr($menu->name, 0, 1)) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="min-w-[220px] px-4 py-3 sm:px-6">
                                        <div class="text-base font-bold text-slate-900">{{ $menu->name }}</div>
                                        <div class="mt-1 line-clamp-1 text-xs italic text-slate-500">
                                            {{ $menu->description ?? 'Tanpa deskripsi' }}
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 sm:px-6">
                                        @if ($menu->is_available)
                                            <span class="rounded-full bg-emerald-100 px-3 py-1 text-[10px] font-black uppercase text-emerald-700">Available</span>
                                        @else
                                            <span class="rounded-full bg-rose-100 px-3 py-1 text-[10px] font-black uppercase text-rose-700">Sold Out</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 sm:px-6">
                                        <span class="rounded-full bg-blue-100 px-3 py-1 text-[10px] font-black uppercase text-blue-700">
                                            {{ $menu->outlet?->name ?? 'Outlet tidak tersedia' }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-bold text-amber-600 sm:px-6">
                                        Rp {{ number_format((float) $menu->price) }}
                                    </td>
                                    <td class="px-4 py-3 sm:px-6">
                                        <div class="flex justify-end gap-2">
                                            <button type="button" onclick="openEditMenuModal(this)"
                                                data-edit-menu-id="{{ $menu->id }}"
                                                data-name="{{ $menu->name }}"
                                                data-description="{{ $menu->description }}"
                                                data-type="{{ $menu->type }}"
                                                data-price="{{ $menu->price }}"
                                                data-is-available="{{ (int) $menu->is_available }}"
                                                data-outlet-id="{{ $menu->outlet_id }}"
                                                data-category-id="{{ $menu->category_id }}"
                                                data-image-url="{{ $menu->image_url ? asset('storage/' . $menu->image_url) : '' }}"
                                                data-allow-custom-note="{{ (int) $menu->allow_custom_note }}"
                                                data-allow-egg-option="{{ (int) $menu->allow_egg_option }}"
                                                data-allow-spicy-option="{{ (int) $menu->allow_spicy_option }}"
                                                data-allow-ice-sugar-level="{{ (int) $menu->allow_ice_sugar_level }}"
                                                class="rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-bold uppercase text-indigo-600 transition hover:bg-indigo-600 hover:text-white">
                                                Edit
                                            </button>
                                            <form action="{{ route('supervisor.menus.destroy', $menu->id) }}"
                                                method="POST"
                                                data-swal-confirm="Hapus menu ini? Menu yang sudah digunakan pada reservasi tidak dapat dihapus.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="rounded-lg bg-red-50 px-3 py-1.5 text-xs font-bold uppercase text-red-600 transition hover:bg-red-600 hover:text-white">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-12 text-center text-sm italic text-slate-500">
                                        @if ($outlets->isEmpty())
                                            Belum ada outlet yang ditugaskan kepada Anda.
                                        @else
                                            Data menu tidak ditemukan.
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($menus->hasPages())
                    <div class="border-t border-slate-200 px-4 py-3">{{ $menus->links() }}</div>
                @endif
            </section>

            <div id="menuModal" class="fixed inset-0 z-[60] hidden items-center justify-center bg-slate-950/60 p-4"
                role="dialog" aria-modal="true" aria-labelledby="menuModalTitle">
                <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
                    <div class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white px-5 py-4">
                        <h2 id="menuModalTitle" class="text-xl font-bold text-slate-900">Tambah Menu</h2>
                        <button type="button" onclick="closeMenuModal()" aria-label="Tutup"
                            class="rounded-lg px-3 py-1 text-2xl leading-none text-slate-500 hover:bg-slate-100">&times;</button>
                    </div>

                    <form id="menuForm" action="{{ route('supervisor.menus.store') }}" method="POST"
                        enctype="multipart/form-data" class="space-y-5 p-5">
                        @csrf
                        <input type="hidden" name="_method" id="menuMethod" value="">
                        <input type="hidden" name="_menu_id" id="menuRecordId" value="">

                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="text-sm font-semibold text-slate-700">
                                Nama Produk
                                <input type="text" name="name" id="menuName" required maxlength="255"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-200">
                            </label>
                            <label class="text-sm font-semibold text-slate-700">
                                Tipe Menu
                                <select name="type" id="menuType" required
                                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-200">
                                    <option value="makanan">Makanan</option>
                                    <option value="minuman">Minuman</option>
                                </select>
                            </label>
                            <label class="text-sm font-semibold text-slate-700">
                                Outlet
                                <select name="outlet_id" id="menuOutlet" required
                                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-200">
                                    <option value="">Pilih outlet</option>
                                    @foreach ($outlets as $outlet)
                                        <option value="{{ $outlet->id }}">{{ $outlet->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="text-sm font-semibold text-slate-700">
                                Kategori
                                <select name="category_id" id="menuCategory" required
                                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-200">
                                    <option value="">Pilih kategori</option>
                                    @foreach ($categories as $category)
                                        <option value="{{ $category->id }}" data-outlet="{{ $category->outlet_id }}">
                                            {{ $category->name }} — {{ $outlets->firstWhere('id', $category->outlet_id)?->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="text-sm font-semibold text-slate-700">
                                Harga (Rp)
                                <input type="number" name="price" id="menuPrice" required min="0" step="1"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-200">
                            </label>
                            <label class="text-sm font-semibold text-slate-700">
                                Status Stok
                                <select name="is_available" id="menuAvailability" required
                                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-200">
                                    <option value="1">Available (Tersedia)</option>
                                    <option value="0">Sold Out (Habis)</option>
                                </select>
                            </label>
                        </div>

                        <label class="block text-sm font-semibold text-slate-700">
                            Deskripsi
                            <textarea name="description" id="menuDescription" rows="3" maxlength="2000"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-200"></textarea>
                        </label>

                        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem] sm:items-center">
                            <label class="block text-sm font-semibold text-slate-700">
                                Foto Menu <span class="font-normal text-slate-500">(opsional)</span>
                                <input type="file" name="image" id="menuImage" accept="image/*"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 p-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-sky-100 file:px-3 file:py-1.5 file:font-semibold file:text-sky-800">
                            </label>
                            <img id="menuImagePreview" src="" alt="Foto menu saat ini"
                                class="hidden h-24 w-24 rounded-xl border border-slate-200 object-cover">
                        </div>

                        <fieldset id="foodMenuOptions" class="rounded-xl border border-slate-200 p-4">
                            <legend class="px-1 text-sm font-bold text-slate-700">Opsi makanan</legend>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="allow_custom_note" id="allowCustomNote" value="1" class="rounded text-sky-700 focus:ring-sky-600">
                                    Catatan kustom
                                </label>
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="allow_egg_option" id="allowEggOption" value="1" class="rounded text-sky-700 focus:ring-sky-600">
                                    Opsi telur
                                </label>
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="allow_spicy_option" id="allowSpicyOption" value="1" class="rounded text-sky-700 focus:ring-sky-600">
                                    Opsi pedas
                                </label>
                            </div>
                        </fieldset>
                        <fieldset id="drinkMenuOptions" class="rounded-xl border border-sky-200 bg-sky-50 p-4">
                            <legend class="px-1 text-sm font-bold text-sky-800">Opsi minuman</legend>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="allow_ice_sugar_level" id="allowIceSugarLevel" value="1" class="rounded text-sky-700 focus:ring-sky-600">
                                    Level es dan gula
                                </label>
                            </div>
                        </fieldset>

                        @if ($categories->isEmpty())
                            <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
                                Outlet tugas Anda belum memiliki kategori menu. Tambahkan kategori melalui Admin sebelum membuat menu.
                            </p>
                        @endif

                        <div class="flex flex-col-reverse justify-end gap-2 border-t border-slate-200 pt-4 sm:flex-row">
                            <button type="button" onclick="closeMenuModal()"
                                class="rounded-lg border border-slate-300 px-5 py-2 font-semibold text-slate-700 hover:bg-slate-50">
                                Batal
                            </button>
                            <button type="submit" id="menuSubmitButton"
                                class="rounded-lg bg-sky-700 px-5 py-2 font-semibold text-white hover:bg-sky-800 disabled:cursor-not-allowed disabled:opacity-50"
                                @disabled($outlets->isEmpty() || $categories->isEmpty())>
                                Simpan Menu
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <script>
        const menuModal = document.getElementById('menuModal');
        const menuForm = document.getElementById('menuForm');
        const menuMethod = document.getElementById('menuMethod');
        const menuRecordId = document.getElementById('menuRecordId');
        const menuOutlet = document.getElementById('menuOutlet');
        const menuCategory = document.getElementById('menuCategory');
        const menuType = document.getElementById('menuType');
        const menuImagePreview = document.getElementById('menuImagePreview');
        const menuBaseUrl = @json(url('/supervisor/menus'));

        function updateMenuOptionVisibility(clearInactiveOptions = false) {
            const isFood = menuType.value === 'makanan';
            document.getElementById('foodMenuOptions').classList.toggle('hidden', !isFood);
            document.getElementById('drinkMenuOptions').classList.toggle('hidden', isFood);
            if (clearInactiveOptions) {
                const inactiveOptionIds = isFood
                    ? ['allowIceSugarLevel']
                    : ['allowCustomNote', 'allowEggOption', 'allowSpicyOption'];
                inactiveOptionIds.forEach((id) => {
                    document.getElementById(id).checked = false;
                });
            }
        }

        function updateMenuCategories(selectedCategoryId = '') {
            const outletId = menuOutlet.value;
            const validCategories = [];

            Array.from(menuCategory.options).forEach((option) => {
                if (!option.value) return;
                const isForOutlet = option.dataset.outlet === outletId;
                option.hidden = !isForOutlet;
                option.disabled = !isForOutlet;
                if (isForOutlet) validCategories.push(option);
            });

            const selectedIsValid = validCategories.some((option) => option.value === String(selectedCategoryId));
            menuCategory.value = selectedIsValid ? String(selectedCategoryId) : (validCategories[0]?.value || '');
        }

        function showMenuModal() {
            menuModal.classList.remove('hidden');
            menuModal.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        }

        function closeMenuModal() {
            menuModal.classList.add('hidden');
            menuModal.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }

        function openCreateMenuModal() {
            menuForm.reset();
            menuForm.action = @json(route('supervisor.menus.store'));
            menuMethod.value = '';
            menuRecordId.value = '';
            document.getElementById('menuModalTitle').textContent = 'Tambah Menu';
            document.getElementById('menuSubmitButton').textContent = 'Simpan Menu';
            menuOutlet.value = menuOutlet.options[1]?.value || '';
            document.getElementById('menuAvailability').value = '1';
            updateMenuOptionVisibility();
            updateMenuCategories();
            menuImagePreview.src = '';
            menuImagePreview.classList.add('hidden');
            showMenuModal();
        }

        function openEditMenuModal(button) {
            menuForm.reset();
            menuForm.action = `${menuBaseUrl}/${encodeURIComponent(button.dataset.editMenuId)}`;
            menuMethod.value = 'PUT';
            menuRecordId.value = button.dataset.editMenuId;
            document.getElementById('menuModalTitle').textContent = 'Edit Menu';
            document.getElementById('menuSubmitButton').textContent = 'Simpan Perubahan';
            document.getElementById('menuName').value = button.dataset.name;
            menuType.value = button.dataset.type;
            updateMenuOptionVisibility();
            document.getElementById('menuPrice').value = button.dataset.price;
            document.getElementById('menuAvailability').value = button.dataset.isAvailable;
            document.getElementById('menuDescription').value = button.dataset.description;
            menuOutlet.value = button.dataset.outletId;
            updateMenuCategories(button.dataset.categoryId);
            document.getElementById('allowCustomNote').checked = button.dataset.allowCustomNote === '1';
            document.getElementById('allowEggOption').checked = button.dataset.allowEggOption === '1';
            document.getElementById('allowSpicyOption').checked = button.dataset.allowSpicyOption === '1';
            document.getElementById('allowIceSugarLevel').checked = button.dataset.allowIceSugarLevel === '1';

            if (button.dataset.imageUrl) {
                menuImagePreview.src = button.dataset.imageUrl;
                menuImagePreview.classList.remove('hidden');
            } else {
                menuImagePreview.src = '';
                menuImagePreview.classList.add('hidden');
            }

            showMenuModal();
        }

        menuOutlet.addEventListener('change', () => updateMenuCategories());
        menuType.addEventListener('change', () => updateMenuOptionVisibility(true));
        menuModal.addEventListener('click', (event) => {
            if (event.target === menuModal) closeMenuModal();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !menuModal.classList.contains('hidden')) closeMenuModal();
        });

        @if ($errors->any())
            document.addEventListener('DOMContentLoaded', () => {
                const oldValues = @json(old());
                const oldMenuId = oldValues._menu_id;
                const editButton = oldMenuId
                    ? document.querySelector(`[data-edit-menu-id="${CSS.escape(String(oldMenuId))}"]`)
                    : null;

                if (editButton) {
                    openEditMenuModal(editButton);
                } else {
                    openCreateMenuModal();
                }

                ['name', 'type', 'price', 'description', 'outlet_id', 'category_id', 'is_available']
                    .forEach((field) => {
                        if (Object.prototype.hasOwnProperty.call(oldValues, field)) {
                            menuForm.elements[field].value = oldValues[field] ?? '';
                        }
                    });
                ['allow_custom_note', 'allow_egg_option', 'allow_spicy_option', 'allow_ice_sugar_level']
                    .forEach((field) => {
                        menuForm.elements[field].checked = Boolean(oldValues[field]);
                    });
                updateMenuOptionVisibility();
                updateMenuCategories(oldValues.category_id);
            });
        @endif
    </script>
    @include('operations.partials.notifications')
</body>
</html>
