<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kode verifikasi Zocco Coffee</title>
</head>
<body style="margin:0;background:#f1f5f9;color:#0f172a;font-family:Arial,sans-serif;line-height:1.6">
    <div style="max-width:560px;margin:32px auto;padding:0 16px">
        <div style="padding:28px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;text-align:center">
            <p style="margin:0;color:#a16207;font-size:12px;font-weight:bold;letter-spacing:2px">ZOCCO COFFEE</p>
            <h1 style="font-size:22px">{{ $purpose === 'registration' ? 'Verifikasi akun Anda' : 'Reset password' }}</h1>
            <p>Gunakan kode berikut untuk melanjutkan. Kode berlaku selama 10 menit.</p>
            <p style="margin:24px 0;padding:16px;border-radius:12px;background:#fef3c7;font-size:32px;font-weight:bold;letter-spacing:8px">{{ $otp }}</p>
            <p style="color:#64748b;font-size:13px">Jangan bagikan kode ini kepada siapa pun. Jika Anda tidak meminta kode ini, abaikan email ini.</p>
        </div>
    </div>
</body>
</html>
