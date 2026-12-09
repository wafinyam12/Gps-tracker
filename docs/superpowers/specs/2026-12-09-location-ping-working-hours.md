# Batas penyimpanan ping lokasi dalam WIB

Permintaan pengguna, 9 Desember 2026: terapkan validasi backend agar ping lokasi hanya disimpan mulai 07:30 sampai sebelum 18:00 WIB, mengurangi data malam hari. Pengguna mengonfirmasi paket backend sebelumnya sudah dipasang dan aman.

- Berlaku setiap hari pada endpoint rutin `POST /api/v1/location/ping` (Sales/SPV yang sudah memiliki akses).
- Jam server dalam `Asia/Jakarta` menentukan penerimaan. Waktu perangkat tidak dapat membuka akses di luar jam kerja.
- Timestamp pengambilan lokasi juga harus dalam jendela tersebut, agar ping malam tertunda tidak masuk pada pagi hari. Klien lama tanpa timestamp menggunakan waktu server.
- Penolakan menghasilkan HTTP 422 dengan `errors.working_hours`; mobile terpasang sudah membuang 422 tanpa retry. Tidak perlu OTA atau ID ping palsu.
- Penolakan tidak menyimpan `location_pings`, memperbarui snapshot user, atau membuat baris audit database baru. Autentikasi, validasi payload lain, dan audit kegagalan lain tetap berlaku.
- Waktu mulai inklusif 07:30:00; waktu akhir eksklusif 18:00:00. Tidak menambahkan pembatasan hari kerja atau menghapus data lama.
- Perubahan terpusat di recorder, respons controller, dan pengecualian audit yang hanya ditandai server. Check-in/out dan sampel kunjungan tetap mengikuti jalur sendiri.
- Sediakan patch backend production tanpa migration/config; jangan mengubah konfigurasi lingkungan atau source staging.
