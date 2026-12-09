# Uji beban ping lokasi melalui terminal staging atau CMD

Uji ini melepas request dari akun Sales dummy berbeda dalam satu gelombang ke `https://crm-sales.utomo-dev.xyz/api/v1/location/ping`. Gunakan untuk menilai respons backend saat 5, lalu 50 pengguna mengirim hampir bersamaan. Jumlah request dibatasi; tidak ada retry otomatis. Skrip menolak URL production.

## 1. Siapkan akun di backend staging

Salin file `gps-tracker/app/Console/Commands/LocationLoadTestUsers.php` ke path relatif `app/Console/Commands/LocationLoadTestUsers.php` pada backend staging. Tidak memerlukan migration atau dependency baru. Laravel menemukan command secara otomatis.

Jalankan di folder backend **staging**, tempat file `artisan` berada:

```cmd
php artisan loadtest:location-users --count=50
```

Command memerlukan `APP_URL` dengan host `crm-sales.utomo-dev.xyz`, atau localhost untuk pengujian lokal. Periksa konfigurasi bila host ditolak; URL production tidak didukung. Role `sales` dengan guard `web` harus sudah tersedia.

Hasilnya:

- 50 akun baru bernama `loadtest_<RUN_ID>_<nomor>`, role Sales, tanpa cabang atau kode SAP sehingga tidak memicu sinkronisasi SAP terjadwal.
- Token berbeda per akun, berlaku 24 jam. Persiapan langsung melalui console menghindari batas login per IP.
- File token di `storage/app/private/location-loadtest-<RUN_ID>.json`; token tidak dicetak di terminal.
- Run ID persiapan dan perintah penonaktifan ditampilkan. Simpan Run ID ini.

Untuk pengujian langsung di staging, gunakan file token pada server tersebut. Akun lama tidak diubah oleh command ini.

## 2. Jalankan langsung di terminal SSH staging

### PHP: Hostinger tanpa Node.js

Salin **satu file** `tools/loadtest/location-ping.php` dari workspace ke `tools/loadtest/location-ping.php` di dalam backend staging yang berisi `artisan`. Skrip memakai PHP CLI 8.2+ dengan ekstensi cURL; tidak membutuhkan Node.js, Composer install, atau library tambahan. Semua request dalam satu gelombang dijalankan menggunakan cURL multi.

Gunakan file token yang sudah dibuat pada langkah 1. Jika akun dummy dan token masih tersedia (masa berlaku 24 jam), persiapan akun cukup dilakukan sekali. Ganti `RUN_ID_PERSIAPAN` berikut dengan ID persiapan sebenarnya:

```bash
php --version
TOKEN_FILE="storage/app/private/location-loadtest-RUN_ID_PERSIAPAN.json"
php tools/loadtest/location-ping.php --tokens="$TOKEN_FILE" --users=5 --rounds=1
```

Jika respons normal, uji satu gelombang 50 request:

```bash
php tools/loadtest/location-ping.php --tokens="$TOKEN_FILE" --users=50 --rounds=1
```

Untuk tiga gelombang, total 150 POST ping dengan jeda 10 detik setelah setiap gelombang selesai:

```bash
php tools/loadtest/location-ping.php --tokens="$TOKEN_FILE" --users=50 --rounds=3 --pause-ms=10000
```

Target default adalah `https://crm-sales.utomo-dev.xyz/api/v1`. Laporan versi PHP disimpan di `storage/app/private/location-loadtest-report-<RUN_ID_UJI>.json`. Opsi `--timeout-ms=15000` mengatur timeout setiap request; maksimal 60 detik. Opsi `--out=storage/app/private/nama-baru.json` menentukan file laporan; file yang sudah ada tidak ditimpa. Skrip menolak akses melalui HTTP/browser dan URL target production. Jika cURL PHP CLI belum aktif, skrip berhenti sebelum pengujian dimulai.

Generator beban pada mesin yang sama juga memakai CPU/RAM. Hasilnya terutama menilai kapasitas backend dari server tersebut; latensi dari HP/jaringan seluler perlu diukur terpisah. Ctrl+C menghentikan skrip PHP; laporan baru ditulis setelah run selesai, sehingga run yang dihentikan dapat belum menghasilkan laporan.

