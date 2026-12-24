<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;background:#f1f5f9;color:#0f172a;font-family:Arial,sans-serif;line-height:1.6">
    <div style="max-width:620px;margin:32px auto;padding:0 16px">
        <div style="overflow:hidden;border:1px solid #e2e8f0;border-radius:16px;background:#fff">
            <header style="padding:24px;background:#0f172a;color:#fff">
                <p style="margin:0;color:#fbbf24;font-size:12px;font-weight:bold;letter-spacing:2px">ZOCCO COFFEE · OPERASIONAL</p>
                <h1 style="margin:8px 0 0;font-size:22px">{{ $heading }}</h1>
            </header>
            <main style="padding:24px">
                <p>{{ $summary }}</p>
                @if ($details !== [])
                    <div style="margin:20px 0;padding:16px;border-radius:12px;background:#f8fafc">
                        @foreach ($details as $label => $value)
                            <p style="margin:0 0 8px"><strong>{{ $label }}:</strong> {{ $value }}</p>
                        @endforeach
                    </div>
                @endif
                <p style="margin-top:24px">
                    <a href="{{ $actionUrl }}" style="display:inline-block;padding:12px 18px;border-radius:8px;background:#ca8a04;color:#fff;text-decoration:none;font-weight:bold">
                        {{ $actionLabel }}
                    </a>
                </p>
            </main>
            <footer style="padding:16px 24px;background:#f8fafc;color:#64748b;font-size:12px">
                Email otomatis Zocco Coffee. Notifikasi dikirim ke alamat akun yang terkait dengan alur ini.
            </footer>
        </div>
    </div>
</body>
</html>
