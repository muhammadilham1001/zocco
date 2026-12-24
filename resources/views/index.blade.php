<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pesanan - Zocco</title>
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
        <div class="max-w-4xl mx-auto px-4 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ url('/') }}" class="font-serif italic text-xl sm:text-2xl text-white">Zocco Coffee</a>
            <a href="{{ url('/') }}" class="text-xs sm:text-sm text-gray-400 hover:text-yellow-600">&larr; Kembali</a>
        </div>
    </header>

    <main class="max-w-4xl mx-auto px-4 py-8 sm:py-12">
        <h1 class="text-3xl sm:text-4xl font-serif italic text-white mb-8">Riwayat Pesanan</h1>

        @if ($orders->isEmpty())
            <div class="bg-slate-900 rounded-2xl p-10 text-center border border-white/5">
                <p class="text-gray-400">Belum ada pesanan.</p>
            </div>
        @else
            <div class="space-y-4">
                @foreach ($orders as $order)
                    <a href="{{ route('orders.show', $order) }}"
                        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between bg-slate-900 rounded-2xl p-4 sm:p-5 border border-white/5 hover:border-yellow-600/40 transition-all">
                        <div class="min-w-0">
                            <p class="text-white font-semibold break-all">{{ $order->order_number }}</p>
                            <p class="text-gray-500 text-xs">{{ $order->created_at->translatedFormat('d M Y, H:i') }}</p>
                            @if ($order->tracking_number)
                                <p class="mt-1 break-all text-xs text-gray-400">
                                    Resi {{ strtoupper((string) $order->courier) }}: {{ $order->tracking_number }}
                                </p>
                            @endif
                        </div>
                        <div class="flex items-center justify-between gap-3 sm:block sm:text-right">
                            <p class="text-yellow-600 font-bold">Rp {{ number_format($order->total, 0, ',', '.') }}</p>
                            <span class="inline-block mt-1 px-3 py-1 rounded-full text-white text-[10px] font-bold uppercase tracking-widest {{ $order->statusColor() }}">
                                {{ $order->statusLabel() }}
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
            <div class="mt-8">{{ $orders->links() }}</div>
        @endif
    </main>
</body>

</html>