### Node.js: alternatif jika tersedia

Salin file `tools/loadtest/location-ping.mjs` dari workspace ke `tools/loadtest/location-ping.mjs` **di dalam folder backend staging yang berisi `artisan`**. Skrip ini mandiri; tidak memerlukan `node_modules`, `npm install`, atau struktur workspace lokal.

Gunakan terminal SSH, lalu masuk ke folder backend staging. Periksa Node.js 20.3 atau lebih baru:

```bash
pwd
ls artisan tools/loadtest/location-ping.mjs
node --version
```

Gunakan lokasi file JSON yang dicetak pada langkah 1. Ganti `RUN_ID_PERSIAPAN` pada contoh ini dengan ID persiapan yang sebenarnya:

```bash
TOKEN_FILE="storage/app/private/location-loadtest-RUN_ID_PERSIAPAN.json"
node tools/loadtest/location-ping.mjs --tokens "$TOKEN_FILE" --users 5 --rounds 1
```

Jika respons normal, kirim satu gelombang 50 request:

```bash
node tools/loadtest/location-ping.mjs --tokens "$TOKEN_FILE" --users 50 --rounds 1
```

Untuk tiga gelombang, total 150 POST ping:

```bash
node tools/loadtest/location-ping.mjs --tokens "$TOKEN_FILE" --users 50 --rounds 3 --pause-ms 10000
```

Target default tetap domain `https://crm-sales.utomo-dev.xyz/api/v1`, walaupun penguji dijalankan pada server staging. Laporan ditulis ke folder `tmp/` di dalam backend staging. Generator beban pada mesin yang sama juga memakai CPU/RAM; hasil ini terutama menilai kapasitas backend dari server tersebut, sedangkan latensi dari HP/jaringan seluler perlu diukur terpisah.

### Alternatif: CMD di komputer penguji

Jika menjalankan dari komputer Windows, salin file token secara privat ke `D:\gps tracker\tmp\location-loadtest.json`. Folder `tmp` diabaikan Git.

Gunakan Node.js 20.3 atau lebih baru. Proyek saat disiapkan memakai Node.js 24. Tidak perlu `npm install` atau tool tambahan.

```cmd
cd /d "D:\gps tracker"
node --version
```

Mulai dengan 5 pengguna, satu gelombang:

```cmd
node tools\loadtest\location-ping.mjs --tokens tmp\location-loadtest.json --users 5 --rounds 1
```

Jika respons normal, uji **50 pengguna, satu gelombang**:

```cmd
node tools\loadtest\location-ping.mjs --tokens tmp\location-loadtest.json --users 50 --rounds 1
```

Untuk melihat konsistensi, jalankan tiga gelombang dengan jeda 10 detik setelah setiap gelombang selesai, total **150 POST ping**:

```cmd
node tools\loadtest\location-ping.mjs --tokens tmp\location-loadtest.json --users 50 --rounds 3 --pause-ms 10000
```

Sebelum pengukuran, skrip memanggil `GET /auth/me` sekali per akun dengan maksimal lima request paralel. Identitas harus berbeda, aktif, role Sales/SPV, dan username berawalan `loadtest_`. Jika syarat ini gagal, pengiriman ping tidak dimulai. Request persiapan tersebut tidak masuk statistik ping.

Setiap request ping memakai waktu UTC saat dikirim, koordinat dummy Jakarta yang tetap, akurasi 10 m, dan `is_mock_location=false`, sehingga melalui validasi ping normal. Ping uji mengubah posisi dan histori **akun dummy**. Ctrl+C menghentikan pengujian; versi Node menulis laporan parsial jika sudah memasuki gelombang ping. Timeout per request 15 detik, dapat diubah dengan `--timeout-ms` sampai maksimal 60 detik. Batas kedua skrip: 100 pengguna dan 10 gelombang.

## 3. Baca hasil

Terminal menampilkan jumlah sukses/gagal, distribusi status HTTP, dan p95 per gelombang. Laporan JSON versi PHP tersimpan di `storage/app/private/location-loadtest-report-<RUN_ID_UJI>.json`; versi Node di `tmp/location-loadtest-report-<RUN_ID_UJI>.json`. Laporan berisi ID akun, ID request/ping, status, dan durasi; tidak menyimpan token.

