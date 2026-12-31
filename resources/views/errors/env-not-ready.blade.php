<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Konfigurasi Layanan Belum Siap' }} - SIPEGE</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background-color: #f8fafc;
            color: #0f172a;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            line-height: 1.5;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 28px;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
            margin-bottom: 14px;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
        }
        p {
            margin: 0 0 16px;
            font-size: 14px;
            color: #334155;
        }
        .hint {
            padding: 12px 14px;
            border-radius: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            font-size: 13px;
            color: #475569;
            margin-bottom: 20px;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 0 16px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
        }
        .btn-primary {
            background: #2563eb;
            color: #ffffff;
        }
        .btn-primary:hover {
            background: #1d4ed8;
        }
        .btn-secondary {
            background: #ffffff;
            color: #334155;
            border-color: #cbd5e1;
        }
        .btn-secondary:hover {
            background: #f1f5f9;
        }
    </style>
</head>
<body>
    <main class="card" role="main">
        <span class="badge">{{ $badge ?? 'Konfigurasi Lingkungan (.env)' }}</span>
        <h1>{{ $title ?? 'Layanan Belum Siap Digunakan' }}</h1>
        <p>{{ $message ?? 'Aplikasi belum dapat terhubung ke layanan yang dibutuhkan. Periksa kembali pengaturan pada berkas .env.' }}</p>
        @if(!empty($hint))
            <div class="hint">{{ $hint }}</div>
        @endif
        <div class="actions">
            <button type="button" class="btn btn-primary" onclick="window.location.reload()">
                Muat Ulang Halaman
            </button>
            <a href="/" class="btn btn-secondary">
                Ke Halaman Utama
            </a>
        </div>
    </main>
</body>
</html>
