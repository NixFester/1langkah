# Checklist — SIAP Voucher + Bulk Batch Sekolah

> **File ini adalah sumber kebenaran progres.** Sumber: `PLAN-siap-voucher-bulk.md`.
> Agent baru WAJIB membaca plan + checklist ini sebelum coding, dan memverifikasi state repo (`git status`, `git diff`) sebelum mempercayai status di bawah.

## Aturan pemakaian checklist

- Satu baris = satu task yang bisa diverifikasi. Kerjakan **satu task per satu baris**.
- Setelah tiap task: jalankan test terkait, isi kolom **Bukti** dengan ringkasan output test, ubah **Status** jadi `DONE`.
- Status `DONE` hanya kalau test hijau. Gagal/terhalang → `BLOCKED` + isi **Catatan** dengan blocker & alternatif yang dicoba.
- Verifikasi ulang dengan `git status`/`git diff`: kalau baris `DONE` tapi implementasinya tidak ada di repo → kembalikan ke `TODO` dan kerjakan ulang.
- Setelah tiap fase: `php artisan test --compact` (suite penuh) + `vendor/bin/pint --dirty --format agent`, lalu update baris **Status Fase**.
- Jangan commit kecuali pengguna memintanya.

**Status Fase** = `TODO` | `IN-PROGRESS` | `DONE` | `BLOCKED`

---

## Fase 1 — Migration & Model

**Status Fase:** DONE

| ID | Task | Status | Bukti | Catatan |
|---|---|---|---|---|
| F1.1 | Migration: `promo_codes` tambah `channel` (default `store`) + `product_type` (nullable) | DONE | `php artisan migrate` (DB bersih `tmp_mig_check.sqlite`) → migration `2026_12_20_050930_add_channel_and_product_type_to_promo_codes_table` DONE; `php artisan test --compact tests/Feature/SiapVoucherSchemaTest.php` → **3 passed (6 assertions)** | `channel` + `product_type` + index digabung. `PromoCode::$fillable` ditambah `channel`/`product_type` (diperlukan agar test bisa menyimpan nilai). DB dev `database/database.sqlite` lokal **malformed** (error 11) — tidak dipakai, verifikasi pakai DB bersih. |
| F1.2 | Migration: tabel `siap_bulk_batches` (school, price_per_seat, total, status, paid_at/by, codes_generated_at, csv_downloaded_at) | DONE | `php artisan test --compact tests/Feature/SiapBulkSchemaTest.php` → **1 passed (14 assertions)**; migration `2026_12_20_051102_create_siap_bulk_batches_table` | Kolom mengikuti plan + `quantity`, `notes`, `contact_name/phone`, `created_by`. |
| F1.3 | Migration: tabel `siap_bulk_batch_items` (batch, participant_name, assessment, code unique, status, used_at/by, order) | DONE | `php artisan test --compact tests/Feature/SiapBulkSchemaTest.php` → **3 passed (25 assertions)**; migration `2026_12_20_051103_create_siap_bulk_batch_items_table` | `code` nullable + unique index; ada `sort_order` untuk urutan roster. |
| F1.4 | `PromoCode`: `TYPE_FINAL_PRICE`, `calculateFinalPrice()`, `scopeSiap()`, `appliesToProduct()` | DONE | `php artisan test --compact tests/Feature/SiapPromoCodeTest.php` → **8 passed (14 assertions)** | Ditambah konstanta `CHANNEL_STORE`/`CHANNEL_SIAP`, `PRODUCT_*`, scope `scopeStore()`, dan `channel`/`product_type` di `$fillable`. `calculateFinalPrice()` = `min(value, harga)` dan hanya berlaku untuk tipe `final_price`. `appliesToProduct()` menolak channel non-SIAP; `product_type` kosong = berlaku untuk semua produk SIAP. |
| F1.5 | Model `SiapBulkBatch` + relasi items, accessor total | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchModelTest.php` → **7 passed (21 assertions)** | Relasi `items()` (order by sort_order), `creator()`, `paidBy()`. Accessor `total` = `total_amount`, plus `recalculateTotals()`, `isPaid()`, `isEditable()`, scope `status/pendingPayment/paid`. Default atribut ditambahkan di model agar konsisten dengan default kolom DB. |
| F1.6 | Model `SiapBulkBatchItem` + `markUsed()`, `isUsable()` | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchModelTest.php` → **7 passed (21 assertions)** (test mencakup `markUsed()` + `isUsable()`) | Relasi `batch()`, `assessment()`, `usedBy()`, `order()`. `isUsable()` = status `issued` + kode ada + belum dipakai. |
| F1.7 | Factory untuk model baru + test model dasar | DONE | `php artisan test --compact tests/Feature/SiapBulkFactoryTest.php` → **6 passed (20 assertions)** | Factory: `SiapBulkBatchFactory` (state `paid()`, `delivered()`), `SiapBulkBatchItemFactory` (state `issued($code)`, `used()`), plus `PromoCodeFactory` (state `siapFinalPrice()`, `inactive()`) untuk reuse Fase 2. |

