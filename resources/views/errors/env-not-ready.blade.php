<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gangguan Layanan - SIPEGE</title>
    @php
        $localAppCss = null;
        $manifestPath = public_path('build/manifest.json');
        if (is_file($manifestPath)) {
            $manifest = json_decode((string) @file_get_contents($manifestPath), true);
            $localAppCss = $manifest['resources/css/app.css']['file'] ?? ($manifest['resources/js/app.js']['css'][0] ?? null);
        }
    @endphp
    @if ($localAppCss)
        <link rel="stylesheet" href="{{ asset('build/' . $localAppCss) }}">
    @endif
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
            font-family: 'Roboto', ui-sans-serif, system-ui, sans-serif;
            line-height: 1.5;
        }
        .card {
            width: 100%;
            max-width: 500px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            padding: 32px 28px;
            text-align: center;
        }
        .brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }
        .brand img {
            height: 84px;
            width: 84px;
            object-fit: contain;
        }
        .brand-name {
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
        }
        .illustration {
            margin: 4px auto 18px;
            width: 140px;
            height: 110px;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
        }
        p {
            margin: 0 0 18px;
            font-size: 14px;
            color: #475569;
        }
        .services-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 22px;
        }
        .services-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            margin-bottom: 10px;
        }
        .services-list {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
        }
        .service-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 9999px;
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            font-size: 12.5px;
            font-weight: 600;
        }
        .service-dot {
            width: 7px;
            height: 7px;
            border-radius: 9999px;
            background: #ef4444;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 0 18px;
            border-radius: 10px;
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
    @php
        $affectedServices = !empty($services) && is_array($services) ? $services : ['Layanan Database'];
    @endphp
    <main class="card" role="main">
        <div class="brand">
            <img src="/images/logo/BGN_LOGO_MAIN.png" alt="Logo BGN">
            <div class="brand-name">SIPEGE</div>
        </div>

        <div class="illustration" aria-hidden="true">
            <svg viewBox="0 0 160 120" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect x="20" y="24" width="120" height="74" rx="14" fill="#EFF6FF" stroke="#BFDBFE" stroke-width="2"/>
                <rect x="34" y="38" width="92" height="18" rx="6" fill="#FFFFFF" stroke="#CBD5E1" stroke-width="1.5"/>
                <circle cx="44" cy="47" r="3.5" fill="#94A3B8"/>
                <rect x="54" y="45" width="44" height="4" rx="2" fill="#E2E8F0"/>
                <rect x="34" y="64" width="92" height="18" rx="6" fill="#FFFFFF" stroke="#CBD5E1" stroke-width="1.5"/>
                <circle cx="44" cy="73" r="3.5" fill="#EF4444"/>
                <rect x="54" y="71" width="36" height="4" rx="2" fill="#FECACA"/>
                <circle cx="122" cy="86" r="18" fill="#FEF2F2" stroke="#FECACA" stroke-width="2"/>
                <path d="M122 78V87" stroke="#DC2626" stroke-width="2.5" stroke-linecap="round"/>
                <circle cx="122" cy="93" r="1.6" fill="#DC2626"/>
            </svg>
        </div>

        <h1>Layanan Sedang Mengalami Gangguan</h1>
        <p>Mohon maaf, layanan berikut sedang tidak dapat diakses untuk sementara waktu. Silakan coba muat ulang beberapa saat lagi.</p>

        <div class="services-box">
            <div class="services-label">
                {{ count($affectedServices) > 1 ? 'Layanan yang Terdampak' : 'Layanan yang Terdampak' }}
            </div>
            <div class="services-list">
                @foreach($affectedServices as $serviceName)
                    <span class="service-pill">
                        <span class="service-dot" aria-hidden="true"></span>
                        <span>{{ $serviceName }}</span>
                    </span>
                @endforeach
            </div>
        </div>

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
