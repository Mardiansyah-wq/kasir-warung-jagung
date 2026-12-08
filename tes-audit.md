# Tes Audit Lokal - Kasir Warung Jagung

Tanggal audit: 2026-12-08  
Scope: **Lokal saja** (belum mencakup hosting/VPS)  
Commit lokal: `cac3d9d` (Siapkan seeder foto menu dari folder gambar)

## Cara Pakai

- Kolom **Hasil Uji** diisi oleh siswa (`PASS / FAIL / BLOCKED / N/A`) beserta bukti singkat.
- Kolom **Benar / Salah** dicentang oleh guru untuk memverifikasi hasil uji.
- Kolom **Catatan Guru** untuk koreksi atau catatan tambahan.

## Ringkasan Temuan

- **Kode lokal dalam kondisi bersih.** `git status` kosong pada commit `cac3d9d`.
- **Automated test lokal lulus.** `php artisan test --compact`: **199 tests, 1338 assertions PASS**.
- **Dependency gambar lokal tersedia.** `ffmpeg` terdeteksi di `/usr/bin/ffmpeg` (v7.1.5) dan `proc_open` aktif.
- **Aset foto menu seeder belum ada.** `database/seeders/images/menus/` hanya berisi `.gitkeep`; saat dicek, `php artisan db:seed --class=MenuImageSeeder` menghasilkan “Tidak ada foto menu untuk di-seed.”
- **Belum ada bukti test manual lokal dijalankan untuk semua alur.** Checklist di bawah disiapkan agar bisa dieksekusi manual di lokal.
- **Koreksi test case manual:** cancel order bukan lewat update status dan hanya boleh untuk order aktif yang belum ada pembayaran; guard role berlaku dua arah (owner tidak boleh akses `/staff/*`, staff tidak boleh akses `/owner/*`); diskon ditolak saat fitur off.

## Detail Temuan

### F-01 — Status repo lokal
- **Severity:** Info
- **Status:** OK
- **Bukti:**
  - `git status --short` kosong.
  - HEAD: `cac3d9d Siapkan seeder foto menu dari folder gambar`.
- **Dampak:** Tidak ada perubahan lokal yang belum tercatat selain file audit ini.

### F-02 — Automated test
- **Severity:** Info
- **Status:** OK
- **Bukti:** `php artisan test --compact` => 199 tests, 1338 assertions, PASS.
- **Dampak:** Regresi yang tercakup test belum terdeteksi.
- **Catatan:** Ini bukan bukti semua alur manual/UI aman.

### F-03 — ffmpeg lokal untuk upload foto menu
- **Severity:** Info
- **Status:** OK
- **Bukti:**
  - `/usr/bin/ffmpeg`
  - `ffmpeg version 7.1.5`
  - `proc_open` aktif.
- **Dampak:** Upload/normalisasi foto menu secara lokal seharusnya bisa diproses.

### F-04 — Aset seeder foto menu belum tersedia
- **Severity:** Medium
- **Status:** Open
- **Bukti:**
  - `database/seeders/images/menus/` hanya berisi `.gitkeep`.
  - `php artisan db:seed --class=MenuImageSeeder` => “Tidak ada foto menu untuk di-seed.”
- **Dampak:** Menu akan tetap placeholder sampai foto diupload manual atau file WebP seeder ditaruh dengan nama slug yang benar.
- **Rekomendasi:**
  - Taruh file `nama-menu.webp` dan opsional `nama-menu-thumb.webp` di `database/seeders/images/menus/`.
  - Nama file harus sesuai slug nama menu, contoh: `jagung-bakar.webp`, `jagung-bakar-thumb.webp`.

### F-05 — Perilaku penyimpanan foto menu
- **Severity:** Info
- **Status:** Diketahui
- **Bukti kode:**
  - File foto menu disimpan di `storage/app/private/menus/`.
  - Path disimpan di kolom `image_path` / `thumb_path`.
  - Gambar disajikan lewat route auth `/media/menus/{menu}/{size}`.
- **Dampak:** Foto tidak ikut Git. Saat pindah environment nanti, DB dan file storage harus dipindahkan bersama. (Di luar scope lokal, dicatat sebagai pengingat.)

### F-06 — Koreksi logika cancel order
- **Severity:** Medium (kualitas test case)
- **Status:** Corrected
- **Yang benar:**
  - Cancel memakai action cancel (`POST /staff/orders/{order}/cancel`), bukan update status biasa.
  - Order hanya bisa dibatalkan jika **aktif** dan **belum ada pembayaran**.
  - Saat cancel berhasil, status jadi batal, stok item dikembalikan, dan log perubahan tercatat.
