# Pengiriman ping lokasi

Status 8 Desember 2026: perubahan disiapkan di workspace, belum diterapkan ke staging/production dan belum dipublikasikan sebagai OTA.

## Perilaku mobile

- Jadwal awal acak 0–60 detik per akun/perangkat, disimpan di SecureStore agar restart tidak memulai gelombang baru.
- Kelayakan kirim berikutnya 120–150 detik ketika bergerak, 240–300 detik ketika diam. Ini bukan timer waktu nyata: pengiriman menunggu callback GPS dan bisa terlambat karena Android/iOS, penghematan baterai, atau jaringan.
- Observasi umum memakai Balanced sekitar 60–75 detik dengan offset perangkat. Kunjungan tetap memakai High setiap 60 detik dan antrean sampel terpisah. Pengamatan lokal lebih sering daripada upload untuk memeriksa gerakan dan jadwal retry. Penghematan baterai belum diukur pada HP nyata.
- Home tidak menambah watcher GPS jika tracking background sudah aktif. Pembacaan lokasi khusus layar peta/check-in tetap mengikuti kebutuhan layar tersebut.
- Maksimal satu upload rutin aktif dalam runtime JS bersama. Penyimpanan state tidak menunggu jaringan. Tidak ada `sleep` HTTP di Laravel atau timer background panjang.
- Simpan satu observasi terbaru dan satu payload yang sedang dikirim/diulang. UUID payload tidak berubah pada retry. Tidak ada penumpukan seluruh ping selama offline.
- Error jaringan, HTTP 429, dan 5xx mendapat maksimal tiga retry dengan jeda dasar 5/15/30 detik + jitter 0–15 detik; kesempatan retry menunggu callback GPS berikutnya. `Retry-After` juga berlaku jika titik lama sudah kedaluwarsa. Setelah batas retry, tunggu siklus biasa berikutnya.
- Jangan kirim titik mocked, koordinat tidak valid, akurasi >300 m, umur >5 menit, atau waktu >1 menit di masa depan. Sampel kunjungan dan pemeriksaan integritas backend tetap terpisah.
- Consent dan identitas akun diperiksa kembali sebelum upload; logout/stop tracking menghapus state ping akun tersebut.

Check-in, checkout, foto, dan API lain tidak memakai scheduler ini.

## Backend dan urutan penerapan

Pertama upload **hanya migration** `database/migrations/2026_12_08_000000_add_delivery_identity_to_location_pings.php`. Migration menambah `client_uuid`, `integrity_reason`, dan unique index `(user_id, client_uuid)`. UUID nullable agar APK lama tetap didukung. Jadwalkan saat trafik rendah karena pembuatan index dapat menahan akses tabel, bergantung ukuran tabel dan server. Jalankan dari root Laravel setelah meninjau migration pending lainnya:

```bash
php artisan migrate:status
php artisan migrate --path=database/migrations/2026_12_08_000000_add_delivery_identity_to_location_pings.php --force
```

Setelah migration berhasil, upload `app/Models/LocationPing.php` dan `app/Services/LocationPingRecorder.php`, kemudian **terakhir** `app/Http/Controllers/Api/LocationController.php`. Urutan ini membuat controller baru baru dipakai setelah kolom dan service tersedia. Uji satu ping dan replay UUID yang sama sebelum mobile baru dibagikan.

Transaksi mengunci baris pengguna yang bersangkutan, memeriksa UUID, lalu menyimpan ping dan snapshot bersama. Tidak ada antrean global: pengguna berbeda diproses secara independen. Replay mengembalikan ID dan hasil integritas semula dengan HTTP 201. Lokasi yang waktu rekamnya lebih lama tetap dapat tersimpan sebagai riwayat, tetapi tidak menggantikan snapshot yang lebih baru.

Setelah backend siap, uji APK/OTA pada perangkat staging. Bundle production lokal **`tmp/location-ping-ota-117-final`** memakai runtime 1.1.7 dan mencakup perubahan target harian yang belum dipublikasikan sebelumnya. Publikasi production memerlukan backend target harian dan ping siap; lihat [catatan rilis](../release/mobile-production-1.1.7.md). Bundle production tidak digunakan untuk pengujian staging yang menulis data: ekspor bundle staging terpisah dengan API staging.

Rollback mobile dapat mengembalikan bundle sebelumnya tanpa menghapus kolom backend. Bila kode backend dikembalikan, pertahankan kolom nullable sampai aplikasi yang mengirim UUID tidak lagi dipakai. Jangan rollback schema selama kode baru masih aktif.

## Verifikasi operasional

- Bergerak dan diam masing-masing 15–30 menit pada perangkat nyata; periksa interval, baterai, pembaruan peta, serta check-in/checkout selama upload lambat.
- Matikan jaringan, kemudian hidupkan kembali. Pastikan hanya lokasi terbaru yang dikirim setelah retry usang selesai, tanpa gelombang riwayat GPS.
- Coba logout, ganti akun, tolak consent, lalu restart aplikasi. Pastikan tidak ada upload memakai akun lain atau consent lama.
- Pastikan visit tetap mengumpulkan sampel sekitar satu menit dan mengunggah batch, termasuk saat checkout.
- Ulangi burst staging 50 pengguna dan beban campuran foto/check-in/checkout. Uji tersebar 2–5 menit mengukur penggunaan biasa; itu tidak menggantikan tes burst.

Run staging `32885550890c` sebelumnya berhasil 139/150, dengan 11 kegagalan membuka koneksi MySQL pada autentikasi. Optimisasi ini belum membuktikan batas hosting teratasi. Periksa `.logs/mysql_connection_limit.log`, worker PHP, dan efektivitas `DB_PERSISTENT` pada request web sesuai [runbook load test](location-load-test.md).
