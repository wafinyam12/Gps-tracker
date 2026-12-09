# Upload backend staging

Baca [panduan upload Hostinger dan aplikasi staging](docs/release/staging-isolated-1.1.7.md) sebelum upload.

Extract isi ZIP ke root Laravel staging yang memiliki file `artisan`. Pertahankan `.env`, APP_KEY, `vendor`, dan `storage` server. Paket ini tidak berisi kredensial atau data database. Periksa database staging sebelum menjalankan migration; panduan memuat perintah lengkap.
