# Catatan persetujuan dan perbedaan staging → production

Diperbarui 11 Desember 2026. Dokumen ini adalah catatan yang dipelihara manual; laporan diff otomatis berada pada file terpisah.

## Keputusan pengguna

Pengguna menetapkan `D:\gps tracker` sebagai source production dan memilih: **hanya konfigurasi aplikasi staging yang dipisahkan; fitur WIB, target harian 7/2/0, dan optimisasi ping tetap berada pada source production**. Penataan ini tidak mengembalikan fitur tersebut ke versi lama dan tidak mengubah server production.

| Komponen | Production | Staging |
| --- | --- | --- |
| Backend source | `D:\gps tracker\gps-tracker` | `D:\sales daily staging\gps-tracker` |
| Mobile source | `D:\gps tracker\gps-tracker-mobile` | `D:\sales daily staging\gps-tracker-mobile` |
| API mobile | `https://crm.juraganatap.com/api/v1` | `https://crm-sales.utomo-dev.xyz/api/v1` |
| Nama aplikasi | Sales Daily | Sales Daily Staging |
| Android package | `xyz.utomodev.salesdaily.staging` | `xyz.utomodev.salesdaily.stagingtest` |
| Version / versionCode | `1.1.7` / `11` | `1.1.7` / `1` |
| Runtime OTA | policy `appVersion`, saat ini `1.1.7` | `staging-1.1.7` |
| Profile build | `production` saja | `staging`, `preview` |
| Channel | `production` | `staging-test` |
| EAS environment | `production` | `preview` |

Package production tetap berakhiran `.staging` karena sudah digunakan APK production yang terpasang. Nama itu bukan alasan untuk mengganti package production. Channel lama bernama `staging` juga melayani APK lama yang telah diarahkan ke production; jangan gunakan channel lama tersebut untuk aplikasi staging baru.

## Hasil perbandingan source

Angka berikut adalah baseline penataan pada 8 Desember 2026. Laporan otomatis yang ditautkan di bawah diperbarui setiap menjalankan script dan menjadi acuan untuk perubahan selanjutnya.

- [Diff backend](staging-backend-diff.md): **182 file sama persis**. Tidak ada perbedaan fitur backend. Satu tambahan di folder staging adalah `tools/loadtest/location-ping.php`, alat pengujian staging.
- [Diff mobile](staging-mobile-diff.md): **134 file sama**, delapan record berbeda karena konfigurasi lingkungan, README, dan penggantian tes production/staging. Tidak ada fitur WIB/target/ping yang dibuang dari production.
- File `.env` privat, dependency terpasang, data storage, cache dan metadata ZIP tidak dijadikan diff fitur. `.env.example` adalah template publik.

Perbedaan mobile yang dipertahankan: `.env.example`, `README.md`, `app.config.js`, `app.json`, `eas.json`, URL tetap pada `src/api/environment.js`, serta `tests/productionConfig.test.mjs` versus `tests/stagingConfig.test.mjs`. API client dan logika autentikasinya sama pada kedua source. Git dapat menampilkan dua tes itu sebagai rename, sehingga jumlah baris status tidak selalu sama dengan jumlah file pada `git diff --stat`.

`app.config.js` masing-masing menolak varian atau endpoint lingkungan lain. URL runtime kini dikunci melalui `src/api/environment.js`, termasuk nilai API publik yang sesuai pada `.env` lokal. Nilai `.env` backend/server dan data pengguna tidak diubah. URL API tidak lagi bergantung pada substitusi environment Metro.

## Daftar perubahan yang disetujui

Persetujuan pada tabel berarti persetujuan implementasi/source yang terlihat di percakapan. Kolom ini tidak berarti deployment server atau OTA sudah dilakukan. Hasil staging pada HP dan bukti deployment dicatat terpisah.

| ID | Perubahan | Persetujuan/source | Verifikasi | Status server/rilis |
| --- | --- | --- | --- | --- |
| GIT-COMMIT-20261211-01 | Simpan seluruh perubahan CRM, tes, dokumentasi, dan laporan lokal pada branch main serta staging | Instruksi lanjutan pengguna "commit aja semuanya" pada 11 Desember, setelah status kedua working tree dijelaskan | Diff check dan daftar file sebelum commit; verifikasi commit serta working tree kedua checkout sesudah commit; hasil tes transfer tetap berlaku karena kode tidak berubah | Commit lokal pada kedua branch; tanpa push GitHub, deployment server, migration, atau OTA |
| STAGING-SYNC-20261211-01 | Bawa perubahan CRM terakhir: sync katalog SAP manual dan pencarian Sales, beserta tes/dokumentasi, ke source staging | Pengguna meminta hasil perubahan terakhir dipindahkan ke folder staging untuk melanjutkan pengembangan fitur pada 11 Desember | 13 file cocok SHA-256; 13 tes JavaScript staging lulus; enam pemeriksaan sintaks PHP dan diff check lulus; konfigurasi, HEAD dan index kedua checkout tetap | Sinkronisasi source lokal selesai; source production dipertahankan; belum push, deployment server, UAT staging live, atau OTA |
| CRM-SAP-SEARCH-20261210-01 | Pencarian nama/cabang/kode SAP pada dropdown Sales untuk sync dan filter Master Toko | Pengguna meminta tambahan search karena lebih dari 50 akun Sales pada 10 Desember | 13 tes JavaScript dan 198 tes backend / 1.096 assertions lulus; keyboard/klik/no-result serta pemisahan teks pencarian dari pilihan sync diuji | Patch dua file disiapkan lokal; pencarian belum dipasang pada server; tanpa migration/config/OTA |
| CRM-SAP-SYNC-20261210-01 | Tombol sync SAP langsung pada Master Toko, untuk semua Sales atau satu Sales, serta filter pemilik customer | Pengguna meminta implementasi di CRM agar perubahan assignment SAP masuk tanpa menunggu scheduler/antrean atau Sales membuka aplikasi | 198 tes backend / 1.096 assertions, 5 tes JavaScript; smoke HTTP lokal empat akun dengan SAP fake; review independen dan regresi batas cabang/identitas/kode `0` | Source production lokal dan paket backend siap; belum dipasang/deploy; tidak perlu migration, konfigurasi baru, atau OTA |
| GIT-PUSH-20261209-01 | Terbitkan main/staging ke GitHub dan arsipkan nama branch remote legacy yang bertabrakan | Instruksi lanjutan pengguna “oke sekarang push” | Push atomic tanpa force berhasil; SHA remote kedua branch cocok lokal; tip legacy tetap sama | Source sudah di GitHub; tidak menjalankan deployment server atau OTA |
| GIT-BASELINE-20261209-01 | Source terkini menjadi main; staging menjadi linked worktree dengan fitur yang sama dan konfigurasi staging terpisah | Pengguna memilih lokal saja serta mengizinkan perapian folder staging dan backup | 224 file backend dan 140 file mobile bersama cocok; 108 tes mobile per checkout dan 9 tes alat; clean export staging memuat API yang benar | Tahap penataan lokal selesai; publikasi berikutnya dicatat pada GIT-PUSH-20261209-01 |
| GPS-HOURS-20261209-01 | Simpan ping rutin hanya 07:30 sampai sebelum 18:00 WIB; tolak di luar jam dengan validasi terminal | Pengguna meminta validasi backend pada 9 Desember untuk mengurangi penyimpanan ping malam | 185 tes backend / 1.007 assertions; 10 tes kompatibilitas scheduler mobile; batas jam, replay dan audit diuji | Patch tiga file disiapkan; belum dipasang pada production; tidak perlu migration atau OTA |
| SAP-FIX-20261209-01 | Perbaiki cache/assignment SAP, duplikasi antrean, kegagalan sync, serta refresh daftar mobile | Pengguna meminta implementasi dan OTA pada 9 Desember; cakupan source production | 170 tes backend / 924 assertions; 108 tes mobile; regresi dua koneksi MySQL dan cache database | Mobile terbit pada runtime 1.1.5/1.1.6/1.1.7; pengguna mengonfirmasi backend sudah dipindah/dipasang dan aman pada 9 Desember |
| REL-20261209-01 | Rilis gabungan fitur yang sudah disetujui: WIB, target 7/2/0, GPS, dan perbaikan customer | Pengguna secara eksplisit memilih seluruh perbaikan yang sudah disetujui beserta backend yang dibutuhkan | Tiga clean-cache export; manifest dan bundle unduhan Expo cocok hash/API; staging-test tetap terpisah | OTA terbit pada 9 Desember; paket backend dikonfirmasi sudah dipasang dan aman oleh pengguna; output migration server tidak diberikan |
| SAP-AUDIT-20261208-01 | Audit antrean, cache, dan perpindahan customer antar-Sales untuk sekitar 50 akun | Pengguna meminta pemeriksaan; implementasi berikutnya dicatat pada SAP-FIX-20261209-01 | API `NEW_JATENG/538` berisi 62 customer termasuk `C00000487`; empat celah direproduksi lokal dengan SQLite memory dan HTTP fake; pengguna mengonfirmasi customer tampil pada 9 Desember | Kasus customer pulih setelah pemrosesan antrean; tindak lanjut kode dan pemasangan paket dicatat pada SAP-FIX/REL-20261209-01 |
| SAP-OPS-20261208-01 | Sinkronisasi langsung katalog akun production 52 / SAP 542 | Pengguna menjalankan operasi terarah melalui SSH; tidak ada perubahan source | Output pengguna: SAP 37; MySQL 35 menjadi 37; tidak ada CardCode SAP yang hilang; worker manual menyelesaikan 10 job | Katalog akun pulih; eksekusi worker manual terbukti; worker otomatis dan sisa backlog belum diverifikasi |
| ENV-20261208-01 | Pisahkan konfigurasi mobile production dan staging, termasuk folder source | Disetujui pengguna; selesai lokal | 101 tes pada tiap source mobile; guard menolak endpoint silang | Tidak melakukan build baru, OTA, atau deployment server pada penataan ini |
| ENV-20261208-02 | Kunci API runtime pada file konfigurasi masing-masing source; API client tetap sama | Bagian penataan konfigurasi yang diminta pengguna | Tes config dan export dengan cache bersih; URL dari environment lain diperiksa dalam bundle | Tidak menerbitkan export percobaan atau OTA |
| WIB-20261207-01 | Waktu check-in/check-out mengikuti interpretasi WIB yang benar | Disetujui; ada pada kedua source backend | `VisitTimestampTest`, termasuk UTC/offset/null | Server belum diverifikasi dari source lokal ini |
| TARGET-20261207-01 | Default Senin–Jumat 7, Sabtu 2, Minggu 0; target manual 0 didukung | Disetujui; ada pada kedua source | Tes default kalender, API range, migration, dan presentasi mobile | Periksa migration serta dashboard/form pada staging sebelum rilis |
| GPS-20261208-01 | Ping tersebar, satu upload aktif, retry terbatas, UUID tetap saat retry, snapshot lokasi tidak mundur | Disetujui; kode tetap ada pada production dan staging | Tes scheduler, replay, per-user identity, timestamp ordering; backend sebelumnya 148 tes/839 assertions lolos | Uji HP/baterai dan kapasitas staging setelah penerapan belum dibuktikan |
| MYSQL-20261208-01 | Opsi penggunaan ulang koneksi PDO melalui `DB_PERSISTENT` | Disiapkan untuk diagnosis; source tersedia di kedua backend | 3 skenario koneksi MySQL lokal | Efektivitas worker Hostinger masih perlu diukur; jangan anggap HTTP500 sudah terselesaikan |
| LOAD-20261207-01 | Akun dummy dan alat load test PHP | Disetujui untuk pengujian staging | Fixture/cleanup dan harness alat telah diuji | Pemakaian khusus staging/local; bukan fitur sales yang perlu dipromosikan |
| SEC-PLAN-20261208-01 | Rekomendasi WAF, lifecycle token, dan kunci per perangkat | Dokumentasi/rencana, belum implementasi autentikasi baru | Penilaian kode dan rujukan OWASP | Tidak ada private key/API key bersama yang ditanam ke APK |