- **Dampak:** Test case manual lama yang menganggap cancel lewat update status akan salah.

### F-07 — Koreksi logika role guard
- **Severity:** Low
- **Status:** Corrected
- **Yang benar:**
  - Staff membuka route `/owner/*` => 403.
  - Owner membuka route `/staff/*` => 403.
- **Dampak:** Test case harus memeriksa kedua arah.

### F-08 — Koreksi logika diskon
- **Severity:** Low
- **Status:** Corrected
- **Yang benar:**
  - Saat fitur diskon dinonaktifkan, endpoint diskon staff ditolak (404).
  - Diskon tidak boleh melebihi subtotal.
  - Alasan diskon boleh kosong; timeline menampilkan “Tanpa alasan”.

### F-09 — Risiko full seed pada DB berisi data penting
- **Severity:** High (jika salah dijalankan)
- **Status:** Perlu diperhatikan
- **Yang benar:**
  - `php artisan migrate:fresh --seed` / `migrate --seed --force` cocok untuk DB fresh/reset.
  - Untuk menambah foto menu saja, gunakan: `php artisan db:seed --class=MenuImageSeeder`.
- **Dampak:** Full seed pada DB yang sudah dipakai bisa menimpa/merusak data.

## Test Audit Lokal

### A. Smoke Lokal

| ID | P | Test Case | Langkah | Ekspektasi | Hasil Uji | Benar | Salah | Catatan Guru |
|---|---:|---|---|---|---|:---:|:---:|---|
| TC-L01 | P0 | Aplikasi lokal bisa dibuka | Jalankan app lokal lalu buka `/login` | Halaman login tampil tanpa error 500 |  | [ ] | [ ] |  |
| TC-L02 | P0 | Automated test lulus | Jalankan `php artisan test --compact` | Semua test PASS | PASS (199 tests, 1338 assertions) | [ ] | [ ] |  |
| TC-L03 | P0 | ffmpeg tersedia | Jalankan `ffmpeg -version` | ffmpeg terdeteksi | PASS (`/usr/bin/ffmpeg` v7.1.5) | [ ] | [ ] |  |
| TC-L04 | P1 | Folder seeder foto menu ada | Cek `database/seeders/images/menus/` | Folder ada; file WebP tersedia sesuai kebutuhan | BLOCKED (folder ada, isi baru `.gitkeep`) | [ ] | [ ] |  |

### B. Auth / Role

| ID | P | Test Case | Langkah | Ekspektasi | Hasil Uji | Benar | Salah | Catatan Guru |
|---|---:|---|---|---|---|:---:|:---:|---|
| TC-A01 | P0 | Login owner | Login akun owner | Masuk dashboard owner |  | [ ] | [ ] |  |
| TC-A02 | P0 | Login staff | Login akun staff | Masuk dashboard/kasir staff |  | [ ] | [ ] |  |
| TC-A03 | P0 | Guard role dua arah | Staff buka `/owner/dashboard`; owner buka `/staff/dashboard` atau route staff lain | Akses ditolak 403 |  | [ ] | [ ] |  |
| TC-A04 | P1 | Logout/login ulang | Logout lalu login akun lain | Sesi lama bersih |  | [ ] | [ ] |  |

### C. Menu / Foto

| ID | P | Test Case | Langkah | Ekspektasi | Hasil Uji | Benar | Salah | Catatan Guru |
|---|---:|---|---|---|---|:---:|:---:|---|
| TC-M01 | P0 | Daftar menu tampil | Buka menu owner/staff | Menu, kategori, harga, varian tampil |  | [ ] | [ ] |  |
| TC-M02 | P0 | Upload foto menu | Owner upload foto JPG/PNG/WebP ke menu | Upload sukses, gambar tampil (WebP/thumb) |  | [ ] | [ ] |  |
| TC-M03 | P1 | Ganti foto menu | Upload foto baru ke menu yang sudah punya foto | Foto baru tampil, foto lama terganti |  | [ ] | [ ] |  |
| TC-M04 | P1 | Menu tanpa foto | Buka menu tanpa foto | Placeholder tampil, tidak broken image |  | [ ] | [ ] |  |
| TC-M05 | P1 | Proteksi file gambar | Logout lalu buka URL `/media/menus/{id}/thumb` | Tidak bisa diakses tanpa login |  | [ ] | [ ] |  |
| TC-M06 | P1 | Seeder foto menu | Taruh `slug-menu.webp` (+ optional thumb) lalu jalankan `php artisan db:seed --class=MenuImageSeeder` | Menu tanpa foto terisi; menu yang sudah punya foto tidak tertimpa | N/A (belum ada aset foto seeder) | [ ] | [ ] |  |

