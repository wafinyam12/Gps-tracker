# Rilis Production Mobile 1.1.7

## Intent

Siapkan satu build Android Sales Daily versi 1.1.7 yang memakai API CRM production dan dapat dibagikan ke sales sebagai APK. Kirim juga OTA ke APK lama dengan runtime 1.1.5 dan 1.1.6 agar pengguna lama memakai API production sebelum pemasangan APK baru.

## Approaches

- **Build APK production baru dan OTA untuk pengguna lama (dipilih):** APK memakai profile/channel `production` dan runtime 1.1.7. Dua OTA pada branch `staging` melayani runtime 1.1.5 dan 1.1.6 yang telah terpasang.
- Hanya build APK: pengguna lama tetap memakai API staging sampai APK baru dipasang.
- AAB melalui Google Play: cocok jika distribusi menggunakan Play Store, tetapi bukan file yang dipasang langsung dari tautan APK.

## Scope dan keputusan

- Naikkan versi aplikasi ke `1.1.7`; gunakan Android `versionCode` berikutnya (`11`).
- Atur profile EAS `production` agar membuat APK installable, memakai `https://crm.juraganatap.com/api/v1`, channel `production`, dan environment production.
- Pertahankan Android package ID, EAS project, dan signing yang ada agar build dapat memperbarui instalasi sebelumnya bila diperlukan.
- Terbitkan OTA JavaScript untuk runtime 1.1.5 dan 1.1.6 ke branch `staging`, menggunakan URL API production. Kembalikan konfigurasi runtime ke policy `appVersion` sesudah OTA 1.1.5.
- Build satu APK production. Serahkan tautan build kepada pemilik proyek; pengiriman ke sales dilakukan kemudian.

## Batasan dan risiko

- Uninstall menghapus seluruh data aplikasi lokal, termasuk antrean kunjungan/foto dan draft offline yang belum tersinkron. Sales harus menyelesaikan sinkronisasi dan memeriksa kunjungan tertunda sebelum uninstall.
- OTA pada channel staging akan membuat APK lama berkomunikasi dengan API production setelah update diterima. Antrean offline yang belum tersinkron dapat diarahkan ke production; selesaikan dan periksa antrean tersebut sebelum rollout.
- Bundel OTA hanya boleh memakai JavaScript yang kompatibel dengan native code kedua runtime lama. Jika kompatibilitas tidak dapat dibuktikan, jangan menerbitkan OTA yang tidak aman.
- Perubahan endpoint API dibundel ke APK. Perubahan native berikutnya tetap memerlukan build baru; OTA hanya untuk JavaScript yang kompatibel dengan runtime.
- Periksa konfigurasi Expo, endpoint hasil bundling, runtime OTA, dan hasil build EAS sebelum menyatakan rilis siap.

## Non-goals

- Mengubah backend, package ID, fitur mobile, menyiapkan Google Play listing, atau mengirim APK langsung ke sales.