Run staging terdahulu `32885550890c` mencatat 139/150 sukses dan 11 kegagalan pembukaan koneksi MySQL pada autentikasi. Hasil tersebut mendahului penerapan aplikasi baru dan tetap menjadi catatan kapasitas yang belum terselesaikan, bukan bukti bahwa aplikasi baru sudah gagal atau sudah berhasil di hosting.

### File utama per perubahan

- **WIB:** backend `app/Models/VisitLog.php`; regression `tests/Unit/VisitTimestampTest.php`.
- **Target:** backend `app/Models/DailyTarget.php`, `app/Services/Visits/VisitAnalyticsService.php`, `app/Http/Controllers/Api/DailyTargetController.php`, migration `2026_12_07_000000_adjust_automatic_daily_target_defaults.php`; mobile `src/utils/targetRangePresentation.js` dan `src/screens/spv/TargetRangeScreen.js`, beserta tesnya.
- **GPS:** backend `app/Services/LocationPingRecorder.php`, `app/Http/Controllers/Api/LocationController.php`, `app/Models/LocationPing.php`, migration `2026_12_08_000000_add_delivery_identity_to_location_pings.php`; mobile `src/utils/locationPingSchedulerCore.js`, `locationPingScheduler.js`, `backgroundTracker.js`, `visitSampleQueueCore.js`, dan `src/hooks/useLocationTracker.js`, beserta tes.
- **MySQL:** backend `config/database.php`, template `.env.example`, regression `tests/Feature/MySqlPersistentConnectionTest.php`. Default konfigurasi source tetap opt-in; perubahan nilai server dilakukan sesuai lingkungan.
- **Load test:** backend `app/Console/Commands/LocationLoadTestUsers.php`; alat server staging `tools/loadtest/location-ping.php`. Generator membatasi host yang diizinkan; jangan memakai fixture/token pengujian sebagai data pengguna nyata.

Perubahan CRM/audit/import pengguna/cabang yang sudah ada sebelum penataan ini dipertahankan. Dokumen ini tidak mengarang persetujuan rilis baru untuk pekerjaan tersebut; status deploymentnya harus mengikuti catatan atau bukti yang sesuai.

## Git untuk memeriksa setiap update

Repository production terhubung ke `https://github.com/wafinyam12/Gps-tracker.git`. Saat penataan awal 8 Desember, branch kerja tetap `staging/sdk54-main` dan pekerjaan belum di-commit tidak dibuang. Pada 9 Desember pengguna meminta source ini dijadikan `main` dan staging menjadi checkout branch `staging`; tindak lanjut dicatat pada `GIT-BASELINE-20261209-01`. Sebelum publikasi, origin/main masih pada `d754058c6fe2b0eb58598728cbabaecb90ae53c4` (September, mobile1.1.0), yang **bukan acuan pemulihan production1.1.7 terverifikasi**. Setelah instruksi push, source terbaru diterbitkan ke origin/main dan origin/staging; bukti dicatat pada `GIT-PUSH-20261209-01`. Publikasi source tidak membuktikan kode sudah terpasang pada server.

Dua snapshot source lokal sudah dibuat pada ref khusus:

- `refs/compare/production-source`.
- `refs/compare/staging-source`.

Snapshot awal penataan: production `634b9012420d137177fd688ec3029b0697e2b700`, staging `702b26594bf0f6cc664118fb76d5624ac5828a8d`. Ref akan diperbarui ketika source berubah; gunakan `git rev-parse` atau laporan script untuk SHA terbaru. Persetujuan rilis tidak disimpulkan dari commit snapshot ini.

Ref tersebut berisi source yang disaring dan dipetakan ke prefix monorepo `gps-tracker/` serta `gps-tracker-mobile/`, bersama versi catatan persetujuan ini agar riwayatnya dapat dibaca melalui Git. Ref ini untuk membaca perbedaan; bukan branch deployment atau checkout pengembangan lengkap. `.env`, credential dan dependency tidak masuk. Pembuatan snapshot tidak mengubah HEAD, index, atau branch kerja, dan tidak melakukan push GitHub.

Dari `D:\gps tracker`, jalankan:

```powershell
# Segarkan laporan dan snapshot dari kedua folder source.
.\tools\deploy\review-staging.ps1

# Lihat ringkasan atau diff file tertentu melalui Git.
git diff --stat refs/compare/production-source refs/compare/staging-source
git diff refs/compare/production-source refs/compare/staging-source -- gps-tracker-mobile/app.config.js
git log --oneline refs/compare/staging-source
git log -p refs/compare/staging-source -- docs/release/staging-to-production.md
```

