# Pengamanan akses API mobile

Penilaian kode 8 Desember 2026; rekomendasi ini belum merupakan implementasi autentikasi baru atau audit keamanan lengkap.

## Yang sudah tersedia

- Route API operasional memakai Laravel Sanctum, akun aktif, dan middleware role.
- Token memiliki masa berlaku 30 hari; mobile menyimpan token di Expo SecureStore dan mencoba rotasi setelah 20 hari. Logout dan logout-all mencabut token; login mengganti token dengan nama perangkat yang sama. Nama perangkat adalah label, bukan bukti kepemilikan perangkat.
- Login dibatasi per IP dan identifier, disertai pencatatan percobaan gagal. Endpoint API, ping, check-in, dan upload juga punya batas per pengguna.
- Otorisasi tiap objek/cabang tetap harus diuji tersendiri; keberadaan middleware role saja tidak membuktikan semua endpoint bebas akses lintas pengguna.

## Prioritas yang disarankan

1. **Proteksi sebelum Laravel membuka database.** Gunakan WAF/rate limit di lapisan hosting/proxy untuk trafik login, token tidak valid, dan pola berulang. Pantau false positive untuk sales yang berbagi Wi-Fi/NAT. Rate limit setelah `auth:sanctum` tidak mencegah pembukaan koneksi DB saat token diperiksa. Audit DB juga dapat menambah beban request yang ditolak.
2. **Perkuat siklus token dan otorisasi.** Tinjau rotasi token ketika respons hilang atau database gagal, kemampuan pencabutan per perangkat, pembaruan role, validasi input, akses lintas cabang, dan penghapusan token kedaluwarsa. Wajib HTTPS; rahasia backend tetap berada di konfigurasi server dan tidak masuk bundle/`EXPO_PUBLIC_*`.
3. **Identitas perangkat bila diperlukan.** Buat pasangan kunci unik pada perangkat setelah login, dengan private key non-exportable pada Android Keystore/iOS Secure Enclave bila tersedia. Backend mendaftarkan public key melalui proses yang diautentikasi dan bisa mencabut perangkat. Tanda tangan perlu mengikat method/path/body, timestamp, dan nonce/challenge agar request lama tidak dapat diputar ulang. Perlu rancangan pemulihan ketika ganti HP, reinstall, kunci hilang, atau jam meleset.
4. **Attestation sebagai lapisan tambahan.** Pertimbangkan Play Integrity/App Attest untuk sinyal keaslian aplikasi/perangkat. Verifikasi di server, gunakan masa berlaku/challenge yang tepat, dan hindari pemeriksaan remote untuk setiap ping. Ini tidak menggantikan login dan pemeriksaan hak akses. Integrasi native mungkin memerlukan APK baru, sehingga bukan perubahan OTA JS saja.

## Tentang private key/API key

Satu API key atau private key bersama yang ditanam pada APK dapat diekstrak dan dipakai ulang oleh pihak lain. Memindahkannya ke environment variable yang dibundel ke aplikasi tidak menjadikannya rahasia. Gunakan token pengguna dan otorisasi server sebagai dasar; kunci unik per perangkat merupakan pengembangan tambahan dengan lifecycle tersendiri. Private key untuk menandatangani token di sisi server tetap disimpan di server, tetapi berpindah dari Sanctum ke token bertanda tangan saja tidak otomatis memperbaiki otorisasi atau menghentikan percobaan akses.

API publik tetap bisa menerima percobaan request. Sasaran pengamanannya adalah menolak akses tanpa izin, mengurangi beban sebelum mencapai aplikasi/database, dan menyediakan bukti untuk mendeteksi serta mencabut akses yang disalahgunakan.

Rujukan: [OWASP: sensitive data hardcoded in the app package](https://mas.owasp.org/MASWE/MASVS-STORAGE/MASWE-0004/), [PHP persistent connections](https://www.php.net/manual/en/features.persistent-connections.php), dan [Hostinger MySQL connection limit](https://www.hostinger.com/support/how-to-fix-mysql-operation-not-permitted-error/).
