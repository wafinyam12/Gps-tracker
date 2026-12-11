# Pencarian Sales pada dropdown CRM

Change ID: `CRM-SAP-SEARCH-20261210-01`. Pengguna meminta pencarian pada pilihan Sales karena sudah ada lebih dari 50 akun. Implementasi ada pada source production lokal; patch pencarian ini belum dipasang pada server.

## Cara memakai

1. Buka **Master Toko → Sync Katalog SAP**.
2. Pilih cabang bila diperlukan.
3. Klik kolom **Sales yang diperbarui**, lalu ketik nama, cabang, atau kode SAP, misalnya `Erry`, `Banyuwangi`, atau `542`.
4. Klik hasil yang sesuai, atau gunakan panah atas/bawah dan Enter. Escape menutup hasil pencarian. Mengetik saja tidak mengganti Sales yang sudah dipilih; tidak ada hasil tidak mengirim formulir.
5. Klik **Mulai Sync Sekarang** setelah pilihan sudah benar. Untuk sync massal, pilih baris **Semua Sales pada cabang pilihan** secara eksplisit.

Pencarian juga tersedia pada filter **Sales pemilik customer** di daftar toko. Pilihan tetap mengikuti cabang serta hak akses yang disediakan backend. Pencarian aktif kembali sesudah tabel diperbarui oleh live refresh dan dinonaktifkan sementara saat sync berjalan. Jika JavaScript tidak termuat, pilihan native tetap tersedia.

## Pemasangan patch dua file

Arsip: `artifacts/releases/crm-sales-search-20261210/crm-sales-search-20261210.zip`. Paket awal sync manual tetap dipertahankan; patch ini memerlukan backend sync manual yang sudah dipasang.

| File dalam patch | Tujuan di server |
| --- | --- |
| `resources/views/crm/stores/index.blade.php` | `backend/resources/views/crm/stores/index.blade.php` |
| `public/js/crm-store-sync.js` | Folder `js` pada **webroot domain CRM**, sejajar `crm-live.js`; biasanya `public_html/js/crm-store-sync.js` |

Backup kedua file sebelumnya, lalu unggah kedua file patch. Bila webroot merupakan symlink ke `backend/public`, cukup gunakan path public yang dilayani domain tersebut. Pastikan `https://crm.juraganatap.com/js/crm-store-sync.js` memuat file terbaru. Kasus JSON mentah sebelumnya disertai HTTP 404 pada asset tersebut; menaruh file hanya di folder backend yang tidak dilayani domain tidak memperbarui asset browser.

Dari folder backend, jalankan:

```bash
php artisan view:clear
```

Muat ulang Master Toko dengan **Ctrl + Shift + R**. Template sudah memberi versi baru pada URL JavaScript untuk menghindari cache lama. Tidak ada migration, perubahan `.env`, dependency tambahan, atau OTA. Rollback dengan memulihkan kedua file backup dan membersihkan view cache lagi.

## Verifikasi

- **13 tes JavaScript lulus**, termasuk pencarian multi-kata/nama/cabang/kode SAP, batas cabang, pilihan tidak berubah saat mengetik, keyboard, klik, tanpa hasil, inisialisasi berulang, dan konfirmasi komposisi teks yang tidak mengganti Sales. Handler combobox produksi dijalankan dengan fixture DOM minimal; ini bukan uji visual browser. Review independen dilakukan dan temuan komposisi teks diperbaiki dengan regresi RED → GREEN.
- Seluruh suite backend **198 tests / 1.096 assertions lulus** dengan 16 deprecation metadata PHPUnit yang sudah ada. Database pengujian terisolasi pada `127.0.0.1:33077/gps_tracker_testing` dan SQLite memory.
- Sintaks JavaScript dan `git diff --check` diperiksa. Tampilan pada browser pengguna dan pemasangan patch server belum diverifikasi.