### D. POS / Order

| ID | P | Test Case | Langkah | Ekspektasi | Hasil Uji | Benar | Salah | Catatan Guru |
|---|---:|---|---|---|---|:---:|:---:|---|
| TC-O01 | P0 | Buat order | Staff buat order baru | Order tersimpan, nomor antrian muncul |  | [ ] | [ ] |  |
| TC-O02 | P0 | Ubah item order | Tambah item, ubah qty, hapus item | Subtotal/total benar |  | [ ] | [ ] |  |
| TC-O03 | P0 | Stok berkurang | Order item ber-stok | Stok berkurang; stok kurang ditolak dengan pesan jelas |  | [ ] | [ ] |  |
| TC-O04 | P1 | Diskon | Coba diskon valid, > subtotal, dan saat fitur diskon off | Valid tersimpan; invalid ditolak; saat off endpoint 404 |  | [ ] | [ ] |  |
| TC-O05 | P0 | Pembayaran tunai | Bayar tunai nominal lebih besar | Lunas, kembalian benar, cash movement masuk |  | [ ] | [ ] |  |
| TC-O06 | P1 | Pembayaran non-tunai | Bayar QRIS/transfer | Lunas, tanpa kembalian tunai salah |  | [ ] | [ ] |  |
| TC-O07 | P1 | Update status valid | Ubah status aktif sesuai transisi sampai completed | Transisi valid berhasil; completed hanya jika lunas |  | [ ] | [ ] |  |
| TC-O08 | P0 | Cancel order | Batalkan order aktif yang belum dibayar | Order batal, stok kembali, log cancel ada; order sudah dibayar tidak bisa batal |  | [ ] | [ ] |  |

### E. Owner / Audit

| ID | P | Test Case | Langkah | Ekspektasi | Hasil Uji | Benar | Salah | Catatan Guru |
|---|---:|---|---|---|---|:---:|:---:|---|
| TC-R01 | P0 | Owner lihat detail order | Owner buka detail order | Bisa lihat item/pembayaran/riwayat; tidak ada aksi ubah/bayar/batal |  | [ ] | [ ] |  |
| TC-R02 | P1 | Timeline perubahan | Buka order yang diedit/didiskon/dibayar | Tampil siapa, kapan, aksi, detail; alasan kosong jadi "Tanpa alasan" |  | [ ] | [ ] |  |
| TC-R03 | P1 | Laporan/export | Buka laporan harian/mingguan, export PDF/Excel | Data tampil masuk akal, file terunduh, tidak error |  | [ ] | [ ] |  |

### F. UI Smoke Lokal

| ID | P | Test Case | Langkah | Ekspektasi | Hasil Uji | Benar | Salah | Catatan Guru |
|---|---:|---|---|---|---|:---:|:---:|---|
| TC-U01 | P1 | Mobile 390px | Cek login, dashboard, POS, detail order owner | Tidak ada scroll horizontal; tombol utama mudah dipencet |  | [ ] | [ ] |  |
| TC-U02 | P2 | Desktop 1440px | Cek halaman yang sama | Layout rapi, tabel/kartu tidak pecah |  | [ ] | [ ] |  |

## Minimum Lokal Checklist

Minimal lulus sebelum lanjut:

| ID | Test Case | Hasil Uji | Benar | Salah | Catatan Guru |
|---|---|---|:---:|:---:|---|
| TC-L01 | Aplikasi lokal bisa dibuka |  | [ ] | [ ] |  |
| TC-L02 | Automated test lulus | PASS (199 tests, 1338 assertions) | [ ] | [ ] |  |
| TC-L03 | ffmpeg tersedia | PASS (`/usr/bin/ffmpeg` v7.1.5) | [ ] | [ ] |  |
| TC-A01 | Login owner |  | [ ] | [ ] |  |
| TC-A02 | Login staff |  | [ ] | [ ] |  |
| TC-A03 | Guard role dua arah |  | [ ] | [ ] |  |
| TC-M01 | Daftar menu tampil |  | [ ] | [ ] |  |
| TC-M02 | Upload foto menu |  | [ ] | [ ] |  |
| TC-O01 | Buat order |  | [ ] | [ ] |  |
| TC-O03 | Stok berkurang |  | [ ] | [ ] |  |
| TC-O05 | Pembayaran tunai |  | [ ] | [ ] |  |
| TC-O08 | Cancel order |  | [ ] | [ ] |  |
| TC-R01 | Owner lihat detail order |  | [ ] | [ ] |  |
