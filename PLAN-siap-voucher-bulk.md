# SIAP — Harga Normal 150.000 + Voucher Kode + Batch Bulk Sekolah

Ringkasan hasil meeting klien (transkrip) + 18 pertanyaan klarifikasi yang sudah dijawab pengguna.

---

## 1. Yang Diminta Klien (Spesifikasi Final)

### A. Retail / Individual (publik, Xendit)

| Aturan | Detail |
|---|---|
| Harga yang tampil | **Selalu Rp150.000** (normal price). Rp35.000 **tidak boleh** muncul otomatis |
| Cara dapat Rp35.000 | Peserta mengetik **kode voucher** di halaman checkout → harga berubah jadi Rp35.000 → invoice Xendit dibuat Rp35.000 |
| Mekanisme kode | Promo **tipe baru: "harga final"** (bukan potongan), **satu kode per produk** |
| Kuota | Publik, kuota opsional (max_uses), bisa dipakai berulang; dikelola admin SIAP |
| Xendit | Tidak diubah — redirect, email berisi link, balik ke website. Sudah disetujui klien |

### B. Bulk / Sekolah (B2B, tanpa Xendit)

| Aturan | Detail |
|---|---|
| Alur | **Sepenuhnya di admin SIAP** — portal partner tidak dipakai untuk batch |
| Roster | Offline dari sekolah (WA/email) → **admin SIAP yang input** |
| Batch | 1 batch = 1 sekolah, **bisa gabungan beberapa asesmen** (Sekolah A: asesmen A+B; Sekolah B: hanya B) |
| Harga | **Harga khusus per batch** (nego, di-set admin SIAP). Tidak ada kode diskon bulk terpisah |
| Bayar | Manual (transfer). **Admin SIAP yang mengonfirmasi "sudah bayar"** |
| Generate kode | **Hanya setelah admin konfirmasi lunas** (status paid) |
| Isi file | **Satu CSV: kolom Nama + Kode** (tidak perlu zip — sudah diputuskan CSV) |
| Paket peserta | **Sertifikat digital + PDF hasil yang bisa diunduh** |
| Kode | Satu kode = satu peserta, **sekali pakai**, membuka Full Result |
| Cara peserta memakai | Peserta **self-register** di situs SIAP → kerjakan asesmen → masukkan kode di akunnya → hasil lengkap + sertifikat + PDF terbuka |

### C. Pembagian Peran

| Areas |usting |
|---|---|
| Kode voucher produk SIAP | **Admin SIAP** — tab baru "Kode Voucher" di dashboard admin SIAP (terpisah dari kode marketing untuk toko kursus) |
| Batch bulk & generate kode | **Admin SIAP** |
| Kode diskon toko kursus | Marketing (tidak berubah) |

---

## 2. Temuan Kode Saat Ini (yang harus diubah)

| Temuan | Lokasi | Impact |
|---|---|---|
| Checkout memakai `promo_price` = `unlock_price` (35.000) sebagai harga & basis diskon | `app/Http/Controllers/Student/SiapController.php:1064, 740, 806` | Harga tampil 35.000 + diskon dihitung dari 35.000 |
| Blade menampilkan `promoPrice` (35.000) sebagai harga utama, 150.000 dicoret | `resources/views/pages/siap/checkout.blade.php:179-198, 225` | Langsung bentrok dengan permintaan klien |
| `discount_amount` disimpan sebagai `normal_price - final_amount` (bukan nilai promo sebenarnya) | `SiapController.php:823` | Laporan diskon meleset |
| `PromoCode` hanya punya tipe `percentage` & `fixed_amount` | `app/Models/PromoCode.php:56-57, 146-149` | Butuh tipe `final_price` |
| Promo list/CRUD SIAP sudah ada tapi tercampur dengan marketing | `Admin/SiapAdminController::storePromo`, `Marketing/DashboardController` | Perlu scope/channel |
| Admin SIAP sudah punya verifikasi manual + fulfillment | `Admin/SiapAdminController::verifyOrder` → `SiapAssessmentService::fulfillPaidOrder` | **Bisa dipakai ulang** untuk bulk |
| Tidak ada zip di seluruh codebase | (grep `ZipArchive`) | Tidak perlu — CSV saja |
| Tidak ada PDF hasil untuk peserta (yang ada `exports/siap-results-pdf` = admin) | `resources/views/exports/` | Perlu route/view baru |
| Struktur order retail sudah cocok untuk bulk | `SiapOrder` (product_type, normal_price, discount_amount, final_price, status, payment_method) | Dipakai ulang |