Script membutuhkan Python dan Git pada komputer lokal, bukan Node pada Hostinger. Snapshot identik tidak membuat commit baru. Snapshot baru mencatat perubahan source untuk pemeriksaan, tetapi **tidak otomatis menyatakan perubahan itu disetujui untuk production**.

Baseline source dan linked worktree lokal kini menjadi cakupan penataan `GIT-BASELINE-20261209-01`; panduan ada pada [workflow main/staging](../operations/git-main-staging.md). Untuk pekerjaan berikutnya, pilah perubahan menjadi commit fitur dan promosikan commit yang disetujui beserta migration/tes/dokumennya. Jangan merge seluruh konfigurasi staging ke production; pertahankan `src/api/environment.js` masing-masing saat memindahkan perubahan API client bersama. Push dan rilis dilakukan ketika diminta, bukan sebagai efek samping penyegaran snapshot.

Sebelum rilis, export ulang source yang benar dengan `expo export --clear` dan periksa URL di bundle. Export lokal staging pertama pada penataan ini sempat memakai substitusi environment production dari cache lama; export cache-bersih menghilangkannya, lalu konfigurasi URL dibuat tetap dalam source untuk menghindari jalur substitusi tersebut. Folder export percobaan bukan artifact rilis. Jangan memakai ulang bundle lama setelah source diubah.

## Sinkronisasi source staging

### STAGING-SYNC-20261211-01 — perubahan CRM terakhir untuk pengembangan staging

- Tanggal/alasan: 11 Desember 2026; pengguna meminta hasil perubahan terakhir dibawa ke folder staging karena akan melanjutkan pengembangan fitur di sana.
- Persetujuan/cakupan: sinkronisasi lokal dari `D:/gps tracker` ke linked worktree `D:/sales daily staging`, branch `staging`. Perubahan yang dibawa adalah `CRM-SAP-SYNC-20261210-01` dan `CRM-SAP-SEARCH-20261210-01`; persetujuan implementasi sebelumnya dipertahankan. Source production tidak dihapus atau di-reset. Tidak mencakup commit fitur, push GitHub, deployment server, atau OTA.
- Perilaku sebelum → sesudah: staging kini memiliki panel sync katalog SAP manual per Sales/semua Sales, filter pemilik customer, serta pencarian nama/cabang/kode SAP pada pilihan Sales seperti source production lokal terbaru.
- File aplikasi yang disalin: `gps-tracker/app/Http/Controllers/Web/CrmStoreController.php`, `gps-tracker/app/Services/MasterData/StoreCatalogSyncService.php`, `gps-tracker/app/Services/Sap/OutstandingReceivableService.php`, `gps-tracker/resources/views/crm/stores/index.blade.php`, `gps-tracker/routes/web.php`, dan `gps-tracker/public/js/crm-store-sync.js`.
- Tes/dokumentasi yang disalin: `gps-tracker/tests/Feature/CrmStoreCatalogSyncTest.php`, `gps-tracker/tests/js/crm-store-sync.test.mjs`, `gps-tracker/tests/js/helpers/sales-select-dom.mjs`, dua handoff `docs/release/crm-{manual-sap-catalog-sync,sales-dropdown-search}-20261210.md`, serta plan/spec `docs/superpowers/{plans/2026-12-10-crm-catalog-sync.md,specs/2026-12-10-crm-catalog-sync-design.md}`. Catatan persetujuan dan laporan pembanding diselaraskan ke salinan staging setelah verifikasi.
- Perlindungan pekerjaan lokal: staging bersih sebelum transfer; kelima file aplikasi lama cocok dengan baseline main. Hash setiap target diperiksa lagi sebelum penyalinan agar perubahan baru tidak tertimpa. Manifest hash dan backup file staging sebelumnya berada di `D:/gps tracker/tmp/staging-latest-sync-20261211/plan.json` dan subfolder `before/`.
- Migration/config: tidak ada migration atau dependency baru. Tidak menyalin `.env`, credentials, vendor, node_modules, storage, atau konfigurasi mobile. API staging tetap `https://crm-sales.utomo-dev.xyz/api/v1`, package `xyz.utomodev.salesdaily.stagingtest`, channel `staging-test`, dan runtime `staging-1.1.7`. Source mobile tidak diubah; tidak perlu export Expo untuk transfer backend ini.
- Tes lokal: **13 tes JavaScript dijalankan langsung dari backend staging dan semuanya lulus**; `node --check` lulus; enam file PHP/template/test lolos `php -l`; `git diff --check` staging lulus. Ketiga belas file transfer cocok byte/SHA-256 dengan production. Enam belas fingerprint konfigurasi kedua lingkungan, HEAD, dan index nyata kedua checkout tetap sama sebelum/sesudah transfer. PHPUnit tidak dijalankan ulang di staging karena folder vendor staging belum tersedia; hasil 198 tes/1.096 assertions pada perubahan asal adalah bukti historis production lokal, bukan eksekusi staging baru.
- UAT staging: belum dilakukan pada browser, SAP live, server, atau HP. Tes JavaScript memakai fixture DOM lokal dan bukan bukti visual/deployment.
- Git/perbandingan: laporan backend/mobile diperbarui memakai `tools/deploy/compare-sources.py`; snapshot lokal `refs/compare/production-source` dan `refs/compare/staging-source` disegarkan memakai `tools/deploy/snapshot-sources.py` melalui `tools/deploy/review-staging.ps1`. Branch main/staging dan index pengguna tidak diubah; perubahan tersedia sebagai working tree lokal staging.
- Status production/deployment: kode production lokal yang sudah disetujui tetap tersedia; task ini hanya menyinkronkan staging dan dokumentasi. Tidak mengubah status pemasangan server yang dicatat pada approval asal, tidak push, dan tidak menerbitkan OTA.
- Rollback lokal: pulihkan hanya lima file aplikasi staging lama dari subfolder `before/`; daftar file baru dan hash tersedia dalam manifest. Hindari reset seluruh checkout atau menimpa pengembangan staging selanjutnya.

### GIT-COMMIT-20261211-01 — commit seluruh perubahan lokal main dan staging

- Tanggal/alasan: 11 Desember 2026; sesudah pengguna menanyakan status Git dan diberi tahu bahwa perubahan ada di working tree kedua branch, pengguna memerintahkan "commit aja semuanya".
- Persetujuan/cakupan: commit seluruh perubahan lokal yang sudah diperiksa pada `D:/gps tracker` (main) dan `D:/sales daily staging` (staging). Ini menambahkan otorisasi commit pada sinkronisasi `STAGING-SYNC-20261211-01`; tidak mengubah persetujuan implementasi maupun status deployment fitur sebelumnya.
- Perilaku/file: simpan enam file aplikasi CRM, tiga file tes/fixture, dua handoff, plan/spec, catatan persetujuan, serta dua laporan pembanding yang sudah ada di kedua checkout. Tidak menambahkan perubahan perilaku aplikasi atau konfigurasi lingkungan pada tindak lanjut commit ini.
- Verifikasi: inventaris perubahan dan index diperiksa sebelum staging file; `git diff --check` dan `git diff --cached --check` diperiksa sebelum commit; commit terakhir dan kebersihan working tree kedua checkout diperiksa sesudah commit. Hasil transfer sebelumnya tetap berlaku: 13 tes JavaScript staging dan enam pemeriksaan sintaks PHP lulus, 13 file transfer cocok SHA-256. Tes aplikasi tidak diulang karena tidak ada perubahan kode baru. PHPUnit staging masih belum dijalankan karena vendor staging belum tersedia.
- Git: dua commit lokal terpisah pada branch masing-masing, tanpa merge/reset/rebase. Commit dikenali melalui subjek fitur CRM dan change ID ini pada body commit; SHA aktual dapat dibaca dengan `git log -1 main` serta `git log -1 staging`. Catatan/laporan reference staging disinkronkan, dan refs comparison lokal disegarkan sebelum commit. Perubahan HEAD/index sekarang merupakan bagian dari otorisasi commit baru, terpisah dari bukti HEAD/index tetap saat transfer awal.
- Migration/config: tidak ada migration, dependency, perubahan `.env`, API, package, runtime, channel, build profile, atau kebutuhan export Expo.
- UAT/deployment: tidak ada UAT browser/SAP live/HP baru; commit lokal bukan bukti deployment. Tidak melakukan push GitHub, deployment server, build APK, atau publikasi OTA.
- Rollback: gunakan revert terarah atas commit fitur yang sesuai bila diperlukan; pertahankan riwayat, konfigurasi per lingkungan, dan pengembangan berikutnya. Backup transfer sebelumnya tetap di `tmp/staging-latest-sync-20261211/`.

