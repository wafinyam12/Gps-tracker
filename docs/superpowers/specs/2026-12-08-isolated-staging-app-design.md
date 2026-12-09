# Aplikasi staging terpisah

Permintaan pengguna: buat aplikasi khusus staging dengan API `https://crm-sales.utomo-dev.xyz/api/v1`; pengguna akan mengunggah backend sendiri ke staging.

Gunakan source mobile yang sama dengan varian build khusus. Menyalin seluruh source akan membuat perbaikan GPS/target mudah berbeda; mengganti endpoint APK yang dipakai sales akan memindahkan data operasional ke staging. Varian terpisah memenuhi permintaan dan dapat dipasang berdampingan.

- Nama: **Sales Daily Staging**.
- Android package baru: `xyz.utomodev.salesdaily.stagingtest`.
- Versi aplikasi: 1.1.7, versionCode awal 1 untuk package baru.
- EAS channel baru: `staging-test`; runtime `staging-1.1.7`; environment EAS `preview`.
- Profile `staging` memilih varian ini dan endpoint staging secara eksplisit. Profile `preview` mewarisi profile staging. Profile production mempertahankan identitas dan runtime yang ada.
- Konfigurasi menolak varian staging jika endpoint public yang akan dibundel tidak persis endpoint staging. Channel lama `staging` tetap melayani APK yang telah diarahkan ke production dan tidak diubah.
- Build Android APK melalui EAS project yang sudah terhubung. Tidak mempublikasikan OTA atau mengunggah backend ke server.
- Paket backend berisi seluruh source terkini, file publik yang diperlukan, dan skrip load test PHP; tidak menyertakan `.env`, database, storage pengguna, cache konfigurasi, vendor, atau credential. Pertahankan `.env`, APP_KEY, vendor yang sesuai composer.lock, dan data storage di server.

Validasi: tes konfigurasi varian dan penolakan endpoint silang, seluruh tes mobile, resolusi config Expo yang sebenarnya, pemeriksaan archive EAS, status build EAS sampai selesai, serta package/runtime/channel pada artifact APK bila alat tersedia. Panduan backend menetapkan APP_ENV staging, APP_DEBUG false, APP_URL staging dan database staging yang benar, kemudian migration dan cache sesuai urutan.