| Hasil | Makna |
| --- | --- |
| Sukses | HTTP 201, respons sukses, ID ping tersedia, dan `trusted=true`. |
| p50 / p95 | Separuh / 95% request selesai dalam waktu tersebut. Angka mencakup jaringan, TLS, waktu antre, dan pembacaan respons. |
| 401 | Token salah atau kedaluwarsa. |
| 403 | Akun tidak aktif atau role/akses tidak sesuai. |
| 422 / untrusted | Validasi atau integritas lokasi bermasalah. |
| 429 | Batas request terlampaui; bukan bukti CPU/database penuh. |
| 5xx / timeout | Periksa log aplikasi, web server, database, dan kapasitas worker. |

### Jika preflight gagal HTTP 500

Preflight memanggil `/auth/me` dengan maksimal lima request paralel. Kegagalan pada tahap ini terjadi sebelum POST ping dimulai. Skrip PHP terbaru membedakan error koneksi, HTTP 401/403/429/5xx, identitas akun, status aktif, dan role. Untuk setiap kegagalan, skrip mencetak nomor akun dan `request_id=lt-...-pre-...` yang dapat dicari pada log Laravel. Skrip versi awal memakai pesan umum tentang role untuk semua kegagalan; teks tersebut tidak membuktikan role salah.

File token berisi token dan metadata akun; role diperiksa melalui database/API. Pemeriksaan baca untuk satu run persiapan dapat dijalankan melalui Tinker. Ganti `RUN_ID_PERSIAPAN` berikut dengan ID persiapan sebenarnya:

```bash
php artisan tinker --execute='$q=App\Models\User::where("username","like","loadtest_RUN_ID_PERSIAPAN_%"); dump(["total"=>(clone $q)->count(),"sales_aktif"=>(clone $q)->where("is_active",true)->whereHas("roles",fn($r)=>$r->where("name","sales")->where("guard_name","web"))->count()]);'
```

Untuk fixture 50 akun, hasil yang diharapkan adalah `total=50` dan `sales_aktif=50`. Perintah ini tidak mengubah role atau mencetak token. Jika log menunjukkan `SQLSTATE[HY000] [2002] Operation not permitted` saat membaca `personal_access_tokens`, pembukaan koneksi MySQL gagal sebelum token/role dapat diperiksa. Korelasikan log terbaru dengan request ID; pesan itu sendiri belum membuktikan penyebab penolakan koneksi atau kapasitas maksimum hosting.

### Hostinger: batas koneksi baru MySQL

