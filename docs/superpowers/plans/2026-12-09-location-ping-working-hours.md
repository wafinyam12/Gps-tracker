# Location Ping Working Hours Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans to implement this single backend task in the designated production source. Preserve the user's existing dirty tree and index.

**Goal:** Simpan ping rutin hanya pada 07:30–sebelum 18:00 WIB melalui validasi backend.

**Architecture:** Gate waktu server dan timestamp lokasi sebelum transaksi recorder; controller memberi 422 yang terminal bagi mobile; middleware audit melewati hanya penolakan jam kerja yang ditandai server.

**Tech Stack:** Laravel, Carbon, PHPUnit, MySQL lokal khusus testing.

**Spec:** `docs/superpowers/specs/2026-12-09-location-ping-working-hours.md`.

## Global Constraints

- Production source `D:/gps tracker`; tidak mengubah identitas/environment mobile atau staging.
- Batas `[07:30:00, 18:00:00)` dalam `Asia/Jakarta`, setiap hari.
- Tidak ada migration, konfigurasi, OTA, penghapusan data, atau perubahan index/HEAD.

## Review Focus

- Jam server UTC/default timezone berbeda tetap mengikuti WIB.
- Payload bertimestamp siang tidak boleh disimpan pada malam hari.
- Ping malam yang tertunda sampai pagi tidak boleh masuk.
- Penolakan tidak menggantikan row ping dengan row audit baru atau memajukan snapshot user.
- Klien lama, idempotensi, autentikasi, serta audit kesalahan lain tetap berfungsi.

## Task 1: Validasi waktu dan paket production

**Files:** recorder `gps-tracker/app/Services/LocationPingRecorder.php`, controller `gps-tracker/app/Http/Controllers/Api/LocationController.php`, audit `gps-tracker/app/Http/Middleware/ApiRequestLog.php`, tes `gps-tracker/tests/Feature/LocationPingWorkingHoursTest.php`; fixture jam pada tes ping lama bila perlu.

- [x] Tambahkan tes batas jam UTC/WIB, spoof timestamp, replay, tanpa timestamp, pemulihan pagi, dan pengecualian audit yang terbatas.
- [x] Jalankan tes dan buktikan gagal karena ping masih disimpan di luar jam.
- [x] Implementasikan gate recorder sebelum transaksi, respons 422, dan pengecualian audit khusus.
- [x] Jalankan tes terkait serta suite backend; periksa kontrak mobile 422 tanpa perubahan source mobile.
- [x] Review patch, buat ZIP tiga file backend beserta panduan/checksum, verifikasi isi dan hash.
- [x] Catat persetujuan/deployment sebelumnya dan perubahan baru; segarkan laporan/snapshot/salinan referensi tanpa mengubah index/HEAD.
