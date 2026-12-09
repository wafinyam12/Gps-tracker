# Perbandingan source backend staging dan production

Dibuat: 2026-12-09 14:24 WIB.

- Production source: `D:\gps tracker\gps-tracker`.
- Staging source: `D:\sales daily staging\sales-daily-backend-staging-20261208-105537`.
- Source yang dibandingkan: production 182 file, staging 183 file.
- Sama persis: 175; hanya CRLF/LF: 0; berbeda: 8.

Laporan teknis ini belum menyatakan persetujuan rilis atau membuktikan bahwa server production memakai source yang sama. Persetujuan, UAT, dan promosi dicatat terpisah pada `staging-to-production.md`.

A = ada di staging tetapi belum ada di production; M = isi berbeda; D = ada di production tetapi tidak ada di staging. Status D harus diperiksa sebelum mempertimbangkan penghapusan apa pun.

`.env`, kredensial, storage pengguna, dependency terpasang, cache, dan metadata ZIP tidak dibandingkan. Tests backend tidak termasuk paket deploy; tests mobile dibandingkan. `.env.example` adalah template. Alat load test ditandai sebagai alat staging, bukan otomatis calon rilis production.

## Daftar perbedaan

| Status | File | Kategori | SHA-256 production | SHA-256 staging |
| --- | --- | --- | --- | --- |
| M | `app/Http/Controllers/Api/LocationController.php` | Source aplikasi | `0c30ea9c27997e12f44a6e3a9f5cf505d899c9b3093ccaa8c262b60c5c51869b` | `047e8f66c738cb719c80672f99643879db2d1e9f64389ace2a138306f4b100ba` |
| M | `app/Http/Controllers/Api/StoreController.php` | Source aplikasi | `1f71d6e430f53c5bf32a3b2de71a430c38763e949b0a36ad0aaa8d7eaf22375d` | `939d1528523a83f0d3e426da8a4f251238999596621f5856e0b12ff104535c50` |
| M | `app/Http/Middleware/ApiRequestLog.php` | Source aplikasi | `2c6922b86c7481e9be300e7337fe1d90f808371b9c0af6e3afb358c7b941110b` | `5070c6eda08d188cd0268a428ebabeec3833a24abce416a0495bc1638a578c82` |
| M | `app/Jobs/SyncSapCustomerCatalog.php` | Source aplikasi | `d02d8676907fdff64bf5a2aa04cd99ead9b6c47e96bd39a20ddd507db8fc3a4a` | `780dedeab0d5b4aa83a9067c434d66d0d6c034b07cb49b2b2a4efc93ae287ba4` |
| M | `app/Services/LocationPingRecorder.php` | Source aplikasi | `daded5e0a6ff6ffebdda32bf688d70ca7d8f2e55af6f6663347e334406782dfb` | `39c1eea56a5479d0d256fb676bfee95e5b7bfeeae3d86c9d67cd294a4382d14f` |
| M | `app/Services/MasterData/StoreCatalogSyncService.php` | Source aplikasi | `d398a4f7ebcf9a4842b9b709ba179f06ae5284c498df09b5695be411be612223` | `824ccdd0105889b120fc76435cf3b4c7467a9adc701cb411464417eb98ebb6ee` |
| M | `app/Services/Sap/OutstandingReceivableService.php` | Source aplikasi | `714619cc273baab75695de50df8428f2ff59cec31547cf3f4c887fee4380e39d` | `c89e91d3f6480ff18186b5a02be2a49e31912aaabf2ad1deb79d9784d432d43a` |
| A | `tools/loadtest/location-ping.php` | Alat staging | `-` | `883711cd82957aa91380bc164b1cc905c57514ebde8a03d52cfe4bf66606be6e` |
