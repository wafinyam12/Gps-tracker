# Workflow Git main dan staging

Penataan lokal pada 9 Desember 2026 menggunakan repository yang sama, bukan dua repo yang tidak berhubungan.

| Peran | Checkout | Branch | Backend | Mobile |
| --- | --- | --- | --- | --- |
| Production source | `D:/gps tracker` | `main` | `gps-tracker` | `gps-tracker-mobile` |
| Staging source | `D:/sales daily staging` | `staging` | `gps-tracker` | `gps-tracker-mobile` |

Folder staging sebelum penataan dipertahankan pada `D:/sales daily staging-backup-20261209-before-git`. Source production terkini menjadi baseline main; commit GitHub September tidak digunakan untuk menimpa source. Riwayat kedua sisi tetap terjangkau. Penataan lokal ini tidak melakukan push, deployment server, build atau OTA.

## Periksa status

```powershell
git -C 'D:/gps tracker' status -sb
git -C 'D:/sales daily staging' status -sb
git -C 'D:/gps tracker' worktree list
git -C 'D:/gps tracker' log --graph --oneline --decorate -10 main staging
```

## Bawa perubahan main ke staging

Setelah perubahan source pada main disimpan dalam commit, jalankan dari checkout staging yang bersih:

```powershell
git -C 'D:/sales daily staging' merge main
```

Ini memakai commit lokal main. Branch staging sudah mencakup baseline main dan mempertahankan API `crm-sales.utomo-dev.xyz`, package `xyz.utomodev.salesdaily.stagingtest`, channel Expo `staging-test`, runtime `staging-1.1.7`, serta profile staging/preview. Branch Git `staging` berbeda dari channel OTA lama bernama `staging` yang melayani APK production lama.

Jika merge menyentuh konfigurasi lingkungan, pertahankan nilai masing-masing lingkungan dan periksa konflik sebelum commit. Jangan menjalankan reset hard atau menyalin seluruh konfigurasi production ke staging. Fitur staging yang ingin dibawa ke main dipilih per commit fitur; hindari merge seluruh commit konfigurasi staging ke main.

## Pull dan push

Pengguna memilih penataan lokal saja. `main` lokal belum dipush dan branch `staging` belum dibuat di origin oleh task ini. Karena itu gunakan `merge main` untuk sinkronisasi lokal; jangan memakai `pull origin main` dari checkout staging untuk mencoba mengambil perubahan lokal yang belum dipush.

Main lokal melacak `origin/main`, tetapi tidak dipush dalam penataan ini. GitHub masih memiliki branch lama `staging/sdk54-main`: namespace tersebut bertabrakan dengan nama remote baru `staging`. Sebelum membuat `origin/staging`, penataan nama branch lama di GitHub harus disetujui terpisah; rename lokal ke `legacy/staging-*` tidak mengubah remote.

Setelah publikasi serta penataan namespace remote disetujui, tracking yang sesuai adalah `main` ke `origin/main` dan `staging` ke `origin/staging`. Sesudah itu `git pull --ff-only` pada masing-masing checkout mengambil branch remote yang dilacak. Push bukan bagian penataan sekarang.

## Build dan laporan

Jalankan Expo/EAS dari subfolder `gps-tracker-mobile`, bukan root monorepo. Konfigurasi root lama adalah konfigurasi workspace terpisah. Jangan menerbitkan OTA hanya karena branch Git sudah disamakan. Bila export diperlukan, gunakan `expo export --clear` dan verifikasi hostname API bundle.

Gunakan `tools/deploy/review-staging.ps1` dari checkout main untuk laporan dan ref perbandingan. `refs/compare/*` tetap snapshot tersaring, bukan branch release. Catatan persetujuan kanonis berada pada `docs/release/staging-to-production.md`; root staging memiliki salinan referensinya. Backup Git dan diff sebelum penataan berada pada `D:/gps tracker/tmp/git-before-main-staging-20261209.*`.
