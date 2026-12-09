# Audit request API dan kesehatan sistem

CRM menyediakan halaman **Audit API & Health** khusus superadmin di `/crm/system`.

## Data yang dicatat

Mulai setelah migration aktif, setiap request pada path `/api` menyimpan request ID, waktu UTC, method, route, action controller, user ID dan role, status HTTP, durasi, nama field request, nama field validasi, dan kelas exception bila tersedia. Isi payload/response, token, header, alamat IP, pesan exception, dan stack trace tidak disimpan di tabel audit.

Gunakan request ID dari aplikasi untuk mencari request tertentu. Catatan Laravel yang sudah ada tetap ditulis ke `storage/logs`; baris exception tambahan memuat request ID agar mudah dikorelasikan. Log CRM baru tidak mengisi ulang histori sebelum deployment.

## Kesehatan sistem

Halaman memeriksa request Laravel yang sedang dilayani, query dasar database, kemampuan tulis direktori storage/logs lokal, dan metrik antrean database bila queue memakai driver `database`. Disk foto eksternal tidak diprobe dan jumlah antrean tidak membuktikan proses worker masih hidup. Pemeriksaan ini bersifat baca-saja.

## Deployment dan retensi

Setelah merilis kode:

1. Jalankan `php artisan migrate --force` untuk membuat tabel `api_request_logs`.
2. Pastikan scheduler Laravel aktif (`php artisan schedule:run` dari cron sesuai panduan hosting). Perintah `system:prune-api-request-logs` dijadwalkan harian pukul 02:45 WIB.
3. Login memakai akun `superadmin`, buka `/crm/system`, lalu periksa status health dan satu request API baru.

Record audit yang lebih lama dari 30 hari dihapus oleh scheduler. Untuk menjalankan pembersihan manual gunakan `php artisan system:prune-api-request-logs`.