## Pemulihan operasional production

### CRM-SAP-SYNC-20261210-01 — sync assignment SAP manual dari Master Toko

- Persetujuan dan cakupan: permintaan pengguna pada 10 Desember 2026 untuk membuat kontrol CRM yang mengambil perubahan customer/assignment Sales SAP lebih cepat, untuk semua Sales atau Sales tertentu. Ini persetujuan implementasi source production lokal; tidak mencakup push, deployment server, atau OTA.
- Perilaku: panel **Sync Katalog SAP** menyediakan pilihan cabang/Sales, mengambil ulang SAP langsung per akun secara berurutan, dan menampilkan progres serta hasil. Pemrosesan melewati freshness job dan cooldown mobile agar perubahan SAP sesudah refresh HP tetap dapat diambil. Default perilaku mobile/scheduler dipertahankan. Aplikasi melihat assignment baru pada permintaan daftar berikutnya tanpa perlu membuka HP untuk memulai sync backend.
- Batas akses: admin hanya cabangnya sendiri; role tambahan manager tidak memperluas hak sync. Superadmin dapat lintas cabang. Target Sales/SPV aktif berkode SAP dideduplikasi per cabang/kode; identitas akun diperiksa ulang sebelum request. Panel progres berada di luar area yang diganti oleh live refresh. Daftar Master Toko mendapat filter Sales yang membatasi cabang dan kode sekaligus.
- File terdampak: backend `app/Http/Controllers/Web/CrmStoreController.php`, `app/Services/MasterData/StoreCatalogSyncService.php`, `app/Services/Sap/OutstandingReceivableService.php`, `routes/web.php`, `resources/views/crm/stores/index.blade.php`, `public/js/crm-store-sync.js`; regresi `tests/Feature/CrmStoreCatalogSyncTest.php` dan `tests/js/crm-store-sync.test.mjs`. Mobile dan source aplikasi staging tidak diubah.
- Tes: suite backend 198 tests / 1.096 assertions lulus dengan 16 deprecation PHPUnit yang sudah ada; fitur baru 13 tests / 89 assertions; JavaScript 5 tests lulus. Smoke HTTP lokal empat akun memakai SAP fake dan CSRF/session. Regresi membuktikan assignment baru langsung dibaca API aplikasi meskipun mobile baru refresh, target usang ditolak, kode `0` mengambil SAP, dan kegagalan SAP mempertahankan data.
- Migration/config: tidak ada migration, perubahan `.env`, dependency, runtime, package, channel, atau OTA. Keenam file aplikasi harus dipasang bersama; route/view cache perlu dibersihkan. Panduan dan daftar file ada pada [handoff CRM sync manual](crm-manual-sap-catalog-sync-20261210.md).
- Staging UAT dan visual: belum dilakukan; browser automation tidak menyediakan browser pada sesi ini. SAP live dan server production tidak dihubungi dalam pengujian. Hasil tes lokal bukan bukti UAT atau deployment.
- Status production: paket `artifacts/releases/crm-manual-sap-sync-20261210/backend-crm-manual-sap-sync-20261210.zip` disiapkan untuk pengguna. Belum dipasang pada server, belum push, dan tidak menerbitkan OTA. Salinan referensi di luar workspace staging tidak diperbarui pada tugas production ini karena belum ada otorisasi tulis untuk lokasi tersebut pada tugas ini.
- Rollback: pulihkan backup keenam file server dan bersihkan cache route/view. Pemulihan source tidak membalik assignment data yang sudah berhasil mengikuti SAP; koreksi data dilakukan melalui SAP lalu sync ulang.
- Bukti lanjutan pengguna 10 Desember: respons server untuk Sales ID `52` / Erry Aditya Dwiprawira berstatus `success`, `last_synced_at=2026-12-10T07:20:27.169418Z` (14:20:27 WIB). Ini membuktikan eksekusi backend akun tersebut, bukan pemasangan semua komponen atau UAT semua Sales. Pada diagnosis tampilan JSON mentah, GET publik `/js/crm-store-sync.js` menghasilkan 404 sedangkan `/js/crm-live.js` 200; pengguna diarahkan memasang asset pada webroot domain. Screenshot berikutnya menunjukkan panel CRM; hasil progres UI setelah pemuatan asset belum dikonfirmasi terpisah.

### CRM-SAP-SEARCH-20261210-01 — pencarian dropdown Sales

- Persetujuan: pengguna meminta pencarian pada dropdown Sales karena jumlah akun lebih dari 50. Cakupan implementasi pada source production lokal; bukan izin deployment/push/OTA.
- Perilaku: kolom Sales pada panel sync dan filter Master Toko menjadi combobox yang bisa dicari berdasarkan nama, cabang, atau kode SAP. Pencarian multi-kata tidak peka kapital/aksen; pilihan mengikuti cabang. Teks pencarian tidak mengubah native `sales_id` sampai hasil dipilih. Tidak ada hasil tidak mengirim form atau memindahkan target ke semua Sales. Dukungan klik, panah, Enter, Escape; inisialisasi setelah live refresh dan penonaktifan saat sync berjalan.
- File aplikasi: `gps-tracker/public/js/crm-store-sync.js`, `gps-tracker/resources/views/crm/stores/index.blade.php`. Tes: `gps-tracker/tests/js/crm-store-sync.test.mjs` dan fixture `tests/js/helpers/sales-select-dom.mjs`. Tidak ada perubahan controller, API, mobile, atau source aplikasi staging pada tambahan ini.
- Tes: 13 tes JavaScript lulus; seluruh backend 198 tests / 1.096 assertions lulus dengan 16 deprecation metadata PHPUnit yang sudah ada. Sintaks JS dan diff whitespace diperiksa. Review independen menemukan Enter saat komposisi teks bisa mengganti pilihan; regresi mereproduksi kasus dan perbaikan melewati tombol tersebut selama komposisi. Pengujian handler memakai DOM minimal; bukan bukti visual browser atau SAP live.
- Migration/config: tidak ada. Unggah dua file bersama, letakkan JavaScript di folder `js` pada webroot yang melayani domain CRM, lalu `php artisan view:clear`. URL asset diberi versi baru untuk cache. Tidak perlu migration, dependency, queue restart, build mobile, atau OTA.
- Staging UAT/production: belum ada UAT staging atau pemasangan pencarian server. Panduan dan patch ada pada [handoff pencarian Sales](crm-sales-dropdown-search-20261210.md). Paket sync awal dipertahankan. Salinan referensi di luar workspace staging tetap menunggu otorisasi tulis.
- Rollback: pulihkan backup kedua file dan bersihkan view cache; pencarian ini tidak mengubah data atau assignment SAP.

### SAP-OPS-20261208-01 — pemulihan katalog customer user production 52

