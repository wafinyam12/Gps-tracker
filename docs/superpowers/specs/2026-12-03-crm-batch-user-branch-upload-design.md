# Desain: Batch Upload User dan Cabang CRM

## Maksud

Mempercepat migrasi awal dan penambahan banyak akun/cabang lewat CRM dengan template spreadsheet yang dapat diunduh.

## Cakupan

- Halaman Manajemen User menyediakan template XLSX serta impor XLSX/CSV.
- Halaman Manajemen Cabang menyediakan template XLSX serta impor XLSX/CSV.
- Template hanya berisi header agar tidak ada baris contoh yang tidak sengaja tersimpan.
- Validasi seluruh baris sebelum menyimpan. Jika ada kesalahan, tidak ada data yang diimpor; hasil menunjukkan nomor baris dan kolom yang perlu diperbaiki.
- Maksimum 500 baris worksheet setelah header dan ukuran file 10 MB per impor.
- Pembacaan spreadsheet dibatasi ke 10 kolom user atau 9 kolom cabang agar sel tambahan tidak memperbesar pemakaian memori.
- Impor bersifat tambah saja. Duplikasi akun/cabang ditolak; data lama tidak diperbarui.
- Admin cabang hanya mengimpor role Sales untuk cabangnya. Superadmin dapat mengimpor semua role dan memilih cabang. Hanya superadmin yang dapat mengimpor cabang.
- User wajib memiliki nama, username, email, password, role, kode SAP untuk Sales, dan cabang untuk role Sales/SPV/Admin Cabang. Admin cabang memakai cabang akun sendiri; `branch_code` opsional dan bila diisi harus cocok.
- Cabang wajib memiliki nama, kode, DB SAP, latitude, dan longitude. Kredensial UD Portal opsional; username dan password harus diisi berpasangan.
- Status kosong berarti aktif; status eksplisit menerima `1/0`, `true/false`, atau `yes/no`.
- Password tidak dimasukkan ke pesan kesalahan, old input, maupun log hasil impor.

## Batas dan non-goal

- Impor tidak memperbarui akun atau cabang yang sudah ada dan tidak menghapus data.
- Tidak mengubah aplikasi mobile atau kontrak API.
- Tidak menambah dependency: `maatwebsite/excel` sudah dipakai CRM untuk ekspor XLSX.

## Pendekatan

1. **Template XLSX dan impor XLSX/CSV dengan Laravel Excel (dipilih):** memakai dependency yang sudah ada, nyaman diedit di Excel, dan tetap mendukung file CSV. Satu transaksi menjaga file tidak terimpor sebagian.
2. **CSV saja:** sederhana, tetapi lebih sulit untuk input koordinat dan identitas yang memerlukan format kolom teks di Excel.
3. **Impor parsial per baris:** menyimpan baris valid walau baris lain gagal, tetapi membuat hasil migrasi sulit dipastikan dan lebih mudah menghasilkan data setengah jadi.

Pendekatan pertama dipilih karena template XLSX dan pembacaan CSV tersedia tanpa instalasi paket baru. Pengguna dapat memperbaiki nomor baris yang dilaporkan lalu mengunggah ulang seluruh file.

## Antarmuka

- Tombol unduh template dan form file upload berada di halaman daftar masing-masing.
- Impor sukses menampilkan jumlah baris yang ditambahkan.
- Impor gagal menampilkan jumlah baris bermasalah dan sampai 50 rincian kesalahan; semua baris tetap tidak tersimpan.
