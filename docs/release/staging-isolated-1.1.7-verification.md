# Artifact Sales Daily Staging 1.1.7

Build EAS `f9415056-03f6-4452-bbde-41fd480e338b` selesai dengan status **FINISHED** pada 8 Desember 2026.

- [Unduh APK staging](https://expo.dev/artifacts/eas/i6SycJ40qRV9o47PIg6i1JJVmiXmYMMzaQVsho6SSeI.apk).
- [Halaman build dan QR instalasi](https://expo.dev/accounts/nyma/projects/sales-daily/builds/f9415056-03f6-4452-bbde-41fd480e338b).
- Salinan APK lokal: `tmp/SalesDailyStaging-1.1.7.apk`.
- Ukuran APK: 137,787,063 byte.
- SHA-256 APK: `9e22b45218cc5f1e0e51e830df1372d619859fcc5c260c1f14d86382b258b2b9`.

## Pemeriksaan APK yang diunduh

Binary AndroidManifest dan resources APK menunjukkan package `xyz.utomodev.salesdaily.stagingtest`, versionName1.1.7, versionCode1, nama Sales Daily Staging, runtime `staging-1.1.7`, channel `staging-test`, dan debuggable false. Bundle Hermes memuat `https://crm-sales.utomo-dev.xyz/api/v1`; hostname API production `crm.juraganatap.com` tidak ditemukan dalam bundle.

Metadata build EAS cocok dengan package/runtime/channel tersebut. Signing credential baru dibuat untuk package staging di EAS; private keystore tidak diekspor. Pemeriksaan lokal ini tidak merupakan audit kriptografis signer atau uji pemasangan pada HP.

101 tes mobile lolos, termasuk empat tes varian. Resolusi konfigurasi Expo asli untuk staging dan production diperiksa. Identity production tetap seperti sebelumnya. Satu request tanpa autentikasi ke API staging melalui HTTPS mendapat HTTP401 sebagaimana diharapkan. Belum ada pengujian login/kunjungan dengan APK baru atau deployment backend yang dilakukan oleh agent.

## Paket backend yang diserahkan

- File: `tmp/sales-daily-backend-staging-20261208-105537.zip`.
- Ukuran: 337,897 byte; 187 entry.
- SHA-256: `39dcdfda23b4f5a02e73c710e594ef9925b4f39f571b8bfd0c000994680110c5`.
- Seluruh 186 checksum source yang ada dalam `deployment-manifest.json` sesuai dengan isi ZIP.
- Tidak ada `.env` server, storage pengguna, vendor, node_modules, database, atau cache konfigurasi dalam paket. `.env.example` hanya berisi template.
- ZIP merupakan snapshot backend yang sudah diserahkan ketika APK masih dikompilasi. Panduan di dalamnya mempunyai tautan halaman build EAS yang kini sudah selesai; isi source backend tidak berubah setelah snapshot tersebut.

Ikuti [panduan upload staging](staging-isolated-1.1.7.md). Backend source pada paket ini sama dengan yang sebelumnya lulus 148 tes/839 assertions; task varian staging ini tidak mengubah kode backend. Pengguna mengunggah backend dan menjalankan migration sendiri. Tidak ada OTA atau perubahan server production yang dilakukan.