- Tanggal dan alasan: 8 Desember 2026; customer yang dipindahkan ke kode Sales SAP `542` belum tampil pada akun production `52`, cabang SAP `NEW_BANYUWANGI`.
- Persetujuan pengguna dan cakupannya: pengguna menjalankan perintah SSH untuk membaca backlog dan melakukan sinkronisasi langsung khusus akun tersebut, melalui service yang sudah tersedia; bukti output disampaikan dalam percakapan. Tidak ada persetujuan menghapus backlog atau mengganti konfigurasi queue global.
- Perilaku dan hasil operasi: respons SAP berisi 37 CardCode; sebelum operasi MySQL memiliki 35 customer aktif untuk akun itu; sesudah sinkronisasi langsung memiliki 37, dengan `belum_masuk_mysql = []`. Ini membuktikan pemulihan katalog akun tersebut, belum membuktikan pembaruan otomatis atau tampilan mobile sudah pulih.
- Diagnosis queue: hasil pengelompokan tabel jobs menunjukkan seluruh 8.573 job berada pada `sap-sync`; audit sebelumnya mencatat nol job gagal. Bukti tersebut belum membedakan worker mati, worker membaca antrean lain, atau kapasitas pemrosesan kurang.
- Perkembangan backlog yang disampaikan pengguna sesudahnya: `size("sap-sync")` turun dari 8.573 menjadi 8.198, lalu 6.539. Ini bukti jumlah job tertunda berkurang; belum ada output backlog nol, waktu eksekusi cron otomatis dari hPanel, atau hasil sukses SAP untuk seluruh akun.
- Bukti worker berikutnya: pengguna menjalankan `php artisan queue:work database --queue=sap-sync --max-jobs=10 --max-time=120 --stop-when-empty --tries=3 --timeout=60 -v`. Log menunjukkan 10 job `App\Jobs\SyncSapCustomerCatalog`, ID 3 sampai 12, selesai dengan status `DONE`. Batas 10 job menjelaskan worker berhenti setelah batch ini. Ini membuktikan eksekusi antrean dari SSH; `DONE` juga dapat berarti job dilewati oleh pemeriksaan identitas/akun atau kegagalan SAP ditangani service, sehingga bukan bukti 10 pengambilan SAP berhasil. Jumlah backlog setelah batch dan worker otomatis belum diverifikasi.
- Path server yang dikonfirmasi pengguna melalui SSH: backend `/home/u757245490/domains/crm.juraganatap.com/backend`, PHP CLI `/usr/bin/php`, dan `flock` `/usr/bin/flock`.
- Konfigurasi pemulihan yang disiapkan: cron hPanel bertipe **Custom**, setiap menit (`* * * * *`), menjalankan command di bawah. Path artisan absolut memakai bootstrap backend yang sama; tidak ada perubahan koneksi queue global. Lock hanya menyerialkan pemanggilan yang memakai file lock ini; worker lain yang sudah ada harus diperiksa terpisah. `--max-time=50` diperiksa setelah job selesai, sehingga satu eksekusi bisa melewati 50 detik; pemanggilan berikutnya dilewati jika lock masih dipegang. Output worker dapat diperiksa di hPanel. Pemasangan dan eksekusi cron otomatis ini **belum dikonfirmasi pengguna**.
- Koreksi validasi hPanel: pengguna melaporkan command awal ditolak karena melebihi batas 255 karakter, beserta satu error lain yang belum dirinci. Command pengganti di bawah panjangnya 214 karakter ASCII; file lock dipindahkan ke home akun hosting dan argumen opsional `--sleep=1` serta `-v` dihilangkan. Nilai sleep kembali ke default Laravel. Ini tetap satu command langsung bertipe Custom; tidak membutuhkan wrapper `.sh`. Keberhasilan penyimpanan cron belum dibuktikan.

  ```text
  /usr/bin/flock -n /home/u757245490/sap-sync.lock /usr/bin/php /home/u757245490/domains/crm.juraganatap.com/backend/artisan queue:work database --queue=sap-sync --stop-when-empty --max-time=50 --tries=3 --timeout=60
  ```

- Verifikasi setelah cron dipasang: periksa waktu eksekusi otomatis dan output worker di hPanel, lalu bandingkan `app("queue")->connection("database")->size("sap-sync")` pada beberapa waktu. Backlog harus dinilai bersama jumlah job baru, job gagal, dan log SAP; penurunan backlog atau status `DONE` saja belum membuktikan seluruh katalog berhasil diperbarui.
- File terdampak: tidak ada perubahan source backend/mobile. Operasi memakai `app/Services/Sap/OutstandingReceivableService.php` dan `app/Services/MasterData/StoreCatalogSyncService.php`; cache respons SAP hanya untuk endpoint akun tersebut dihapus sebelum pengambilan ulang. Catatan ini dan laporan perbandingan diperbarui lokal.
- Migration/config dan urutan penerapan: tidak ada migration, perubahan `.env`, deployment, atau OTA. Worker yang membaca antrean `sap-sync` masih perlu diperiksa dan dipulihkan agar pembaruan berikutnya berjalan.
- Tes dan bukti: sintaks PHP perintah sinkronisasi diperiksa lokal dengan `php -l`; bukti operasi production adalah output SSH pengguna `sap=37`, `mysql_sebelum=35`, `mysql_sesudah=37`, `belum_masuk_mysql=[]`. Tidak ada suite tes aplikasi yang dijalankan untuk operasi ini.
- UAT staging: tidak dilakukan; ini pemulihan data terarah di production, bukan promosi source dari staging.
- Status production: katalog akun 52 berhasil diperbarui menurut output pengguna; worker manual terbukti menyelesaikan batch 10 job. Worker otomatis, sisa backlog, dan refresh tampilan mobile belum diverifikasi. Tidak ada rilis source baru.
- Rollback: tidak ada perubahan source untuk di-rollback; koreksi assignment selanjutnya mengikuti data SAP yang benar dan sinkronisasi ulang terarah.

### SAP-AUDIT-20261208-01 — audit konsistensi katalog saat Sales customer berubah

- Tanggal dan alasan: 8 Desember 2026; pengguna melaporkan customer yang dipindahkan antar-Sales masih belum masuk ke MySQL setelah worker diaktifkan, dan meminta pemeriksaan apakah sekitar 50 akun memerlukan jeda antar-sync.
- Persetujuan dan cakupan: pemeriksaan source, GET API SAP, dan reproduksi lokal yang terisolasi. Tidak ada perubahan source aplikasi, konfigurasi server, penghapusan job, atau promosi fitur yang dilakukan dalam audit ini. Rekomendasi perbaikan di bawah belum merupakan persetujuan implementasi/deployment.
- Contoh yang dikonfirmasi pengguna: `C00000487`, database SAP `NEW_JATENG`, kode Sales tujuan `538`. GET endpoint tersebut mengembalikan status `success`, 62 baris, dan satu baris target dengan Sales Code `538`. Contoh ini berbeda dari pemulihan user 52 / `NEW_BANYUWANGI/542` terdahulu. Record MySQL serta identitas akun aplikasi untuk contoh Jateng belum dikonfirmasi.
- Konfirmasi production, 9 Desember 2026 (WIB): pengguna mengirim baris customer `C00000487 / C00000487` untuk cabang JATENG dan menyatakan customer sudah muncul setelah antrean diproses. Kasus tampilan customer ini dicatat pulih berdasarkan konfirmasi pengguna. Output query MySQL dan waktu penyelesaian job khusus customer tersebut tidak diberikan, sehingga bukti ini mendukung keterlambatan pada jalur queue tetapi tidak menetapkan bahwa queue adalah satu-satunya penyebab atau meniadakan celah cache/assignment yang direproduksi lokal.
- Temuan eksekusi: scheduler mencoba dispatch satu job per Sales/SPV aktif dengan cabang dan kode SAP setiap 10 menit. Satu worker cron mengeksekusi job berurutan; jumlah akun tidak otomatis menjadi jumlah request paralel. `flock` cron tidak mencakup worker lain, sinkronisasi langsung, atau request API yang melakukan cold sync.
- Temuan cache yang direproduksi: `sync(..., force: true)` memaksa rekonsiliasi katalog, tetapi `OutstandingReceivableService::customers()` tetap memakai cache SAP 10 menit. Saat respons cache lama kosong dan SAP kini memiliki tambahan customer, sync paksa menghasilkan nol HTTP baru dan customer baru tetap tidak tersimpan.
- Temuan assignment yang direproduksi: setelah cache kode tujuan dibuang, sync kode tujuan menyimpan customer pindahan sebagai milik `538`; sync kode asal `541` berikutnya, memakai respons cache lama, menulis record yang sama kembali menjadi `541`. Job berjalan berurutan dalam reproduksi ini; jeda singkat antarjob tidak mencegah data lama menimpa assignment.
- Temuan error yang direproduksi: respons SAP HTTP 503 ditangkap service tanpa diteruskan ke job, dan `refreshCatalog()` tetap menulis penanda katalog segar. Implikasinya job dapat berstatus `DONE` tanpa pembaruan SAP berhasil, dan cache katalog dapat menunda upaya pemulihan.
- Temuan duplikasi yang direproduksi: lock `ShouldBeUnique` memakai `uniqueFor=900`. Lock kedua ditolak sebelum kedaluwarsa tetapi berhasil setelah 901 detik walau lock pertama belum dilepas. Pada backlog lama, batas ini memungkinkan beberapa job untuk cabang/kode yang sama tetap tertunda bersama. Ini adalah jalur duplikasi yang terbukti, bukan bukti bahwa semua job production merupakan duplikat.
- File yang diperiksa: backend `app/Jobs/SyncSapCustomerCatalog.php`, `routes/console.php`, `app/Http/Controllers/Api/AuthController.php`, `app/Services/MasterData/StoreCatalogSyncService.php`, `app/Services/Sap/OutstandingReceivableService.php`, `config/sap.php`; source Laravel lokal untuk urutan pengambilan job dan unique lock.
- Reproduksi: `php -d extension=pdo_sqlite tmp/sap-catalog-diagnostic.php`, exit 0; empat skenario memakai service aplikasi yang ada, database SQLite `:memory:`, cache array, dan HTTP fake dengan larangan stray requests. Tidak menjalankan migration/RefreshDatabase terhadap `.env` lokal atau database production. Script ada di folder `tmp`, bukan artifact deploy.
- Arah perbaikan untuk dipertimbangkan: pastikan pengambilan SAP baru pada sync yang memerlukan data baru; cegah job lama mengulang pekerjaan yang sudah diwakili sync sukses baru; lindungi rekonsiliasi antar-Sales dalam cabang yang sama di seluruh entry point; jangan menandai katalog segar atau menyelesaikan job sukses saat SAP gagal. Jeda/rate limit menjadi pengaturan beban terpisah, bukan perbaikan konsistensi data.
- Migration/config dan status rilis: belum ada perubahan implementasi, migration, atau konfigurasi pada audit ini. Pengguna mengonfirmasi customer `C00000487` tampil di production pada 9 Desember; UAT staging, output query MySQL production, dan deployment perbaikan celah kode belum tersedia. Konfirmasi pemulihan ini tidak dianggap persetujuan atau bukti penerapan perubahan kode baru. Tidak ada rollback source untuk audit baca saja ini.