**Di luar scope:** alur quiz toko (`QuizController`, `unlock_price` 30.000) — klien bicara soal SIAP. Jangan diubah kecuali diminta.

---

## 3. Rencana Implementasi

### Fase 1 — Migration & Model

1. Migration `add_siap_voucher_and_bulk_tables`:
   - `promo_codes`: tambah `channel` (string default `'store'`; SIAP = `'siap'`), `product_type` (string nullable; `assessment_full` / `super_finger` / `bundle_siap`).
   - Tabel baru `siap_bulk_batches`:
     `id, school_name, contact_name, contact_phone, price_per_seat_idr, total_amount, quantity, status (pending_payment|paid|delivered), notes, created_by, paid_at, paid_by, codes_generated_at, csv_downloaded_at, timestamps`
   - Tabel baru `siap_bulk_batch_items`:
     `id, siap_bulk_batch_id, participant_name, siap_assessment_id, code (unique, nullable), status (pending|issued|used), used_at, used_by_user_id, siap_order_id, timestamps`
2. `app/Models/PromoCode.php`:
   - `TYPE_FINAL_PRICE = 'final_price'`
   - `calculateFinalPrice(float $price): float` → `min((float) $this->value, $price)` (tidak boleh lebih mahal dari harga normal)
   - scope `scopeSiap()` → `where('channel', 'siap')`
   - helper `appliesToProduct(string $productType): bool`
3. Model baru `SiapBulkBatch` (relasi items, total, scope status) & `SiapBulkBatchItem` (relasi batch, `markUsed()`, `isUsable()`).

### Fase 2 — Retail: harga 150.000 + kode harga final

4. `app/Http/Controllers/Student/SiapController.php`:
   - `resolveCheckoutProduct()` → kembalikan `normal_price` sebagai satu-satunya harga; `promo_price` dihapus dari payload (atau diabaikan).
   - `applyPromo()` → base = `normal_price`; kalau kode bertipe `final_price` → `final_price = calculateFinalPrice()`; cek `channel='siap'` + `product_type` cocok + `isValid()` + `min_purchase` terhadap `normal_price`.
   - `processCheckout()` → `$basePrice = normal_price`; final = harga final dari kode (atau `normal_price` tanpa kode); `discount_amount` = `normal_price - final`; `payment_method` Xendit; invoice dibuat dengan `final`.
5. `resources/views/pages/siap/checkout.blade.php`:
   - Harga utama = `normalPrice` (150.000). Blok 35.000/siligasi dihapus.
   - Field kode voucher tetap ada dengan copy "Punya kode voucher?".
   - Harga berubah ke Rp35.000 **hanya setelah** kode valid (state Alpine `appliedCode`).
   - `basePrice` JS = `normalPrice`.
6. `resources/views/pages/siap/results.blade.php` → CTA buka hasil menampilkan Rp150.000 + hint kode voucher (bukan `unlock_price`).
   - `unlock_price` tetap dipakai sebagai **pre-fill default** saat admin membuat kode, bukan sebagai harga checkout.
7. `Admin/SiapAdminController` → tab **"Kode Voucher"**:
   - list kode `channel='siap'` + form buat (kode, nama, produk, **harga final**, kuota `max_uses`, `starts_at`, `expires_at`, aktif/nonaktif).
   - Validasi: `type` = `final_price`, `channel` = `siap`, `product_type` wajib.
   - Route: `admin.siap.vouchers.index|store|toggle|destroy`.

### Fase 3 — Bulk batch (admin SIAP)

8. Controller baru `app/Http/Controllers/Admin/SiapBulkBatchController.php`:
   - `index()` — daftar batch (filter status), statistik.
   - `store()` — buat batch: nama sekolah, kontak, harga per kursi, roster (paste: `Nama | asesmen_id` per baris), catatan.
   - `update()` — ubah harga/roster (hanya selama `pending_payment`).
   - `confirmPaid()` — set `paid`, generate **1 kode unik per item**, buat **1 `SiapOrder` per item** (`product_type = assessment_full`, `payment_method = 'manual_bulk'`, `status = PAID`, `final_price = price_per_seat_idr`, `discount_amount = normal_price - final_price`), catat `paid_by`/`paid_at`, tulis `AuditLog`.
   - `downloadCsv()` — stream CSV `Nama,Kode` (hanya jika `paid`/`delivered`; catat `csv_downloaded_at` + AuditLog).
   - `destroy()` — hapus batch (hanya `pending_payment`).
