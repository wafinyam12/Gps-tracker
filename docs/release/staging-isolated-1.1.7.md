# Sales Daily Staging 1.1.7

Disiapkan 8 Desember 2026. Pengguna mengunggah backend ke staging sendiri. Belum ada deployment backend atau publikasi OTA yang dilakukan dari workspace ini.

Setelah penataan source, mobile staging berada di `D:\sales daily staging\gps-tracker-mobile`; source `D:\gps tracker\gps-tracker-mobile` khusus production. Lihat [catatan perbedaan dan persetujuan](staging-to-production.md). Fitur tetap dipertahankan pada kedua source sesuai pilihan pengguna.

APK selesai dibuat dan diverifikasi. [Unduh Sales Daily Staging 1.1.7](https://expo.dev/artifacts/eas/i6SycJ40qRV9o47PIg6i1JJVmiXmYMMzaQVsho6SSeI.apk); lihat [catatan artifact dan checksum](staging-isolated-1.1.7-verification.md) untuk rincian verifikasi.

## Identitas aplikasi baru

| Pengaturan | Nilai |
| --- | --- |
| Nama di HP | Sales Daily Staging |
| API | `https://crm-sales.utomo-dev.xyz/api/v1` |
| Android package | `xyz.utomodev.salesdaily.stagingtest` |
| Versi / versionCode | `1.1.7` / `1` |
| Runtime OTA | `staging-1.1.7` |
| EAS channel dan branch | `staging-test` |
| Build profile / environment | `staging` / `preview` |
| Build EAS | [Status dan unduhan APK](https://expo.dev/accounts/nyma/projects/sales-daily/builds/f9415056-03f6-4452-bbde-41fd480e338b) |

APK dapat dipasang berdampingan dengan Sales Daily yang sudah dipakai sales. Penyimpanan akun, foto offline, dan database lokal terpisah oleh package Android. App production tetap memakai package `xyz.utomodev.salesdaily.staging`, versionCode 11 dan channel production. Channel lama bernama `staging` melayani APK yang diarahkan ke production; gunakan hanya `staging-test` untuk aplikasi baru ini.

Source staging sudah mencakup target default 7/2/0, perbaikan timestamp WIB, scheduler ping yang tersebar, dan UUID untuk retry. Kelancaran/baterai serta alur lengkap perlu diuji pada perangkat nyata setelah backend siap.

## Upload backend ke Hostinger

Paket ZIP memuat seluruh source backend terkini beserta assets publik, migration, dan skrip PHP load test. ZIP tidak memuat `vendor`, `.env`, database, storage pengguna, atau cache konfigurasi. File `deployment-manifest.json` berisi checksum setiap source. `.env.example` hanya contoh dan tidak menggantikan `.env` server.

1. Gunakan root project **staging** tempat file `artisan` berada, yaitu folder `crm-sales` pada domain staging. Document root website tetap mengarah ke folder `public` project tersebut.
2. Pertahankan `.env`, APP_KEY, `storage`, `vendor`, dan symlink `public/storage` yang sudah ada. Pastikan database pada `.env` merupakan database staging. Simpan backup staging sebelum menjalankan migration.
3. Aktifkan maintenance staging dengan `php artisan down`, kemudian upload/extract isi ZIP ke root project itu sehingga `app`, `config`, `database`, dan `routes` berada di samping `artisan`. Jangan membuat folder backend tambahan di dalamnya.
4. Sesuaikan nilai berikut pada `.env` staging yang sudah ada. Jangan mengganti APP_KEY atau menyalin kredensial production.

```dotenv
APP_NAME="Sales Daily Staging"
APP_ENV=staging
APP_DEBUG=false
APP_TIMEZONE=UTC
APP_URL=https://crm-sales.utomo-dev.xyz
DB_PERSISTENT=true
```

Simpan timezone aplikasi UTC; format kunjungan dan target WIB ditangani kode yang sesuai. Konfigurasi MySQL, SAP, dan penyimpanan foto tetap memakai konfigurasi staging yang benar. `DB_PERSISTENT` menyediakan penggunaan ulang koneksi PDO; hasilnya pada worker Hostinger masih perlu diuji.

Setelah upload dan pengaturan `.env`, jalankan dari root Laravel staging:

```bash
php artisan config:clear
php artisan tinker --execute='dump(app()->environment(), config("app.url"), DB::connection()->getDatabaseName());'
php artisan migrate:status
```

Pastikan output menunjukkan `staging`, URL staging, dan **nama database staging** sebelum melanjutkan:

```bash
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
php artisan queue:restart
php artisan up
```

Migration pending mencakup audit request API, penyesuaian default target 7/2/0, dan identitas pengiriman ping. Jangan menjalankan `migrate:fresh` atau `db:seed` pada database yang berisi data uji yang hendak dipertahankan. Jika `composer.lock` server berbeda dari paket, sesuaikan `vendor` dengan `composer install --no-dev --optimize-autoloader` sebelum menjalankan Artisan; Node tidak diperlukan di hosting untuk perubahan ini karena assets publik sudah ada dalam ZIP.

## Pemeriksaan setelah backend siap

Pasang APK **Sales Daily Staging**, masuk memakai akun staging, kemudian uji login, target 7/2/0, waktu WIB, satu kunjungan/foto/checkout, offline lalu online, dan ping ketika bergerak/diam. Cek data masuk hanya pada CRM staging. Untuk mengukur kapasitas, gunakan [runbook load test](../operations/location-load-test.md); konfigurasi hosting sebelumnya masih menghasilkan 11 kegagalan dari 150 request pada run berulang.

Token dummy lama berlaku 24 jam; buat fixture baru bila sudah kedaluwarsa:

```bash
php artisan loadtest:location-users --count=50
php tools/loadtest/location-ping.php --tokens="storage/app/private/location-loadtest-RUN_ID_BARU.json" --users=5 --rounds=1
php tools/loadtest/location-ping.php --tokens="storage/app/private/location-loadtest-RUN_ID_BARU.json" --users=50 --rounds=3 --pause-ms=10000
```

Gunakan path JSON yang benar-benar dicetak command persiapan, bukan contoh literal `RUN_ID_BARU`. Cleanup menggunakan run ID persiapan: `php artisan loadtest:location-users --cleanup=RUN_ID_BARU`.

## Build/OTA berikutnya

Dari **`D:\sales daily staging\gps-tracker-mobile`**, build APK baru dengan profile `staging`. Profile `preview` juga mewarisi varian staging ini. Folder `D:\gps tracker\gps-tracker-mobile` tidak lagi menyediakan profile staging. Dari source staging, gunakan PowerShell:

```powershell
cd 'D:\sales daily staging\gps-tracker-mobile'
$env:APP_VARIANT='staging'
$env:EXPO_PUBLIC_API_BASE_URL='https://crm-sales.utomo-dev.xyz/api/v1'
$env:EAS_NO_VCS='1'
$env:EAS_PROJECT_ROOT='D:\sales daily staging'
npx.cmd expo config --type public
# Bila hendak membuat APK baru:
# npx.cmd eas-cli build --platform android --profile staging
```

OTA untuk APK staging baru harus memakai varian staging, branch `staging-test`, environment `preview`, dan runtime `staging-1.1.7`. Tidak ada OTA yang dipublikasikan sebagai bagian pembuatan APK ini. EAS project tetap sama dengan production, sementara package, channel, runtime, dan signing credential aplikasi staging dibuat terpisah.
