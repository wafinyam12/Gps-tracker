# Patch backend: ping hanya dalam jam kerja WIB

Tanggal: 9 Desember 2026. Change ID: `GPS-HOURS-20261209-01`.

Patch ini melanjutkan paket `production-approved-20261209` yang pengguna konfirmasi sudah dipasang dan aman. Patch jam kerja ini belum dipasang oleh agen pada server.

## Perilaku

- Ping rutin Sales/SPV disimpan **setiap hari mulai 07:30:00 sampai sebelum 18:00:00 WIB** (`Asia/Jakarta`). Mulai tepat 18:00 tidak disimpan, hingga dibuka kembali tepat 07:30.
- Jam server menjadi acuan. Timestamp lokasi juga harus dalam jam tersebut agar data malam yang tertunda tidak masuk pada pagi hari. Payload lama tanpa timestamp memakai jam server.
- Di luar jendela, API mengembalikan HTTP **422** dengan `errors.working_hours`. Mobile yang sudah terpasang membuang 422 tanpa retry; tidak memerlukan OTA.
- Tidak menambahkan row `location_pings`, tidak memperbarui snapshot lokasi/last_seen user dari ping tersebut, dan tidak menambahkan row `api_request_logs` untuk penolakan jam kerja yang valid. Autentikasi dan validasi payload tetap berjalan; kegagalan lain tetap diaudit. Log file operasional tetap dapat mencatat metadata respons 422.
- Backend tetap menerima request dari perangkat; patch ini membatasi penyimpanan. Tidak menghentikan GPS/request di perangkat, tidak mengubah check-in/out atau sampel visit, dan tidak menghapus data lama.

## Isi paket dan pemasangan

ZIP `artifacts/releases/production-ping-working-hours-20261209/backend-ping-working-hours-20261209.zip` hanya membawa tiga file aplikasi berikut, panduan ini sebagai `INSTALL_PRODUCTION.md`, dan `SHA256SUMS`:

```text
app/Services/LocationPingRecorder.php
app/Http/Controllers/Api/LocationController.php
app/Http/Middleware/ApiRequestLog.php
```

1. Backup ketiga file server yang saat ini terpasang.
2. Upload/replace ketiga file dari ZIP ke folder backend production `/home/u757245490/domains/crm.juraganatap.com/backend`, mempertahankan struktur `app/...`. Upload saat lalu lintas rendah; tidak perlu menyalin ulang paket rilis sebelumnya.
3. Periksa sintaks dari terminal backend:

   ```sh
   php -l app/Services/LocationPingRecorder.php
   php -l app/Http/Controllers/Api/LocationController.php
   php -l app/Http/Middleware/ApiRequestLog.php
   ```

Tidak ada migration, perubahan `.env`, dependency, cron, atau queue worker yang diperlukan untuk aturan ini. Ini berlaku pada request HTTP ping berikutnya yang memakai kode baru. Jika hosting memakai OPcache tanpa pemeriksaan perubahan file, muat ulang PHP melalui fasilitas hosting agar source baru aktif.

## Verifikasi production

- Gunakan request ping valid dari aplikasi pada akun yang memiliki akses. Pada 18:00–07:29:59 WIB, respons harus 422 dan `errors.working_hours`; jumlah row ping dan audit untuk request tersebut tidak bertambah, snapshot user tidak berubah.
- Mulai 07:30 WIB, lokasi terbaru yang valid kembali menghasilkan 201 dengan `data.ping_id` integer dan tersimpan. Ping dengan timestamp pengambilan malam sebelumnya tetap ditolak.
- Request tidak terautentikasi atau payload tidak valid tetap mendapat error asal dan tetap diaudit.
- Pengujian lokal menggunakan jam terkontrol dan MySQL khusus `gps_tracker_testing`. Detail jumlah tes dicatat dalam approval record, bukan bukti deployment server.

## Rollback

Pulihkan ketiga file dari backup sebelum patch ini. Tidak ada perubahan skema/data yang perlu dibatalkan. Rilis OTA sebelumnya tetap digunakan.
