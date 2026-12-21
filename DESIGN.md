# DESIGN.md — Sistem Pengelolaan SPPG (SIPEGE)

## Design Read
Reading this as: **Operational & Governance Web Application** for **Kepala SPPG, Staf Gizi, Staf Keuangan, Petugas Keamanan, dan Administrator Badan Gizi Nasional (BGN)**, in a **calm, authoritative public-service ledger style**, dial **ENERGY 1 / RHYTHM 2 / MOTION 1**.

## Dial Decisions
- **ENERGY 1 (Calm):** Aplikasi operasional harian pemerintahan dan layanan gizi menuntut keterbacaan angka, status, dan formulir tanpa gangguan visual.
- **RHYTHM 2 (Balanced):** Ringkasan eksekutif dan formulir input dibedakan komposisinya dari tabel kerja harian agar setiap layar langsung menonjolkan keputusan utamanya.
- **MOTION 1 (Hover & State Transitions Only):** Tidak ada animasi loop terus-menerus (`animate-pulse`/`animate-bounce`/`animate-ping`); gerakan hanya merespons aksi pengguna dan berhenti saat `prefers-reduced-motion: reduce`.

## Palette (R-29: 2 Core Colors + 1 Accent + Semantic States)
- **Core 1 (Canvas & Surface Neutral):** `#F8FAFC` (latar aplikasi) dan `#FFFFFF` (permukaan kartu/tabel/modal), batas halus `#E2E8F0`. Alasan: memisahkan area kerja dari kanvas secara bersih agar angka tabel dan formulir terbaca cepat.
- **Core 2 (Ink & Authority Neutral):** `#0F172A` (judul & angka utama), `#334155` (teks isi), `#475569` / `#526071` (teks sekunder dengan rasio >= 4.5:1 di atas putih dan `#F8FAFC`). Alasan: menggantikan teks abu-abu pudar (`#94A3B8`/`#CBD5E1`) yang gagal kontras WCAG AA.
- **Deliberate Accent (1 Accent):** `#2563EB` (`blue-600`, hover `#1D4ED8`, teks putih di atasnya 5.17:1). Alasan: menandai aksi primer, menu aktif, dan fokus keyboard (`:focus-visible`) di satu titik fokus yang konsisten.
- **Semantic Status (Hanya untuk Status Nyata):**
  - Sukses / Disetujui / Operasional: `#047857` (`emerald-700`, atau `emerald-800` di atas `emerald-50`/`emerald-100`).
  - Peringatan / Ditunda / Draft: `#92400E` (`amber-800`) di atas `amber-50`/`amber-100` (hindari teks putih di atas `amber-500` karena gagal AA).
  - Bahaya / Ditolak / Terlambat: `#BE123C` (`rose-700`) di atas `rose-50`/`rose-100`, tombol solid `rose-700` dengan teks putih.

## Typography (R-06)
- **UI Sans:** `Roboto` (lokal via `@fontsource/roboto`) dengan fallback `system-ui, -apple-system, sans-serif` — dipilih karena keterbacaan angka tabular dan label UI yang netral tanpa memuat stylesheet pihak ketiga yang memblokir render.
- **Print / Poster Canvas Only:** `@fontsource/poppins`, `@fontsource/fredoka`, `@fontsource/playfair-display`, dan `@fontsource/roboto-condensed` hanya dipertahankan untuk generator poster menu dan label cetak resmi yang membutuhkannya di `<canvas>`.
- **Mono:** `ui-monospace, SFMono-Regular, Menlo, monospace` khusus untuk nomor dokumen (`WO`, `PO`, `NIK`, `NIP`, `ID SPPG`, nominal tabel).

## Radius, Elevation, Glass & Borders (R-10, R-11, R-12, R-13, R-14)
- **Radius Hierarchy:** `rounded-md` (6px) untuk badge/status/tag, `rounded-lg` (8px) untuk input dan tombol kompak, `rounded-xl` (12px) untuk kontrol/kartu data, `rounded-2xl` (16px) hanya untuk kontainer halaman utama dan dialog modal. Hindari `rounded-full` pada tombol/badge kecuali indikator lingkaran avatar inisial.
- **Elevation:** Permukaan default datar (`shadow-none` atau `shadow-2xs` tipis) agar halaman tidak terasa mengambang; `shadow-lg` hanya dipakai untuk lapisan melayang (popover/dropdown dan modal dialog) sebagai penanda lapis di atas halaman.
- **Glassmorphism & Glow:** Tidak dipakai di navbar, kartu, maupun sidebar; latar modal memakai scrim solid semi-transparan (`bg-slate-950/60`) tanpa `backdrop-blur` berlapis dan tanpa glow dekoratif.
- **No Nested Boxes:** Hindari membungkus kartu berborder di dalam kartu berborder lain dengan kotak ikon berwarna; gunakan spasi dan tipografi untuk pengelompokan.

## Accessibility & Performance (R-03, R-25, R-32, R-39, R-40)
- Setiap kontrol interaktif (`button`, `a[href]`, `select`, `summary`, `label[for]`) wajib memiliki `cursor: pointer`, target sentuh >= 44px pada perangkat sentuh/mobile atau padding memadai, serta ring `:focus-visible` kontras >= 3:1.
- Seluruh modal wajib mendukung `role="dialog"`, `aria-modal="true"`, penutupan via `Escape`, dan pengembalian fokus ke pemicu.
- Seluruh `<img>` wajib mencantumkan `width` dan `height` eksplisit.
- Setiap data view wajib memiliki empty, loading, dan error state yang jujur; dilarang menyematkan angka/nama dummy atau tombol tanpa aksi nyata (`R-17`, `R-26`, `R-27`, `R-38`).
