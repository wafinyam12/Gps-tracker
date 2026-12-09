# Main and Staging Git Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans; work in the explicitly designated main and staging checkouts. User approved local branch setup and staging directory restructuring, without push.

**Goal:** Source saat ini menjadi main, staging menjadi linked worktree yang memakai fitur main dengan konfigurasi staging.

**Architecture:** Preserve history with a baseline tree commit descended from current HEAD and origin/main; retain backup refs. A linked worktree uses branch staging with a small environment-specific commit.

**Tech Stack:** Git, PowerShell, Python, Node test runner.

**Spec:** `docs/superpowers/specs/2026-12-09-main-staging-git.md`.

## Global Constraints

- Lokal saja; tanpa push/OTA/deploy.
- Main `D:/gps tracker`; staging `D:/sales daily staging`.
- Staging API/package/runtime/channel tetap terpisah; private environment tidak masuk Git.

## Task 1: Baseline, worktree dan verifikasi

- [x] Periksa Git, fetch metadata, dan minta pilihan scope/path yang belum ditentukan.
- [x] Backup riwayat/index/diff dan audit kandidat source melalui index sementara.
- [ ] Tulis catatan, commit baseline main dengan sejarah lama dipertahankan, lalu arahkan checkout utama ke main tanpa menulis ulang source aplikasi.
- [ ] Backup/move staging lama dan buat linked worktree staging; kembalikan hanya konfigurasi dan file lokal dari environment staging itu sendiri.
- [ ] Verifikasi ancestry, tree, batas diff lingkungan, tes mobile dan hash backend; review independen.
- [ ] Finalkan catatan/laporan/snapshot dan commit dokumen pada kedua branch; pastikan status bersih dan tidak push.
