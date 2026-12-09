# Perbandingan source mobile staging dan production

Dibuat: 2026-12-09 15:22 WIB.

- Production source: `D:\gps tracker\gps-tracker-mobile`.
- Staging source: `D:\sales daily staging\gps-tracker-mobile`.
- Source yang dibandingkan: production 144 file, staging 144 file.
- Sama persis: 44; hanya CRLF/LF: 93; berbeda: 8.

Laporan teknis ini belum menyatakan persetujuan rilis atau membuktikan bahwa server production memakai source yang sama. Persetujuan, UAT, dan promosi dicatat terpisah pada `staging-to-production.md`.

A = ada di staging tetapi belum ada di production; M = isi berbeda; D = ada di production tetapi tidak ada di staging. Status D harus diperiksa sebelum mempertimbangkan penghapusan apa pun.

`.env`, kredensial, storage pengguna, dependency terpasang, cache, dan metadata ZIP tidak dibandingkan. Tests backend tidak termasuk paket deploy; tests mobile dibandingkan. `.env.example` adalah template. Alat load test ditandai sebagai alat staging, bukan otomatis calon rilis production.

## Daftar perbedaan

| Status | File | Kategori | SHA-256 production | SHA-256 staging |
| --- | --- | --- | --- | --- |
| M | `.env.example` | Konfigurasi lingkungan | `6d0aa301c306ca2a5e58d6fe4da4fbfc46c40532204f596977dc9249ab86a90f` | `9ee79c06107f3605d817e8ce1d7322c162af33fea7963891ccfb5d928c6a0aba` |
| M | `README.md` | Source aplikasi | `10612bbc76d70979f0bec6536534eea8668e86824771ed859fe6ae1f2cea1f4f` | `a959d456682064c36f68825bec0224fa6ec949c63e35f38127b6efa3b44fcc6f` |
| M | `app.config.js` | Konfigurasi lingkungan | `73c3ec794a3f7f5a09ccd380f0631e49155fad09a488e0e9173cf5751f901956` | `80a2b6b7eee895f9e2a4a5da9ce81920f8ef746a81104bd0e7972532a0ad856d` |
| M | `app.json` | Konfigurasi lingkungan | `7cee93cc54cfb0224b7aca80c576df45ebdd9e084e36a587d69b03f6b28c8d28` | `46dda7df720ce30a71a4fc7da6c603324a0a7e26f75c4ff2f120a9e4c52abee1` |
| M | `eas.json` | Konfigurasi lingkungan | `267c7dee524bfe99446b444a5b3eddb5e86d1bbc737c060f1ba0883da2a2a146` | `c5c9e35bdaaa8581732443767718d4a5faae9f5e755a52f78d6fb6d2f7040b95` |
| M | `src/api/environment.js` | Konfigurasi lingkungan | `545a5d2943e9cb8fb0284db4fcc2e77b257640d81a33384979d6f534dbd0fbde` | `4cbaa7f97e37e170f5544840883208b4dce925a2d21f7b868e7bc499029bfdc3` |
| D | `tests/productionConfig.test.mjs` | Pengujian | `c69fc35c2d52bd842af6507d7fcbbd9803e7bca8cca63427073d693fb19c9478` | `-` |
| A | `tests/stagingConfig.test.mjs` | Pengujian | `-` | `f175b7398d18bc83c0a83d312a43a4e34f89dd80b7e5499f58e9397470fe5321` |

## Hanya line ending

