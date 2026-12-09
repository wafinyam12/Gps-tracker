# Mobile production 1.1.7 — 1 Desember 2026

## Tujuan

Sales Daily Android memakai API `https://crm.juraganatap.com/api/v1`. APK baru memakai versi `1.1.7`, Android versionCode `11`, dan EAS channel `production`.

## OTA untuk APK yang sudah terpasang

Kedua OTA Android diterbitkan pada branch/channel `staging` menggunakan EAS environment `production`:

| Runtime APK lama | Update group | Android update ID |
| --- | --- | --- |
| 1.1.5 | [b2f74d69-b3a0-4a7f-94ce-135773af48c5](https://expo.dev/accounts/nyma/projects/sales-daily/updates/b2f74d69-b3a0-4a7f-94ce-135773af48c5) | `01a22ff4-eba8-7afd-bd94-39931154d15b` |
| 1.1.6 | [d2768455-0445-44f9-8799-2620cb88fbd7](https://expo.dev/accounts/nyma/projects/sales-daily/updates/d2768455-0445-44f9-8799-2620cb88fbd7) | `01a22ff6-5c44-7f6e-8a66-1e541e752b01` |

Bundle OTA berisi URL API production. APK lama akan mulai menggunakannya setelah update Expo diunduh dan diterapkan pada pembukaan aplikasi berikutnya.

## APK baru

- [Unduh APK production 1.1.7](https://expo.dev/artifacts/eas/XZbi6aen1USmxOeWXNpTD0TeizDBoL00WokiiPUodFE.apk) — build `FINISHED`, Android versionCode `11`, sekitar 138 MB.
- [Halaman build EAS](https://expo.dev/accounts/nyma/projects/sales-daily/builds/a604c232-0e92-49cd-a2f7-8eed34f28379) untuk QR instalasi, status, dan log build.
- Build profile: `production`, Android `apk`, EAS environment `production`, channel `production`.
- Android package ID dan EAS signing tetap sama dengan APK staging agar instalasi baru dapat memperbarui app terpasang.
- EAS menyelesaikan build, dan tautan APK merespons HTTP 200 dengan ukuran `137778479` byte. Pemasangan, login, serta alur visit pada perangkat production belum diperiksa.

## Pemasangan oleh sales

1. Saat app lama masih terbuka, sinkronkan seluruh kunjungan/foto yang tertunda dan cek statusnya di CRM. Selesaikan draft offline yang masih dibutuhkan.
2. Unduh APK production dari tautan di atas.
3. Pasang APK di atas app yang sudah terpasang untuk mempertahankan data lokal. Jika memilih uninstall terlebih dahulu, pastikan langkah 1 selesai: uninstall menghapus database terenkripsi, antrean foto/kunjungan, dan draft lokal.
4. Buka app, masuk dengan akun production, lalu pastikan data dan kunjungan baru muncul di CRM production.

Sebelum dibagikan ke seluruh sales, pasang APK pada satu perangkat dan periksa login, izin lokasi/kamera, satu visit uji yang sah, serta sinkronisasi offline sesuai prosedur operasional tim.

## Pemeliharaan berikutnya

OTA untuk APK production harus diterbitkan ke branch `production` dengan EAS environment `production` dan runtime `1.1.7`. APK lama di branch `staging` menggunakan runtime `1.1.5` atau `1.1.6` sampai semua pengguna pindah.

Selama APK lama masih dipakai, channel `staging` melayani pengguna yang sudah diarahkan ke API production. Jangan terbitkan OTA eksperimen ke branch ini sampai semua pengguna lama sudah pindah ke APK production.

## Koreksi sampel GPS 404 — 1 Desember 2026

Pemasangan APK 1.1.7 di atas APK staging mempertahankan antrean lokasi terenkripsi. ID visit yang dibuat di staging dapat tidak ada di production, sehingga `POST /api/v1/visits/{visitLog}/samples` mendapat 404. Ping lokasi umum tetap dapat berhasil dengan 201. Sebelumnya antrean sampel terus mencoba ID visit yang sama setiap ada pembaruan lokasi.

OTA koreksi menandai antrean visit yang mendapat 404 sebagai terblokir, menghentikan percobaan ulang, mengakhiri status visit aktif lokal yang salah, dan mempertahankan sampel GPS untuk pemeriksaan. OTA Android yang diterbitkan:

| Runtime | Channel | Update group |
| --- | --- | --- |
| 1.1.5 | staging | [373eafce-ebc8-45d6-b600-013e6a8b617a](https://expo.dev/accounts/nyma/projects/sales-daily/updates/373eafce-ebc8-45d6-b600-013e6a8b617a) |
| 1.1.6 | staging | [89cf0ece-9425-4a7a-b5a0-f421818fc0f6](https://expo.dev/accounts/nyma/projects/sales-daily/updates/89cf0ece-9425-4a7a-b5a0-f421818fc0f6) |
| 1.1.7 | production | [e0ec417c-6393-48a0-9df4-91f6b2a76f33](https://expo.dev/accounts/nyma/projects/sales-daily/updates/e0ec417c-6393-48a0-9df4-91f6b2a76f33) |

Untuk perangkat yang sudah memakai APK 1.1.7, tutup dan buka app dua kali saat online agar OTA diunduh dan diterapkan, lalu cek bahwa 404 sampel GPS berhenti di audit CRM. Sampel dari visit staging tidak dapat otomatis ditautkan ke visit production yang tidak ada. Jangan uninstall perangkat yang masih menyimpan data offline penting sebelum status kunjungan/fotonya dipastikan.

## OTA target harian — disiapkan 7 Desember 2026

Status: bundle Android runtime **1.1.7** sudah berhasil diekspor ke `tmp/daily-target-ota-117` dengan API `https://crm.juraganatap.com/api/v1`. OTA ini **belum diterbitkan**.

- Form target memakai isian awal Senin–Jumat 7, Sabtu 2, Minggu 0 berdasarkan tanggal mulai.
- Nilai yang sudah diedit manager dipertahankan ketika tanggal diganti. Target khusus tetap berlaku sama untuk seluruh tanggal dalam rentang yang dipilih.
- Keterangan default pilot 5 dihapus. Target 0 dapat diisi untuk hari libur.
- Ringkasan target tetap memakai nilai dari API; OTA tidak mengganti data target di server.

Terapkan backend sesuai [panduan target harian](../reference/target-range-api.md#penerapan-default-mingguan-7-desember-2026) sebelum menerbitkan OTA: resolver target 7/2/0, validasi target manual 0–100, dan migration penyesuaian target otomatis harus tersedia. Sertakan `app/Models/VisitLog.php` bila sekaligus menerapkan koreksi WIB dari pekerjaan ini.

Setelah backend siap dan publikasi disetujui, gunakan branch `production`, environment `production`, platform `android`, runtime tetap `1.1.7`. Bundle lokal yang telah diperiksa dapat diterbitkan dengan:

```bash
eas update --branch production --environment production --platform android --skip-bundler --input-dir ../tmp/daily-target-ota-117 --message "Daily targets: weekdays 7, Saturday 2, Sunday off - runtime 1.1.7" --non-interactive
```

Perintah dijalankan dari `gps-tracker-mobile`. APK lama runtime 1.1.5/1.1.6 pada channel `staging` tidak menerima OTA runtime 1.1.7 ini.

## Ping lokasi — disiapkan 8 Desember 2026

Status: belum dipublikasikan. Bundle Android terbaru ada di **`tmp/location-ping-ota-117-final`**, runtime 1.1.7, API production `https://crm.juraganatap.com/api/v1`. Bundle ini mencakup target harian 7/2/0 dan pengaturan ping baru; gunakan bundle ini untuk rilis gabungan setelah semua backend siap. Folder `tmp/location-ping-ota-117` adalah ekspor sebelum perbaikan terakhir dan tidak dipakai untuk rilis.

Upload rutin tersebar dengan startup jitter, interval bergerak/diam, satu pengiriman aktif, retry terbatas, dan UUID yang dipertahankan saat retry. Sampel visit satu menit dan aksi check-in/checkout memakai jalur yang terpisah. [Panduan penerapan dan QA](../operations/location-ping-delivery.md) memuat migration yang harus diterapkan sebelum controller baru dan OTA.

Verifikasi lokal: 97 tes mobile dan 148 tes backend (839 assertions) lolos; export Android berhasil. Ada peringatan module-type Node dan 16 deprecation PHPUnit yang sudah ada. Belum ada hasil QA HP atau load test staging untuk perubahan ini.

Bundle final: `_expo/static/js/android/index-f780c835926e9d7b752e741cffb8fcc7.hbc`; SHA-256 `7333F1E033E05372E4436BB849832CE7ADBF06D4080EC5A3589080FC266F91BE`.

Setelah backend dan QA siap serta publikasi diotorisasi, jalankan dari `gps-tracker-mobile`:

```bash
eas update --branch production --environment production --platform android --skip-bundler --input-dir ../tmp/location-ping-ota-117-final --message "Smooth routine location pings and daily targets 7/2/0 - runtime 1.1.7" --non-interactive
```
