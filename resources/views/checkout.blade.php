<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Zocco</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="{{ asset('css/responsive.css') }}">
    <script src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    @if ($midtransEnabled)
        <script src="{{ $midtransIsProduction ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js' }}"
            data-client-key="{{ $midtransClientKey }}"></script>
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;1,700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #020617; color: #e2e8f0; }
        h1, h2, h3 { font-family: 'Playfair Display', serif; }
        [x-cloak] { display: none !important; }
        .loading-spinner {
            border: 2px solid rgba(255,255,255,0.1);
            border-top: 2px solid #ca8a04;
            border-radius: 50%;
            width: 16px;
            height: 16px;
            animation: spin 0.8s linear infinite;
            display: inline-block;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
    @include('layouts.UserTypography')
</head>

<body class="min-h-screen">
    <header class="border-b border-white/5 py-6">
        <div class="max-w-6xl mx-auto px-4 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ url('/') }}" class="font-serif italic text-xl sm:text-2xl text-white">Zocco Coffee</a>
            <a href="{{ route('cart.index') }}" class="text-xs sm:text-sm text-gray-400 hover:text-yellow-600">&larr; Kembali ke Keranjang</a>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 py-8 sm:py-12"
        x-data="checkoutForm({{ $subtotal }}, {{ $totalWeightGram }})">
        <h1 class="text-3xl sm:text-4xl font-serif italic text-white mb-3">Checkout</h1>
        <p class="text-sm text-gray-400 mb-8">Selesaikan pesanan dalam 3 langkah sederhana.</p>

        <ol class="grid grid-cols-3 gap-1.5 sm:gap-2 mb-8" aria-label="Langkah checkout">
            <template x-for="item in checkoutSteps" :key="item.number">
                <li>
                    <button type="button" @click="goToStep(item.number)"
                        :disabled="item.number > step + 1"
                        :aria-current="step === item.number ? 'step' : null"
                        :class="item.number > step + 1 ? 'cursor-not-allowed opacity-50' : (step === item.number ? 'border-yellow-600 bg-yellow-600/10 text-yellow-500' : (step > item.number ? 'border-green-700/50 bg-green-900/10 text-green-300' : 'border-white/10 bg-slate-900 text-gray-500'))"
                        class="w-full rounded-xl border px-2 py-2.5 text-left transition sm:px-4 sm:py-3">
                        <span class="block text-[10px] uppercase tracking-widest opacity-70">Langkah <span x-text="item.number"></span></span>
                        <span class="text-xs font-semibold sm:text-sm" x-text="item.label"></span>
                    </button>
                </li>
            </template>
        </ol>

        <!-- Loading overlay -->
        <div x-show="pageLoading" x-cloak class="fixed inset-0 z-[999] bg-slate-950/80 backdrop-blur-sm flex items-center justify-center">
            <div class="text-center">
                <div class="w-12 h-12 border-4 border-yellow-600/30 border-t-yellow-600 rounded-full animate-spin mx-auto mb-4"></div>
                <p class="text-yellow-600 text-sm font-semibold">Memuat data...</p>
            </div>
        </div>

        <div x-show="errorMessage" x-cloak class="mb-6 px-4 py-3 rounded-xl bg-red-900/30 border border-red-700 text-red-300 text-sm" x-text="errorMessage"></div>

        @if ($errors->any())
            <div class="mb-6 px-4 py-3 rounded-xl bg-red-900/30 border border-red-700 text-red-300 text-sm">
                <ul class="list-disc list-inside space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form @submit.prevent="submitOrder" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            @csrf

            <div class="lg:col-span-2 space-y-8">

                {{-- 1. Alamat Pengiriman --}}
                <div id="checkout-step-1" x-show="step === 1" class="bg-slate-900 rounded-2xl p-6 md:p-8 border border-white/5">
                <h2 class="text-2xl font-serif italic text-white mb-2">Pilih cara menerima pesanan</h2>
                <p class="text-gray-500 text-sm mb-6">Pilih pengambilan atau pengiriman sebelum mengisi alamat.</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <template x-for="option in fulfillmentOptions" :key="option.value">
                            <label class="group flex items-start gap-3 p-4 rounded-xl border cursor-pointer transition"
                                :class="form.fulfillment_method === option.value ? 'border-yellow-600 bg-yellow-600/10 text-yellow-500' : 'border-white/10 bg-slate-950 text-gray-400 hover:border-yellow-600/50'">
                                <input type="radio" name="fulfillment_method" :value="option.value"
                                    x-model="form.fulfillment_method" @change="handleFulfillmentChange(option.value)"
                                    class="sr-only">
                                <span
                                    class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border transition"
                                    :class="form.fulfillment_method === option.value ? 'border-yellow-600/40 bg-yellow-600/15 text-yellow-400' : 'border-white/10 bg-white/5 text-gray-400 group-hover:text-yellow-500'"
                                    aria-hidden="true">
                                    <template x-if="option.value === 'pickup'">
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z" />
                                            <circle cx="12" cy="10" r="2.2" stroke-width="1.7" />
                                        </svg>
                                    </template>
                                    <template x-if="option.value === 'courier'">
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M3 7h11v10H3zM14 10h4l3 3v4h-7z" />
                                            <circle cx="7.5" cy="18" r="1.7" stroke-width="1.7" />
                                            <circle cx="17.5" cy="18" r="1.7" stroke-width="1.7" />
                                        </svg>
                                    </template>
                                    <template x-if="option.value === 'ojol'">
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <circle cx="6" cy="17" r="2.5" stroke-width="1.7" />
                                            <circle cx="18" cy="17" r="2.5" stroke-width="1.7" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="m8.5 17 2.2-6h3.1l4.2 6M10.7 11 8 8H5m7 3 2-3h3" />
                                        </svg>
                                    </template>
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold" x-text="option.label"></span>
                                    <span class="mt-1 block text-xs text-gray-500" x-text="option.description"></span>
                                </span>
                            </label>
                        </template>
                    </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-yellow-600 uppercase tracking-widest mb-2">Nama Penerima</label>
                            <input type="text" name="recipient_name" x-model="form.recipient_name" required
                                class="w-full px-4 py-3 rounded-xl bg-slate-950 border border-white/10 text-white focus:border-yellow-600 outline-none">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-yellow-600 uppercase tracking-widest mb-2">No. HP / WhatsApp</label>
                            <input type="text" name="recipient_phone" x-model="form.recipient_phone" required placeholder="08xxxxxxxxxx"
                                class="w-full px-4 py-3 rounded-xl bg-slate-950 border border-white/10 text-white focus:border-yellow-600 outline-none">
                        </div>
                        <div class="md:col-span-2" x-show="form.fulfillment_method !== 'pickup'" x-cloak>
                            <label class="block text-xs font-bold text-yellow-600 uppercase tracking-widest mb-2">Alamat Lengkap</label>
                            <textarea name="shipping_address" x-model="form.shipping_address" rows="3"
                                :required="form.fulfillment_method !== 'pickup'"
                                placeholder="Nama jalan, no rumah, RT/RW, dusun, patokan..."
                                class="w-full px-4 py-3 rounded-xl bg-slate-950 border border-white/10 text-white focus:border-yellow-600 outline-none"></textarea>
                        </div>

                        <div class="md:col-span-2 relative" x-show="form.fulfillment_method === 'courier'" x-cloak>
                            <label class="block text-xs font-bold text-yellow-600 uppercase tracking-widest mb-2">
                                Cari Kecamatan / Kelurahan / Kota
                                <span x-show="searchingDestinations" class="loading-spinner ml-1 align-middle"></span>
                            </label>
                            <input type="search" x-model="destinationSearch" @input="clearDestination(); scheduleDestinationSearch()"
                                autocomplete="off" :required="form.fulfillment_method === 'courier'" placeholder="Contoh: Rowokangkung, Lumajang"
                                class="w-full px-4 py-3 rounded-xl bg-slate-950 border border-white/10 text-white focus:border-yellow-600 outline-none">
                            <p class="text-gray-500 text-xs mt-2">Pilih lokasi hasil pencarian agar ID tujuan sesuai dengan ekspedisi.</p>
                            <div x-show="destinationResults.length > 0" x-cloak
                                class="absolute z-20 left-0 right-0 mt-1 max-h-56 overflow-y-auto rounded-xl border border-white/10 bg-slate-950 shadow-xl">
                                <template x-for="destination in destinationResults" :key="destination.id">
                                    <button type="button" @click="selectDestination(destination)"
                                        class="w-full px-4 py-3 text-left text-sm text-gray-200 hover:bg-yellow-600/10 hover:text-yellow-500 border-b border-white/5 last:border-0"
                                        x-text="destination.label"></button>
                                </template>
                            </div>
                            <p x-show="destinationSearch.length >= 3 && !form.destination_city_id && !searchingDestinations && destinationResults.length === 0 && !destinationError"
                                class="text-gray-500 text-xs mt-2">Tidak ada lokasi yang cocok. Coba nama kecamatan, kota, atau kode pos.</p>
                            <p x-show="destinationError" x-cloak class="text-red-300 text-xs mt-2" x-text="destinationError"></p>
                        </div>

                        <input type="hidden" name="shipping_postal_code" x-model="form.shipping_postal_code">
                        <input type="hidden" name="shipping_city" x-model="form.shipping_city">
                        <input type="hidden" name="shipping_subdistrict" x-model="form.shipping_subdistrict">
                        <input type="hidden" name="shipping_province" x-model="form.shipping_province">
                        <input type="hidden" name="destination_city_id" x-model="form.destination_city_id">
                        <input type="hidden" name="destination_city_name" x-model="form.destination_city_name">
                        <input type="hidden" name="destination_district_id" x-model="form.destination_district_id">
                        <input type="hidden" name="destination_subdistrict_id" x-model="form.destination_subdistrict_id">
                        <input type="hidden" name="shipping_district" x-model="form.shipping_district">
                    </div>

                    <div class="mt-8 flex justify-end">
                        <button type="button" @click="nextStep(1)"
                            class="rounded-full bg-yellow-600 px-7 py-3 text-sm font-bold text-white transition hover:bg-yellow-500">
                            Lanjut pilih pengiriman &rarr;
                        </button>
                    </div>
                </div>

                {{-- 2. Ongkir Otomatis (Real-time) --}}
                <div id="checkout-step-2" x-show="step === 2" x-cloak class="bg-slate-900 rounded-2xl p-6 md:p-8 border border-white/5">
                    <h2 class="text-2xl font-serif italic text-white mb-2">Detail penerimaan</h2>
                    <p class="text-gray-500 text-sm mb-6">Pastikan pilihan dan biaya pengiriman sudah jelas sebelum melanjutkan.</p>

                    {{-- Loading indicator --}}
                    <div x-show="form.fulfillment_method === 'courier' && loadingCost" x-cloak class="flex items-center gap-2 text-yellow-600 text-sm mb-4">
                        <span class="loading-spinner"></span>
                        <span>Menghitung ongkir...</span>
                    </div>

                    {{-- Pilihan Kurir --}}
                    <div x-show="form.fulfillment_method === 'courier'" x-cloak>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-3 mb-6">
                        <template x-for="courier in availableCouriers" :key="courier.code">
                            <button type="button" @click="selectCourier(courier.code)"
                                :class="selectedCourier === courier.code ? 'border-yellow-600 bg-yellow-600/10 text-yellow-600' : 'border-white/10 bg-slate-950 text-gray-400 hover:border-yellow-600/50'"
                                class="p-2.5 sm:p-4 rounded-xl border transition-all text-center font-semibold text-xs sm:text-sm">
                                <span class="block truncate" x-text="courier.name"></span>
                                <span class="block text-[9px] sm:text-[10px] uppercase tracking-widest mt-1 opacity-60" x-text="courier.code"></span>
                            </button>
                        </template>
                    </div>

                    {{-- Opsi Layanan + Ongkos --}}
                    <div x-show="shippingOptions.length > 0 && !loadingCost" x-cloak class="space-y-3">
                        <p class="text-gray-500 text-xs uppercase tracking-widest mb-2">Pilih Layanan:</p>
                        <p class="text-gray-500 text-xs leading-relaxed">
                            Tarif dari RajaOngkir dihitung berdasarkan berat estimasi (beans 250 g/unit; merchandise
                            500 g/unit). Hasilnya dapat berbeda dari tarif resmi kurir karena sumber tarif dan berat
                            yang dibandingkan berbeda.
                        </p>
                        <template x-for="(option, index) in shippingOptions" :key="index">
                            <label class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4 p-3 sm:p-4 rounded-xl bg-slate-950 border border-white/10 cursor-pointer hover:border-yellow-600/50 transition-all"
                                :class="selectedShipping && selectedShipping.courier === option.courier && selectedShipping.service === option.service ? 'border-yellow-600 bg-yellow-600/5 ring-1 ring-yellow-600/30' : ''">
                                <div class="flex items-center gap-3 sm:gap-4 min-w-0">
                                    <input type="radio" name="shipping_option" @change="selectShipping(option)" class="accent-yellow-600 w-5 h-5">
                                    <div class="min-w-0">
                                        <p class="text-white font-semibold text-sm" x-text="option.service"></p>
                                        <p class="text-gray-500 text-xs" x-text="(option.description || 'Layanan ' + option.service) + ' · Estimasi ' + option.etd"></p>
                                    </div>
                                </div>
                                <p class="text-yellow-600 font-bold sm:whitespace-nowrap pl-8 sm:pl-0" x-text="'Rp ' + Number(option.cost).toLocaleString('id-ID')"></p>
                            </label>
                        </template>
                    </div>

                    {{-- Empty state --}}
                    <div x-show="!selectedCourier && !loadingCost" class="text-gray-600 italic text-sm">
                        Pilih kurir di atas untuk melihat opsi layanan & ongkos kirim.
                    </div>
                    <div x-show="selectedCourier && shippingOptions.length === 0 && !loadingCost" class="text-gray-500 italic text-sm">
                        Tidak ada layanan untuk kurir ini. Coba kurir yang lain.
                    </div>
                    </div>
                    <div x-show="form.fulfillment_method === 'pickup'" x-cloak class="rounded-xl border border-emerald-700/40 bg-emerald-900/10 p-5 text-emerald-200">
                        <p class="font-semibold">Ambil di Zocco Coffee Roastery — Sulfat, Malang</p>
                        <p class="mt-1 text-sm text-emerald-100/70">Tidak ada ongkos kirim. Admin akan mengonfirmasi pesanan Anda.</p>
                        <a href="https://www.google.com/maps/search/?api=1&amp;query=Zocco%20Coffee%20Roastery%20Sulfat%20Malang"
                            target="_blank" rel="noopener noreferrer"
                            class="mt-3 inline-flex items-center gap-2 text-sm font-semibold text-emerald-300 underline underline-offset-4 hover:text-emerald-200">
                            Lihat lokasi di Google Maps
                        </a>
                    </div>
                    <div x-show="form.fulfillment_method === 'ojol'" x-cloak class="rounded-xl border border-yellow-700/40 bg-yellow-900/10 p-5 text-yellow-100">
                        <p class="font-semibold">Pengiriman dalam kota via Grab / Gojek</p>
                        <p class="mt-1 text-sm text-yellow-100/70">Setelah pesanan dibuat, Anda akan diarahkan ke WhatsApp untuk mengirim detail pesanan. Admin akan mengonfirmasi ongkir dan total sebelum pembayaran.</p>
                    </div>

                    <input type="hidden" name="courier" x-model="form.courier">
                    <input type="hidden" name="courier_service" x-model="form.courier_service">
                    <input type="hidden" name="total_weight_gram" value="{{ $totalWeightGram }}">

                    <div class="mt-8 flex items-center justify-between gap-3">
                        <button type="button" @click="goToStep(1)"
                            class="rounded-full border border-white/10 px-4 sm:px-6 py-2.5 sm:py-3 text-xs sm:text-sm font-semibold text-gray-300 transition hover:border-white/30">
                            &larr; Kembali
                        </button>
                        <button type="button" @click="nextStep(2)"
                            class="rounded-full bg-yellow-600 px-4 sm:px-7 py-2.5 sm:py-3 text-xs sm:text-sm font-bold text-white transition hover:bg-yellow-500">
                            Lanjut ke pembayaran &rarr;
                        </button>
                    </div>
                </div>

                {{-- 3. Pembayaran --}}
                <div id="checkout-step-3" x-show="step === 3" x-cloak class="bg-slate-900 rounded-2xl p-6 md:p-8 border border-white/5">
                    <h2 class="text-2xl font-serif italic text-white mb-2" x-text="form.fulfillment_method === 'ojol' ? 'Konfirmasi pesanan' : 'Pembayaran'"></h2>
                    <p class="text-gray-500 text-sm mb-6" x-show="form.fulfillment_method !== 'ojol'">Pilih cara membayar dan periksa total pesanan di samping.</p>

                    <div x-show="form.fulfillment_method === 'ojol'" x-cloak class="mb-6 rounded-xl border border-yellow-700/40 bg-yellow-900/10 p-5 text-yellow-100">
                        <p class="font-semibold">Pembayaran setelah konfirmasi admin</p>
                        <p class="mt-1 text-sm text-yellow-100/70">Pesanan akan dicatat tanpa ongkir. Admin mengonfirmasi ongkir ojol dan total melalui WhatsApp, lalu Anda dapat menyelesaikan pembayaran.</p>
                        <input type="hidden" name="payment_method" value="whatsapp_confirmation"
                            :disabled="form.fulfillment_method !== 'ojol'">
                    </div>

                    <div x-show="form.fulfillment_method !== 'ojol'" class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                        @if ($midtransEnabled)
                        <label class="p-4 rounded-xl border cursor-pointer transition"
                            :class="form.payment_method === 'midtrans_auto' ? 'border-yellow-600 bg-yellow-600/5 ring-1 ring-yellow-600/30' : 'border-white/10 bg-slate-950 hover:border-yellow-600/50'">
                            <div class="flex items-center gap-3">
                                <input type="radio" name="payment_method" value="midtrans_auto" x-model="form.payment_method" :disabled="form.fulfillment_method === 'ojol'" class="accent-yellow-600 w-5 h-5">
                                <div>
                                    <p class="text-white font-semibold text-sm">QRIS / Virtual Account</p>
                                    <p class="text-gray-500 text-xs">Pilih bank, virtual account, kartu, QRIS, atau e-wallet yang aktif pada akun Midtrans. Status pembayaran diperbarui otomatis.</p>
                                </div>
                            </div>
                        </label>
                        @endif
                        <label class="p-4 rounded-xl border cursor-pointer transition"
                            :class="form.payment_method === 'manual_transfer' ? 'border-yellow-600 bg-yellow-600/5 ring-1 ring-yellow-600/30' : 'border-white/10 bg-slate-950 hover:border-yellow-600/50'">
                            <div class="flex items-center gap-3">
                                <input type="radio" name="payment_method" value="manual_transfer" x-model="form.payment_method" :disabled="form.fulfillment_method === 'ojol'" class="accent-yellow-600 w-5 h-5">
                                <div>
                                    <p class="text-white font-semibold text-sm">Transfer Manual</p>
                                    <p class="text-gray-500 text-xs">Transfer ke rekening toko, lalu unggah bukti bayar</p>
                                </div>
                            </div>
                        </label>
                    </div>

                    <div x-show="form.fulfillment_method !== 'ojol' && form.payment_method === 'manual_transfer'" x-cloak>
                        <div class="bg-slate-950 rounded-xl p-6 border border-yellow-600/20 mb-6">
                            <p class="text-xs uppercase tracking-widest text-gray-500 mb-3">Transfer ke rekening berikut</p>
                            <p class="text-white font-bold text-lg">{{ $bankAccount['name'] }}</p>
                            <p class="text-yellow-600 text-2xl font-mono font-bold tracking-wider">{{ $bankAccount['number'] }}</p>
                            <p class="text-gray-400 text-sm mt-1">a.n. {{ $bankAccount['holder'] }}</p>
                        </div>
                        <label class="block text-xs font-bold text-yellow-600 uppercase tracking-widest mb-2">Unggah Bukti Transfer</label>
                        <input type="file" name="payment_proof" accept="image/jpeg,image/png,image/jpg"
                            :required="form.payment_method === 'manual_transfer'"
                            :disabled="form.fulfillment_method === 'ojol'"
                            class="w-full text-sm text-gray-400 file:mr-4 file:py-3 file:px-6 file:rounded-full file:border-0 file:font-bold file:bg-yellow-600 file:text-white hover:file:bg-yellow-700">
                        <p class="text-gray-600 text-xs mt-2">Format JPG/PNG, maksimal 2MB. Pesanan diproses admin maks. 1x24 jam.</p>
                    </div>

                    <div x-show="form.fulfillment_method !== 'ojol' && form.payment_method === 'midtrans_auto'" x-cloak class="bg-slate-950/50 rounded-xl p-5 border border-yellow-600/10">
                        <div class="flex items-start gap-3">
                            <svg class="w-5 h-5 text-yellow-600 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <div class="text-gray-400 text-sm leading-relaxed">
                                <p class="text-white font-semibold mb-1">Cara Pembayaran Otomatis:</p>
                                <ol class="list-decimal list-inside space-y-1 text-gray-400 text-sm">
                                    <li>Klik <strong class="text-yellow-600">Buat Pesanan</strong></li>
                                    <li>Jendela pembayaran Midtrans akan muncul otomatis</li>
                                    <li>Pilih salah satu metode pembayaran yang tersedia di akun merchant Midtrans</li>
                                    <li>Lakukan pembayaran — status pesanan akan terverifikasi otomatis</li>
                                </ol>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6">
                        <label class="block text-xs font-bold text-yellow-600 uppercase tracking-widest mb-2">Catatan (opsional)</label>
                        <textarea name="notes" x-model="form.notes" rows="2" placeholder="Contoh: tolong dikemas rapi, titip salam, dll."
                            class="w-full px-4 py-3 rounded-xl bg-slate-950 border border-white/10 text-white focus:border-yellow-600 outline-none"></textarea>
                    </div>

                    <div class="mt-8">
                        <button type="button" @click="goToStep(2)"
                            class="rounded-full border border-white/10 px-4 sm:px-6 py-2.5 sm:py-3 text-xs sm:text-sm font-semibold text-gray-300 transition hover:border-white/30">
                            &larr; Kembali ke pengiriman
                        </button>
                    </div>
                </div>
            </div>

            {{-- Ringkasan --}}
            <div class="lg:col-span-1">
                <div class="bg-slate-900 rounded-2xl p-5 sm:p-6 md:p-8 border border-white/5 lg:sticky lg:top-6">
                    <h2 class="text-2xl font-serif italic text-white mb-6">Ringkasan Pesanan</h2>

                    <div class="space-y-3 mb-6 max-h-64 overflow-y-auto pr-1">
                        @foreach ($items as $item)
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-400">{{ $item->name }} <span class="text-gray-600">&times;{{ $item->quantity }}</span></span>
                                <span class="text-white font-semibold">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div class="border-t border-white/10 pt-4 space-y-2 text-sm">
                        <div class="flex justify-between text-gray-400">
                            <span>Subtotal</span>
                            <span>Rp {{ number_format($subtotal, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between text-gray-400">
                            <span>Ongkos Kirim</span>
                            <span x-text="form.fulfillment_method === 'ojol' ? 'Dikonfirmasi admin via WhatsApp' : (selectedShipping ? ('Rp ' + Number(selectedShipping.cost).toLocaleString('id-ID')) : 'Rp 0')"></span>
                        </div>
                        <div x-show="selectedShipping" x-cloak class="flex justify-between text-gray-500 text-[11px]">
                            <span>via</span>
                            <span x-text="selectedShipping ? (selectedShipping.courier.toUpperCase() + ' - ' + selectedShipping.service) : ''"></span>
                        </div>
                    </div>

                    <div class="border-t border-white/10 mt-4 pt-4 flex flex-wrap justify-between items-center gap-2">
                        <span class="text-white font-serif italic text-xl" x-text="form.fulfillment_method === 'ojol' ? 'Total sementara' : 'Total Bayar'"></span>
                        <span class="text-yellow-600 font-bold text-xl sm:text-2xl break-words" x-text="'Rp ' + Number(total).toLocaleString('id-ID')"></span>
                    </div>

                    <button type="submit" x-show="step === 3" x-cloak :disabled="submitting || (form.fulfillment_method === 'courier' && !selectedShipping)"
                        class="w-full mt-6 sm:mt-8 py-3 sm:py-4 text-sm sm:text-base bg-yellow-600 hover:bg-yellow-700 disabled:opacity-50 text-white rounded-full font-bold shadow-xl transition transform hover:scale-[1.02] sm:hover:scale-105 disabled:hover:scale-100">
                        <span x-show="!submitting" x-text="form.fulfillment_method === 'ojol' ? 'Minta Konfirmasi Admin' : 'Buat Pesanan'"></span>
                        <span x-show="submitting" class="flex items-center justify-center gap-2">
                            <span class="loading-spinner !border-white/30 !border-t-white"></span>
                            Memproses...
                        </span>
                    </button>
                    <p class="text-gray-600 text-[11px] text-center mt-4">
                        Dengan membuat pesanan, Anda menyetujui bahwa data alamat & pembayaran yang diisi sudah benar.
                    </p>
                </div>
            </div>
        </form>
    </main>

    <script>
        function checkoutForm(subtotal, totalWeightGram) {
            return {
                subtotal: subtotal,
                totalWeightGram: totalWeightGram,
                step: 1,
                checkoutSteps: [
                    { number: 1, label: 'Pilihan' },
                    { number: 2, label: 'Pengiriman' },
                    { number: 3, label: 'Pembayaran' },
                ],
                fulfillmentOptions: [
                    {
                        value: 'pickup',
                        label: 'Pickup di Sulfat',
                        description: 'Ambil di Zocco Coffee Roastery, Sulfat, Malang tanpa ongkir.',
                    },
                    {
                        value: 'courier',
                        label: 'Kirim luar kota',
                        description: 'Pilih ekspedisi dan hitung ongkir otomatis.',
                    },
                    {
                        value: 'ojol',
                        label: 'Kirim dalam kota via ojol',
                        description: 'Admin konfirmasi ongkir dan pembayaran lewat WhatsApp.',
                    },
                ],
                destinationSearch: '',
                destinationResults: [],
                destinationSearchTimer: null,
                searchingDestinations: false,
                destinationError: '',
                selectedCourier: '',
                availableCouriers: [
                    { code: 'jne', name: 'JNE' },
                    { code: 'tiki', name: 'TIKI' },
                    { code: 'pos', name: 'POS Indonesia' },
                    { code: 'jnt', name: 'J&T Express' },
                ],
                shippingOptions: [],
                selectedShipping: null,
                loadingCost: false,
                submitting: false,
                errorMessage: '',
                form: {
                    fulfillment_method: 'courier',
                    recipient_name: '{{ old('recipient_name') }}', recipient_phone: '{{ old('recipient_phone') }}', shipping_address: '{{ old('shipping_address') }}',
                    shipping_city: '{{ old('shipping_city') }}', shipping_province: '', shipping_district: '', shipping_subdistrict: '',
                    shipping_postal_code: '{{ old('shipping_postal_code') }}',
                    destination_city_id: '{{ old('destination_city_id') }}', destination_city_name: '{{ old('destination_city_name') }}',
                    destination_district_id: '{{ old('destination_district_id') }}', destination_subdistrict_id: '{{ old('destination_subdistrict_id') }}',
                    courier: '', courier_service: '',
                    payment_method: '{{ $midtransEnabled ? "midtrans_auto" : "manual_transfer" }}',
                    notes: '{{ old('notes') }}',
                },
                get total() {
                    return this.subtotal + (this.selectedShipping ? Number(this.selectedShipping.cost) : 0);
                },
                handleFulfillmentChange(method) {
                    this.selectedCourier = '';
                    this.shippingOptions = [];
                    this.selectedShipping = null;
                    this.errorMessage = '';
                    this.form.courier = '';
                    this.form.courier_service = '';

                    if (method === 'ojol') {
                        this.form.payment_method = 'whatsapp_confirmation';
                    } else if (this.form.payment_method === 'whatsapp_confirmation') {
                        this.form.payment_method = @json($midtransEnabled ? 'midtrans_auto' : 'manual_transfer');
                    }
                },
                nextStep(currentStep) {
                    this.errorMessage = '';

                    if (currentStep === 1) {
                        const section = document.getElementById('checkout-step-1');
                        const invalidField = [...section.querySelectorAll('[required]')]
                            .find((field) => !field.checkValidity());
                        if (invalidField) {
                            invalidField.reportValidity();
                            return;
                        }
                        if (this.form.fulfillment_method === 'courier' && !this.form.destination_city_id) {
                            this.errorMessage = 'Pilih lokasi dari daftar hasil pencarian terlebih dahulu.';
                            document.querySelector('input[x-model="destinationSearch"]')?.focus();
                            return;
                        }
                    }

                    if (currentStep === 2 && this.form.fulfillment_method === 'courier' && !this.selectedShipping) {
                        this.errorMessage = this.loadingCost
                            ? 'Tunggu sampai tarif pengiriman selesai dihitung.'
                            : 'Pilih kurir dan layanan pengiriman terlebih dahulu.';
                        return;
                    }

                    this.step = currentStep + 1;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                },
                goToStep(targetStep) {
                    if (targetStep < this.step) {
                        this.step = targetStep;
                        this.errorMessage = '';
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    } else if (targetStep === this.step + 1) {
                        this.nextStep(this.step);
                    }
                },
                clearDestination() {
                    this.destinationResults = [];
                    this.destinationError = '';
                    this.form.destination_city_id = '';
                    this.form.destination_city_name = '';
                    this.form.shipping_city = '';
                    this.form.shipping_province = '';
                    this.form.shipping_district = '';
                    this.form.shipping_subdistrict = '';
                    this.form.shipping_postal_code = '';
                    this.form.destination_district_id = '';
                    this.form.destination_subdistrict_id = '';
                    this.shippingOptions = [];
                    this.selectedShipping = null;
                    this.selectedCourier = '';
                },
                scheduleDestinationSearch() {
                    window.clearTimeout(this.destinationSearchTimer);
                    this.destinationSearchTimer = window.setTimeout(() => this.searchDestinations(), 400);
                },
                async searchDestinations() {
                    const query = this.destinationSearch.trim();
                    if (query.length < 3) return;

                    this.searchingDestinations = true;
                    this.destinationError = '';
                    try {
                        const response = await fetch(
                            `{{ route('shipping.destinations') }}?search=${encodeURIComponent(query)}`,
                            { headers: { 'Accept': 'application/json' } }
                        );
                        const data = await response.json();
                        if (!response.ok) {
                            this.destinationError = data.message || 'Pencarian lokasi gagal. Periksa API key RajaOngkir Komerce.';
                            return;
                        }
                        this.destinationResults = Array.isArray(data) ? data : [];
                    } catch (error) {
                        this.destinationError = 'Tidak dapat menghubungi RajaOngkir. Periksa koneksi internet server.';
                    } finally {
                        this.searchingDestinations = false;
                    }
                },
                selectDestination(destination) {
                    this.destinationSearch = destination.label;
                    this.destinationResults = [];
                    this.form.destination_city_id = destination.id;
                    this.form.destination_city_name = destination.label;
                    this.form.shipping_city = destination.city_name;
                    this.form.shipping_district = destination.district_name;
                    this.form.shipping_subdistrict = destination.subdistrict_name;
                    this.form.shipping_province = destination.province_name;
                    this.form.shipping_postal_code = destination.zip_code;
                    this.shippingOptions = [];
                    this.selectedShipping = null;
                    this.selectedCourier = '';
                },
                async selectCourier(courierCode) {
                    this.selectedCourier = courierCode;
                    this.shippingOptions = [];
                    this.selectedShipping = null;

                    if (!this.form.destination_city_id) {
                        this.errorMessage = 'Cari dan pilih kecamatan tujuan terlebih dahulu.';
                        return;
                    }

                    this.loadingCost = true;
                    this.errorMessage = '';
                    try {
                        const res = await fetch('{{ route("shipping.cost") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('input[name=_token]').value,
                            },
                            body: JSON.stringify({
                                destination_city_id: this.form.destination_city_id,
                                weight: this.totalWeightGram,
                                courier: courierCode,
                            }),
                        });
                        const data = await res.json();
                        if (!res.ok) {
                            this.errorMessage = data.message || 'Gagal mengambil ongkir.';
                        } else {
                            this.shippingOptions = Array.isArray(data) ? data : [];

                            if (this.shippingOptions.length > 0) {
                                this.selectShipping(this.shippingOptions[0]);
                            } else {
                                this.errorMessage = 'Ekspedisi tidak menyediakan tarif real-time untuk tujuan ini.';
                            }
                        }
                    } catch (e) {
                        this.errorMessage = 'Gagal menghubungi layanan ongkir.';
                    } finally {
                        this.loadingCost = false;
                    }
                },
                selectShipping(option) {
                    this.selectedShipping = option;
                    this.form.courier = option.courier;
                    this.form.courier_service = option.service;
                },
                async submitOrder(e) {
                    if (this.form.fulfillment_method === 'courier' && !this.selectedShipping) {
                        this.errorMessage = 'Pilih kurir dan opsi ongkos kirim terlebih dahulu.';
                        return;
                    }
                    this.submitting = true;
                    this.errorMessage = '';

                    const formEl = e.target;
                    const formData = new FormData(formEl);

                    try {
                        const res = await fetch('{{ route("checkout.store") }}', {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                            body: formData,
                        });

                        const data = await res.json().catch(() => null);

                        if (!res.ok) {
                            this.errorMessage = (data && data.message) || 'Terjadi kesalahan, silakan cek kembali form Anda.';
                            this.submitting = false;
                            return;
                        }

                        if (data && data.redirect_url) {
                            let afterOrderUrl = data.whatsapp_redirect_url || data.redirect_url;
                            if (data.email_warning) {
                                const orderUrl = new URL(afterOrderUrl, window.location.origin);
                                orderUrl.searchParams.set('email_warning', '1');
                                afterOrderUrl = orderUrl.toString();
                            }
                            const hasValidSnap = data.snap_token &&
                                window.snap &&
                                typeof window.snap.pay === 'function';

                            if (this.form.payment_method === 'midtrans_auto' && hasValidSnap) {
                                window.snap.pay(data.snap_token, {
                                    onSuccess: function() { window.location.href = afterOrderUrl; },
                                    onPending: function() { window.location.href = afterOrderUrl; },
                                    onError: function() { window.location.href = afterOrderUrl; },
                                    onClose: function() { window.location.href = afterOrderUrl; }
                                });
                            } else {
                                window.location.href = afterOrderUrl;
                            }
                            return;
                        }

                        if (res.redirected) {
                            window.location.href = res.url;
                            return;
                        }

                        this.errorMessage = 'Terjadi kesalahan tidak terduga.';
                    } catch (err) {
                        this.errorMessage = 'Gagal mengirim pesanan. Periksa koneksi Anda.';
                        this.submitting = false;
                    }
                },
            }
        }
    </script>
</body>

</html>
