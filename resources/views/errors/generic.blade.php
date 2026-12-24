@php
    [$title, $message] = match ((int) $status) {
        403 => ['Yah, aksesnya belum bisa', 'Halaman ini hanya bisa dibuka oleh akun tertentu. Kalau merasa ada yang salah, coba hubungi tim Zocco.'],
        419 => ['Sesi sudah habis', 'Kelihatannya Anda sudah lama tidak aktif. Silakan muat ulang halaman dan masuk kembali jika diperlukan.'],
        422 => ['Ada bagian yang perlu dicek', 'Data yang dikirim belum pas untuk diproses. Cek kembali isian Anda, lalu coba sekali lagi.'],
        503 => ['Zocco sedang istirahat sebentar', 'Kami sedang melakukan pemeliharaan atau mengatasi gangguan. Tunggu beberapa saat, lalu coba lagi ya.'],
        default => ['Ada kendala kecil', 'Permintaan Anda belum sempat kami proses. Silakan coba lagi, atau kembali ke beranda dulu.'],
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $status }} - {{ $title }} | Zocco</title>
    <link rel="icon" type="image/png" href="{{ asset('icon.png') }}">
    <style>
        :root {
            color-scheme: dark;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #020617;
            color: #f8fafc;
        }

        * { box-sizing: border-box; }

        body {
            display: grid;
            min-height: 100vh;
            margin: 0;
            padding: 1.5rem;
            place-items: center;
            background: radial-gradient(ellipse at top, rgba(202, 138, 4, .14), transparent 55%), #020617;
        }

        main {
            width: min(100%, 28rem);
            padding: clamp(2rem, 8vw, 3rem);
            text-align: center;
            background: rgba(15, 23, 42, .88);
            border: 1px solid rgba(255, 255, 255, .12);
            border-radius: 2rem;
            box-shadow: 0 24px 80px rgba(0, 0, 0, .35);
        }

        .mark {
            display: grid;
            width: 3.5rem;
            height: 3.5rem;
            margin: 0 auto 1rem;
            place-items: center;
            color: #fbbf24;
            font-size: 1.75rem;
            font-weight: 700;
            border: 1px solid rgba(251, 191, 36, .35);
            border-radius: 1.25rem;
            background: rgba(202, 138, 4, .12);
        }

        .status {
            margin: 0;
            color: #ca8a04;
            font-family: Georgia, serif;
            font-size: clamp(3rem, 15vw, 5rem);
            line-height: 1;
        }

        h1 { margin: 1rem 0 .75rem; font-family: Georgia, serif; font-size: 1.6rem; }
        p { color: #cbd5e1; font-size: .95rem; line-height: 1.7; }

        a {
            display: inline-block;
            margin-top: 1rem;
            padding: .8rem 1.2rem;
            color: #fff;
            font-size: .8rem;
            font-weight: 700;
            text-decoration: none;
            border-radius: .8rem;
            background: #a16207;
        }

        a:hover { background: #ca8a04; }
    </style>
    @include('layouts.UserTypography')
</head>
<body>
    <main>
        <div class="mark" aria-hidden="true">Z</div>
        <p class="status">{{ $status }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <a href="{{ url('/') }}">Kembali ke Beranda</a>
    </main>
</body>
</html>