### SAP-FIX-20261209-01 — implementasi perbaikan sinkronisasi customer

- Tanggal dan alasan: 9 Desember 2026; tindak lanjut empat celah yang direproduksi pada audit `SAP-AUDIT-20261208-01`, meskipun kasus customer Jateng sebelumnya sudah pulih setelah antrean diproses.
- Persetujuan pengguna dan cakupannya: pengguna meminta menjalankan perbaikan mobile melalui OTA dan mengirim perubahan backend yang diperlukan untuk production. Pengguna juga menjawab agar seluruh perbaikan WIB, target dan GPS yang sudah disetujui disertakan. Persetujuan publikasi OTA tidak dianggap bukti pemasangan backend pada server.
- Perilaku: rekonsiliasi katalog memakai respons SAP baru dan menolak payload rusak termasuk JSON objek kosong. Cache lock mengurangi contention, dan SQL row lock cabang melindungi pembacaan SAP serta transaksi sampai commit. Timestamp sukses/cache cooldown baru ditulis setelah commit. Error SAP diteruskan pada eksekusi queue agar dapat di-retry; list tetap dapat memakai data tersimpan.
- Pengulangan antrean: job yang sudah diwakili sukses kurang dari 10 menit dilewati. Job baru menggunakan pending uniqueness 24 jam, konsisten pada array/database cache; jendela ini terbatas agar orphan lock dapat pulih. Backlog yang melebihi 24 jam masih dapat menerima salinan baru, tetapi coalescing saat eksekusi membatasi replay. Key job baru `catalog-v2` dipisahkan dari key job legacy agar penyelesaian job lama tidak membebaskan lock job baru.
- Mobile: daftar dimuat ulang ketika layar mendapat fokus; tarik-refresh mengirim `refresh=1` pada halaman pertama. Search/paginasi tidak memaksa SAP. Cooldown sukses manual 60 detik per akun. Metadata backend opsional; server lama tetap melayani request. Respons lama, termasuk pembacaan cache offline yang terlambat, tidak boleh menimpa daftar lebih baru atau layar yang kehilangan fokus.
- File aplikasi: backend `app/Services/Sap/OutstandingReceivableService.php`, `app/Services/MasterData/StoreCatalogSyncService.php`, `app/Jobs/SyncSapCustomerCatalog.php`, `app/Http/Controllers/Api/StoreController.php`; mobile `src/screens/StartVisitScreen.js`, `src/utils/customerCatalogRequest.js`.
- Tes: `tests/Feature/SapCatalogConsistencyTest.php`, `tests/Feature/SapCatalogBranchLockTest.php`; mobile `tests/customerCatalogRequest.test.mjs`, `tests/customerCatalogLifecycle.test.mjs`. Tes diobservasi gagal sebelum perbaikan, lalu seluruh suite final lulus: 170 backend/924 assertions dan 108 mobile. Ada 16 deprecation metadata PHPUnit yang sudah ada; tidak ada kegagalan. Pengujian memakai SQLite memory dan MySQL lokal khusus `gps_tracker_testing`, bukan database production.
- Review: satu reviewer independen memeriksa diff yang relevan. Temuan penting diperbaiki dengan regresi untuk wire-shape JSON, SQL lock melampaui lease cache, pemisahan key legacy, driver cache database, dan race cache offline. Penanda sukses setelah commit juga diberi regresi. Fixture minor legacy serialization diperbaiki dalam cakupan test tersebut.
- Migration/config: perbaikan SAP sendiri tidak menambah migration atau dependency. Cache production harus persisten dan mendukung lock; cron yang sudah berjalan dapat dipertahankan. Job baru mempunyai tiga percobaan dengan backoff 60/180/600 detik; metadata timeout/retry envelope lama tetap mengikuti saat dispatch.
- UAT: manifest dan bundle OTA terverifikasi di layanan Expo; pengguna kemudian mengonfirmasi backend sudah dipindah/dipasang dan aman pada 9 Desember. Output migration dan pengujian rinci di HP tidak diberikan. Recovery customer sebelum rilis bukan UAT untuk kode baru.
- Rollback: panduan rilis menjelaskan pemulihan file backup server dan OTA runtime yang sama; jangan menghapus customer, visit atau antrean secara massal.

### REL-20261209-01 — publikasi dan paket production gabungan

- Otorisasi: permintaan OTA dan paket backend pada 9 Desember serta pilihan pengguna untuk menyertakan seluruh perbaikan yang sebelumnya disetujui. Tidak menerapkan rencana autentikasi/WAF baru atau membawa perubahan CRM/import lain yang tidak diperlukan.
- OTA Android environment production yang diterbitkan:
  - Runtime `1.1.7`, branch/channel `production`: group `b4e52d94-e4db-48e9-9664-6b530571ee83`, update `01a258b9-1a24-7e3c-9a4a-2e3f68b817c5`.
  - Runtime `1.1.6`, branch/channel lama `staging` untuk APK production: group `e5ed5c2b-bb9e-461c-9289-5655db7296fb`, update `01a258c1-73f2-788b-80ff-e6eb3d580dd4`.
  - Runtime `1.1.5`, branch/channel lama `staging` untuk APK production: group `0ca86ebb-db96-4649-9a64-b574708121cb`, update `01a258c4-8259-7552-8bf1-38bd799ecbb3`.
