@php
    try {
        $brand = \App\Models\BrandingSetting::getValue('app_name') ?: config('app.name', 'WSCRM');
    } catch (\Throwable $e) {
        $brand = config('app.name', 'WSCRM');
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, follow">
    <title>Halaman tidak ditemukan (404) &middot; {{ $brand }}</title>
    <style>
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
            background: #f8fafc;
            color: #0f172a;
        }
        @media (prefers-color-scheme: dark) {
            body { background: #0b1120; color: #e2e8f0; }
            .card { background: #111827 !important; border-color: #1f2937 !important; }
            .muted { color: #94a3b8 !important; }
            .btn-outline { border-color: #334155 !important; color: #e2e8f0 !important; }
        }
        .wrap { width: 100%; max-width: 560px; text-align: center; }
        .brand { font-weight: 700; font-size: 18px; letter-spacing: -0.01em; text-decoration: none; color: inherit; }
        .card {
            margin-top: 24px;
            padding: 40px 28px;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #ffffff;
        }
        .code { font: 600 13px/1 ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: 0.18em; color: #15803d; }
        h1 { margin: 14px 0 0; font-size: clamp(26px, 5vw, 34px); line-height: 1.15; }
        p { margin: 14px auto 0; max-width: 420px; line-height: 1.6; color: #475569; }
        .muted { color: #475569; }
        .actions { margin-top: 26px; display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 18px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
        }
        .btn-primary { background: #15803d; color: #ffffff; }
        .btn-outline { border: 1px solid #cbd5e1; color: #0f172a; }
        .links { margin-top: 22px; display: flex; flex-wrap: wrap; justify-content: center; gap: 6px 16px; font-size: 13px; }
        .links a { color: #15803d; text-decoration: none; }
        .links a:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <main class="wrap">
        <a href="/" class="brand">{{ $brand }}</a>
        <div class="card">
            <div class="code">404</div>
            <h1>Halaman tidak ditemukan</h1>
            <p class="muted">Tautan yang Anda buka mungkin sudah dipindah atau salah ketik. Coba salah satu halaman berikut:</p>
            <div class="actions">
                <a href="/" class="btn btn-primary">Kembali ke beranda</a>
                <a href="/blog" class="btn btn-outline">Baca blog</a>
            </div>
            <div class="links">
                <a href="/hosting">Paket hosting</a>
                <a href="/domains">Harga domain</a>
                <a href="/demo-web">Demo website</a>
                <a href="/blog">Semua artikel</a>
            </div>
        </div>
    </main>
</body>
</html>
