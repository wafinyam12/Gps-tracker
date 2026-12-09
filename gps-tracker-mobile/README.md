# Sales Daily Mobile — staging

Checkout Git staging: `D:/sales daily staging`, branch `staging`. Backend: `D:/sales daily staging/gps-tracker`. Mobile: folder ini `gps-tracker-mobile`. Production source: `D:/gps tracker`, branch `main`.

API: `https://crm-sales.utomo-dev.xyz/api/v1`; package `xyz.utomodev.salesdaily.stagingtest`; channel `staging-test`; runtime `staging-1.1.7`. Profile build tetap `staging` dan `preview`. Identitas ini dipertahankan saat fitur main disamakan.

Untuk mengambil commit main lokal, pastikan checkout staging bersih lalu jalankan `git merge main` dari root checkout. Penataan 9 Desember 2026 belum dipush ke GitHub. Panduan ada pada [workflow Git](../docs/operations/git-main-staging.md).

Untuk dependency baru gunakan `npm ci` di folder ini. Dependency lokal yang sudah ada tetap berasal dari environment staging sebelumnya, bukan production. Build dari folder mobile:

```powershell
cd 'D:/sales daily staging/gps-tracker-mobile'
npx.cmd eas-cli build --platform android --profile staging
```

Folder ini sekarang checkout monorepo Git: mode `EAS_NO_VCS` tidak lagi diperlukan untuk alasan folder ZIP. Build/publish tidak dijalankan otomatis saat merge. Bila export diperlukan, gunakan `expo export --clear` dan periksa API bundle. Jangan menerbitkan archived trial exports.

Catatan persetujuan kanonis: `D:/gps tracker/docs/release/staging-to-production.md`. Root staging memiliki salinan `STAGING-TO-PRODUCTION.md`. Jangan menyalin konfigurasi staging ke production saat mempromosikan fitur.