- Bukti distribusi: permintaan manifest sesuai platform/runtime/channel mengembalikan ketiga update ID tersebut dan SDK `54.0.0`. Bundle benar-benar diunduh menggunakan header multipart/protokol SDK 54 dan SHA-256-nya sama dengan export lokal: `1.1.7=e263ce85d2639cf938a29bff11d89b59a3e5b5fdb4d3ae71ac97677726009e4b`, `1.1.6=431f48a06bf068fd3511dd8acd54bfe9ea57d019feb558be7c0aee2e707053a4`, `1.1.5=06cbebf701ee0539cd855cd2e6c8355289c9e7caa58c82cc4bc2fd190f7fb051`. Semua memuat API production tanpa hostname staging. Salinan bukti berada di `tmp/production-approved-20261209-delivery-verification.json`.
- Konfigurasi: tidak ada native dependency baru; package/API/channel/runtime source production dipertahankan. Override runtime untuk export/publikasi legacy dipulihkan ke policy `appVersion` setelah setiap operasi. Channel staging baru `staging-test` tetap memetakan ke branch `staging-test`; tidak dipublikasikan ke runtime `staging-1.1.7`.
- Backend: paket `artifacts/releases/production-approved-20261209/backend-production-approved-20261209.zip` berisi 13 file aplikasi/migration, panduan, dan `SHA256SUMS`. Isinya mencakup SAP-FIX, model WIB, target harian/API/resolver/migration, serta GPS recorder/controller/model/migration. Tidak berisi `.env`, credentials, vendor, node_modules, atau runtime storage. Daftar file dan urutan pemasangan berada pada [panduan rilis](production-approved-fixes-20261209.md).
- Verifikasi paket: ZIP 33.532 byte, 15 entry, SHA-256 `0463f9f529c0232fdde593f339ef7ce9be745d9d356a3616dfbaae4d7a4390fb`. CRC, isi entry, hash 13 file aplikasi/migration dan panduan diperiksa; seluruh PHP paket lolos `php -l`. Manifest release tersedia di folder artifact yang sama.
- Pemasangan server: pengguna mengonfirmasi pada 9 Desember, “sudah aku pindah dan aman”, sebelum meminta batas jam ping. Paket backend dicatat sudah dipasang berdasarkan konfirmasi pengguna, bukan eksekusi deploy oleh agen. Output dua migration (`2026_12_07_000000_adjust_automatic_daily_target_defaults.php` dan `2026_12_08_000000_add_delivery_identity_to_location_pings.php`) tidak diberikan. Source approval, publikasi OTA, dan penerapan backend dicatat sebagai tiga hal terpisah.
- Git: perubahan dikerjakan pada source production yang ditetapkan pengguna dengan backup lima file yang diubah untuk SAP/mobile di `tmp/sap-sync-before-20261209.zip`; pekerjaan lain dipertahankan. Tidak melakukan push, merge, reset ke origin/main, atau mengubah index pengguna untuk rilis ini. Snapshot comparison diperbarui terpisah.
- UAT staging/HP: tidak dilakukan untuk kode rilis baru ini; verifikasi perangkat dan server mengikuti panduan. Persetujuan pengguna mengizinkan publikasi production langsung; tidak mengarang bukti UAT.

### GPS-HOURS-20261209-01 — validasi penyimpanan ping dalam jam kerja WIB

- Tanggal dan alasan: 9 Desember 2026; pengguna menemukan ping masih terkirim pukul 22:00 dan meminta agar database hanya menyimpan pada 07:30–18:00 WIB.
- Persetujuan dan cakupan: implementasi validasi backend pada source production yang ditetapkan pengguna, termasuk paket untuk pemasangan manual. Tidak memerlukan perubahan mobile/OTA atau source aplikasi staging.
- Perilaku sebelum → sesudah: sebelumnya setiap ping valid disimpan tanpa batas jam; sekarang waktu penerimaan server dan waktu pengambilan lokasi harus berada pada `[07:30:00, 18:00:00)` dalam `Asia/Jakarta`, setiap hari. Timestamp klien tidak bisa melewati batas jam server; ping malam tertunda juga tidak masuk pagi hari. Payload tanpa timestamp memakai waktu server.
- Respons dan penyimpanan: penolakan memakai HTTP 422 `errors.working_hours`. Scheduler mobile terpasang sudah membuang 422 tanpa retry; respons sukses tanpa ID ping justru akan memicu retry sehingga tidak dipakai. Penolakan tidak menyimpan ping atau memajukan snapshot user. Middleware melewati row audit database hanya untuk penolakan jam kerja yang ditandai controller melalui request attribute internal; payload tidak dapat memalsukan penanda ini. Error autentikasi/validasi lain tetap diaudit; metadata respons tetap dapat muncul di log file.
- File aplikasi: `app/Services/LocationPingRecorder.php`, `app/Http/Controllers/Api/LocationController.php` (method ping), `app/Http/Middleware/ApiRequestLog.php` (pengecualian persist audit terbatas). Check-in/out, sampel visit, cron dan SAP tidak diubah.
- Tes: `tests/Feature/LocationPingWorkingHoursTest.php` menambahkan 15 kasus; fixture waktu pada tes integritas di `tests/Feature/ApiTest.php` dan tes token di `tests/Feature/LocationLoadTestPreparationTest.php` dibekukan pada 09:00 WIB/02:00 UTC agar tidak bergantung jam eksekusi. Sebelum perbaikan 11 tes gagal karena ping malam mendapat 201; sesudahnya 21 tes terkait /118 assertions lulus. Suite final: **185 tes backend /1.007 assertions**, tanpa kegagalan; ada 16 deprecation metadata PHPUnit yang telah ada. **10 tes scheduler mobile** juga lulus termasuk 422 tanpa retry. MySQL yang digunakan hanya `gps_tracker_testing` lokal.
- Review: reviewer independen read-only membandingkan ketiga file dengan backup sebelum perubahan, memeriksa kontrak mobile dan tes; tidak menemukan masalah correctness/security/regression.
- Migration/config dan penerapan: tidak ada migration, dependency, perubahan `.env`, cron atau worker. Replace tiga file dari [paket dan panduan](production-ping-working-hours-20261209.md) di backend production. Tidak perlu OTA. Patch tidak menghapus ping historis atau menghentikan request/GPS perangkat.
- Artifact: `artifacts/releases/production-ping-working-hours-20261209/backend-ping-working-hours-20261209.zip`, 10.840 byte, lima entry (tiga PHP + panduan + checksum), SHA-256 `340a667b0f8dbf62b87a3995c6bdd61ffb7e8c1d99f4581613a26f278b02ed01`. CRC, daftar entry, serta kesamaan byte/hash dengan source diperiksa. Manifest tersedia di folder artifact.
- UAT staging/HP: tidak dilakukan; pengujian lokal terkontrol dan kontrak mobile terverifikasi. Tidak mengarang bukti uji perangkat atau menyalin source fitur ke staging tanpa permintaan.
- Status production: **patch jam kerja belum dipasang oleh agen atau dikonfirmasi pengguna**. Konfirmasi pemasangan sebelumnya berlaku untuk REL-20261209-01, bukan patch baru ini. Tidak ada OTA/deploy/push/merge pada perubahan ini.
- Git dan rollback: backup sebelum perubahan di `tmp/ping-hours-before-20261209.zip`; pulihkan tiga file server dari backup bila perlu. Index/HEAD dan pekerjaan lain dipertahankan; laporan serta snapshot comparison disegarkan terpisah.

### GIT-BASELINE-20261209-01 — baseline main dan linked worktree staging

