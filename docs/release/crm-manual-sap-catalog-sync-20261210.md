# CRM Master Toko: sync katalog SAP manual

Change ID: `CRM-SAP-SYNC-20261210-01`. Implementasi disetujui melalui permintaan pengguna 10 Desember 2026. Source production lokal sudah diperbarui; pemasangan pada server belum dilakukan. Paket ini tidak memerlukan migration, perubahan `.env`, build mobile, atau OTA.

## Penggunaan

1. Masuk CRM sebagai admin atau superadmin, lalu buka **Master Toko**.
2. Klik **Sync Katalog SAP**. Pilih cabang dan **Semua Sales pada cabang pilihan**, atau pilih satu Sales tertentu.
3. Klik **Mulai Sync Sekarang** dan biarkan halaman terbuka sampai hasil per Sales muncul.
4. Untuk perpindahan customer antar-Sales, pilih seluruh Sales pada cabang tersebut. Hasil sukses berarti katalog/assignment di database sudah diperbarui dari SAP, tanpa menunggu scheduler, antrean, atau Sales membuka aplikasi.
5. Gunakan **Muat ulang daftar toko** untuk memeriksa hasil. Filter **Sales pemilik customer** juga tersedia pada daftar Master Toko. Aplikasi membaca assignment baru pada permintaan daftar berikutnya; layar HP yang sudah terbuka perlu memuat ulang daftar.

Admin hanya dapat melakukan sync dalam cabangnya sendiri, termasuk bila akun juga memiliki role manager. Superadmin dapat memilih semua cabang. Target adalah akun Sales/SPV aktif dengan database cabang SAP dan kode Sales yang terisi; akun dengan identitas SAP yang sama pada cabang yang sama diproses sekali.

Sync menggunakan permintaan langsung per akun secara berurutan. Panel menampilkan progres, sukses, gagal/busy, atau hasil belum terkonfirmasi jika koneksi/sesi terputus. Hasil terputus belum membuktikan transaksi gagal: muat ulang daftar sebelum mencoba lagi. Perubahan cabang/kode SAP atau penonaktifan akun setelah target dipilih membuat target lama ditolak. Data lama tetap tersedia bila pengambilan SAP gagal.

## File aplikasi dalam paket

- `app/Http/Controllers/Web/CrmStoreController.php`
- `app/Services/MasterData/StoreCatalogSyncService.php`
- `app/Services/Sap/OutstandingReceivableService.php`
- `routes/web.php`
- `resources/views/crm/stores/index.blade.php`
- `public/js/crm-store-sync.js`

Keenam file harus dipasang bersama. Service SAP juga memperbaiki pengecekan kode string `0`, agar tidak dianggap katalog kosong tanpa mengambil SAP. Refresh CRM melewati freshness antrean dan cooldown mobile; default cooldown mobile dan proses scheduler tetap berlaku bagi pemanggilnya.

## Pemasangan server oleh pengguna

Paket: `artifacts/releases/crm-manual-sap-sync-20261210/backend-crm-manual-sap-sync-20261210.zip`. `checksums.json` berisi SHA-256 setiap file aplikasi. Jangan mengunggah harness preview, tests, `.env`, vendor, storage, atau `node_modules`.

1. Backup keenam file server yang akan diganti. Sebaiknya lakukan saat CRM sepi atau memakai alur maintenance hosting agar request tidak membaca campuran versi file.
2. Salin file paket ke path yang sama pada `/home/u757245490/domains/crm.juraganatap.com/backend`. File JavaScript harus berada pada public directory backend yang dilayani URL CRM.
3. Dari direktori backend, jalankan:

   ```bash
   php artisan route:clear
   php artisan view:clear
   php artisan queue:restart
   ```

4. Muat ulang browser CRM. Periksa satu Sales, lalu satu cabang. Cocokkan customer yang assignment-nya berubah di SAP dengan filter Master Toko dan daftar pada aplikasi.
5. Untuk rollback source, pulihkan keenam file backup, lalu jalankan kembali tiga command pembersihan di atas. Memulihkan source tidak membalik assignment yang sudah berhasil diperbarui; koreksi assignment mengikuti SAP dan sync ulang yang benar.

## Bukti verifikasi lokal dan batasnya

- Seluruh suite backend: **198 tests, 1.096 assertions**, tanpa kegagalan; terdapat 16 deprecation metadata PHPUnit yang sudah ada sebelumnya. CLI pengujian memakai `pdo_sqlite`/`sqlite3` aktif dan MySQL lokal terpisah di port `33077`, database `gps_tracker_testing`.
- Tes fitur baru: **13 tests, 89 assertions**, mencakup assignment berpindah setelah mobile refresh baru, keterbacaan langsung oleh API aplikasi, batas cabang/role, target usang, kegagalan SAP, dan kode `0`.
- JavaScript: **5 tests** lulus; urutan permintaan, progres, kegagalan parsial, respons terakhir yang hilang, dan target kosong.
- Smoke HTTP lokal: empat sync dengan SAP HTTP fake, target tunggal, CSRF/session, filter hasil, opsi Sales lintas cabang dinonaktifkan, panel di luar live root, dan asset JavaScript dapat dimuat.
- Sintaks PHP/JavaScript dan `git diff --check` diverifikasi. Review independen dilakukan; temuan material diperbaiki dengan regresi RED → GREEN.
- Browser untuk pengujian visual tidak tersedia pada sesi ini. Pengujian di atas tidak menghubungi SAP live, staging, atau production. Staging UAT, tampilan pada browser pengguna, performa SAP live, dan pemasangan server masih perlu diverifikasi setelah deployment oleh pengguna.
