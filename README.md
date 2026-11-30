<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Presensi Dinas Luar (DL)

Jalankan `php artisan migrate` untuk menambahkan status DL dan kolom bukti pulang. Migrasi lama tidak diubah.

Endpoint berikut memerlukan token Sanctum (`Authorization: Bearer <token>`) dan menerima `multipart/form-data`:

| Aksi | Endpoint | Field wajib |
| --- | --- | --- |
| Mulai DL | `POST /api/v1/absen/dinas-luar/masuk` | `photo_masuk`, `keterangan`, `ttd` |
| Selesai DL | `POST /api/v1/absen/dinas-luar/pulang` | `photo_pulang`, `keterangan`, `ttd` |

Kedua endpoint juga tersedia dengan prefix `/api/v2/absen/dinas-luar`. Foto harus berupa gambar maksimal 10 MB, keterangan maksimal 255 karakter, dan tanda tangan berupa string seperti pada presensi biasa. Koordinat tidak diperlukan; tidak ada batas radius maupun jam kerja.

- DL hanya dapat dimulai jika belum ada presensi apa pun pada tanggal tersebut.
- Pulang DL harus dilakukan pada tanggal server yang sama, oleh pengguna yang memulai DL, dan hanya sekali. Sesi DL tidak dapat ditutup melalui endpoint pulang biasa.
- Status tersimpan sebagai `dinas luar`; respons presensi/riwayat menyediakan `label_status: "Dinas Luar (DL)"`. Frontend dapat memakai field ini untuk menampilkan label. Ekspor detail juga menggunakan label tersebut.
- DL masuk dalam `total_hadir`, bukan `total_izin`, termasuk ketika belum melakukan presensi pulang, mengikuti perhitungan presensi masuk biasa.
- Foto, keterangan, dan tanda tangan masuk disimpan pada `photo_masuk`, `keterangan`, dan `ttd`. Bukti pulang disimpan terpisah pada `photo_keluar`, `catatan_pulang`, dan `ttd_pulang`, tanpa menimpa bukti masuk.
- Respons sukses berisi `message` dan `data`. Validasi input menggunakan HTTP 422; konflik presensi atau sesi DL yang tidak tersedia menggunakan HTTP 403.

Rollback migrasi mengubah status DL menjadi `hadir`/`normal` dan menghapus kolom bukti tambahan pulang. Cadangkan data sebelum rollback jika bukti DL harus dipertahankan.

Pengujian fitur: `php vendor/bin/phpunit tests/Feature/DinasLuarTest.php`. Gunakan database MySQL khusus testing melalui konfigurasi environment; konfigurasi SQLite bawaan masih terhambat migrasi role lama yang menggunakan sintaks MySQL.

## Laporan Harian Tata Usaha

Jalankan `php artisan migrate` untuk membuat tabel laporan harian TU. Template export ada di `resources/excel-templates/Format laporan Karyawan.xlsx`.

Semua endpoint memerlukan token Sanctum. Fitur hanya dapat digunakan oleh pengguna dengan role `tata-usaha`.

| Tujuan | Endpoint | Keterangan |
| --- | --- | --- |
| Cek status laporan hari ini | `GET /api/v1/laporan/harian/status` | Mengembalikan status presensi pulang, laporan, dan apakah laporan dapat diisi |
| Simpan laporan harian | `POST /api/v1/laporan/harian` | JSON untuk dokumentasi berupa URL atau `multipart/form-data` untuk foto |
| Export laporan bulanan | `GET /api/v1/laporan/harian/export?bulan=11&tahun=2026` | Mengunduh XLSX sesuai template untuk pengguna yang login |

Field saat menyimpan: `lama_menit` (integer 1–1440), `kategori` (`Tata usaha`, `bendahara`, `perpustakaan`, `operator dapodik`, `workshop rpl`, `workshop dkv`, `workshop lpb`, `workshop tkj`, `workshop toi`, atau `lainnya`), `kategori_lainnya` jika kategori `lainnya`, `uraian_pekerjaan`, `status_pekerjaan` (`selesai`, `dalam pengerjaan`, atau `lainnya`), `status_lainnya` jika status `lainnya`, serta tepat salah satu dari `dokumentasi_foto` (gambar maksimal 10 MB) atau `dokumentasi_link` (URL valid). Uraian dapat merangkum lebih dari satu kegiatan dalam hari yang sama.

Laporan hanya dapat dikirim setelah presensi pulang selesai pada hari server yang sama dan hanya satu laporan per hari. Tanggal dan pengguna diambil dari server/token, bukan dari request. Export menampilkan satu baris untuk setiap tanggal pada bulan pilihan; hari tanpa laporan tetap memiliki tanggal dengan kolom kegiatan kosong. Template tetap dipertahankan, bagian rincian mengikuti jumlah hari aktual (28–31), dan tautan dokumentasi disertakan pada kolom dokumentasi. Field identitas dan catatan template tidak diubah.

Pengujian fitur: `php vendor/bin/phpunit tests/Feature/LaporanHarianTuTest.php` menggunakan database MySQL testing karena migrasi role lama tidak kompatibel dengan SQLite.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
