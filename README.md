<div align="center">
  <img src="public/images/logo/BGN_LOGO_MAIN.png" alt="Logo BGN" width="84" />
  <h1>SIPEGE</h1>
  <p><strong>Sistem Pengelolaan SPPG</strong></p>
  <p>
    Aplikasi web pengelolaan operasional Satuan Pelayanan Pemenuhan Gizi (SPPG) yang dikembangkan secara mandiri sebagai alat penunjang kerja di lingkungan Badan Gizi Nasional (BGN).
  </p>

  <p>
    <img src="https://img.shields.io/badge/PHP-%5E8.4-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.4+" />
    <img src="https://img.shields.io/badge/Laravel-%5E13.17-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 13" />
    <img src="https://img.shields.io/badge/Vue%203-Inertia.js%202-4FC08D?style=flat-square&logo=vuedotjs&logoColor=white" alt="Vue 3 + Inertia" />
    <img src="https://img.shields.io/badge/Database-PostgreSQL%20%2F%20Supabase-4169E1?style=flat-square&logo=postgresql&logoColor=white" alt="PostgreSQL" />
    <img src="https://img.shields.io/badge/Storage-Cloudflare%20R2-F38020?style=flat-square&logo=cloudflare&logoColor=white" alt="Cloudflare R2" />
  </p>
</div>

---

## Daftar Isi

