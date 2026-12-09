# Rilis production — 9 Desember 2026

## Cakupan yang disetujui

Pengguna meminta perbaikan customer, publikasi mobile lewat OTA, dan pengiriman backend untuk production; pengguna juga memilih menyertakan seluruh perbaikan WIB, target 7/2/0, dan ping GPS yang telah disetujui. Source production tetap `D:/gps tracker`. Source dan konfigurasi aplikasi staging tidak dipromosikan.

Perbaikan customer memuat ulang daftar saat layar fokus, meminta SAP terbaru pada tarik-refresh pertama, dan menampilkan pemberitahuan bila SAP gagal atau sedang sibuk. Pencarian/paginasi tidak memaksa SAP. Manual refresh memiliki cooldown sukses 60 detik per akun. Antrean melewati pengulangan bila akun baru berhasil sync dalam 10 menit; pencegah duplikat baru berlaku 24 jam dengan key terpisah dari job lama. Lock SQL cabang melindungi fetch dan rekonsiliasi sampai commit. Respons rusak tidak dianggap sebagai daftar kosong. Cache/freshness hanya maju pada keberhasilan.

## Status OTA

| Runtime Android | Channel / branch | API | Status |
| --- | --- | --- | --- |
| 1.1.7 | production / production | `https://crm.juraganatap.com/api/v1` | Terbit: [b4e52d94-e4db-48e9-9664-6b530571ee83](https://expo.dev/accounts/nyma/projects/sales-daily/updates/b4e52d94-e4db-48e9-9664-6b530571ee83) |
| 1.1.6 | staging / staging (APK production lama) | API production yang sama | Terbit: [e5ed5c2b-bb9e-461c-9289-5655db7296fb](https://expo.dev/accounts/nyma/projects/sales-daily/updates/e5ed5c2b-bb9e-461c-9289-5655db7296fb) |
| 1.1.5 | staging / staging (APK production lama) | API production yang sama | Terbit: [0ca86ebb-db96-4649-9a64-b574708121cb](https://expo.dev/accounts/nyma/projects/sales-daily/updates/0ca86ebb-db96-4649-9a64-b574708121cb) |

Manifest Expo dan unduhan bundle dengan header protokol SDK 54 diperiksa langsung untuk ketiga runtime. Masing-masing mengembalikan update ID yang baru, SDK 54.0.0, dan byte bundle dengan SHA-256 yang sama dengan export lokal; semua bundle memuat API production tanpa hostname staging. Pemeriksaan channel `staging-test` mengonfirmasi mapping tetap ke branch `staging-test`.

Channel `staging-test` dan runtime `staging-1.1.7` tetap milik aplikasi staging baru. Package production yang terpasang tetap `xyz.utomodev.salesdaily.staging`. Tidak ada dependency native baru. Pemeriksaan channel EAS sebelum rilis mengonfirmasi mapping di atas; branch lama `staging` terakhir berisi OTA environment production.

OTA menggunakan GET lama dengan parameter opsional dan metadata opsional, sehingga backend lama tetap dapat melayani aplikasi selama proses upload. Sinkronisasi manual terbaru dan fitur backend lengkap berlaku setelah file server serta migration dipasang. Buka aplikasi saat online, tutup lalu buka kembali agar Expo mengunduh dan menerapkan update. Jangan uninstall perangkat yang masih mempunyai data offline.

## Isi paket backend

ZIP berisi 13 file aplikasi/migration berikut, panduan instalasi, dan `SHA256SUMS`:

| Fitur | File relatif terhadap folder backend |
| --- | --- |
| SAP | `app/Services/Sap/OutstandingReceivableService.php` |
| SAP | `app/Services/MasterData/StoreCatalogSyncService.php` |
| SAP | `app/Jobs/SyncSapCustomerCatalog.php` |
| SAP | `app/Http/Controllers/Api/StoreController.php` |
| WIB | `app/Models/VisitLog.php` |
| Target | `app/Models/DailyTarget.php` |
| Target | `app/Services/Visits/VisitAnalyticsService.php` |
| Target | `app/Http/Controllers/Api/DailyTargetController.php` |
| Target | `database/migrations/2026_12_07_000000_adjust_automatic_daily_target_defaults.php` |
| GPS | `app/Models/LocationPing.php` |
| GPS | `app/Services/LocationPingRecorder.php` |
| GPS | `app/Http/Controllers/Api/LocationController.php` |
| GPS | `database/migrations/2026_12_08_000000_add_delivery_identity_to_location_pings.php` |

Paket tidak membawa `.env`, credentials, storage, vendor, node_modules, atau perubahan CRM/import/audit lain yang tidak diperlukan oleh fitur ini. Cron yang sudah berhasil berjalan tetap dapat digunakan.

## Instalasi pada Hostinger production

Folder tujuan: `/home/u757245490/domains/crm.juraganatap.com/backend`.

1. Backup database dan versi lama 13 file tersebut ke lokasi privat sebelum upload.
2. Nonaktifkan sementara cron worker `sap-sync` di hPanel dan tunggu worker yang aktif selesai. Ini mencegah proses membaca campuran versi file selama upload. Scheduler boleh tetap mengantrekan job.
3. Ekstrak ZIP langsung ke folder backend tersebut. Struktur ZIP dimulai dengan `app/` dan `database/`; jangan membuat folder backend tambahan di dalamnya. Jalankan `sha256sum -c SHA256SUMS` dari folder backend untuk memastikan file cocok dengan paket.
4. Periksa prasyarat dengan perintah di bawah. Cache production harus persisten dan mendukung lock, misalnya `database`, `redis`, atau `file` pada satu host; jangan memakai `array`/`null` untuk production. Queue yang digunakan tetap `database`. Nilai `retry_after` harus lebih besar dari timeout worker 60 detik (default source: 90).

   ```bash
   cd /home/u757245490/domains/crm.juraganatap.com/backend
   php artisan tinker --execute='dump(["cache" => config("cache.default"), "queue" => config("queue.default"), "retry_after" => config("queue.connections.database.retry_after")]);'
   ```

5. Jalankan kedua migration berikut. Laravel melewati migration yang sudah tercatat selesai. Migration target hanya menyesuaikan target otomatis bernilai 5 mulai tanggal pemasangan ke depan; target manual tetap dipertahankan. Migration GPS menambah kolom nullable dan unique key agar retry UUID tidak membuat ping duplikat.

   ```bash
   php artisan migrate --path=database/migrations/2026_12_07_000000_adjust_automatic_daily_target_defaults.php --force
   php artisan migrate --path=database/migrations/2026_12_08_000000_add_delivery_identity_to_location_pings.php --force
   php artisan config:clear
   php artisan queue:restart
   ```

6. Aktifkan kembali cron worker yang sama, setiap menit, bertipe **Custom**:

   ```text
   /usr/bin/flock -n /home/u757245490/sap-sync.lock /usr/bin/php /home/u757245490/domains/crm.juraganatap.com/backend/artisan queue:work database --queue=sap-sync --stop-when-empty --max-time=50 --tries=3 --timeout=60
   ```

7. Pertahankan cron Laravel scheduler setiap menit. Jika belum terdaftar, command Custom-nya adalah `/usr/bin/php /home/u757245490/domains/crm.juraganatap.com/backend/artisan schedule:run`; jangan membuat salinan jika sudah ada.

Tidak perlu menyalin dependency atau mengganti konfigurasi API/package/runtime. Autoload PSR-4 yang sudah ada dapat menemukan service GPS baru; bila server mengaktifkan classmap authoritative secara khusus, segarkan dengan `composer dump-autoload --optimize --no-dev`.

## Verifikasi sesudah pemasangan

- Buka daftar customer lalu kembali ke halaman itu; daftar dimuat ulang. Tarik-refresh sekali saat online; customer `C00000487` pada akun Sales `538`/cabang Jateng tetap terlihat.
- Bila SAP sedang gagal, daftar lama tetap tersedia dan pesan tidak mengklaim sync sukses. Jangan menganggap `DONE` untuk job lama sebagai bukti semua API SAP sukses: job bisa dilewati bila identitas berubah atau sync sukses baru sudah mewakilinya.
- Periksa backlog dengan `php artisan tinker --execute='dump(app("queue")->connection("database")->size("sap-sync"));'`, output cron hPanel, `php artisan queue:failed`, dan log SAP bila ada kegagalan. Backlog lama tidak dihapus massal; job diproses/dilewati dengan aman.
- Job baru memakai retry 3 dan backoff 60/180/600 detik. Envelope job lama menyimpan pengaturan saat dispatch; perbaikan kode tidak mengubah metadata envelope yang sudah ada.
- Uji satu visit/check-in/check-out WIB, target Senin–Jumat 7/Sabtu 2/Minggu 0, target manual 0, dan satu ping GPS/retry. Pastikan field `client_uuid` serta `integrity_reason` tersedia setelah migration GPS.

## Bukti lokal dan batas verifikasi

Suite final: 170 tes backend / 924 assertions lulus, dengan 16 deprecation metadata PHPUnit lama; 108 tes mobile lulus. Regresi mencakup payload SAP rusak, perpindahan Sales, cache database, legacy serialized job, cooldown, respons offline terlambat, penanda sukses sesudah commit, dan dua koneksi MySQL yang menguji lock cabang melampaui lease cache. Export Android memakai cache Metro bersih; setiap bundle memuat API production dan tidak memuat hostname staging sebelum publikasi.

Pemasangan backend/migration di server dan UAT OTA pada perangkat belum dikonfirmasi pada saat dokumen disiapkan. Keberhasilan upload OTA dicatat terpisah dari penerapan backend serta penerimaan pada perangkat.

## Rollback

Nonaktifkan sementara cron worker, tunggu proses aktif selesai, lalu pulihkan file aplikasi dari backup dan jalankan `php artisan config:clear` serta `php artisan queue:restart`. Aktifkan kembali worker. Kolom GPS nullable dapat tetap disimpan untuk kompatibilitas; jangan menghapus data customer, visit, ping, atau tabel jobs. Migration target mempunyai `down()` tanpa perubahan data karena target mungkin sudah diedit setelah pemasangan. Pemulihan nilai target memerlukan backup data yang diperiksa, bukan penggantian massal. OTA dapat dipulihkan melalui EAS ke update sebelumnya untuk runtime yang sama bila benar-benar diperlukan.
