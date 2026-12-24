<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keranjang Belanja - Zocco</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="{{ asset('css/responsive.css') }}">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;1,700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #020617; color: #e2e8f0; }
        h1, h2, h3 { font-family: 'Playfair Display', serif; }
    </style>
    @include('layouts.UserTypography')
</head>

<body class="min-h-screen">
    <header class="border-b border-white/5 py-6">
        <div class="max-w-5xl mx-auto px-4 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ url('/') }}" class="font-serif italic text-xl sm:text-2xl text-white">Zocco Coffee</a>
            <a href="{{ url('/') }}" class="text-xs sm:text-sm text-gray-400 hover:text-yellow-600">&larr; Kembali Belanja</a>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 py-8 sm:py-12">
        <h1 class="text-3xl sm:text-4xl font-serif italic text-white mb-6 sm:mb-8">Keranjang Belanja</h1>

        @if (session('success'))
            <div class="mb-6 px-4 py-3 rounded-xl bg-green-900/30 border border-green-700 text-green-300 text-sm">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-6 px-4 py-3 rounded-xl bg-red-900/30 border border-red-700 text-red-300 text-sm">
                {{ session('error') }}
            </div>
        @endif

        @if ($items->isEmpty())
            <div class="bg-slate-900 rounded-2xl p-10 text-center border border-white/5">
                <p class="text-gray-400 mb-6">Keranjang Anda masih kosong.</p>
                <a href="{{ url('/') }}#produk" class="inline-block px-6 sm:px-8 py-2.5 sm:py-3 text-sm sm:text-base bg-yellow-600 hover:bg-yellow-700 text-white rounded-full font-semibold">Mulai Belanja</a>
            </div>
        @else
            <div class="space-y-4 mb-8">
                @foreach ($items as $item)
                    <div class="grid grid-cols-[4rem_minmax(0,1fr)] sm:flex sm:items-center gap-x-3 gap-y-4 sm:gap-4 bg-slate-900 rounded-2xl p-3 sm:p-4 border border-white/5">
                        <div class="row-span-1 w-16 h-16 sm:w-20 sm:h-20 rounded-xl overflow-hidden bg-slate-800 flex-shrink-0">
                            @if ($item->image)
                                <img src="{{ asset('storage/' . $item->image) }}" alt="{{ $item->name }}" class="w-full h-full object-cover">
                            @endif
                        </div>
                        <div class="flex-1 min-w-0">
                            <h3 class="text-white font-semibold leading-snug break-words sm:truncate">{{ $item->name }}</h3>
                            <p class="text-yellow-600 text-sm mt-1">Rp {{ number_format($item->unit_price, 0, ',', '.') }} <span class="text-gray-500">/ item</span></p>
                        </div>

                        <div class="col-span-2 grid grid-cols-[minmax(4rem,auto)_1fr_auto] items-center gap-3 sm:contents">
                            <form action="{{ route('cart.update', $item->id) }}" method="POST" class="flex items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <label class="sr-only" for="quantity-{{ $item->id }}">Jumlah {{ $item->name }}</label>
                                <input id="quantity-{{ $item->id }}" type="number" name="quantity" value="{{ $item->quantity }}" min="1" max="99"
                                    class="w-16 text-center bg-slate-950 border border-white/10 rounded-lg py-2 text-white"
                                    onchange="this.form.submit()">
                            </form>

                            <div class="min-w-0 text-right sm:w-32 sm:flex-shrink-0">
                                <p class="text-gray-500 text-[10px] uppercase tracking-wider sm:hidden">Subtotal</p>
                                <p class="text-white font-bold text-sm sm:text-base break-words">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</p>
                            </div>

                            <form action="{{ route('cart.remove', $item->id) }}" method="POST" class="justify-self-end">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-400 hover:text-red-300 text-sm font-semibold py-2">Hapus</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="bg-slate-900 rounded-2xl p-5 sm:p-6 border border-white/5 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4">
                <div class="text-center sm:text-left">
                    <p class="text-gray-400 text-sm uppercase tracking-widest">Subtotal</p>
                    <p class="text-2xl sm:text-3xl font-bold text-white break-words">Rp {{ number_format($subtotal, 0, ',', '.') }}</p>
                </div>
                <a href="{{ route('checkout.index') }}"
                    class="w-full sm:w-auto text-center px-5 sm:px-10 py-4 bg-yellow-600 hover:bg-yellow-700 text-white rounded-full font-bold shadow-xl transition">
                    Lanjut ke Checkout &rarr;
                </a>
            </div>
        @endif
    </main>
</body>

</html>
