<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $guide['code'] }} - {{ $guide['title'] }} | SIPEGE</title>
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
        :root {
            --primary: #4f46e5;
            --slate-900: #0f172a;
            --slate-700: #334155;
            --slate-600: #475569;
            --slate-500: #64748b;
            --slate-200: #e2e8f0;
            --slate-100: #f1f5f9;
            --slate-50: #f8fafc;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px 16px 48px;
            font-family: 'Roboto', ui-sans-serif, system-ui, sans-serif;
            background: var(--slate-100);
            color: var(--slate-900);
            line-height: 1.6;
        }
        .toolbar {
            max-width: 900px;
            margin: 0 auto 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 700;
            border: 1px solid var(--slate-200);
            background: #fff;
            color: var(--slate-700);
            cursor: pointer;
            text-decoration: none;
        }
        .btn-primary {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }
        .sheet {
            max-width: 900px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid var(--slate-200);
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 4px 24px rgba(15, 23, 42, 0.06);
        }
        .header {
            border-bottom: 2px solid var(--slate-200);
            padding-bottom: 18px;
            margin-bottom: 22px;
        }
        .badges {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 10px;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .03em;
            background: #ede9fe;
            color: #5b21b6;
            border: 1px solid #ddd6fe;
        }
        .badge-cat {
            background: var(--slate-50);
            color: var(--slate-700);
            border-color: var(--slate-200);
        }
        h1 {
            font-size: 22px;
            line-height: 1.3;
            margin: 0 0 8px;
            font-weight: 800;
        }
        .subtitle {
            margin: 0;
            font-size: 13.5px;
            color: var(--slate-600);
        }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
            margin-bottom: 22px;
        }
        .meta-box {
            padding: 12px 14px;
            border-radius: 12px;
            background: var(--slate-50);
            border: 1px solid var(--slate-200);
            font-size: 12.5px;
        }
        .meta-label {
            font-size: 10.5px;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--slate-500);
            font-weight: 800;
            margin-bottom: 4px;
        }
        h2 {
            font-size: 15px;
            margin: 22px 0 10px;
            font-weight: 800;
            color: var(--slate-900);
        }
        .step-card {
            border: 1px solid var(--slate-200);
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 10px;
            background: #fff;
            page-break-inside: avoid;
        }
        .step-title {
            font-weight: 800;
            font-size: 13.5px;
            margin-bottom: 4px;
            color: var(--slate-900);
        }
        .step-detail {
            font-size: 13px;
            color: var(--slate-700);
            margin: 0;
        }
        ul.bullets {
            margin: 0;
            padding-left: 18px;
            font-size: 13px;
            color: var(--slate-700);
        }
        ul.bullets li {
            margin-bottom: 6px;
        }
        .rules-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 12px;
            padding: 14px 16px;
        }
        .output-box {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            border-radius: 12px;
            padding: 14px 16px;
            font-size: 13px;
            color: #065f46;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { box-shadow: none; border: none; padding: 12px; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('petunjuk.sistem') }}" class="btn">&larr; Kembali ke Menu Petunjuk Sistem</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Cetak / Simpan sebagai PDF</button>
    </div>

    <article class="sheet">
        <header class="header">
            <div class="badges">
                <span class="badge">{{ $guide['code'] }} &bull; {{ $guide['type_label'] }}</span>
                <span class="badge badge-cat">{{ $guide['category'] }}</span>
                @if (!empty($guide['menu_path']))
                    <span class="badge badge-cat">{{ $guide['menu_path'] }}</span>
                @endif
            </div>
            <h1>{{ $guide['title'] }}</h1>
            <p class="subtitle">{{ $guide['overview'] }}</p>
        </header>

        <div class="meta-grid">
            <div class="meta-box">
                <div class="meta-label">Hak Akses Pengguna</div>
                <div><strong>{{ $guide['role_access'] }}</strong></div>
            </div>
            <div class="meta-box">
                <div class="meta-label">Prasyarat Sebelum Pengisian</div>
                <ul class="bullets">
                    @foreach ($guide['prerequisites'] as $pre)
                        <li>{{ $pre }}</li>
                    @endforeach
                </ul>
            </div>
        </div>

        <h2>Langkah-Langkah Penggunaan &amp; Pengisian</h2>
        @foreach ($guide['steps'] as $idx => $step)
            <div class="step-card">
                <div class="step-title">{{ $idx + 1 }}. {{ $step['title'] }}</div>
                <p class="step-detail">{{ $step['detail'] }}</p>
                @if (!empty($step['sub_steps']))
                    <ol type="a" style="margin:8px 0 4px; padding-left:20px; font-size:12.5px; color:#334155;">
                        @foreach ($step['sub_steps'] as $sub)
                            <li style="margin-bottom:4px;">{{ $sub }}</li>
                        @endforeach
                    </ol>
                @endif
                @if (!empty($step['fields']))
                    <div style="margin-top:8px; display:flex; flex-wrap:wrap; gap:6px;">
                        @foreach ($step['fields'] as $fld)
                            <span style="font-size:11px; font-weight:700; padding:2px 8px; border-radius:6px; background:#f1f5f9; border:1px solid #cbd5e1; color:#334155;">{{ $fld }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach

        <h2>Ketentuan Penting &amp; Validasi</h2>
        <div class="rules-box">
            <ul class="bullets">
                @foreach ($guide['rules'] as $rule)
                    <li>{{ $rule }}</li>
                @endforeach
            </ul>
        </div>

        <h2>Hasil / Output Fitur</h2>
        <div class="output-box">
            {{ $guide['outputs'] }}
        </div>
    </article>
</body>
</html>
