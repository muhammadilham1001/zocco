<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan {{ $order->order_number }} - Zocco</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="{{ asset('css/responsive.css') }}">
    @if ($order->is_auto_payment && $order->snap_token && $midtransClientKey)
        <script src="{{ $midtransIsProduction ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js' }}"
            data-client-key="{{ $midtransClientKey }}"></script>
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;1,700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #020617; color: #e2e8f0; }
        h1, h2, h3 { font-family: 'Playfair Display', serif; }
        #print-receipt { display: none; }
        @media print {
            @page { margin: 14mm; }
            body { background: #fff !important; color: #111 !important; }
            body > header,
            body > script,
            main > :not(#print-receipt) { display: none !important; }
            main { max-width: none !important; margin: 0 !important; padding: 0 !important; }
            #print-receipt {
                display: block !important;
                width: 100%;
                max-width: 480px;
                margin: 0 auto;
                color: #111 !important;
                font-family: Arial, sans-serif;
            }
            #print-receipt * { color: #111 !important; box-shadow: none !important; }
            #print-receipt .receipt-divider { border-top: 1px dashed #666; }
        }
    </style>
    @include('layouts.UserTypography')
</head>

<body class="min-h-screen">
    <header class="border-b border-white/5 py-6">
        <div class="max-w-4xl mx-auto px-4 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ url('/') }}" class="font-serif italic text-xl sm:text-2xl text-white">Zocco Coffee</a>
            <a href="{{ route('orders.index') }}" class="text-xs sm:text-sm text-gray-400 hover:text-yellow-600">Riwayat Pesanan &rarr;</a>
        </div>
    </header>

    <main class="max-w-4xl mx-auto px-4 py-8 sm:py-12">
        @if (session('email_warning') || request()->boolean('email_warning'))
            <div role="alert" class="mb-6 rounded-xl border border-amber-400/40 bg-amber-400/10 px-4 py-3 text-sm text-amber-100">
                {{ session('email_warning', 'Pesanan tersimpan, tetapi sebagian notifikasi email tidak terkirim. Periksa riwayat pesanan untuk pembaruan.') }}
            </div>
        @endif

        <section id="print-receipt" class="hidden">
            <header class="mb-5 text-center">
                <h1 class="text-2xl font-bold">Zocco Coffee</h1>
                <p class="mt-1 text-sm font-semibold tracking-widest">STRUK PEMBELIAN</p>
            </header>

            <div class="receipt-divider py-3 text-sm">
                <p>No. Pesanan: <strong>{{ $order->order_number }}</strong></p>
                <p>Tanggal: {{ $order->created_at->format('d/m/Y H:i') }}</p>
                @if ($order->paid_at)
                    <p>Pembayaran: {{ $order->paid_at->format('d/m/Y H:i') }}</p>
                @endif
                <p>Status: <strong>LUNAS</strong></p>
            </div>

            <div class="receipt-divider py-3 text-sm">
                <p>Pelanggan: {{ $order->recipient_name }}</p>
                <p>Telepon: {{ $order->recipient_phone }}</p>
                <p>
                    {{ $order->fulfillment_method === 'pickup' ? 'Pengambilan' : 'Alamat Pengiriman' }}:
                    @if ($order->fulfillment_method === 'pickup')
                        Zocco Coffee Roastery — Sulfat, Malang
                    @else
                        {{ $order->shipping_address }}, {{ $order->shipping_city }}, {{ $order->shipping_province }}
                    @endif
                </p>
                <p>Pembayaran: {{ $receiptPaymentMethod }}</p>
            </div>

            <table class="w-full my-4 text-sm">
                <thead>
                    <tr class="receipt-divider border-b border-gray-500 text-left">
                        <th class="py-2">Item</th>
                        <th class="py-2 text-right">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr class="border-b border-gray-300">
                            <td class="py-2">
                                {{ $item->product_name }}<br>
                                {{ $item->quantity }} x Rp {{ number_format($item->price, 0, ',', '.') }}
                            </td>
                            <td class="py-2 text-right whitespace-nowrap">
                                Rp {{ number_format($item->subtotal, 0, ',', '.') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="receipt-divider space-y-2 py-3 text-sm">
                <div class="flex justify-between">
                    <span>Subtotal</span>
                    <span>Rp {{ number_format($order->subtotal, 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Ongkos Kirim</span>
                    <span>
                        {{ $order->fulfillment_method === 'ojol' ? 'Dikonfirmasi admin' : 'Rp '.number_format($order->shipping_cost, 0, ',', '.') }}
                    </span>
                </div>
                <div class="flex justify-between border-t border-gray-500 pt-2 text-base font-bold">
                    <span>Total</span>
                    <span>Rp {{ number_format($order->total, 0, ',', '.') }}</span>
                </div>
            </div>

            <p class="receipt-divider mt-4 pt-3 text-center text-xs">Terima kasih sudah berbelanja di Zocco Coffee.</p>
        </section>

        @if (session('success'))
            <div class="mb-6 px-4 py-3 rounded-xl bg-green-900/30 border border-green-700 text-green-300 text-sm">
                {{ session('success') }}
            </div>
        @endif
        @if (session('tracking_warning'))
            <div role="alert" class="mb-6 rounded-xl border border-amber-700 bg-amber-950/30 px-4 py-3 text-sm text-amber-200">
                {{ session('tracking_warning') }}
            </div>
        @endif

        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">
            <div>
                <p class="text-gray-500 text-xs uppercase tracking-widest mb-1">No. Pesanan</p>
                <h1 class="text-2xl sm:text-3xl font-serif italic text-white break-all">{{ $order->order_number }}</h1>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @if ($canPrintReceipt)
                    <button type="button" onclick="window.print()"
                        class="rounded-full border border-yellow-600 px-4 py-2 text-xs font-semibold text-yellow-500 transition hover:bg-yellow-600 hover:text-white print:hidden">
                        Cetak / Simpan Struk
                    </button>
                @endif
                <span class="inline-block px-4 py-2 rounded-full text-white text-xs font-bold uppercase tracking-widest {{ $order->statusColor() }}">
                    {{ $order->statusLabel() }}
                </span>
            </div>
        </div>

        @if ($order->rejection_reason)
            <section class="mb-6 rounded-2xl border border-rose-800/60 bg-rose-950/30 p-5">
                <h2 class="font-semibold text-rose-200">Pesanan ditolak</h2>
                <p class="mt-2 text-sm text-rose-100">{{ $order->rejection_reason }}</p>
            </section>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
            <div class="bg-slate-900 rounded-2xl p-6 border border-white/5">
                <h2 class="text-lg font-serif italic text-white mb-4">
                    {{ $order->fulfillment_method === 'pickup' ? 'Lokasi Pengambilan' : 'Alamat Pengiriman' }}
                </h2>
                <p class="text-white font-semibold">{{ $order->recipient_name }}</p>
                <p class="text-gray-400 text-sm">{{ $order->recipient_phone }}</p>
                @if ($order->fulfillment_method === 'pickup')
                    <p class="text-gray-400 text-sm mt-2">Zocco Coffee Roastery — Sulfat, Malang</p>
                    <a href="https://www.google.com/maps/search/?api=1&amp;query=Zocco%20Coffee%20Roastery%20Sulfat%20Malang"
                        target="_blank" rel="noopener noreferrer"
                        class="inline-block text-emerald-300 text-sm mt-2 underline underline-offset-4 hover:text-emerald-200">
                        Lihat lokasi di Google Maps
                    </a>
                @else
                    <p class="text-gray-400 text-sm mt-2">{{ $order->shipping_address }}</p>
                    <p class="text-gray-400 text-sm">{{ $order->shipping_city }}, {{ $order->shipping_province }} {{ $order->shipping_postal_code }}</p>
                @endif
                <p class="text-yellow-600 text-xs mt-3">
                    {{ $order->shipping_area_name }}
                    @if ($order->fulfillment_method === 'ojol')
                        &middot; Ongkir menunggu konfirmasi
                    @else
                        &middot; Rp {{ number_format($order->shipping_cost, 0, ',', '.') }}
                    @endif
                </p>
                @if ($order->fulfillment_method === 'courier' && $order->tracking_number)
                    <div class="mt-4 rounded-xl border border-sky-700/40 bg-sky-950/30 p-4">
                        <h3 class="font-semibold text-sky-200">Pelacakan paket</h3>
                        <p class="mt-2 text-sm text-gray-300">
                            Kurir {{ strtoupper((string) $order->courier) }}
                            @if ($order->courier_service)
                                · {{ $order->courier_service }}
                            @endif
                        </p>
                        <p class="mt-1 break-all text-sm text-white">
                            Nomor resi: <strong>{{ $order->tracking_number }}</strong>
                        </p>
                        @php($trackingData = $order->tracking_data ?? [])
                        @if (!empty($trackingData))
                            <div class="mt-4 rounded-lg border border-sky-800/60 bg-slate-950/60 p-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="rounded-full bg-sky-900/70 px-3 py-1 text-xs font-semibold text-sky-100">
                                        {{ $trackingData['status_label'] ?? 'Status tersedia' }}
                                    </span>
                                    @if ($order->tracking_synced_at)
                                        <span class="text-xs text-gray-400">
                                            Diperbarui {{ $order->tracking_synced_at->format('d M Y H:i') }}
                                        </span>
                                    @endif
                                </div>
                                @if (!empty($trackingData['description']))
                                    <p class="mt-2 text-sm text-gray-200">{{ $trackingData['description'] }}</p>
                                @endif
                                @if (!empty($trackingData['events']))
                                    <ol class="mt-4 space-y-3 border-l border-sky-800 pl-4">
                                        @foreach ($trackingData['events'] as $event)
                                            <li class="relative">
                                                <span class="absolute -left-[21px] top-1.5 h-2.5 w-2.5 rounded-full bg-sky-400"></span>
                                                @if (!empty($event['time']))
                                                    <p class="text-xs text-gray-400">{{ $event['time'] }}</p>
                                                @endif
                                                <p class="mt-0.5 text-sm font-medium text-white">
                                                    {{ $event['message'] ?: 'Pembaruan dari kurir' }}
                                                </p>
                                                @if (!empty($event['location']))
                                                    <p class="mt-0.5 text-xs text-gray-400">{{ $event['location'] }}</p>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ol>
                                @endif

                                @if (!empty($trackingData['map_location']))
                                    @php($mapLocation = $trackingData['map_location'])
                                    <div class="mt-4">
                                        <h4 class="text-sm font-semibold text-sky-100">Peta lokasi event kurir</h4>
                                        <p class="mt-1 text-xs text-gray-400">
                                            {{ $mapLocation['label'] }}
                                            @if (!empty($mapLocation['time']))
                                                · {{ $mapLocation['time'] }}
                                            @endif
                                        </p>
                                        <iframe
                                            class="mt-3 h-56 w-full rounded-lg border-0"
                                            src="https://maps.google.com/maps?q={{ $mapLocation['latitude'] }},{{ $mapLocation['longitude'] }}&amp;z=13&amp;output=embed"
                                            loading="lazy"
                                            referrerpolicy="no-referrer-when-downgrade"
                                            title="Peta koordinat event pelacakan"
                                        ></iframe>
                                        <p class="mt-2 text-xs text-gray-400">
                                            Titik ini berasal dari koordinat event pelacakan, bukan GPS kendaraan kurir secara live.
                                        </p>
                                    </div>
                                @else
                                    <p class="mt-4 text-xs text-gray-400">
                                        Kurir belum memberikan koordinat event; peta tidak ditampilkan.
                                    </p>
                                @endif
                            </div>
                        @elseif ($trackingProviderEnabled)
                            <p class="mt-3 text-xs text-gray-400">
                                Belum ada data scan dari kurir. Coba perbarui status setelah paket diproses.
                            </p>
                        @else
                            <p class="mt-3 text-xs text-gray-400">
                                Timeline otomatis belum dikonfigurasi. Nomor resi tetap bisa dilacak di situs kurir.
                            </p>
                        @endif
                        @if ($order->trackingPortalUrl())
                            <a href="{{ $order->trackingPortalUrl() }}" target="_blank" rel="noopener noreferrer"
                                class="mt-3 inline-flex rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-600">
                                Lacak di situs kurir
                            </a>
                            <p class="mt-2 text-xs text-gray-400">
                                Jika nomor resi belum terisi otomatis di situs kurir, salin nomor resi di atas.
                            </p>
                        @endif
                        @if ($trackingProviderEnabled)
                            <form method="POST" action="{{ route('orders.tracking.refresh', $order) }}" class="mt-3">
                                @csrf
                                <button type="submit"
                                    class="inline-flex rounded-lg border border-sky-700 px-4 py-2 text-sm font-semibold text-sky-100 hover:bg-sky-900/50">
                                    Perbarui status pelacakan
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>

            <div class="bg-slate-900 rounded-2xl p-6 border border-white/5">
                <h2 class="text-lg font-serif italic text-white mb-4">Pembayaran</h2>
                @if ($order->payment_method === 'whatsapp_confirmation')
                    <p class="text-white font-semibold">Menunggu konfirmasi admin melalui WhatsApp</p>
                    <p class="text-gray-400 text-sm mt-2">Kirim detail pesanan ke admin agar ongkir ojol dan total pembayaran dapat dikonfirmasi. Silakan bayar setelah total disepakati.</p>
                @elseif ($order->is_auto_payment)
                    <p class="text-white font-semibold">Pembayaran otomatis Midtrans</p>
                    <p class="text-gray-400 text-sm mb-4">
                        {{ $order->paymentTypeLabel() }} · {{ $order->statusLabel() }}
                    </p>
                    @if ($order->status === 'pending_payment' && $order->snap_token)
                        <button id="continuePayment" type="button"
                            class="px-4 sm:px-5 py-2.5 sm:py-3 text-sm sm:text-base rounded-full bg-yellow-600 hover:bg-yellow-700 text-white font-semibold">
                            Lanjutkan Pembayaran
                        </button>
                        <p id="paymentMessage" class="text-red-300 text-sm mt-3"></p>
                    @endif
                @else
                    <p class="text-gray-400 text-sm">Transfer ke</p>
                    <p class="text-white font-semibold">{{ $order->bank_destination_name }} - {{ $order->bank_destination_number }}</p>
                    <p class="text-gray-400 text-sm mb-4">a.n. {{ $order->bank_destination_holder }}</p>
                    @if ($order->payment_proof)
                        <p class="text-gray-500 text-xs uppercase tracking-widest mb-2">Bukti Transfer</p>
                        <a href="{{ asset('storage/' . $order->payment_proof) }}" target="_blank">
                            <img src="{{ asset('storage/' . $order->payment_proof) }}" class="w-32 h-32 object-cover rounded-xl border border-white/10 hover:opacity-80 transition">
                        </a>
                    @endif
                @endif
            </div>
        </div>

        @if ($containsProducts)
            <section class="mb-8 rounded-2xl border border-green-800/60 bg-green-950/30 p-6">
                <h2 class="text-lg font-serif italic text-white">Kirim pesanan ke admin</h2>
                <p class="mt-2 text-sm text-gray-300">
                    WhatsApp akan terbuka dengan detail pesanan terisi. Tekan <strong>Kirim</strong> di WhatsApp agar admin menerima pesan.
                </p>
                @if ($adminWhatsappConfigured)
                    <a href="https://wa.me/{{ $adminWhatsapp }}?text={{ rawurlencode($whatsappMessage) }}"
                        target="_blank" rel="noopener noreferrer"
                        class="mt-4 inline-flex rounded-full bg-green-700 px-5 py-3 text-sm font-semibold text-white hover:bg-green-600">
                        Kirim detail pesanan lewat WhatsApp
                    </a>
                @else
                    <p class="mt-4 text-sm text-amber-300">Nomor WhatsApp admin belum diatur. Hubungi admin melalui kanal yang tersedia.</p>
                @endif
            </section>
        @endif

        <div class="bg-slate-900 rounded-2xl p-6 border border-white/5 mb-8">
            <h2 class="text-lg font-serif italic text-white mb-4">Rincian Item</h2>
            <div class="space-y-3">
                @foreach ($order->items as $item)
                    <div class="grid grid-cols-[3.5rem_minmax(0,1fr)] sm:flex sm:items-center gap-3 sm:gap-4">
                        <div class="w-14 h-14 rounded-xl overflow-hidden bg-slate-800 flex-shrink-0">
                            @if ($item->product_image)
                                <img src="{{ asset('storage/' . $item->product_image) }}" class="w-full h-full object-cover">
                            @endif
                        </div>
                        <div class="flex-1">
                            <p class="text-white font-semibold break-words">{{ $item->product_name }}</p>
                            <p class="text-gray-500 text-xs">{{ $item->quantity }} &times; Rp {{ number_format($item->price, 0, ',', '.') }}</p>
                        </div>
                        <p class="col-start-2 text-white font-bold sm:ml-auto break-words">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</p>
                    </div>
                @endforeach
            </div>

            <div class="border-t border-white/10 mt-4 pt-4 space-y-2 text-sm">
                <div class="flex justify-between text-gray-400">
                    <span>Subtotal</span>
                    <span>Rp {{ number_format($order->subtotal, 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between text-gray-400">
                    <span>Ongkos Kirim</span>
                    <span>
                        {{ $order->fulfillment_method === 'ojol' ? 'Dikonfirmasi admin via WhatsApp' : 'Rp '.number_format($order->shipping_cost, 0, ',', '.') }}
                    </span>
                </div>
                <div class="flex flex-wrap justify-between items-center gap-2 pt-2">
                    <span class="text-white font-serif italic text-xl">{{ $order->fulfillment_method === 'ojol' ? 'Total sementara' : 'Total' }}</span>
                    <span class="text-yellow-600 font-bold text-xl sm:text-2xl break-words">Rp {{ number_format($order->total, 0, ',', '.') }}</span>
                </div>
            </div>
        </div>

        @if ($order->notes)
            <div class="bg-slate-900 rounded-2xl p-6 border border-white/5">
                <h2 class="text-lg font-serif italic text-white mb-2">Catatan</h2>
                <p class="text-gray-400 text-sm">{{ $order->notes }}</p>
            </div>
        @endif
    </main>
    @if ($order->is_auto_payment)
        <script>
            @if ($order->status === 'pending_payment' && $order->snap_token)
                const paymentMessage = document.getElementById('paymentMessage');
                document.getElementById('continuePayment')?.addEventListener('click', () => {
                    if (!window.snap || typeof window.snap.pay !== 'function') {
                        paymentMessage.textContent = 'Layanan pembayaran belum termuat. Muat ulang halaman dan coba lagi.';
                        return;
                    }

                    window.snap.pay(@json($order->snap_token), {
                        onSuccess: () => window.location.reload(),
                        onPending: () => window.location.reload(),
                        onError: () => window.location.reload(),
                    });
                });

                const statusUrl = @json(route('orders.status', $order));
                window.setInterval(async () => {
                    try {
                        const response = await fetch(statusUrl, {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (!response.ok) return;

                        const data = await response.json();
                        if (data.status !== 'pending_payment') {
                            window.location.reload();
                        }
                    } catch (error) {
                        console.error('Gagal memeriksa status pembayaran.', error);
                    }
                }, 5000);
            @endif
        </script>
    @endif
    @if ($containsProducts && $adminWhatsappConfigured && request()->boolean('open_whatsapp'))
        <script>
            window.location.replace(@json('https://wa.me/'.$adminWhatsapp.'?text='.rawurlencode($whatsappMessage)));
        </script>
    @endif
</body>

</html>