9. View `resources/views/siap-v2/admin/bulk-batches.blade.php` + `bulk-batch-form.blade.php`.
10. Route `admin.siap.bulk.*` (middleware `['auth','admin']` yang sudah ada untuk area admin SIAP).

### Fase 4 — Penukaran kode oleh peserta

11. Route baru (public SIAP, middleware `siap.participant` atau guest token):
    `POST /siap/pakai-kode` → `SiapController::redeemBulkCode()`
12. Logika `redeemBulkCode()`:
    - Validasi kode ada di `siap_bulk_batch_items`, `status = issued`, belum dipakai.
    - Cocokkan `participant_name` dengan nama peserta yang login (normalisasi: lowercase, collapse space, strip gelar). Mismatch → error "kode ini terdaftar atas nama lain".
    - Cocokkan asesmen: item harus asesmen yang sama dengan attempt peserta (atau izinkan asesmen apa pun dalam batch sama — tentukan, default: item.asesmen harus sesuai dengan attempt).
    - Buat/"`
    - `SiapOrder` (reuse `fulfillPaidOrder()` dari `SiapAssessmentService`) → unlock results + **sertifikat** + enable **PDF**.
    - Tandai item `used` (sekali pakai) + `used_by_user_id`, `used_at`.
13. UI: input kode di `pages/siap/results.blade.php` (untuk peserta retail/bulk) dan di portal peserta (`siap-v2/participant/portal.blade.php`).
14. PDF hasil peserta: route `GET /siap/hasil/{attempt}/pdf` → view baru `resources/views/exports/siap-attempt-pdf.blade.php` (re-use komponen dari `exports/siap-results-pdf.blade.php`), plus tombol download di halaman hasil.

### Fase 5 — Test, Verifikasi & Format

Test utama per area (PHPUnit feature test, file di `tests/Feature/`):

| Test | Ekspektasi |
|---|---|
| `SiapRetailPricingTest` | Checkout menampilkan 150.000; **tanpa** kode → tagihan 150.000; **dengan** kode final_price valid → tagihan 35.000; kode salah produk/expired/kuota habis → ditolak, tetap 150.000 |
| `SiapVoucherAdminTest` | Admin SIAP bisa buat/toggle/hapus kode SIAP; kode `channel=store` tidak muncul di tab SIAP; marketing tidak bisa akses tab SIAP |
| `SiapBulkBatchTest` | Buat batch multi-asesmen; sebelum `confirmPaid()` tidak ada kode & CSV ditolak; setelah `confirmPaid()` → N kode unik + N order PAID; CSV berisi `Nama,Kode` |
| `SiapBulkRedeemTest` | Peserta masukkan kode → hasil terbuka + sertifikat + PDF tersedia; kode **kedua kali** ditolak; nama tidak cocok ditolak |

Semua test: `php artisan test --compact tests/Feature/<file>.php`

Verifikasi menyeluruh:

1. `php artisan test --compact` — seluruh suite harus hijau (tidak hanya test baru).
2. `vendor/bin/pint --dirty --format agent` — format kode.
3. Review manual (grep): tidak ada harga 35.000 yang tampil default di jalur checkout; tidak ada lagi `promo_price` sebagai basis diskon; `unlock_price` tidak lagi dipakai sebagai harga bayar.
4. Baca ulang semua file guide (Fase 6) dan pastikan setiap nama menu/route yang disebut benar-benar ada.

### Fase 6 — Guide (dokumentasi)

Dokumentasi ditulis **setelah** fase terkait selesai, mengikuti konvensi `docs/siap-plan/` (folder bernomor + README index):

