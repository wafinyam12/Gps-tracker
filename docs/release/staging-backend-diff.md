# Perbandingan source backend staging dan production

Dibuat: 2026-12-11 09:12 WIB.

- Production source: `D:\gps tracker\gps-tracker`.
- Staging source: `D:\sales daily staging\gps-tracker`.
- Source yang dibandingkan: production 183 file, staging 184 file.
- Sama persis: 175; hanya CRLF/LF: 8; berbeda: 1.

Laporan teknis ini belum menyatakan persetujuan rilis atau membuktikan bahwa server production memakai source yang sama. Persetujuan, UAT, dan promosi dicatat terpisah pada `staging-to-production.md`.

A = ada di staging tetapi belum ada di production; M = isi berbeda; D = ada di production tetapi tidak ada di staging. Status D harus diperiksa sebelum mempertimbangkan penghapusan apa pun.

`.env`, kredensial, storage pengguna, dependency terpasang, cache, dan metadata ZIP tidak dibandingkan. Tests backend tidak termasuk paket deploy; tests mobile dibandingkan. `.env.example` adalah template. Alat load test ditandai sebagai alat staging, bukan otomatis calon rilis production.

## Daftar perbedaan

| Status | File | Kategori | SHA-256 production | SHA-256 staging |
| --- | --- | --- | --- | --- |
| A | `tools/loadtest/location-ping.php` | Alat staging | `-` | `883711cd82957aa91380bc164b1cc905c57514ebde8a03d52cfe4bf66606be6e` |

## Hanya line ending

- `app/Exports/SalesSummaryExport.php`.
- `config/cors.php`.
- `config/image.php`.
- `scripts/add_sanctum_roles.php`.
- `scripts/check_user.php`.
- `scripts/dump_model_roles.php`.
- `scripts/dump_roles.php`.
- `scripts/sync_model_roles.php`.
