# Main dan staging sebagai checkout Git lokal

Pengguna meminta source terkini `D:/gps tracker` dijadikan main dan source staging disamakan dengannya. Pada klarifikasi pengguna memilih **lokal saja, tanpa push**, serta mengizinkan perapian staging menjadi monorepo dengan backend `D:/sales daily staging/gps-tracker` dan backup folder sebelumnya.

- Jadikan isi project lokal terbaru baseline branch `main`, dengan riwayat HEAD lama dan `origin/main` tetap terjangkau. Jangan mengganti isi project dengan source September.
- Backup Git bundle, index, diff kerja, serta source sebelum penataan. Simpan staging lama di `D:/sales daily staging-backup-20261209-before-git`.
- Buat linked worktree repo yang sama pada `D:/sales daily staging`, branch `staging`; tidak membuat repo backend terpisah/flattened.
- Source fitur backend/mobile mengikuti main termasuk perbaikan SAP dan batas jam ping. Pertahankan konfigurasi staging asli, tes config staging, alat loadtest khusus staging, serta environment/dependency lokal staging. Tidak menyalin environment atau dependency production ke staging.
- Hindari melacak environment privat, artifact rilis, task state dan dependency. File `.env.testing` lokal yang sudah dilacak legacy dikeluarkan dari tracking baru tanpa menghapus file fisik.
- Perbarui instruksi/source paths, default alat deploy, approval record dan laporan snapshot. Jelaskan workflow `git merge main` lokal; `git pull` baru dipakai setelah push disetujui dan tracking remote tersedia.
- Verifikasi tree main sesuai source fisik, ancestry main↔origin/main dan main→staging, perbedaan terbatas lingkungan, tes config/scheduler/customer mobile dan hash kesetaraan backend.
- Tidak melakukan push, deploy, build APK atau publikasi OTA dalam task ini. Baseline Git bukan bukti deployment atau persetujuan rilis seluruh perubahan historis.