**Done bila:** `php artisan migrate` sukses di DB bersih, test model baru hijau.

---

## Fase 2 — Retail: harga Rp150.000 + kode voucher harga final

**Status Fase:** DONE

| ID | Task | Status | Bukti | Catatan |
|---|---|---|---|---|
| F2.1 | `resolveCheckoutProduct()`: `normal_price` jadi satu-satunya harga, hapus `promo_price` sebagai harga bayar | DONE | `php artisan test --compact tests/Feature/SiapRetailPricingTest.php` → **2 passed (7 assertions)**; `tests/Feature/SiapAssessmentTest.php` → **14 passed (265 assertions)** | Key `promo_price` dihapus dari return `resolveCheckoutProduct()` (semua 3 produk). `applyPromo()`/`processCheckout()` kini memakai `normal_price` sebagai base. Blade: blok "Diskon spesial" dihapus, total & `basePrice` JS = `$normalPrice`. **Test lama disesuaikan**: Super Finger 99.000 → 350.000 (harga normal), promo 50% 17.500 → 75.000 (base 150.000). |
| F2.2 | `applyPromo()`: base = `normal_price`; dukung tipe `final_price`; cek `channel=siap`, `product_type` cocok, `isValid()`, `min_purchase` vs `normal_price` | DONE | `php artisan test --compact tests/Feature/SiapRetailPricingTest.php` → **8 passed (19 assertions)**; `tests/Feature/SiapAssessmentTest.php` → **14 passed (265 assertions)** | Tipe `final_price` → `finalPrice = calculateFinalPrice(base)`, diskon = base − final. Kode non-SIAP / produk beda / expired / kuota habis / min_purchase > harga normal → 422. Seeder `EDUCREATIVEFEST2026` kini `channel=siap`, `product_type=assessment_full`. `PromoCode::getTypeLabelAttribute` ditambah case `final_price`. `activePromos` di checkout di-scope ke channel SIAP. |
| F2.3 | `processCheckout()`: `basePrice = normal_price`; final = harga final kode (atau `normal_price`); `discount_amount` = nilai promo sebenarnya; invoice Xendit ikut harga final | DONE | `php artisan test --compact tests/Feature/SiapRetailPricingTest.php` → **11 passed**; `tests/Feature/SiapAssessmentTest.php` → **14 passed**; gabungan → **25 passed (294 assertions)** | Kode valid → `final_price` 35.000, `discount_amount` 115.000, `normal_price` 150.000, amount transaksi 35.000. Kode tak valid / channel store / produk beda / min_purchase tak terpenuhi → **ditolak** (redirect ke checkout + flash error, tidak ada order dibuat). `discount_amount` = nilai promo sebenarnya (bukan `normal − final` buta). |
| F2.4 | Blade checkout: harga utama Rp150.000; blok 35.000/siligasi dihapus; harga berubah hanya setelah kode valid; `basePrice` JS = `normalPrice` | DONE | `php artisan test --compact tests/Feature/SiapRetailPricingTest.php` → **12 passed (34 assertions)** | Copy kartu kode → "Kode Voucher" + "Punya kode voucher? Masukkan di bawah. Harga hanya berubah menjadi harga final setelah kode dinyatakan valid." Baris "Harga normal" → "Harga" + blok "Diskon spesial" dihapus (sudah di F2.1). Label diskon → "Kode Voucher". `basePrice` JS = `normalPrice`; `formattedFinal` hanya berubah setelah AJAX `valid: true`. |
| F2.5 | Halaman hasil (`pages/siap/results.blade.php`): CTA menampilkan Rp150.000 + hint kode voucher | DONE | `php artisan test --compact tests/Feature/SiapRetailPricingTest.php` → **13 passed (38 assertions)** | Modal upgrade: harga utama `Rp150.000` (hapus harga coret 35.000), tombol "Buka Hasil Lengkap – Rp150.000", hint "Punya kode voucher? Masukkan kode voucher saat checkout untuk mendapatkan harga akhir yang lebih rendah." Variabel `$unlockPrice` dihapus. |
| F2.6 | Admin SIAP: tab **Kode Voucher** (list + create/toggle/destroy) scoped `channel=siap`, `type=final_price`, wajib `product_type` | DONE | `php artisan test --compact tests/Feature/SiapVoucherAdminTest.php` → **7 passed (33 assertions)** | View baru `resources/views/admin/siap/vouchers.blade.php` (form: kode, nama, produk, harga final, kuota, masa berlaku, catatan + tabel list/aksi). Controller `SiapAdminController::vouchers/storeVoucher/toggleVoucher/destroyVoucher`; `product_type` wajib; kode non-SIAP/non-final-price ditolak 404 saat toggle/destroy. Tab legacy "Kode Diskon" kini hanya menampilkan kode `channel=siap` (bukan `final_price`). |
| F2.7 | Route `admin.siap.vouchers.*` + view tab baru | DONE | `php artisan route:list --name=admin.siap.vouchers` → 4 route (`index`, `store`, `toggle`, `destroy`); link tab "Kode Voucher" ditambahkan di `resources/views/admin/siap/index.blade.php` | Route group memakai `middleware('admin:admin')` → **hanya admin & superadmin** (marketing/keuangan tetap managing kode toko, tidak boleh akses tab SIAP). |
| F2.8 | Test `SiapRetailPricingTest` + `SiapVoucherAdminTest` | DONE | `php artisan test --compact tests/Feature/SiapRetailPricingTest.php` → **13 passed (38 assertions)**; `tests/Feature/SiapVoucherAdminTest.php` → **7 passed (33 assertions)**; suite penuh → **199 passed (1460 assertions)** | Cakupan retail: tanpa kode 150.000, kode valid 35.000, kode store/expired/kuota habis/min_purchase/produk beda ditolak. Cakupan admin: buat/toggle/hapus, list hanya SIAP final_price, marketing & student 403. |

