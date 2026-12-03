# API Mobile: Absensi Mentor, Riwayat Presensi, dan Kelas

Semua endpoint berada di bawah `/api`, memakai **Bearer token Sanctum** (`Authorization: Bearer …`) dan middleware `auth:sanctum` + `active.student`. Format sukses: `{ "success": true, "data": … }`. Format gagal: HTTP 4xx dengan `{ "message": "…" }` (check-in juga menyertakan `"reason"`). Kesalahan validasi: HTTP 422 dengan `errors`.

> Waktu: server memakai zona `Asia/Jakarta`. Respons memakai ISO 8601 dengan offset (mis. `2026-11-25T08:00:00+07:00`).

Aturan check-in QR mengikuti alur web ([06_absensi_mentor_qr.md](06_absensi_mentor_qr.md)). QR presensi guru baru berasal dari jadwal dan diproses oleh `PresensiGuruService`; `AttendanceService` tetap melayani token sesi lama.

## 1. Absensi Mentor/Guru (QR dari jadwal)

| Method | URL | Role | Fungsi |
| :--- | :--- | :--- | :--- |
| POST | `/api/attendance/sessions` | admin | Dinonaktifkan; mengembalikan HTTP 410 karena sesi dibuat dari jadwal |
| GET | `/api/attendance/sessions` | admin | Daftar sesi QR lama |
| GET | `/api/attendance/sessions/{id}` | admin | Detail sesi QR lama |
| GET | `/api/attendance/sessions/{id}/report` | admin | Rekap sesi QR lama |
| PATCH | `/api/attendance/sessions/{id}/close` | admin | Tutup sesi QR lama |
| POST | `/api/attendance/check-in` | guru | Scan QR jadwal (check-in/check-out) atau token sesi lama |
| GET | `/api/attendance/my-records` | guru | 30 riwayat presensi legacy milik sendiri |

QR baru dibuat satu untuk setiap jadwal guru per tanggal. Guru yang ditugaskan memindai QR yang sama saat datang dan pulang. Jika waktu check-out sudah melewati akhir jadwal, sistem meminta verifikasi admin.

`POST /api/attendance/sessions` tidak lagi membuat sesi manual dan mengembalikan `{ "success": false, "message": "…" }` dengan HTTP 410.

Body check-in: `{ "token": "<token QR atau tautan QR>" }`.

Untuk QR jadwal, respons check-in sukses menyertakan `action` (`check_in` atau `check_out`), `status_presensi`, waktu datang/pulang, dan status pulang cepat. Token sesi lama tetap mengembalikan respons check-in satu tahap.
Respons check-in gagal: `{ "success": false, "reason": "…", "message": "…" }`.

| `reason` | HTTP |
| :--- | :---: |
| `token_invalid`, `session_closed`, `session_expired`, `not_started` | 422 |
| `already_checked_in` | 409 |
| `forbidden_role` | 403 |
| `too_many_attempts` | 429 |

`user_id` dari klien **diabaikan**; pelaku selalu pemilik token login. Endpoint daftar/rekap di atas hanya untuk sesi lama; presensi baru dikelola dari halaman admin Presensi Guru.

## 2. Riwayat Sesi Presensi Siswa

`GET /api/sesi-riwayat?rentang=minggu|bulan&hari=1..7` (role admin/guru)

* `rentang=minggu` (default): Senin minggu ini sampai kemarin. `rentang=bulan`: 30 hari terakhir. Hari ini tidak dimasukkan (ada di `/api/sesi-aktif`).
* `hari`: 1=Senin … 7=Minggu. Kosong = semua hari.
* Guru hanya melihat kelas yang ia ampu; admin semua kelas.
* Data: `{ rentang, hari, mulai, sampai, groups: [{ tanggal, label, sesi: [{ id_sesi, judul, status, presensi_count, kelas: { nama, jenjang } }] }] }`.

Rekap per sesi tetap memakai `GET /api/sesi/{id}/rekap`.

## 3. Kelas (admin)

API ini mengelola data kelas, bukan jadwal sesi. Jadwal satu tanggal dibuat melalui tab **Manajemen Kelas** pada halaman Presensi di web admin. Setiap kelas hanya boleh dibuat sekali untuk kombinasi tingkat dan tahun ajaran; tingkat yang sama dapat digunakan lagi pada tahun ajaran lain.

| Method | URL | Fungsi |
| :--- | :--- | :--- |
| GET | `/api/kelas` | Daftar kelas, jumlah peserta, dan guru |
| GET | `/api/kelas/options` | `jenjang`, tingkat kelas yang tersedia, dan `guru` untuk formulir |
| POST | `/api/kelas` | Buat kelas dan tetapkan guru awal; sesi presensi menunggu jadwal guru dibuat |
| PUT | `/api/kelas/{id}` | Ubah data kelas dan status aktif |
| POST | `/api/kelas/{id}/guru` | Tugaskan guru `{ "id_guru": 5 }` |
| DELETE | `/api/kelas/{id}/guru/{guru}` | Cabut penugasan |

Body `POST`: `nama`, `id_jenjang`, `id_tingkat_kelas`, `id_guru`, dan `tahun_ajaran` (wajib); `deskripsi` opsional. Membuat kelas saja tidak membuat sesi presensi; sesi siswa dan QR guru baru dibuat setelah jadwal bertanggal beserta sesi dan mata pelajaran ditambahkan melalui web admin.

Body `PUT`: kirim `nama`, `id_jenjang`, `id_tingkat_kelas`, dan `tahun_ajaran` (wajib); `deskripsi` opsional. Tingkat kelas harus aktif, sesuai jenjang, dan belum digunakan kelas lain pada tahun ajaran tersebut. `aktif` atau `status_aktif` yang tidak dikirim mempertahankan status saat ini. Satu kelas harus memiliki minimal satu guru pengampu; guru pertama ditetapkan saat kelas dibuat.

## 4. Pengujian
```bash
php artisan test --filter=MobileApiAbsensiTest
```