- [Modul Utama](#modul-utama)
- [Prasyarat & Teknologi](#prasyarat--teknologi)
- [Instalasi Awal](#instalasi-awal)
- [Konfigurasi Layanan (.env)](#konfigurasi-layanan-env)
- [Multi-Environment (.env.local & .env.production)](#multi-environment-envlocal--envproduction)
- [Menjalankan di Port Berbeda & Beda Environment](#menjalankan-di-port-berbeda--beda-environment)
- [Data Referensi Terpusat](#data-referensi-terpusat)

---

## Modul Utama

| Modul | Cakupan Fitur |
| :--- | :--- |
| **Data Master** | Manajemen Kategori KPM, Daftar KPM, Spreadsheet BNBA (multi-sheet, copy/cut/paste, pindah sheet, validasi alergi & NIK), Supplier, Petugas, Kas & Bank, Periode, Proposal |
| **Gizi & Work Order** | Database Pangan, Analisa PM, Rancang Menu Otomatis & Manual, Daftar Menu, Kalender, Resep, dan Work Order |
| **Label Kemasan** | Generator & cetak label porsi serta penyesuaian varian alergi |
| **Keuangan** | Persetujuan Transaksi, Penyesuaian Kas, Perencanaan (RAB), Pencatatan Transaksi, dan Pembayaran Gaji |
| **Persuratan & Laporan** | Agenda Surat Masuk/Keluar berpenomoran otomatis, Disposisi, Laporan Harian Lintas Sektor & Mingguan, Aset Digital |
| **Platform Superadmin** | Dashboard peta sebaran SPPG & Kepala SPPG, Kelola SPPG, Pengguna, Paket Langganan, Hak Akses, Layanan Cloud, dan Cadangkan & Pulihkan |

---

## Prasyarat & Teknologi

- **PHP** `>= 8.4` *(ekstensi wajib: `pdo_pgsql`, `pgsql`, `zip`, `mbstring`, `gd`, `fileinfo`, `openssl`)*
- **Composer**
- **Node.js & npm** *(Vite `^8.0`, Vue `^3.4`, Tailwind CSS)*
- **PostgreSQL** *(Supabase)* & **Cloudflare R2** *(untuk penyimpanan berkas & arsip cadangan)*

---

## Instalasi Awal

```bash
# 1. Install dependensi backend & frontend
composer install
npm install

# 2. Siapkan file environment & generate APP_KEY
cp .env.example .env
php artisan key:generate

# 3. Migrasi struktur tabel database & buat symlink storage
php artisan migrate
php artisan storage:link

# 4. Build aset frontend
npm run build
```

---

## Konfigurasi Layanan (`.env`)

Seluruh kredensial layanan diatur melalui file `.env`:

| Layanan | Variabel Utama di `.env` | Keterangan |
| :--- | :--- | :--- |
| **Keamanan Aplikasi** | `APP_KEY` | Kunci enkripsi aplikasi (`php artisan key:generate`) |
| **Layanan Database** | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Koneksi PostgreSQL / Supabase |
| **Layanan Cloud Storage** | `R2_ACCOUNT_ID`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_REGION`, `R2_ENDPOINT`, `R2_PUBLIC_DOMAIN` | Penyimpanan objek Cloudflare R2 |
| **Layanan Email** | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Pengiriman email verifikasi & reset kata sandi |
| **Layanan FatSecret** | `FATSECRET_CLIENT_ID`, `FATSECRET_CLIENT_SECRET` | Pencarian data nilai gizi pangan |
| **Layanan AI** | `GEMINI_API_KEY`, `OPENAI_API_KEY` | Asisten analisis residu & menu |

---

## Multi-Environment (`.env.local` & `.env.production`)

Gunakan dua file environment terpisah agar konfigurasi development dan production tidak saling tertimpa (simpan `.env.backup` hanya sebagai cadangan):

<details>
<summary><strong>Mode Local (Development)</strong></summary>

```bash
cp .env.local .env
php artisan config:clear
php artisan serve
```

Jalankan Vite dev server di terminal terpisah untuk hot-reload:

```bash
npm run dev
```

</details>

<details>
<summary><strong>Mode Production</strong></summary>

```bash
cp .env.production .env
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan serve
```

</details>

<details>
<summary><strong>Mode Backup / Cadangan (`.env.backup`)</strong></summary>

Jika ingin memulihkan konfigurasi dari cadangan, salin ke `.env` atau `.env.local`:

```bash
cp .env.backup .env
php artisan config:clear
```

</details>

> **Penting:** Setiap kali berpindah dari mode **Production** kembali ke **Local**, jalankan `php artisan config:clear` agar cache konfigurasi lama tidak terbaca.

---

## Menjalankan di Port Berbeda & Beda Environment

Secara default, Laravel berjalan di port `8000` dan Vite dev server di port `5173`.

### 1. Ganti Environment & Port Server Laravel

```bash
# Salin env yang diinginkan (mis. .env.local atau .env.production)
cp .env.local .env
```

Sesuaikan `APP_URL` di `.env` agar cocok dengan port target:

```env
APP_URL=http://localhost:8080
```

Lalu bersihkan cache dan jalankan server di port `8080`:

```bash
php artisan config:clear
php artisan serve --host=127.0.0.1 --port=8080
```

### 2. Port Vite Dev Server Berbeda (Saat Mode Development)

```bash
npm run dev -- --port=5174
```

> Jika memakai hasil `npm run build`, cukup jalankan `php artisan serve --port=8080` tanpa Vite dev server.

### 3. Menjalankan Beberapa Environment & Port Sekaligus via `--env`

Anda dapat langsung menjalankan `.env.local` dan `.env.production` di port berbeda tanpa perlu menyalin ke `.env` utama (pastikan `php artisan config:clear` sudah dijalankan agar tidak ada cache):

```bash
php artisan --env=local serve --port=8001
php artisan --env=production serve --port=8002
```

> Untuk server production permanen (Nginx/Apache/Laragon), tetap salin `.env.production` menjadi `.env` lalu jalankan `npm run build` dan `php artisan config:cache`.

### 4. Laravel Octane *(Opsional untuk Server Production)*

```bash
php artisan octane:start --host=127.0.0.1 --port=8080
```

> **Perbedaan:** `php artisan serve` memuat ulang Laravel di setiap request (cocok untuk development di laptop), sedangkan `php artisan octane:start` memuat Laravel sekali di memori agar jauh lebih cepat untuk trafik production tinggi (umumnya di server Linux dengan FrankenPHP/Swoole/RoadRunner).

---

## Data Referensi Terpusat

Seluruh data referensi standar disimpan di `database/data/` sebagai sumber tunggal untuk backend maupun frontend:

| Berkas / Direktori | Fungsi |
| :--- | :--- |
| `database/data/alergi_options.json` | 92 opsi alergi standar & 115 sinonim untuk BNBA, Gizi, dan Label Kemasan |
| `database/data/agama_options.json` | 7 opsi agama standar & sinonim untuk Onboarding, Profil, dan BNBA |
| `database/data/wilayah/` | Data lengkap wilayah Indonesia (38 provinsi, 514 kab/kota, 7.285 kecamatan, 83.762 desa/kelurahan) sebagai fallback otomatis API wilayah |
| `database/data/database-pangan/` | Referensi data bahan pangan |
| `database/data/templates/` | Template dokumen & import/export (BNBA, SIPGN, Payroll, Excel) |

---

## Menjalankan dengan Docker

```bash
# Jalankan menggunakan .env.production di port 8080 (default)
docker compose up -d --build

# Atau pilih file env dan port lain:
ENV_FILE=.env.local APP_PORT=8001 docker compose up -d --build

# Hentikan container:
docker compose down
```