**Done bila:** tanpa kode → tagihan 150.000; dengan kode valid → tagihan 35.000; kodestore/expired/kuota habis ditolak; test F2.8 hijau.

---

## Fase 3 — Bulk batch (admin SIAP)

**Status Fase:** DONE

| ID | Task | Status | Bukti | Catatan |
|---|---|---|---|---|
| F3.1 | Controller `SiapBulkBatchController`: `index()` daftar batch + filter status + statistik | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php --filter="bulk_batch_list\|open_bulk_batch"` → **3 passed (12 assertions)** | Bug `<select name="status">` di `bulk-batches.blade.php` diperbaiki memakai `@selected(...)` (3 opsi valid: `pending_payment`, `paid`, `delivered`) + blok flash `success`/`error` ditambahkan. Test mencakup statistik (`total_revenue` hanya `paid`/`delivered`), filter status, dan filter pencarian nama sekolah. |
| F3.2 | `store()`: nama sekolah, kontak, harga per kursi, roster (paste `Nama \| asesmen_id`), catatan | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php --filter="create_batch\|invalid_roster"` → **2 passed (21 assertions)** | `parseRoster()` dioptimalkan dengan `SiapAssessment::pluck('id')->flip()->all()` (anti N+1). Test memverifikasi multi-asesmen, invalid roster ditolak, dan `AuditLog` (`ACTION_CREATE`) tercatat. |
| F3.3 | `update()`: ubah harga/roster (hanya saat `pending_payment`) | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php --filter="update"` → **2 passed (18 assertions)** | Update saat `pending_payment` mengganti harga/roster, menghitung ulang total, dan mencatat `AuditLog::ACTION_UPDATE`. Batch `paid` ditolak dengan flash error dan data tidak berubah. |
| F3.4 | `confirmPaid()`: set `paid`, generate 1 kode unik per item, buat 1 `SiapOrder` per item (`payment_method=manual_bulk`, `status=PAID`), tulis `AuditLog` | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php --filter="confirm_paid"` → **2 passed (44 assertions)** | Generate kode unik `BLK-XXXX-XXXX` per item, buat `SiapOrder` (`manual_bulk`, `status=paid`, `discount_amount = max(0, normal - final)`), guard double-submit dalam transaksi, dan catat `AuditLog::ACTION_VERIFY`. |
| F3.5 | `downloadCsv()`: CSV `Nama,Kode`; guard status (hanya `paid`/`delivered`); catat `csv_downloaded_at` + `AuditLog` | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php --filter="download_csv"` → **2 passed (15 assertions)** | Ditolak sebelum `confirmPaid()` (redirect + flash error). Setelah lunas: stream CSV UTF-8 BOM `Nama,Kode` urut `sort_order`, set `csv_downloaded_at` + status `delivered`, catat `AuditLog::ACTION_UPDATE`, unduh ulang tetap 200. |
| F3.6 | `destroy()`: hapus batch (hanya `pending_payment`) | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php --filter="delete"` → **2 passed (11 assertions)** | Batch `pending_payment` terhapus beserta itemnya dan mencatat `AuditLog::ACTION_DELETE`. Batch `paid` ditolak dengan flash error dan data tetap utuh. |
| F3.7 | View `siap-v2/admin/bulk-batches.blade.php` + form batch | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php` → **16 passed (136 assertions)** | Form edit batch ditambahkan di `bulk-batch-detail.blade.php` (hanya saat `pending_payment`, pre-filled roster & referensi ID asesmen). Link navigasi **Batch Sekolah** ditambahkan di `admin/siap/index.blade.php` dan `layouts/siap-v2.blade.php`. |
| F3.8 | Route `admin.siap.bulk.*` + hak akses admin SIAP | DONE | `php artisan route:list --name=admin.siap.bulk` → **7 route** (`index`, `store`, `show`, `update`, `destroy`, `confirm-paid`, `csv`); `php artisan test --compact tests/Feature/SiapBulkBatchTest.php --filter="role\|access"` → **1 passed (8 assertions)** | `middleware('admin:admin')` aktif: `admin` & `superadmin` dapat akses (200); `student`, `marketing`, dan `keuangan` ditolak (403) pada `index` dan `confirm-paid`. |
| F3.9 | Test `SiapBulkBatchTest` | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php` → **16 passed (143 assertions)**; suite penuh `php artisan test --compact` → **215 passed (1610 assertions)**; `vendor/bin/pint --dirty --format agent` → `passed` | Mencakup list/filter/statistik/search, store/invalid roster + AuditLog, update/guard paid, confirmPaid + unique codes + manual_bulk SiapOrder + double-submit guard, downloadCsv + guard pending + delivered + redownload, destroy/guard paid, render view pending vs paid + link navigasi, dan role access control. |

