# Presensi Guru Berdasarkan Jadwal

Presensi guru/mentor dibuat otomatis dari **jadwal mengajar**. Setiap jadwal menghasilkan satu catatan dan satu QR untuk guru yang ditugaskan pada tanggal tersebut. Guru memindai QR yang sama saat datang dan pulang. Admin tidak membuat sesi QR secara manual.

Presensi siswa tetap merupakan alur terpisah: sistem juga membuat sesi dan roster siswa dari jadwal, tetapi QR presensi guru tidak menggantikan pemindaian siswa.

## Alur utama

1. Admin membuat kelas dengan tingkat dan tahun ajaran, lalu membuka tab **Manajemen Kelas** pada halaman Presensi untuk mengatur jadwal.
2. Admin membuat satu jadwal untuk satu tanggal dengan memilih kelas, guru, mata pelajaran, dan sesi. Jadwal tidak berulang mingguan.
3. Jam sesi tetap: Sesi 1 pukul 16.00–17.30; Sesi 2 pukul 18.00–20.00, terdiri dari blok 18.00–18.30 dan 19.00–20.00 dengan jeda 30 menit.
4. Dalam tanggal dan sesi yang sama, satu tingkat hanya boleh memiliki satu jadwal aktif dan seorang guru hanya boleh mengajar satu kelas. Tingkat yang sama dapat dijadwalkan kembali di tanggal berbeda.
5. Sistem membuat catatan presensi guru dan sesi presensi siswa dari jadwal. Prosesnya idempoten: satu `kode_jadwal_guru` hanya memiliki satu catatan untuk satu `tanggal_sesi`.
6. Admin membuka **Presensi Guru** untuk melihat jadwal hari itu dan menampilkan QR masing-masing guru.
7. Guru yang ditugaskan memindai QR yang sama saat datang dan pulang. Untuk Sesi 2, satu check-in dan satu check-out mencakup kedua blok. Pemindaian hanya berlaku untuk guru yang memiliki jadwal itu; waktu pulang sebelum jadwal berakhir tetap tercatat sebagai pulang cepat.
8. Jika guru belum check-out saat jadwal berakhir, presensi menunggu verifikasi admin. Admin dapat mengoreksi waktu pulang dengan alasan yang tercatat.
9. Rekap bulanan dihitung dari catatan presensi dan bobot sesi yang diakui; sistem tidak membuat tabel penggajian atau nominal gaji.

Jadwal dapat diedit sebelum sesi dimulai. Setelah sesi dimulai, jadwal dikunci agar riwayat tidak berubah. Jadwal yang dibatalkan tetap disimpan, QR-nya dinonaktifkan, dan tidak dihitung dalam presensi; untuk memindahkan jadwal, batalkan lalu buat jadwal baru.

## Penyimpanan data

### `jadwal_guru`

Menyimpan jadwal per tanggal, termasuk `kode_kelas`, snapshot `kode_tingkat_kelas`, `id_guru`, `kode_mapel`, `tanggal_sesi`, `nomor_sesi`, waktu sesi tetap, bobot sesi, toleransi keterlambatan, dan status aktif/pembatalan. Kunci slot aktif menegakkan batas tingkat dan guru per tanggal/sesi.

### `presensi_guru`

Menyimpan kejadian presensi per jadwal dan tanggal, termasuk waktu rencana, token QR, check-in, check-out, keterlambatan, pulang cepat, status, bobot yang diakui, dan koreksi admin.

Constraint `UNIQUE (kode_jadwal_guru, tanggal_sesi)` mencegah duplikasi. Token QR disimpan unik dan tidak diserialisasi dari model secara default.

### Presensi siswa

`PresensiSiswaService` membuat sesi siswa di `sesi_presensi` dan roster di `presensi` berdasarkan jadwal yang sama. `kunci_otomatis` menjaga agar satu jadwal/tanggal tidak menghasilkan sesi siswa ganda. Jalur pembuatan sesi siswa manual di `/guru/presensi/mulai` sudah dihapus.

Struktur awal `jadwal_guru` dan `presensi_guru` disediakan oleh migration `2026_12_03_002516_create_jadwal_guru_and_presensi_guru_tables.php`; perubahan jadwal per tanggal dan status pembatalan ditambahkan pada `2026_12_03_002517_make_class_schedules_date_specific.php`. Jadwal lama yang tidak memiliki tanggal dinonaktifkan, bukan dihapus atau diperbanyak menjadi jadwal harian. Implementasi alur ini tidak memerlukan tabel rekap atau tabel gaji tambahan.

## Route utama

| Method | URL | Kegunaan |
| :--- | :--- | :--- |
| GET | `/admin/attendance/jadwal` | Daftar QR presensi guru hari ini |
| GET | `/admin/attendance/bulanan` | Rekap per guru per bulan |
| GET | `/admin/attendance/jadwal/{presensiGuru}/qr` | Tampilan QR untuk satu jadwal/tanggal |
| PATCH | `/admin/attendance/jadwal/{presensiGuru}/check-out` | Koreksi check-out oleh admin |
| POST/PUT/PATCH | `/admin/jadwal-guru` dan `/admin/jadwal-guru/{jadwal}` | Buat, edit, atau batalkan jadwal dari tab Manajemen Kelas |
| GET | `/attendance/check-in?token=...` | Konfirmasi scan QR |
| POST | `/attendance/check-in` | Catat check-in/check-out guru |
| POST | `/api/attendance/check-in` | Endpoint check-in/check-out untuk klien mobile |

Alamat admin lama `/admin/attendance` dan `/admin/attendance/create` diarahkan ke daftar presensi terjadwal. Percobaan membuat sesi manual melalui API lama `/api/attendance/sessions` menerima HTTP 410. Data lama tidak dihapus; endpoint API baca/rekap dan halaman QR/rekap dari tautan lama tetap tersedia.

## Implementasi

| Komponen | File |
| :--- | :--- |
| Generator, scan, finalisasi, dan koreksi presensi guru | `app/Services/PresensiGuruService.php` |
| Halaman admin dan rekap bulanan | `app/Http/Controllers/Admin/PresensiGuruController.php` |
| Model jadwal dan catatan guru | `app/Models/JadwalGuru.php`, `app/Models/PresensiGuru.php` |
| Generator sesi dan roster siswa | `app/Services/PresensiSiswaService.php` |
| Pemrosesan QR web | `app/Http/Controllers/AttendanceCheckInController.php` |
| Route presensi | `routes/attendance.php` |

## Pengujian

```bash
php artisan test --filter=PresensiGuruJadwalTest
php artisan test --filter=PresensiQrTest
```
