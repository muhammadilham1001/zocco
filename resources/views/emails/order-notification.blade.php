<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notifikasi Pesanan Zocco</title>
</head>
<body style="margin:0;background:#f1f5f9;color:#0f172a;font-family:Arial,sans-serif;line-height:1.6">
    <div style="max-width:620px;margin:32px auto;padding:0 16px">
        <div style="overflow:hidden;border:1px solid #e2e8f0;border-radius:16px;background:#fff">
            <header style="padding:24px;background:#0f172a;color:#fff">
                <p style="margin:0;color:#fbbf24;font-size:12px;font-weight:bold;letter-spacing:2px">ZOCCO COFFEE</p>
                <h1 style="margin:8px 0 0;font-size:22px">
                    {{ $audience === 'manager' ? 'Pesanan Baru' : ($event === 'placed' ? 'Pesanan Diterima' : 'Pembaruan Pesanan') }}
                </h1>
            </header>
            <main style="padding:24px">
                <p>Halo {{ $audience === 'manager' ? 'Tim Manager' : $order->recipient_name }},</p>
                @if ($audience === 'manager')
                    <p>Ada pesanan Beans/Merchandise baru yang perlu diperiksa.</p>
                @elseif ($event === 'placed')
                    <p>Terima kasih. Pesanan Anda sudah tercatat dengan status <strong>{{ $order->statusLabel() }}</strong>.</p>
                @else
                    <p>Status pesanan Anda sekarang <strong>{{ $order->statusLabel() }}</strong>.</p>
                @endif

                <div style="margin:20px 0;padding:16px;border-radius:12px;background:#f8fafc">
                    <p style="margin:0 0 8px"><strong>Nomor pesanan:</strong> {{ $order->order_number }}</p>
                    <p style="margin:0 0 8px"><strong>Penerima:</strong> {{ $order->recipient_name }} · {{ $order->recipient_phone }}</p>
                    <p style="margin:0 0 8px"><strong>Status:</strong> {{ $order->statusLabel() }}</p>
                    <p style="margin:0"><strong>Pembayaran:</strong> {{ $order->paymentTypeLabel() }}</p>
                </div>

                <h2 style="font-size:16px">Rincian produk</h2>
                <ul style="padding-left:20px">
                    @foreach ($order->items as $item)
                        <li>{{ $item->product_name }} × {{ $item->quantity }} — Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</li>
                    @endforeach
                </ul>
                <p style="font-size:18px;font-weight:bold">Total: Rp {{ number_format((float) $order->total, 0, ',', '.') }}</p>

                @if ($order->rejection_reason)
                    <p style="padding:12px;border-left:4px solid #e11d48;background:#fff1f2;color:#9f1239">
                        <strong>Alasan pembatalan:</strong> {{ $order->rejection_reason }}
                    </p>
                @endif
                @if ($order->tracking_number)
                    <p><strong>Nomor resi:</strong> {{ $order->tracking_number }}</p>
                @endif

                <p style="margin-top:24px">
                    <a href="{{ $audience === 'manager' ? route('manager.orders.index') : route('orders.show', $order) }}"
                        style="display:inline-block;padding:12px 18px;border-radius:8px;background:#ca8a04;color:#fff;text-decoration:none;font-weight:bold">
                        {{ $audience === 'manager' ? 'Buka dashboard pesanan' : 'Lihat pesanan' }}
                    </a>
                </p>
            </main>
            <footer style="padding:16px 24px;background:#f8fafc;color:#64748b;font-size:12px">
                Email ini dikirim otomatis oleh Zocco Coffee.
            </footer>
        </div>
    </div>
</body>
</html>