**Done bila:** sebelum `confirmPaid()` tidak ada kode & CSV ditolak; setelah itu N kode unik + N order PAID; CSV berisi `Nama,Kode`; test F3.9 hijau.

---

## Fase 4 — Penukaran kode oleh peserta + PDF hasil

**Status Fase:** DONE

| ID | Task | Status | Bukti | Catatan |
|---|---|---|---|---|
| F4.1 | Endpoint `POST /siap/pakai-kode` → `SiapController::redeemBulkCode()`: validasi kode (issued, belum dipakai) | DONE | `php artisan test --compact tests/Feature/SiapBulkRedeemTest.php --filter="guest_is_redirected\|nonexistent_or_unpaid"` → **2 passed (10 assertions)** | Route `siap.bulk.redeem` (`POST /pakai-kode`, `throttle:30,1`). Guest di-redirect ke `signup`; kode tidak ditemukan, sudah terpakai, atau batch belum lunas ditolak dengan flash error. |
| F4.2 | Cocokkan nama peserta (normalisasi: lowercase, collapse space, hapus gelar) + cocokkan asesmen dengan attempt | DONE | `php artisan test --compact tests/Feature/SiapBulkRedeemTest.php --filter="normalization\|mismatched"` → **3 passed (19 assertions)** | Ditambah `SiapBulkBatchItem::normalizeParticipantName()` & `matchesParticipantName()` (lowercase, collapse space, strip gelar awal/akhir tanpa memotong nama seperti `Hadi`/`Irwan`). Nama/asesmen tidak cocok ditolak dan kode tetap `issued`. |
| F4.3 | Buat `SiapOrder` + panggil `fulfillPaidOrder()` → hasil lengkap + sertifikat + hak unduh PDF | DONE | `php artisan test --compact tests/Feature/SiapBulkRedeemTest.php --filter="valid_bulk_code"` → **2 passed (25 assertions)** | Meng-update & memakai ulang `SiapOrder` dari `confirmPaid()` (tidak ada duplikasi order); jika `siap_order_id` kosong tetap membuat `SiapOrder` baru (`manual_bulk`, `paid`). Memanggil `fulfillPaidOrder()` sehingga hasil lengkap & sertifikat terbit. |
| F4.4 | Tandai item `used` (sekali pakai) + `used_by_user_id` + `used_at` | DONE | `php artisan test --compact tests/Feature/SiapBulkRedeemTest.php --filter="marked_used\|already_unlocked"` → **2 passed (16 assertions)** | Item ditandai `status=used`, `used_at`, dan `used_by_user_id` dengan `lockForUpdate()`. Penukaran ke-2 (termasuk oleh user lain bernama sama) ditolak; attempt yang sudah terbuka tidak menghabiskan kode. |
| F4.5 | UI input kode di `pages/siap/results.blade.php` + portal peserta (`siap-v2/participant/portal.blade.php`) | DONE | `php artisan test --compact tests/Feature/SiapBulkRedeemTest.php --filter="results_page_shows\|participant_portal_shows"` → **2 passed (8 assertions)** | Card form **Punya Kode dari Sekolah?** ditambahkan di `pages/siap/results.blade.php` (hanya saat hasil masih terkunci) dan `siap-v2/participant/portal.blade.php` (beserta alert flash message). |
| F4.6 | Route + view PDF hasil peserta (`resources/views/exports/siap-attempt-pdf.blade.php`) + tombol download | DONE | `php artisan test --compact tests/Feature/SiapBulkRedeemTest.php --filter="attempt_pdf"` → **2 passed (14 assertions)** | Route `siap.results.pdf` (`GET /hasil/{attempt}/pdf`) → print-ready view `exports/siap-attempt-pdf.blade.php` + tombol **Unduh PDF Hasil** di `pages/siap/results.blade.php` saat unlocked. Terblokir saat unpaid (redirect) & 403 untuk user lain. |
| F4.7 | Test `SiapBulkRedeemTest` | DONE | `php artisan test --compact tests/Feature/SiapBulkRedeemTest.php` → **13 passed (92 assertions)**; suite penuh `php artisan test --compact` → **228 passed (1704 assertions)**; `vendor/bin/pint --dirty --format agent` → `passed` | Mencakup redirect guest, kode tidak ada/belum lunas, normalisasi nama (case/spasi/gelar tanpa memotong `Hadi`/`Irwan`), nama/asesmen tidak cocok, reuse `SiapOrder` & fallback create, unlock + sertifikat, single-use & lockForUpdate, guard attempt sudah terbuka, form UI hasil & portal peserta, serta akses & render PDF hasil peserta. |