| File | Audiens | Isi |
|---|---|---|
| `docs/siap-voucher-bulk/README.md` | semua | index daftar panduan + status implementasi per fase |
| `docs/siap-voucher-bulk/00-ringkasan-aturan.md` | klien | 1 halaman: harga Rp150.000, kode voucher → Rp35.000, alur batch sekolah, siapa melakukan apa |
| `docs/siap-voucher-bulk/01-panduan-peserta-retail.md` | peserta retail | cara pakai kode voucher di checkout, apa yang terjadi setelah bayar, email & unduh sertifikat |
| `docs/siap-voucher-bulk/02-panduan-admin-voucher.md` | admin SIAP | cara buat kode voucher harga final per produk, kuota, masa berlaku, monitoring pemakaian |
| `docs/siap-voucher-bulk/03-panduan-admin-bulk-batch.md` | admin SIAP | cara buat batch sekolah (roster, harga per kursi), konfirmasi pembayaran, generate kode, unduh CSV, serahkan ke sekolah |
| `docs/siap-voucher-bulk/04-panduan-peserta-sekolah.md` | peserta sekolah | daftar akun, kerjakan asesmen, masukkan kode dari CSV, unduh PDF hasil, sertifikat |
| `docs/siap-voucher-bulk/05-troubleshooting.md` | admin + tim | FAQ: kode tidak valid, kuota habis, kode sudah dipakai, harga tidak berubah, batch belum bisa diunduh, nama peserta tidak cocok |

Aturan penulisan guide:
- Setiap langkah bernomor, menyebut nama menu/tombol persis seperti di UI (bukan nama route).
- Setiap panduan memuat: untuk siapa, prasyarat, langkah, hasil akhir, kesalahan umum, tautan ke panduan lain.
- Referensi rute ditulis sebagai `route(...)` / nama route agar mudah dicek.
- Screenshot boleh diisi placeholder `[TODO: screenshot]` bila belum ada — wajib diganti sebelum fase selesai.
- Guide wajib dibaca ulang oleh agent verifikasi (Fase 5) agar nama menu & route-nya benar-benar ada.

---

## 4. Workflow Eksekusi Plan (Checklist-Based & Resumable)

### 4.1 Prinsip

Satu file checklist jadi **sumber kebenaran progres**: `PLAN-siap-voucher-bulk.checklist.md`.
Progres tidak pernah hidup di dalam chat saja — jadi kalau agent sekarang mati/mentok, agent baru bisa melanjutkan dari file yang sama.

### 4.2 Format checklist

Per fase, satu tabel dengan kolom:

| Kolom | Isi |
|---|---|
| ID | `F2.3` (Fase 2 task 3) |
| Task | kalimat imperatif, satu task = satu perubahan yang bisa diverifikasi |
| Status | `TODO` → `IN-PROGRESS` → `DONE` / `BLOCKED` / `SKIPPED` |
| Bukti | output test (versi + ringkasan) atau path file yang dibuat |
| Catatan | blocker, keputusan yang diambil, hal yang menyimpang dari plan |

### 4.3 Aturan agent yang menjalankan plan

1. **Baca dulu** `PLAN-siap-voucher-bulk.md` + `PLAN-siap-voucher-bulk.checklist.md` sebelum coding apa pun.
2. **Jangan percaya checklist** — verifikasi state repo (`git status`, `git log`, grep) sebelum lanjut. Checklist bisa tertinggal dari perubahan yang belum ter-commit.
3. Kerjakan **satu task per satu baris**. Setelah tiap task:
   - jalankan test terkait: `php artisan test --compact <file>`
   - tempel ringkasan output ke kolom Bukti
   - ubah Status ke `DONE` **hanya kalau test hijau**; kalau gagal/terblokir → `BLOCKED` + tulis blocker + langkah alternatif yang dicoba
4. Kalau daftar task perlu berubah (temuan baru), tambah baris baru (jangan diam-diam mengubah ruang lingkup).
5. Setelah tiap fase: `php artisan test --compact` (suite penuh) + `vendor/bin/pint --dirty --format agent`, lalu update baris "Status Fase" di header fase.
6. Commit per fase **hanya kalau pengguna memintanya** (default: jangan commit sendiri).
7. Jangan menandai DONE kalau implementasinya hanya "sebagian" — tulis `BLOCKED` + sisa pekerjaan.

### 4.4 Handoff ke agent baru (resume)

Kalau agent sekarang bermasalah, sesi bisa dilanjutkan oleh agent baru dengan langkah:

