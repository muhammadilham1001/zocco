<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Beans &amp; Merchandise | Zocco</title>
    <link rel="icon" type="image/png" href="{{ asset('icon.png') }}">
    @include('layouts.ThemeHead', ['themeEnabled' => true])
    <style>[x-cloak] { display: none !important; }</style>
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body data-theme-scope="operations" class="min-h-screen overflow-x-hidden bg-slate-100 text-slate-900" x-data="{ sidebarOpen: false }">
    <div class="min-h-screen lg:flex lg:h-screen lg:overflow-hidden">
        @include('operations.partials.sidebar', [
            'role' => $role,
            'activeModule' => 'orders',
            'menu' => $menu,
        ])

        <main class="min-w-0 flex-1 p-3 sm:p-5 lg:min-h-0 lg:overflow-y-auto lg:p-8">
            <header class="mb-6 flex items-start gap-3 sm:mb-8 sm:items-center sm:gap-4">
                <button type="button" class="rounded-lg border border-slate-200 bg-white p-2 lg:hidden"
                    @click="sidebarOpen = true" aria-label="Buka menu">☰</button>
                <div>
                    <p class="text-sm font-medium text-slate-500">Zocco Coffee Roastery · Operasional</p>
                    <h1 class="mt-1 text-2xl font-bold sm:text-3xl">Pesanan Beans &amp; Merchandise</h1>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        Periksa detail dan bukti pembayaran, konfirmasi pembayaran manual/WhatsApp, lalu perbarui status pemenuhan pesanan.
                    </p>
                </div>
            </header>

            @if (session('tracking_warning'))
                <div role="alert" class="mb-5 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {{ session('tracking_warning') }}
                </div>
            @endif
            @if (session('email_warning'))
                <div role="alert" class="mb-5 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {{ session('email_warning') }}
                </div>
            @endif

            <form method="GET" action="{{ route('manager.orders.index') }}" data-manager-order-filters
                class="mb-5 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
                <label class="text-sm font-medium text-slate-700">
                    Cari pesanan atau pelanggan
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}"
                        data-order-search
                        placeholder="Nomor, nama, atau WhatsApp"
                        class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                </label>
                <label class="text-sm font-medium text-slate-700">
                    Jenis produk
                    <select name="type" data-auto-submit class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                        <option value="">Beans &amp; Merchandise</option>
                        <option value="bean" @selected(($filters['type'] ?? '') === 'bean')>Beans</option>
                        <option value="merch" @selected(($filters['type'] ?? '') === 'merch')>Merchandise</option>
                    </select>
                </label>
                <label class="text-sm font-medium text-slate-700">
                    Status
                    <select name="status" data-auto-submit class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                        <option value="">Semua status</option>
                        @foreach ($statusLabels as $status => $label)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <div class="flex items-end gap-2">
                    <a href="{{ route('manager.orders.index') }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <section class="space-y-3 2xl:hidden">
                @forelse ($orders as $order)
                    <article class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                        <header class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="break-all font-bold text-slate-900">{{ $order->order_number }}</p>
                                <p class="mt-1 break-words text-sm font-medium text-slate-700">{{ $order->recipient_name }}</p>
                                <p class="break-all text-xs text-slate-500">{{ $order->recipient_phone }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $order->created_at?->format('d M Y H:i') }}</p>
                            </div>
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold {{ $order->statusColor() }}">
                                {{ $order->statusLabel() }}
                            </span>
                        </header>

                        <div class="space-y-3 border-t border-slate-100 pt-3 text-sm">
                            <div>
                                <h2 class="text-xs font-bold uppercase tracking-wide text-slate-500">Item pesanan</h2>
                                <div class="mt-2 space-y-2">
                                    @foreach ($order->items as $item)
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                <p class="break-words font-medium text-slate-800">
                                                    {{ $item->product_name }} <span class="text-slate-500">× {{ $item->quantity }}</span>
                                                </p>
                                                <p class="text-xs text-slate-500">{{ $item->product_type === 'bean' ? 'Beans' : 'Merchandise' }}</p>
                                            </div>
                                            <p class="shrink-0 text-right text-xs text-slate-600">
                                                Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}
                                            </p>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="grid gap-3 border-t border-slate-100 pt-3 sm:grid-cols-2">
                                <div class="min-w-0">
                                    <h2 class="text-xs font-bold uppercase tracking-wide text-slate-500">Pengiriman</h2>
                                    <p class="mt-1 text-slate-700">{{ match ($order->fulfillment_method) {
                                        'pickup' => 'Pickup Sulfat',
                                        'ojol' => 'Ojol dalam kota',
                                        default => 'Kurir luar kota',
                                    } }}</p>
                                    <p class="mt-1 break-words text-xs text-slate-500">{{ $order->shipping_address ?: 'Alamat tidak tersedia' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">
                                        Ongkir:
                                        {{ $order->fulfillment_method === 'ojol' ? 'Konfirmasi admin' : 'Rp '.number_format((float) $order->shipping_cost, 0, ',', '.') }}
                                    </p>
                                </div>
                                <div class="min-w-0">
                                    <h2 class="text-xs font-bold uppercase tracking-wide text-slate-500">Pembayaran</h2>
                                    <p class="mt-1 break-words font-medium text-slate-800">
                                        {{ $order->payment_method === 'whatsapp_confirmation' ? 'Konfirmasi WhatsApp' : $order->paymentTypeLabel() }}
                                    </p>
                                    @if ($order->payment_verified_by)
                                        <p class="mt-1 text-xs text-slate-500">
                                            Diverifikasi: {{ $order->paymentVerifier?->name ?? 'Akun dihapus' }}
                                        </p>
                                    @endif
                                    @if ($order->payment_proof)
                                        <a href="{{ asset('storage/'.$order->payment_proof) }}" target="_blank" rel="noopener noreferrer"
                                            class="mt-2 inline-flex max-w-full flex-col gap-1 text-xs font-semibold text-violet-700 underline">
                                            <img src="{{ asset('storage/'.$order->payment_proof) }}"
                                                alt="Foto bukti pembayaran {{ $order->order_number }}"
                                                class="h-32 w-48 max-w-full rounded-lg border border-slate-200 object-cover">
                                            Lihat foto bukti
                                        </a>
                                    @elseif ($order->payment_method === 'manual_transfer' && $order->status === 'waiting_confirmation')
                                        <p class="mt-1 text-xs text-amber-700">Belum ada foto bukti</p>
                                    @else
                                        <p class="mt-1 text-xs text-slate-500">Tidak ada foto bukti manual</p>
                                    @endif
                                </div>
                            </div>

                            <div class="flex items-end justify-between gap-3 border-t border-slate-100 pt-3">
                                <div>
                                    @if ($order->paid_at)
                                        <p class="text-xs text-slate-500">Dibayar {{ $order->paid_at->format('d M Y H:i') }}</p>
                                    @endif
                                    @if ($order->rejection_reason)
                                        <p class="mt-1 break-words text-xs text-rose-700">Alasan ditolak: {{ $order->rejection_reason }}</p>
                                        <p class="text-xs text-slate-500">Oleh {{ $order->rejector?->name ?? 'Akun dihapus' }}</p>
                                    @endif
                                </div>
                                <p class="shrink-0 text-right font-bold text-slate-900">
                                    Rp {{ number_format((float) $order->total, 0, ',', '.') }}
                                </p>
                            </div>

                            <div class="border-t border-slate-100 pt-3">
                                <h2 class="text-xs font-bold uppercase tracking-wide text-slate-500">Tindakan</h2>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @forelse ($order->manager_actions as $status => $label)
                                        @if ($status === 'cancelled')
                                            <details class="w-full">
                                                <summary class="cursor-pointer rounded-lg border border-rose-200 px-3 py-2 text-xs font-bold text-rose-700 hover:bg-rose-50">
                                                    {{ $label }}
                                                </summary>
                                                <form method="POST" action="{{ route('manager.orders.status', $order) }}"
                                                    class="mt-2 space-y-2 rounded-lg border border-rose-100 bg-rose-50 p-3"
                                                    data-swal-confirm="Tolak pesanan {{ $order->order_number }} dengan alasan ini?">
                                                    @csrf
                                                    <input type="hidden" name="status" value="cancelled">
                                                    <label class="block text-xs font-semibold text-slate-700">
                                                        Alasan penolakan
                                                        <textarea name="rejection_reason" required minlength="5" maxlength="1000" rows="3"
                                                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs"
                                                            placeholder="Jelaskan alasan pesanan ditolak"></textarea>
                                                    </label>
                                                    <button type="submit" class="rounded-lg bg-rose-700 px-3 py-2 text-xs font-bold text-white hover:bg-rose-800">
                                                        Tolak dan simpan alasan
                                                    </button>
                                                </form>
                                            </details>
                                        @else
                                            <form method="POST" action="{{ route('manager.orders.status', $order) }}"
                                                data-swal-confirm="Yakin ingin {{ strtolower($label) }} untuk pesanan {{ $order->order_number }}?">
                                                @csrf
                                                <input type="hidden" name="status" value="{{ $status }}">
                                                <button type="submit" class="rounded-lg bg-violet-700 px-3 py-2 text-xs font-bold text-white hover:bg-violet-800">
                                                    {{ $label }}
                                                </button>
                                            </form>
                                        @endif
                                    @empty
                                        <span class="text-xs text-slate-500">Tidak ada tindakan</span>
                                    @endforelse
                                    @include('operations.partials.tracking-form', ['order' => $order])
                                </div>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-12 text-center text-sm text-slate-500 shadow-sm">
                        Belum ada pesanan beans atau merchandise yang cocok dengan filter.
                    </div>
                @endforelse
                @if ($orders->hasPages())
                    <div class="rounded-2xl border border-slate-200 bg-white p-4">{{ $orders->links() }}</div>
                @endif
            </section>

            <section class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm 2xl:block">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1050px] divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Pesanan &amp; Pelanggan</th>
                                <th class="px-4 py-3">Item</th>
                                <th class="px-4 py-3">Pengiriman</th>
                                <th class="px-4 py-3">Foto Bukti Pembayaran</th>
                                <th class="px-4 py-3">Metode Pembayaran</th>
                                <th class="px-4 py-3">Status &amp; Total</th>
                                <th class="px-4 py-3">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse ($orders as $order)
                                <tr class="align-top">
                                    <td class="px-4 py-4">
                                        <p class="font-bold text-slate-900">{{ $order->order_number }}</p>
                                        <p class="mt-1 text-slate-700">{{ $order->recipient_name }}</p>
                                        <p class="text-xs text-slate-500">{{ $order->recipient_phone }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ $order->created_at?->format('d M Y H:i') }}</p>
                                    </td>
                                    <td class="px-4 py-4">
                                        @foreach ($order->items as $item)
                                            <p class="font-medium text-slate-800">
                                                {{ $item->product_name }} <span class="text-slate-500">× {{ $item->quantity }}</span>
                                            </p>
                                            <p class="mb-2 text-xs text-slate-500">
                                                {{ $item->product_type === 'bean' ? 'Beans' : 'Merchandise' }}
                                                · Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}
                                            </p>
                                        @endforeach
                                    </td>
                                    <td class="px-4 py-4 text-slate-700">
                                        <p>{{ match ($order->fulfillment_method) {
                                            'pickup' => 'Pickup Sulfat',
                                            'ojol' => 'Ojol dalam kota',
                                            default => 'Kurir luar kota',
                                        } }}</p>
                                        <p class="mt-1 max-w-xs whitespace-normal text-xs text-slate-500">{{ $order->shipping_address }}</p>
                                        <p class="mt-1 text-xs text-slate-500">
                                            Ongkir:
                                            {{ $order->fulfillment_method === 'ojol' ? 'Konfirmasi admin' : 'Rp '.number_format((float) $order->shipping_cost, 0, ',', '.') }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-4">
                                        <p class="font-medium text-slate-800">
                                            {{ $order->payment_method === 'whatsapp_confirmation' ? 'Konfirmasi WhatsApp' : $order->paymentTypeLabel() }}
                                        </p>
                                        @if ($order->payment_proof)
                                            <a href="{{ asset('storage/'.$order->payment_proof) }}" target="_blank" rel="noopener noreferrer"
                                                class="inline-flex flex-col gap-1 text-xs font-semibold text-violet-700 underline">
                                                <img src="{{ asset('storage/'.$order->payment_proof) }}"
                                                    alt="Foto bukti pembayaran {{ $order->order_number }}"
                                                    class="h-20 w-28 rounded-lg border border-slate-200 object-cover">
                                                Lihat foto bukti
                                            </a>
                                        @elseif ($order->payment_method === 'manual_transfer' && $order->status === 'waiting_confirmation')
                                            <p class="text-xs text-amber-700">Belum ada foto bukti</p>
                                        @else
                                            <span class="text-xs text-slate-500">Tidak ada foto bukti manual</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4">
                                        <p class="font-medium text-slate-800">
                                            {{ $order->payment_method === 'whatsapp_confirmation' ? 'Konfirmasi WhatsApp' : $order->paymentTypeLabel() }}
                                        </p>
                                        @if ($order->payment_verified_by)
                                            <p class="mt-2 text-xs text-slate-500">
                                                Diverifikasi: {{ $order->paymentVerifier?->name ?? 'Akun dihapus' }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4">
                                        <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $order->statusColor() }}">
                                            {{ $order->statusLabel() }}
                                        </span>
                                        <p class="mt-2 font-bold text-slate-900">Rp {{ number_format((float) $order->total, 0, ',', '.') }}</p>
                                        @if ($order->paid_at)
                                            <p class="mt-1 text-xs text-slate-500">Dibayar {{ $order->paid_at->format('d M Y H:i') }}</p>
                                        @endif
                                        @if ($order->rejection_reason)
                                            <p class="mt-2 max-w-xs whitespace-normal text-xs text-rose-700">
                                                Alasan ditolak: {{ $order->rejection_reason }}
                                            </p>
                                            <p class="mt-1 text-xs text-slate-500">
                                                Oleh {{ $order->rejector?->name ?? 'Akun dihapus' }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4">
                                        @forelse ($order->manager_actions as $status => $label)
                                            @if ($status === 'cancelled')
                                                <details class="mb-2">
                                                    <summary class="cursor-pointer rounded-lg border border-rose-200 px-3 py-2 text-xs font-bold text-rose-700 hover:bg-rose-50">
                                                        {{ $label }}
                                                    </summary>
                                                    <form method="POST" action="{{ route('manager.orders.status', $order) }}"
                                                        class="mt-2 space-y-2 rounded-lg border border-rose-100 bg-rose-50 p-3"
                                                        data-swal-confirm="Tolak pesanan {{ $order->order_number }} dengan alasan ini?">
                                                        @csrf
                                                        <input type="hidden" name="status" value="cancelled">
                                                        <label class="block text-xs font-semibold text-slate-700">
                                                            Alasan penolakan
                                                            <textarea name="rejection_reason" required minlength="5" maxlength="1000" rows="3"
                                                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2 text-xs"
                                                                placeholder="Jelaskan alasan pesanan ditolak"></textarea>
                                                        </label>
                                                        <button type="submit" class="rounded-lg bg-rose-700 px-3 py-2 text-xs font-bold text-white hover:bg-rose-800">
                                                            Tolak dan simpan alasan
                                                        </button>
                                                    </form>
                                                </details>
                                            @else
                                                <form method="POST" action="{{ route('manager.orders.status', $order) }}"
                                                    class="mb-2 last:mb-0"
                                                    data-swal-confirm="Yakin ingin {{ strtolower($label) }} untuk pesanan {{ $order->order_number }}?">
                                                    @csrf
                                                    <input type="hidden" name="status" value="{{ $status }}">
                                                    <button type="submit" class="rounded-lg bg-violet-700 px-3 py-2 text-xs font-bold text-white hover:bg-violet-800">
                                                        {{ $label }}
                                                    </button>
                                                </form>
                                            @endif
                                        @empty
                                            <span class="text-xs text-slate-500">Tidak ada tindakan</span>
                                        @endforelse
                                        @include('operations.partials.tracking-form', ['order' => $order])
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-12 text-center text-slate-500">
                                        Belum ada pesanan beans atau merchandise yang cocok dengan filter.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($orders->hasPages())
                    <div class="border-t border-slate-200 p-4">{{ $orders->links() }}</div>
                @endif
            </section>
        </main>
    </div>
    @include('operations.partials.notifications')
    <script>
        (() => {
            const form = document.querySelector('[data-manager-order-filters]');
            if (!(form instanceof HTMLFormElement)) return;

            const searchInput = form.querySelector('[data-order-search]');
            let searchTimeout;
            const submitFilters = () => {
                window.clearTimeout(searchTimeout);
                form.requestSubmit();
            };

            searchInput?.addEventListener('input', () => {
                window.clearTimeout(searchTimeout);
                searchTimeout = window.setTimeout(submitFilters, 400);
            });
            form.querySelectorAll('[data-auto-submit]').forEach((filter) => {
                filter.addEventListener('change', submitFilters);
            });
            form.addEventListener('submit', () => window.clearTimeout(searchTimeout));
        })();
    </script>
</body>
</html>