- Tanggal/alasan: 9 Desember 2026; pengguna ingin source project saat ini menjadi main dan staging disamakan dengan source tersebut.
- Persetujuan/cakupan: pengguna memilih **siapkan lokal dulu**, tanpa push. Pengguna secara eksplisit mengizinkan staging dirapikan menjadi `D:/sales daily staging/gps-tracker` dan `gps-tracker-mobile` dengan backup folder sebelumnya. Ini mengizinkan commit/penataan branch lokal, bukan rilis seluruh perubahan historis atau penerapan server.
- Baseline: isi project terbaru menjadi tree main pada commit awal `1ff791b`, dengan kedua parent `e723770` (HEAD lama) dan `d754058` (origin/main). Tidak mengambil source September untuk menimpa source sekarang. Branch backup `backup/main-before-20261209` dan `backup/source-before-20261209`, Git bundle/index/diff disimpan sebelum penataan. Environment testing lokal yang dilacak legacy dikeluarkan dari tracking baru tanpa menghapus file fisiknya. Seluruh source project, termasuk pekerjaan historis yang belum di-commit, menjadi baseline Git; ini tidak mengarang persetujuan deployment fitur historis.
- Staging: linked worktree repo yang sama pada `D:/sales daily staging`, branch staging. Backend/mobile memakai fitur main termasuk SAP dan batas jam ping; API/package/runtime/channel/profile staging tetap menggunakan identitas staging asli. Alat loadtest staging dipertahankan. Folder staging lama dicadangkan ke `D:/sales daily staging-backup-20261209-before-git`.
- Branch lama: namespace `staging/*` menghalangi pembuatan local branch `staging`. Tiga branch lokal dipindahkan namanya ke `legacy/staging-sdk54-main`, `legacy/staging-sdk54-ota-v114`, dan `legacy/staging-sdk54-uat`; ketiga tip SHA dan worktree lama dipertahankan. Branch remote tidak diubah. Commit awal konfigurasi staging `3d5be8b` berada di atas baseline main; sinkronisasi commit main berikutnya memakai `git merge main` dari checkout staging.
- File pengaturan/dokumentasi: `.gitignore`, `AGENTS.md`, default source pada `tools/deploy/review-staging.ps1` dan `package-staging-backend.ps1`, [workflow Git](../operations/git-main-staging.md), approval record dan laporan pembanding. Root AGENTS/README staging serta file konfigurasi mobile staging tetap berbeda sesuai lingkungan.
- Migration/config: tidak mengubah `.env`/database/cron atau konfigurasi server. Konfigurasi/dependency lokal staging hanya dipindahkan dari backup staging ke checkout staging, bukan dari production. Tidak melakukan install/copy dependency antarlingkungan.
- Tes/verifikasi: **224 file backend tracked dan 140 file mobile bersama cocok** setelah normalisasi CRLF/LF; pengecualian hanya konfigurasi/README/tes identitas staging serta alat staging yang dipertahankan. **108 tes mobile pada masing-masing checkout** dan **9 tes alat deploy/snapshot** lulus. Clean-cache export Android staging berhasil; bundle memuat `crm-sales.utomo-dev.xyz` dan tidak memuat `crm.juraganatap.com`. Export tidak diterbitkan. Riwayat origin/main menjadi ancestor main, main menjadi ancestor staging, tiga tip legacy tidak berubah, environment privat tidak dilacak, dan `.env.testing` production tetap ada lokal. Source aplikasi backend tidak diubah oleh penataan ini dan identik dengan baseline yang sebelumnya lulus 185 tes/1.007 assertions; tidak mengarang eksekusi PHPUnit baru di staging. Reviewer independen tidak menemukan masalah Git/config/ignore/workflow.
- UAT/deployment: tidak ada UAT HP, deployment, build APK atau OTA dalam task ini. Branch lokal belum dipush. GitHub masih memiliki `staging/sdk54-main`, sehingga membuat remote branch bernama `staging` kelak memerlukan persetujuan penataan namespace remote terlebih dahulu. Main lokal sudah melacak origin/main; staging belum diberi upstream remote yang keliru.
- Backup/rollback: Git bundle/index/diff awal di `tmp/git-before-main-staging-20261209.*`; source staging sebelumnya tetap di lokasi backup. Dependency `node_modules` staging yang dapat dipasang ulang dipindahkan dari backup staging ke checkout staging baru; `.env` mobile staging dipulihkan dari environment staging itu sendiri. Source aplikasi main tidak ditulis ulang saat mengarahkan branch/index ke baseline. Bukti tambahan berada di `tmp/main-staging-*-20261209.json` dan log tes/export terkait.

### GIT-PUSH-20261209-01 — publikasi main/staging ke GitHub

- Tanggal/alasan: 9 Desember 2026; setelah penataan lokal selesai pengguna memerintahkan “oke sekarang push”. Otorisasi baru ini melanjutkan pilihan lokal sebelumnya, khusus publikasi source yang sudah disiapkan.
- Cakupan: push branch main/staging pada repo `wafinyam12/Gps-tracker`. Tidak melakukan build APK, migration, deployment hosting, publikasi OTA atau perubahan konfigurasi aplikasi.
- Namespace legacy: remote masih mempunyai `staging/sdk54-main`, yang menghalangi branch `staging`. Nama tersebut diganti melalui API rename GitHub menjadi `legacy/staging-sdk54-main`; tip sebelum/sesudah tetap `e72377003bf797ff01003c48b18c7924c8f115ed`. Default branch tetap main. Tidak menimpa branch arsip atau membuang riwayat. Autentikasi origin yang sudah ada dipakai internal tanpa menulis atau mencetak credential.
- Bukti push source pertama: `git push --atomic --set-upstream origin main:main staging:staging` berhasil tanpa force. `git ls-remote` mengonfirmasi main `25c4894cd25b2590b2e9c8711da3f93c3cd7ad18`, staging `0f0e735bfe13fab669b9558df51582401b4ea4a6`, dan tip arsip legacy yang sama. Main melacak origin/main, staging melacak origin/staging; branch legacy lokal melacak origin/legacy/staging-sdk54-main. Catatan publikasi ini kemudian disimpan sebagai commit dokumentasi pada kedua branch.
- File terdampak: publikasi commit source yang sudah tersedia; pembaruan status pada dokumen ini, [workflow Git](../operations/git-main-staging.md), laporan/snapshot pembanding dan reference copy; instruksi lokal staging diperbarui agar mencerminkan otorisasi publikasi yang baru. Log/JSON verifikasi di `tmp/git-push-20261209-*.json` hanya memuat nama branch dan SHA publik.
- Tes: tidak ada perubahan kode aplikasi atau konfigurasi runtime. Verifikasi difokuskan pada ancestry, push tanpa force, SHA remote sama dengan lokal, upstream yang benar, private environment tetap tidak dilacak, serta status checkout. Bukti suite aplikasi sebelumnya tetap berlaku untuk source yang sama; tidak mengarang eksekusi tes baru.
- Migration/config/UAT: tidak ada migration/config server atau UAT perangkat dalam publikasi Git. Status deployment setiap fitur tetap mengikuti catatan masing-masing; khusus patch GPS jam kerja belum dikonfirmasi dipasang di production.
- Status: source main/staging tersedia di GitHub. SHA terkini dapat dibaca dari `git log -1 main`, `git log -1 staging`, dan `git ls-remote --heads origin main staging`; commit dokumentasi sesudah push source pertama juga dipublikasikan.
- Rollback: riwayat dan backup sebelum penataan tetap tersedia. Koreksi source selanjutnya memakai commit/revert terarah; jangan menghapus riwayat remote atau melakukan force push tanpa otorisasi terpisah.

## Cara mencatat persetujuan berikutnya

Tambahkan satu baris pada daftar di atas dan rincian berikut untuk setiap perubahan yang disetujui. Jangan menandai UAT/deployment selesai tanpa bukti; gunakan otorisasi yang sudah diberikan tanpa meminta persetujuan ulang untuk pekerjaan yang sama.

```markdown
### ID-PERUBAHAN — judul
- Tanggal dan alasan:
- Persetujuan pengguna dan cakupannya:
- Perilaku sebelum → sesudah:
- File/hunk yang dipindahkan:
- Migration/config dan urutan penerapan:
- Tes lokal dan hasil:
- UAT staging dan buktinya:
- Commit fitur atau snapshot Git terkait:
- Penerapan production/OTA dan buktinya:
- Rollback:
```

Setelah memperbarui catatan, jalankan `review-staging.ps1`. Script memperbarui laporan otomatis dan menyalin catatan ini ke `D:\sales daily staging\STAGING-TO-PRODUCTION.md`; isinya tidak dihasilkan ulang atau diberi persetujuan otomatis.

## Backup dan batas penataan

Snapshot source sebelum pemisahan disimpan di `D:\gps tracker\tmp\before-production-separation-20261208-113756.zip`, 428 file source, SHA-256 `cd7c6a2c544d11d9c50d444c66c30f3b0c4a0177a4e7a7a1d3c1f9ac35e99811`. Snapshot mengecualikan runtime/credential; nilai environment lokal yang perlu diubah disimpan terpisah secara privat.

Verifikasi akhir penataan: 101 tes pada production mobile dan 101 pada staging mobile lolos; 9 tes alat diff/snapshot lolos. Dua export Android cache-bersih berhasil. Bundle production final memuat API production tanpa hostname staging, dan bundle staging final memuat API staging tanpa hostname production. Backend tidak berubah setelah snapshot sumber; hasil 148 tes backend yang sudah ada tidak dijalankan ulang karena penataan ini hanya mengubah konfigurasi mobile, alat pembandingan, dan dokumentasi.

Export lokal final tersimpan di `tmp/production-source-config-final-export` (SHA-256 HBC `dacf3ba95997917ce97ff13f41e2b91d18fd560e6de264286badde064a986987`) dan `tmp/staging-source-config-final-export` (SHA-256 HBC `c0be450a34b4516f5ca05bf5674c3656ef08a8007e4880430f11cd4c2ab3ce38`). Ini hasil verifikasi lokal, belum dipublikasikan.

Pemisahan ini tidak menjalankan migration pada server, tidak mengganti APP_KEY/storage backend, dan tidak menerbitkan OTA. APK staging yang telah diserahkan tetap merupakan build yang sama; source selanjutnya dibangun dari folder mobile staging yang terpisah.