**Done bila:** kode valid → hasil+sertifikat+PDF terbuka; kode dipakai 2x ditolak; nama tidak cocok ditolak; test F4.7 hijau.

---

## Fase 5 — Test suite penuh, format, review

**Status Fase:** DONE

| ID | Task | Status | Bukti | Catatan |
|---|---|---|---|---|
| F5.1 | `php artisan test --compact` — seluruh suite hijau | DONE | `php artisan test --compact` → **228 passed (1704 assertions)** (15.89s) | Tidak ada test gagal atau error. |
| F5.2 | `vendor/bin/pint --dirty --format agent` | DONE | `vendor/bin/pint --dirty --format agent` → `{"tool":"pint","result":"passed"}` | 0 file perlu diformat ulang. |
| F5.3 | Review grep: tidak ada harga 35.000 default di checkout; tidak ada `promo_price` sebagai basis diskon; `unlock_price` bukan harga bayar | DONE | `Select-String` pada controller & view SIAP → **0 temuan** di `SiapController.php`, `resources/views/pages/siap/*`, `siap-v2/*`, dan `exports/*` | Sisa kemunculan hanya konfigurasi DB (`SiapAssessment`, `SiapAdminController::updateConfig`, `admin/siap/index.blade.php`), `placeholder="35000"` di form admin `vouchers.blade.php`, dan `350000` untuk harga normal Super Finger. |
| F5.4 | Review guide Fase 6: semua nama menu/route yang disebut benar-benar ada | DONE | Audit PowerShell terhadap `php artisan route:list --json` → **7 file, 28 unique routes, 0 missing**; audit 19 label UI terhadap Blade → **18 exact match + 1 dynamic Blade match** (`Buka Hasil Lengkap – Rp{{ number_format($normalPrice, 0, ',', '.') }}`) | Seluruh `route('...')` dan nama menu/tombol di `docs/siap-voucher-bulk/*.md` cocok dengan implementasi. |

