# 1Langkah

**1Langkah** adalah platform pembelajaran berbasis web untuk mengelola dan mengikuti kursus, bootcamp, event, kuis, mentor, serta asesmen psikologi dalam satu aplikasi.

Dibangun dengan **Laravel 12**, aplikasi ini menyediakan pengalaman belajar bagi siswa, pengelolaan konten untuk admin dan mentor, serta dashboard operasional untuk tim keuangan dan marketing.

## Fitur Utama

- Katalog kursus, bootcamp online/offline, mentor, dan event
- Registrasi, login, logout, profil pengguna, dan login Google OAuth
- Materi kursus berbentuk bab dan video dengan pelacakan progres
- Pendaftaran bootcamp, jadwal sesi, absensi QR, dan sertifikat
- Kuis dan tes dengan riwayat percobaan serta hasil
- Sistem asesmen SIAP dan simulasi Super Finger
- Forum komunitas, voting diskusi, portofolio publik, dan pencapaian
- Sistem XP, level, reward, leaderboard, dan notifikasi
- Kode promo, pembayaran, verifikasi pembayaran, dan webhook Xendit
- Dashboard berbasis peran untuk superadmin, admin, keuangan, marketing, dan mentor
- Dukungan antarmuka bahasa Indonesia dan Inggris

## Peran Pengguna

| Peran | Cakupan utama |
|---|---|
| `student` | Kursus, bootcamp, kuis, asesmen, forum, portofolio, dan pencapaian |
| `mentor` | Kursus yang ditugaskan, siswa, sesi, event, kuis, dan jadwal |
| `marketing` | Promo, kampanye, dan laporan pemasaran |
| `keuangan` | Verifikasi pembayaran dan laporan keuangan |
| `admin` | Pengelolaan konten, pengguna, event, kuis, dan sistem |
| `superadmin` | Semua fitur administrasi, audit log, dan pengaturan sistem |

## Teknologi

- PHP 8.2+
- Laravel 12
- Blade components
- Tailwind CSS 4 dan Vite 7
- Laravel Socialite untuk Google OAuth
- Intervention Image
- SQLite untuk pengembangan lokal atau MySQL/MariaDB untuk produksi
- PHPUnit untuk pengujian aplikasi
- QR Code, GSAP, MediaPipe, dan OpenCV.js untuk fitur interaktif
- Xendit sebagai opsi gateway pembayaran

## Persyaratan

- PHP 8.2 atau lebih baru
- Composer 2
- Node.js 18 atau lebih baru
- npm
- Ekstensi PHP umum: `mbstring`, `xml`, `curl`, `zip`, `gd`, `bcmath`, dan driver database yang digunakan

Untuk SQLite, aktifkan ekstensi `pdo_sqlite`. Untuk MySQL/MariaDB, aktifkan `pdo_mysql`.

## Instalasi Lokal

### Menggunakan setup Composer

```bash
composer run setup
```

Script setup akan menginstal dependensi PHP, menyalin `.env.example` menjadi `.env`, membuat application key, menjalankan migrasi, menginstal dependensi npm, dan membangun aset.

### Instalasi manual

```bash
git clone https://github.com/NixFester/1langkah.git
cd 1langkah

composer install
npm install

cp .env.example .env
php artisan key:generate
php artisan migrate
npm run build
```

Untuk Windows Command Prompt atau PowerShell, gunakan `copy .env.example .env` jika perintah `cp` tidak tersedia.

## Konfigurasi Database

### SQLite

Pastikan file database tersedia:

```bash
touch database/database.sqlite
```

Windows PowerShell:

```powershell
New-Item database/database.sqlite -ItemType File -Force
```

Lalu gunakan konfigurasi berikut di `.env`:

```env
DB_CONNECTION=sqlite
DB_DATABASE=database/database.sqlite
```

### MySQL

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=1langkah
DB_USERNAME=root
DB_PASSWORD=
```

Kemudian jalankan:

```bash
php artisan migrate
```

Gunakan `php artisan migrate:fresh --seed` jika ingin membuat ulang database beserta data seed.

## Menjalankan Aplikasi

Mode pengembangan lengkap, termasuk server Laravel, queue, log, dan Vite:

```bash
composer run dev
```

Atau jalankan hanya server Laravel:

```bash
php artisan serve
```

Akses aplikasi melalui `http://localhost:8000`.

## Konfigurasi Lanjutan

Salin variabel berikut ke `.env` sesuai fitur yang digunakan.

### Google OAuth

```env
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
```

### Pexels

```env
PEXELS_API_KEY=
```

### Pembayaran

Mode mock berguna untuk pengembangan:

```env
PAYMENT_DRIVER=mock
MOCK_PAYMENT_AUTO_APPROVE=true
```

Untuk Xendit:

```env
PAYMENT_DRIVER=xendit
XENDIT_API_KEY=
XENDIT_CALLBACK_TOKEN=
XENDIT_ENVIRONMENT=development
```

Endpoint webhook pembayaran tersedia di `POST /webhook/xendit`.

## Testing

Jalankan seluruh test:

```bash
php artisan test
```

Jalankan test tertentu:

```bash
php artisan test --filter=NamaTest
```

Format ringkas:

```bash
php artisan test --compact
```

## Struktur Direktori

```text
app/
├── Http/Controllers/       Controller publik, API, dan peran
├── Http/Middleware/        Autentikasi, role, dan locale
├── Models/                 Model domain dan relasi Eloquent
├── Observers/              Proses otomatis event dan gamifikasi
├── Services/               Logika bisnis dan transformasi data
└── Mail/                   Template email aplikasi

database/
├── migrations/             Skema database
├── seeders/                Data awal
└── factories/              Data test

resources/
├── views/                  Template Blade dan komponen
├── css/                    Stylesheet sumber
└── js/                     JavaScript sumber dan simulasi

routes/
├── web.php                 Route halaman dan dashboard
└── api.php                 Route API

tests/
├── Feature/                Pengujian alur aplikasi
└── Unit/                   Pengujian unit
```

## Perintah Umum

```bash
# Bersihkan cache
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan cache:clear

# Bangun aset produksi
npm run build

# Optimasi cache produksi
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Format PHP
vendor/bin/pint
```

## Keamanan

Jangan commit file `.env`, credential Google OAuth, API key Xendit, atau rahasia pembayaran. Aktifkan HTTPS pada produksi dan gunakan secret yang kuat untuk `APP_KEY`.

## Lisensi

Project ini menggunakan [Laravel](https://laravel.com) dan komponen open-source pihak ketiga. Lisensi repository perlu ditambahkan secara eksplisit jika project akan didistribusikan publik.
