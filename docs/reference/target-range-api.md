# API target harian Area Manager

Fitur ini tersedia untuk akun Area Manager (`spv`) yang memiliki `team_id` dan menggunakan token Sanctum aktif. Semua URL di bawah memakai prefix `/api/v1` dan header `Authorization: Bearer <token>` serta `Accept: application/json`.

## Daftar Sales yang dapat ditarget

`GET /target/eligible-sales`

Respons sukses (200):

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "sales": [
      { "id": 12, "name": "Sales Contoh" }
    ]
  }
}
```

Daftar hanya berisi akun aktif dengan role `sales` pada cabang (`team_id`) milik Area Manager. Parameter cabang dari klien tidak digunakan. Akun tanpa cabang mendapat 403.

## Simpan target untuk satu tanggal atau rentang

`POST /target/range-set`

Contoh untuk Sales tertentu:

```json
{
  "selection": "selected",
  "user_ids": [12, 13],
  "date_from": "2026-11-17",
  "date_to": "2026-11-19",
  "target_visits": 6
}
```

Gunakan `selection: "all"` tanpa `user_ids` untuk semua Sales aktif di cabang Area Manager. Server memilih penerima saat permintaan diproses. Bila `user_ids` tetap dikirim pada mode `all`, nilainya diabaikan.

- `date_from` dan `date_to` memakai format `YYYY-MM-DD`, inklusif, maksimal 31 hari.
- `target_visits` bilangan bulat 0 sampai 100; 0 menandai hari libur tanpa kewajiban kunjungan.
- Mode `selected` memerlukan 1 sampai 100 ID unik yang seluruhnya merupakan Sales aktif di cabang Area Manager. ID lintas cabang atau user bukan Sales menyebabkan 403 tanpa menulis target apa pun.
- Daftar penerima kosong atau nilai tidak valid menyebabkan 422.
- Seluruh pasangan Sales dan tanggal disimpan melalui satu transaksi database. Target untuk pasangan yang sudah ada ditimpa dan `set_by` diisi dengan ID Area Manager. Permintaan ulang tidak membuat baris ganda karena tabel `daily_targets` memiliki kunci unik `(user_id, target_date)`.

Respons sukses (201):

```json
{
  "success": true,
  "message": "Target harian berhasil disimpan.",
  "data": {
    "sales_count": 2,
    "days_count": 3,
    "targets_written": 6
  }
}
```

`targets_written` adalah jumlah pasangan Sales dan tanggal yang diproses, termasuk target lama yang diperbarui. Tanggal yang belum pernah diatur memakai default berdasarkan tanggal target dalam WIB: Senin–Jumat **7 kunjungan**, Sabtu **2 kunjungan**, Minggu **0 kunjungan** (libur). Total default satu minggu adalah **37 kunjungan**. Hari Minggu tanpa kunjungan tidak memunculkan peringatan kurang target. Target yang diatur manual tetap diprioritaskan. Endpoint lama `POST /target/set` dan `POST /target/bulk-set` tetap tersedia; keduanya menolak penerima yang bukan Sales dan juga menerima target 0 untuk hari libur.

## Penerapan default mingguan (7 Desember 2026)

Sertakan `app/Models/DailyTarget.php`, `app/Services/Visits/VisitAnalyticsService.php`, `app/Http/Controllers/Api/DailyTargetController.php`, dan migration `database/migrations/2026_12_07_000000_adjust_automatic_daily_target_defaults.php` saat memperbarui backend. Jalankan:

```bash
php artisan migrate --force
php artisan optimize:clear
```

Migration menyesuaikan default lama bernilai 5 yang dibuat otomatis (`set_by` kosong) untuk hari ini menurut WIB dan tanggal berikutnya: Senin–Jumat menjadi 7, Sabtu menjadi 2, Minggu menjadi 0. Target yang ditetapkan manager, tanggal yang sudah lewat, dan nilai khusus selain 5 dipertahankan. Rollback migration tidak mengembalikan data target karena target dapat sudah diubah manual setelah penerapan.

Ringkasan target di mobile menampilkan nilai dari API. Isian awal dan keterangan pada form pengaturan berada di kode aplikasi, sehingga pembaruan form memerlukan OTA. Form terbaru mengisi target menurut tanggal mulai dan mempertahankan nilai yang sudah diedit manager ketika tanggal diganti. Nilai yang dikirim melalui pengaturan rentang tetap berlaku sama untuk semua tanggal dalam rentang tersebut. Terapkan backend terlebih dahulu sebelum OTA agar target 0 yang dikirim form dapat diterima.

## Pemindahan awal fitur rentang ke staging (riwayat)

Pada rilis awal fitur rentang, pindahkan `routes/api.php` dan `app/Http/Controllers/Api/DailyTargetController.php` (minimal commit `9bf3e56`) ke path yang sama di backend staging. Rilis awal tersebut tidak menambah migration atau dependency; tabel `daily_targets` dari fitur target lama tetap dipakai. Pembaruan default mingguan di atas memerlukan migration tambahan. `tests/Feature/TargetRangeApiTest.php` boleh ikut untuk CI, tetapi tidak diperlukan untuk melayani API.

Jalankan dari folder backend staging:

```bash
php artisan optimize:clear
php artisan route:list --path=target
```

Pastikan route `target/eligible-sales` dan `target/range-set` terlihat. Uji GET dengan token Area Manager uji; pastikan hanya Sales cabang sendiri yang tampil. Sesudah backend siap, barulah OTA mobile target harian diterbitkan ke channel staging runtime 1.1.5.