**Done bila:** F5.1 hijau penuh, F5.2 tanpa perubahan tersisa, F5.3 & F5.4 bersih.

---

## Fase 6 — Guide (dokumentasi)

**Status Fase:** DONE

| ID | Task | Status | Bukti | Catatan |
|---|---|---|---|---|
| F6.1 | `docs/siap-voucher-bulk/README.md` — index panduan + status implementasi | DONE | File dibuat: `docs/siap-voucher-bulk/README.md` | Memuat tabel index `00`–`05`, tautan per peran, tabel status fase 1–6 (semua DONE), dan referensi rute utama. |
| F6.2 | `00-ringkasan-aturan.md` — 1 halaman untuk klien (harga, kode, alur batch, pembagian peran) | DONE | File dibuat: `docs/siap-voucher-bulk/00-ringkasan-aturan.md` | Memuat aturan retail Rp150.000, voucher harga final, alur batch sekolah, pembagian peran, dan 6 bagian wajib. |
| F6.3 | `01-panduan-peserta-retail.md` — cara pakai kode voucher di checkout | DONE | File dibuat: `docs/siap-voucher-bulk/01-panduan-peserta-retail.md` | Alur lengkap dari modal **Buka Seluruh Hasil Kecerdasanmu!** hingga checkout Xendit, email, PDF hasil, dan sertifikat. |
| F6.4 | `02-panduan-admin-voucher.md` — buat kode harga final per produk, kuota, masa berlaku, monitoring | DONE | File dibuat: `docs/siap-voucher-bulk/02-panduan-admin-voucher.md` | Mencakup tab **Kode Voucher**, pengisian harga final per produk, kuota/tanggal, toggle aktif/nonaktif, hapus, dan pembatasan role. |
| F6.5 | `03-panduan-admin-bulk-batch.md` — buat batch, konfirmasi bayar, generate kode, unduh CSV | DONE | File dibuat: `docs/siap-voucher-bulk/03-panduan-admin-bulk-batch.md` | Mencakup form **Buat Batch Sekolah**, **Ubah Batch & Roster**, **Konfirmasi Sudah Bayar**, **Unduh CSV (Nama,Kode)**, dan audit log. |
| F6.6 | `04-panduan-peserta-sekolah.md` — daftar, asesmen, masukkan kode, unduh PDF, sertifikat | DONE | File dibuat: `docs/siap-voucher-bulk/04-panduan-peserta-sekolah.md` | Mencakup self-register, pengerjaan asesmen, tukar kode di halaman hasil & portal peserta, unduh PDF hasil, dan sertifikat. |
| F6.7 | `05-troubleshooting.md` — FAQ error & solusinya | DONE | File dibuat: `docs/siap-voucher-bulk/05-troubleshooting.md` | FAQ 13 skenario error & solusi untuk voucher retail, batch sekolah, penukaran kode, dan PDF hasil. |

**Done bila:** semua file ada, tiap panduan memuat (untuk siapa, prasyarat, langkah, hasil akhir, kesalahan umum, tautan), placeholder screenshot sudah diganti atau ditandai jelas.

---