1. Baca `PLAN-siap-voucher-bulk.md` dan `PLAN-siap-voucher-bulk.checklist.md`.
2. Cek `git status` / `git diff` — cari perubahan yang **belum** tercatat di checklist (bukti checklist bisa lebih lama dari repo).
3. Cari task pertama yang Status-nya bukan `DONE` → kerjakan task itu.
4. Kalau menemukan task berstatus `DONE` tapi implementasinya **tidak ada** di repo → kembalikan ke `TODO` lalu kerjakan ulang (checklist bohong lebih berbahaya daripada checklist kosong).
5. Kalau ada `BLOCKED` → baca catatan blocker, coba pendekatan alternatif; kalau tetap gagal, perbarui catatan blocker dengan informasi yang lebih konkret lalu berhenti (jangan menebak).

Prompt handoff siap pakai:

```
Baca PLAN-siap-voucher-bulk.md dan PLAN-siap-voucher-bulk.checklist.md.
Verifikasi dulu state repo (git status/git diff) sebelum percaya status di checklist.
Lanjutkan task pertama yang statusnya bukan DONE, satu baris checklist per satu task,
update kolom Bukti dengan output test tiap selesai, dan jangan menandai DONE kalau test gagal.
```

### 4.5 Orkestrasi otomatis (opsional)

Workflow tersimpan di `.claude/workflows/siap-voucher-bulk.md` — menjalankan Fase 1→6 berurutan dengan **agent baru per fase** (konteks bersih tiap fase), lalu agent verifikasi yang memeriksa ulang klaim checklist terhadap repo (apakah filenya benar-benar ada, apakah test-nya benar-benar hijau). Progres tetap disimpan di `PLAN-siap-voucher-bulk.checklist.md`, jadi workflow boleh di-putus di tengah dan dilanjutkan dari checklist — tidak bergantung pada `resumeFromRunId`.

Perintah:
- Manual per fase: `/loop`-free — cukup minta "lanjutkan plan SIAP voucher bulk" (agent baca checklist).
- Otomatis: jalankan workflow `siap-voucher-bulk` (Script: `.claude/workflows/siap-voucher-bulk.md`), boleh dengan `{ "args": { "phase": "F3" } }` untuk mulai dari fase tertentu.

---

## 5. Risiko & Keputusan Minor yang Masih perlu Dipastikan

1. **Kode atau nama peserta yang tidak sama persis** — toleransi pencocokan nama (huruf besar/kecil, gelar, spasi ganda). Default: menolak jika berbeda nama belakang.
2. **Asesmen boleh campur dalam satu kode?**默认: kode hanya berlaku untuk asesmen yang tercantum di baris CSV.
3. **Kode bulk = 1x pakai, tapi peserta belum daftar** — peserta harus daftar dulu sebelum memakai kode (sesuai jawaban: self-register).
4. **Harga batch**: berapa pun yang di-set admin (default 150.000/kursi). Confirm ke klien: apakah ada minimum participant per batch.
5. **Nilai `unlock_price` (35.000)** tetap disimpan di DB; setelah perubahan tidak lagi jadi harga default. Perlu konfirmasi apakah admin masih perlu mengisinya di form asesmen (admin/siap/index.blade.php:252).
6. **Kode final price untuk produk lain** (Super Finger 350.000→99.000, Paket Lengkap 500.000): kode dibuat per produk, jadi tinggal dibuatkan saat dibutuhkan — tidak perlu logika tambahan.
7. **Audit log** untuk setiap generate kode & unduh CSV (model `AuditLog` sudah ada).
8. **Tagihan/invoice** untuk batch: tidak ada dokumen resmi, cukup nominal di layar admin (belum ada requirement invoice).

---

## 6. Estimasi Urutan Kerja

1. Fase 1 — Migration + model + factory
2. Fase 2 — Retail (harga 150.000 + kode harga final) — bagian paling jelas & mandiri, bisa dikerjakan duluan
3. Fase 3 — Bulk batch admin SIAP
4. Fase 4 — Penukaran kode peserta + PDF hasil
5. Fase 5 — Test suite penuh + pint + review grep
6. Fase 6 — Guide di `docs/siap-voucher-bulk/`

Eksekusi selalu **berbasis checklist** (`PLAN-siap-voucher-bulk.checklist.md`) — lihat Section 4. Kalau agent di tengah jalan bermasalah, agent baru melanjutkan dari checklist tanpa mengulang pekerjaan yang sudah DONE.

Tanpa `npm run build`/deploy di tengah jalan; cukup `php artisan test --compact` per fase.