Hostinger mendokumentasikan batas **20 koneksi MySQL baru per detik per paket hosting**, dibagi seluruh website pada paket tersebut, beserta error `SQLSTATE[HY000] [2002] Operation not permitted`. Pola preflight yang lolos sekitar 20 request lalu gagal pada pembukaan koneksi cocok dengan batas ini. [Rujukan Hostinger](https://www.hostinger.com/support/how-to-fix-mysql-operation-not-permitted-error/).

Konfirmasi dengan mencocokkan waktu kejadian pada `.logs/mysql_connection_limit.log` melalui File Manager Hostinger. `SHOW PROCESSLIST` hanya menunjukkan koneksi yang sedang aktif, sehingga tidak membuktikan apakah batas koneksi baru per detik telah tercapai. Jika staging dan production berada pada paket yang sama, kuota koneksi baru dipakai bersama.

Perubahan `DB_HOST` saja tidak menyelesaikan batas laju koneksi. Untuk koneksi Laravel bernama `mysql`, `config/database.php` menyediakan opsi pemakaian ulang koneksi PDO, default nonaktif. Terapkan file tersebut ke staging dan tambahkan ke `.env` staging:

```dotenv
DB_PERSISTENT=true
```

Jalankan dari backend staging:

```bash
php artisan config:clear
php artisan config:cache
php artisan tinker --execute='dump(config("database.connections.mysql.options")[PDO::ATTR_PERSISTENT] ?? false);'
```

Pemeriksaan konfigurasi harus mencetak `true`. Menambahkan variabel `.env` saja belum cukup jika file `config/database.php` di server belum memuat opsi tersebut. Tidak ada migration atau dependency baru.

Ulangi uji 5 pengguna, lalu 50 pengguna dengan skrip yang sama. Mode persisten memakai ulang koneksi pada worker yang sesuai; worker baru masih dapat membuka koneksi baru. Periksa juga batas koneksi bersamaan paket, karena koneksi persisten dapat tetap terbuka ketika worker menganggur. [Dokumentasi PHP](https://www.php.net/manual/en/features.persistent-connections.php).

Mode persisten juga mempertahankan state koneksi seperti temporary table, session setting, dan transaksi yang belum selesai; gunakan dahulu pada staging dengan alur aplikasi normal. Perubahan kode ini hanya menyediakan opsi untuk driver `mysql` yang muncul pada log kasus ini. Uji lokal `MySqlPersistentConnectionTest` membandingkan ID koneksi MySQL nyata sebelum dan sesudah Laravel disconnect, untuk mode aktif, nonaktif, dan default. Hasil lokal tidak membuktikan bahwa worker hosting telah memakai ulang koneksi; hasil staging tetap perlu diukur.

Untuk menonaktifkan kembali, set `DB_PERSISTENT=false`, lalu jalankan `php artisan config:clear` dan `php artisan config:cache`. Jika koneksi persisten lama masih ditahan worker, recycle/restart worker PHP melalui mekanisme yang tersedia pada hosting agar koneksi lama dilepas.

Exit code 0 berarti semua ping pada run diterima sebagai trusted dengan ID unik. Exit code 1 menandai kegagalan atau persiapan yang gagal; versi Node memakai 130 untuk interupsi saat pengujian berjalan. `p95 < 1.000 ms` dapat dipakai sebagai sasaran awal pengujian ping, dengan syarat tidak ada kegagalan; ini bukan kapasitas production yang sudah terbukti.

Saat pengujian, pantau CPU/RAM server, PHP worker, koneksi database, dan slow query. Audit API dapat dicari dengan prefix ID request `lt-<RUN_ID_UJI>-` pada dashboard System. Jika tabel audit tersedia, gunakan query baca berikut dengan Run ID laporan pengujian:

```sql
SELECT status, COUNT(*) AS total, MAX(duration_ms) AS max_app_ms
FROM api_request_logs
WHERE request_id LIKE 'lt-<RUN_ID_UJI>-%'
GROUP BY status;
```

Uji ini adalah burst dari satu komputer. Hasilnya belum mengukur akurasi GPS, baterai HP, atau penggunaan campuran ping + foto + checkout. Perbedaan spesifikasi, data, cache, dan jaringan staging/production memengaruhi hasil walaupun konfigurasinya sama.

## 4. Selesai: nonaktifkan akun dummy

Di backend staging, gunakan **Run ID persiapan PHP** yang tercetak pada langkah 1:

```cmd
php artisan loadtest:location-users --cleanup=RUN_ID_PERSIAPAN
```

Ganti `RUN_ID_PERSIAPAN` dengan ID yang dicetak saat persiapan. Command menonaktifkan akun dummy dari run tersebut, mencabut tokennya, dan menghapus file token di storage privat server. Ping hasil uji tetap tersedia untuk pemeriksaan. Hapus salinan file token di komputer setelah selesai. Untuk berbagi hasil, gunakan laporan tanpa token dari lokasi yang dicetak skrip.

## Verifikasi alat secara lokal

```cmd
node --test tools\loadtest\tests\location-ping.test.mjs
```

Tes Node memakai server HTTP lokal, termasuk 50 request yang tumpang tindih, token milik akun yang sama, HTTP 429, lokasi untrusted, timeout, dan penolakan URL production. Tes Laravel untuk persiapan akun berada di `tests/Feature/LocationLoadTestPreparationTest.php` dan dijalankan pada database testing terpisah. Pengujian alat ini belum menjadi hasil uji kapasitas staging.

Pengembangan varian PHP juga diuji melalui server HTTP lokal: `node --test tools/loadtest/tests/location-ping-php.test.mjs`, dengan `PHP_BINARY` menunjuk executable PHP bila tidak tersedia pada PATH. Node hanya dipakai untuk harness pengujian pengembang; eksekusi skrip PHP pada Hostinger tidak membutuhkannya.