## Fase 7 — Menu admin SIAP di desain v2 + seeder data contoh demo

**Status Fase:** DONE

| ID | Task | Status | Bukti | Catatan |
|---|---|---|---|---|
| F7.1 | Ekstrak penerbitan kode batch ke service `App\Services\Siap\SiapBulkBatchService` (reusable controller + seeder) | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php` → **17 passed (145 assertions)** | Service baru: `issueCodes()` (transaksi: kode + order `manual_bulk` + status lunas) & `generateUniqueCode()`. `SiapBulkBatchController::confirmPaid()` memakai service; method private duplikat dihapus. |
| F7.2 | Pindahkan halaman **Kode Voucher** ke desain v2 (`siap-v2/admin/vouchers.blade.php`, layout `layouts.siap-v2` mode `pusat`) | DONE | `php artisan test --compact tests/Feature/SiapVoucherAdminTest.php` → **8 passed (37 assertions)** | View lama `admin/siap/vouchers.blade.php` dihapus. `SiapAdminController::vouchers()` kini mengirim `$stats` (total/aktif/terpakai/produk). Label **Kode Voucher** & **Buat Kode Voucher** dipertahankan. |
| F7.3 | Tambah menu **Kode Voucher** pada sidebar **SIAP v2.1 Pusat** | DONE | `php artisan test --compact tests/Feature/SiapVoucherAdminTest.php` → **8 passed** | `layouts/siap-v2.blade.php` (mode `pusat`) memuat item **Kode Voucher** (`admin.siap.vouchers.*`) sebelum **Batch Sekolah**. |
| F7.4 | Hapus duplikasi menu voucher/batch dari halaman **Manage SIAP** lama | DONE | `php artisan test --compact tests/Feature/SiapBulkBatchTest.php` → **17 passed** | Tab bar lama diganti satu tautan **Pusat SIAP (Voucher & Batch)** → `admin.siap.pusat.dashboard`. Test navigasi diperbarui (`siap_v2_pusat_sidebar_shows_bulk_batch_navigation_link`, `manage_siap_page_links_to_siap_v2_pusat_console`). Halaman B2C & Super Finger tetap desain lama (milik admin 1Langkah). |
| F7.5 | Seeder demo siap pakai: akun, asesmen, voucher aktif, batch lunas + kode deterministik, attempt selesai | DONE | `php artisan test --compact tests/Feature/SiapVoucherBulkDemoSeederTest.php` → **6 passed (34 assertions)** | `SiapVoucherBulkDemoSeeder` kini membuat: 4 akun, 2 asesmen (auto `SiapAssessmentSeeder`), voucher `DEMO-SIAP-35` (Rp35.000, aktif), batch `SMA Demo 1Langkah` lunas dengan kode `BLK-DEMO1-RANI`/`BLK-DEMO2-BIMA` + 2 order `manual_bulk`, dan 3 attempt selesai (retail/Rani/Bima) dengan skor terhitung. Idempoten; tetap menolak jalan bila `APP_ENV` bukan `local`. |
| F7.6 | Tulis ulang panduan demo menjadi panduan perekaman (tanpa naskah dialog) + data contoh | DONE | File ditulis: `docs/siap-voucher-bulk/06-panduan-demo.md` | Struktur: persiapan (seed, tabel data contoh, akun, URL), Skenario A (Kode Voucher v2), B (checkout retail + voucher), C (batch sekolah + CSV), D (tukar kode + PDF + sertifikat), penutupan, reset data, dan tabel kendala saat merekam. |
| F7.7 | Selaraskan nama menu pada panduan `00`, `02`, `03`, `05` + README | DONE | Grep `docs/siap-voucher-bulk/*.md` tidak menemukan lagi "Manage SIAP" | Semua rujukan menu admin SIAP kini **SIAP v2.1 Pusat** → **Kode Voucher** / **Batch Sekolah**. |
| F7.8 | Suite penuh + Pint | DONE | `php artisan test --compact` → **236 passed (1744 assertions)**; `vendor/bin/pint --dirty --format agent` → 1 file diformat (seeder), 0 error | Verifikasi tambahan: seeder dijalankan lewat Artisan pada DB scratch (`php artisan db:seed --class=SiapVoucherBulkDemoSeeder`) → voucher Rp35.000 aktif, batch `SMA Demo 1Langkah` lunas 2 peserta, kode `BLK-DEMO1-RANI`/`BLK-DEMO2-BIMA`, 3 attempt selesai. |

**Done bila:** suite penuh hijau, Pint bersih, seluruh menu admin SIAP berada di desain v2, dan panduan demo dapat dipakai untuk merekam tanpa input manual.

---

## Catatan Handoff

| Tanggal | Agent/Sesi | Yang dikerjakan | Status akhir | Catatan |
|---|---|---|---|---|
| 2026-12-20 | Claude Code | Fase 1 (F1.1–F1.7): migration `promo_codes` (channel/product_type), tabel `siap_bulk_batches` + `siap_bulk_batch_items`, model `PromoCode` (final_price), model `SiapBulkBatch`/`SiapBulkBatchItem`, factory + test | **DONE** | Suite penuh `php artisan test --compact` → **179 passed (1385 assertions)**; `vendor/bin/pint --dirty --format agent` → 5 file diformat, 0 error. `database/database.sqlite` lokal malformed (error 11) → verifikasi migrasi memakai DB bersih `database/tmp_mig_check.sqlite`. |
| 2026-12-20 | Antigravity | Fase 3 (F3.1–F3.9): perbaikan filter & flash view `bulk-batches.blade.php`, optimasi `parseRoster()`, implementasi `confirmPaid()`/`downloadCsv()`/`destroy()` di `SiapBulkBatchController`, form edit di `bulk-batch-detail.blade.php`, link navigasi **Batch Sekolah**, verifikasi 7 route & akses role, test `SiapBulkBatchTest` | **DONE** | `SiapBulkBatchTest` → **16 passed (143 assertions)**; suite penuh `php artisan test --compact` → **215 passed (1610 assertions)**; `vendor/bin/pint --dirty --format agent` → `passed`. Tidak ada commit dibuat. |
| 2026-12-20 | Antigravity | Fase 4 (F4.1–F4.7): route `POST /pakai-kode` & `GET /hasil/{attempt}/pdf`, normalisasi nama `SiapBulkBatchItem`, `redeemBulkCode()` & `exportAttemptPdf()` di `SiapController`, form tukar kode di `pages/siap/results.blade.php` & `siap-v2/participant/portal.blade.php`, view print-ready `exports/siap-attempt-pdf.blade.php`, test `SiapBulkRedeemTest` | **DONE** | `SiapBulkRedeemTest` → **13 passed (92 assertions)**; suite penuh `php artisan test --compact` → **228 passed (1704 assertions)**; `vendor/bin/pint --dirty --format agent` → `passed`. Tidak ada commit dibuat. |
| 2026-12-20 | Antigravity | Fase 5 (F5.1–F5.4) & Fase 6 (F6.1–F6.7): test suite penuh, Pint check, review grep harga lama, 7 panduan di `docs/siap-voucher-bulk/`, serta verifikasi otomatis 28 rute & 19 label UI pada panduan | **DONE** | Suite penuh **228 passed (1704 assertions)**; Pint `passed`; grep jalur checkout/hasil **0 temuan**; verifikasi guide **28 unique routes, 0 missing** dan seluruh label UI cocok. Tidak ada commit dibuat. |
| 2026-12-20 | Claude Code | Fase 7 (F7.1–F7.8): ekstraksi `SiapBulkBatchService`, halaman **Kode Voucher** pindah ke desain v2 (`siap-v2/admin/vouchers.blade.php`), menu **Kode Voucher** di sidebar **SIAP v2.1 Pusat**, hapus duplikasi menu dari halaman Manage SIAP lama, seeder demo siap pakai (akun/asesmen/voucher/batch lunas/attempt), panduan demo ditulis ulang sebagai panduan perekaman, nama menu pada panduan `00`/`02`/`03`/`05`/README diselaraskan | **DONE** | `SiapBulkBatchTest` → **17 passed (145 assertions)**; `SiapVoucherAdminTest` → **8 passed (37 assertions)**; `SiapVoucherBulkDemoSeederTest` → **6 passed (34 assertions)**; suite penuh → **236 passed (1744 assertions)**; Pint → 1 file diformat. Tidak ada commit dibuat. |
