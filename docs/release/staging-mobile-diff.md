# Perbandingan source mobile staging dan production

Dibuat: 2026-12-09 14:24 WIB.

- Production source: `D:\gps tracker\gps-tracker-mobile`.
- Staging source: `D:\sales daily staging\gps-tracker-mobile`.
- Source yang dibandingkan: production 144 file, staging 141 file.
- Sama persis: 133; hanya CRLF/LF: 0; berbeda: 12.

Laporan teknis ini belum menyatakan persetujuan rilis atau membuktikan bahwa server production memakai source yang sama. Persetujuan, UAT, dan promosi dicatat terpisah pada `staging-to-production.md`.

A = ada di staging tetapi belum ada di production; M = isi berbeda; D = ada di production tetapi tidak ada di staging. Status D harus diperiksa sebelum mempertimbangkan penghapusan apa pun.

`.env`, kredensial, storage pengguna, dependency terpasang, cache, dan metadata ZIP tidak dibandingkan. Tests backend tidak termasuk paket deploy; tests mobile dibandingkan. `.env.example` adalah template. Alat load test ditandai sebagai alat staging, bukan otomatis calon rilis production.

## Daftar perbedaan

| Status | File | Kategori | SHA-256 production | SHA-256 staging |
| --- | --- | --- | --- | --- |
| M | `.env.example` | Konfigurasi lingkungan | `6d0aa301c306ca2a5e58d6fe4da4fbfc46c40532204f596977dc9249ab86a90f` | `9ee79c06107f3605d817e8ce1d7322c162af33fea7963891ccfb5d928c6a0aba` |
| M | `README.md` | Source aplikasi | `10612bbc76d70979f0bec6536534eea8668e86824771ed859fe6ae1f2cea1f4f` | `8e46219b8e45a92d19477d993e4a04b90978253978dcab0cb2e41b5e62a0faae` |
| M | `app.config.js` | Konfigurasi lingkungan | `73c3ec794a3f7f5a09ccd380f0631e49155fad09a488e0e9173cf5751f901956` | `80a2b6b7eee895f9e2a4a5da9ce81920f8ef746a81104bd0e7972532a0ad856d` |
| M | `app.json` | Konfigurasi lingkungan | `7cee93cc54cfb0224b7aca80c576df45ebdd9e084e36a587d69b03f6b28c8d28` | `46dda7df720ce30a71a4fc7da6c603324a0a7e26f75c4ff2f120a9e4c52abee1` |
| M | `eas.json` | Konfigurasi lingkungan | `267c7dee524bfe99446b444a5b3eddb5e86d1bbc737c060f1ba0883da2a2a146` | `c5c9e35bdaaa8581732443767718d4a5faae9f5e755a52f78d6fb6d2f7040b95` |
| M | `src/api/environment.js` | Konfigurasi lingkungan | `545a5d2943e9cb8fb0284db4fcc2e77b257640d81a33384979d6f534dbd0fbde` | `4cbaa7f97e37e170f5544840883208b4dce925a2d21f7b868e7bc499029bfdc3` |
| M | `src/screens/StartVisitScreen.js` | Source aplikasi | `cb9324932bdd3f7022152d066cd70c162ee761faa65379bc931ea48ae3c5ec5a` | `6eb11bda075b8d62fa3d05ecd64d3f45d1ff2f49c551fa062331838aa5ecc0b8` |
| D | `src/utils/customerCatalogRequest.js` | Source aplikasi | `c4d56777440d5ae703655ab70f552868dd2fd7bda08d7585b297a49681b47ef1` | `-` |
| D | `tests/customerCatalogLifecycle.test.mjs` | Pengujian | `3fd072ff2fced1a627f2040dacb6c1eaaae0b67872b444fc9e39fbe9ff549184` | `-` |
| D | `tests/customerCatalogRequest.test.mjs` | Pengujian | `e4dd5188e82343bd1e93408724ab3c732a13c128cc736ac4e046b5e5b3c71fdb` | `-` |
| D | `tests/productionConfig.test.mjs` | Pengujian | `c69fc35c2d52bd842af6507d7fcbbd9803e7bca8cca63427073d693fb19c9478` | `-` |
| A | `tests/stagingConfig.test.mjs` | Pengujian | `-` | `f175b7398d18bc83c0a83d312a43a4e34f89dd80b7e5499f58e9397470fe5321` |