- `.gitignore`.
- `App.js`.
- `index.js`.
- `src/api/services/cashPaymentService.js`.
- `src/api/services/locationService.js`.
- `src/api/services/reportService.js`.
- `src/api/services/storeService.js`.
- `src/api/services/teamService.js`.
- `src/api/services/userService.js`.
- `src/api/services/visitService.js`.
- `src/components/ui/AppButton.js`.
- `src/components/ui/AppScreen.js`.
- `src/components/ui/EmptyState.js`.
- `src/components/ui/PageHeader.js`.
- `src/components/ui/PasswordInput.js`.
- `src/components/ui/SearchBar.js`.
- `src/components/ui/StatCard.js`.
- `src/components/ui/Surface.js`.
- `src/components/visit/VisitHeader.js`.
- `src/components/visit/VisitHistoryRow.js`.
- `src/components/visit/VisitLocationAudit.js`.
- `src/components/visit/VisitStatusBadge.js`.
- `src/components/visit/VisitStoreRow.js`.
- `src/components/visit/VisitStoreSummary.js`.
- `src/config/maps.js`.
- `src/screens/HomeScreen.js`.
- `src/screens/LoadingScreen.js`.
- `src/screens/MyLocationScreen.js`.
- `src/screens/MySummaryScreen.js`.
- `src/screens/StartVisitScreen.js`.
- `src/screens/VisitFormScreen.js`.
- `src/screens/VisitPhotoGalleryScreen.js`.
- `src/screens/admin/AdminDashboardScreen.js`.
- `src/screens/admin/TeamListScreen.js`.
- `src/screens/admin/UserListScreen.js`.
- `src/screens/spv/AlertListScreen.js`.
- `src/screens/spv/SalesDetailScreen.js`.
- `src/screens/spv/TargetRangeScreen.js`.
- `src/screens/spv/TeamSummaryScreen.js`.
- `src/screens/spv/TeamVisitListScreen.js`.
- `src/screens/spv/VisitAuditDetailScreen.js`.
- `src/styles/theme.js`.
- `src/styles/visitTheme.js`.
- `src/utils/adminUserListPresentation.js`.
- `src/utils/customerCatalogRequest.js`.
- `src/utils/date.js`.
- `src/utils/diagnosticLogger.js`.
- `src/utils/dummyStores.js`.
- `src/utils/locationDisclosure.js`.
- `src/utils/locationIntegrity.js`.
- `src/utils/locationPingScheduler.js`.
- `src/utils/locationPingSchedulerCore.js`.
- `src/utils/maps.js`.
- `src/utils/monitoringDashboardPresentation.js`.
- `src/utils/monitoringDetailPresentation.js`.
- `src/utils/monitoringMapPresentation.js`.
- `src/utils/monitoringSummaryPresentation.js`.
- `src/utils/phone.js`.
- `src/utils/roles.js`.
- `src/utils/targetRangePresentation.js`.
- `src/utils/userSapCode.js`.
- `src/utils/visitDashboardPresentation.js`.
- `src/utils/visitDurationPresentation.js`.
- `src/utils/visitLocationAudit.js`.
- `src/utils/visitLocationPresentation.js`.
- `src/utils/visitOptions.js`.
- `src/utils/visitPhotoMetadata.js`.
- `src/utils/visitPhotoPresentation.js`.
- `src/utils/visitRadiusDecision.js`.
- `src/utils/visitSampleQueue.js`.
- `src/utils/visitSampleQueueCore.js`.
- `src/utils/visitStorePresentation.js`.
- `tests/adminUserListPresentation.test.mjs`.
- `tests/customerCatalogLifecycle.test.mjs`.
- `tests/customerCatalogRequest.test.mjs`.
- `tests/locationPingScheduler.test.mjs`.
- `tests/mapMarkerRuntime.test.mjs`.
- `tests/monitoringDashboardPresentation.test.mjs`.
- `tests/monitoringDetailPresentation.test.mjs`.
- `tests/monitoringMapPresentation.test.mjs`.
- `tests/monitoringSummaryPresentation.test.mjs`.
- `tests/targetRangePresentation.test.mjs`.
- `tests/userSapCode.test.mjs`.
- `tests/visitDashboardPresentation.test.mjs`.
- `tests/visitDurationPresentation.test.mjs`.
- `tests/visitLocationAudit.test.mjs`.
- `tests/visitLocationPresentation.test.mjs`.
- `tests/visitPhotoMetadata.test.mjs`.
- `tests/visitPhotoPresentation.test.mjs`.
- `tests/visitRadiusDecision.test.mjs`.
- `tests/visitSampleQueue.test.mjs`.
- `tests/visitStorePresentation.test.mjs`.
- `tests/visitThemeContrast.test.mjs`.
