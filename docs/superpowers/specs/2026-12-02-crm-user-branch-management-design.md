# Desain: Manajemen User dan Cabang di CRM

## Maksud

Admin perlu menambahkan dan mengelola akun serta data cabang dari CRM web, dengan alur dan batas akses yang sudah dipakai aplikasi mobile.

## Cakupan

- Tambahkan navigasi CRM untuk **Manajemen User** dan **Manajemen Cabang**.
- User: daftar dengan pencarian dan filter role/status/cabang, tambah, edit, ubah status aktif, dan hapus lunak. Form memuat identitas, kontak, password, role, kode SAP, cabang, dan status seperti mobile.
- Cabang (`Team` di backend): daftar dan pencarian; tambah, edit, ubah status, dan hapus mengikuti kemampuan role mobile. Form memuat nama, kode, area, DB SAP, kredensial UD Portal, koordinat, dan status.
- Pertahankan validasi Laravel yang sudah dipakai API: username/email unik, password minimal 8 karakter, kode SAP wajib untuk Sales, field cabang sesuai role, serta kode/DB SAP dan koordinat cabang valid.
- Kredensial UD Portal tidak pernah ditampilkan kembali. Saat edit, password kosong berarti pertahankan password tersimpan selama username masih diisi; mengosongkan username menghapus kedua kredensial.
- Aksi berbahaya meminta konfirmasi; akun sendiri tidak dapat dinonaktifkan atau dihapus; cabang yang masih memiliki anggota tidak dapat dihapus.

## Batas akses

- Hanya `admin` dan `superadmin` yang dapat membuka manajemen user dan cabang.
- Admin cabang hanya mengelola user Sales dan cabang miliknya sendiri; cabang user diisi otomatis.
- Superadmin dapat mengelola semua user, semua cabang, dan semua role.
- Jika akun memiliki role yang tumpang tindih, superadmin mendapat cakupan superadmin; role admin tanpa superadmin tetap dibatasi ke cabangnya dan hanya dapat mengelola akun yang ber-role Sales saja.
- Hanya superadmin yang dapat membuat atau menghapus cabang. Daftar cabang dan edit cabang mengikuti pembatasan API: admin hanya cabangnya, superadmin semua cabang. Status cabang dapat diubah pada form edit seperti di mobile.
- Cek akses dilakukan pada route/controller, bukan hanya dengan menyembunyikan tombol.
- Route manajemen menolak sesi CRM yang akunnya sudah nonaktif.

## Pendekatan

1. **Halaman Blade dengan autentikasi sesi CRM (pilihan):** memakai route/controller web dan model/validasi Laravel, konsisten dengan struktur CRM dan otorisasi browser. Ini mengikuti platform CRM saat ini tanpa menyimpan token Sanctum di browser.
2. **Memanggil REST API mobile dari halaman web:** memakai endpoint CRUD yang tersedia, tetapi membutuhkan autentikasi token di browser dan membawa model autentikasi mobile ke sesi web. Tidak cocok dengan login CRM saat ini.

## Tampilan dan perilaku

Halaman memakai layout dan gaya CRM yang sudah ada. Daftar menyajikan pencarian/filter, status ringkas, tabel yang responsif, pagination, empty state, dan pesan validasi/sukses/gagal yang jelas. Form tambah/edit menggunakan Blade, CSRF, dan input yang sesuai field mobile. Koordinat cabang dimasukkan manual; pemilihan lokasi perangkat di mobile tidak menjadi bagian alur CRM.

## Di luar cakupan

- Mengubah aplikasi mobile atau endpoint API.
- Mengganti alur autentikasi CRM.
- Memperlihatkan atau mengirim ulang password yang sudah tersimpan.
- Mengubah route atau kontrak respons API; normalisasi server bersama boleh diperbarui untuk mempertahankan nilai identifier dan kredensial yang sudah dinormalisasi oleh mobile.

## Pilihan implementasi

Gunakan controller dan view Blade khusus CRM untuk user dan cabang, dengan otorisasi sesi web dan validasi server-side. Ikuti model, role, field, status, serta aturan akses yang sudah ada di endpoint API. Tidak diperlukan migrasi database.
