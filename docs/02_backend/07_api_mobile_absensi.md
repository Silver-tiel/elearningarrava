# 📱 API Mobile: Absensi Mentor, Riwayat Presensi, dan Kelas Berjadwal

Semua endpoint berada di bawah `/api`, memakai **Bearer token Sanctum** (`Authorization: Bearer …`) dan middleware `auth:sanctum` + `active.student`. Format sukses: `{ "success": true, "data": … }`. Format gagal: HTTP 4xx dengan `{ "message": "…" }` (check-in juga menyertakan `"reason"`). Kesalahan validasi: HTTP 422 dengan `errors`.

> Waktu: server memakai zona `Asia/Jakarta`. Respons memakai ISO 8601 dengan offset (mis. `2026-11-25T08:00:00+07:00`). Saat mengirim `starts_at`/`expires_at`, kirim waktu **lokal WIB** berformat `YYYY-MM-DD HH:mm`.

Aturan bisnis identik dengan versi web ([06_absensi_mentor_qr.md](06_absensi_mentor_qr.md)); controller API hanya membungkus `AttendanceService` yang sama.

## 1. Absensi Mentor/Guru (QR dibuat admin)

| Method | URL | Role | Fungsi |
| :--- | :--- | :--- | :--- |
| GET | `/api/attendance/sessions` | admin | 50 sesi terbaru (tanpa token) |
| POST | `/api/attendance/sessions` | admin | Buat sesi → 201, sertakan `token` & `check_in_url` |
| GET | `/api/attendance/sessions/{id}` | admin | Detail + `token` + `check_in_url` (untuk QR) |
| GET | `/api/attendance/sessions/{id}/report` | admin | Rekap: `ringkasan`, `records`, `belum` |
| PATCH | `/api/attendance/sessions/{id}/close` | admin | Tutup sesi |
| POST | `/api/attendance/check-in` | guru | Check-in diri sendiri. Body `{ "token": "<token atau tautan QR>" }` |
| GET | `/api/attendance/my-records` | guru | 30 riwayat check-in milik sendiri |

`POST /api/attendance/sessions` — body: `title`, `starts_at`, `expires_at`, `late_after_minutes` (opsional).

Respons check-in sukses: `{ "success": true, "status": "hadir|terlambat", "checked_in_at": "…", "message": "…" }`.
Respons check-in gagal: `{ "success": false, "reason": "…", "message": "…" }`.

| `reason` | HTTP |
| :--- | :---: |
| `token_invalid`, `session_closed`, `session_expired`, `not_started` | 422 |
| `already_checked_in` | 409 |
| `forbidden_role` | 403 |
| `too_many_attempts` | 429 |

`user_id` dari klien **diabaikan**; pelaku selalu pemilik token login. Token sesi hanya muncul pada `store` dan `show` (admin), tidak pada daftar.

## 2. Riwayat Sesi Presensi Siswa

`GET /api/sesi-riwayat?rentang=minggu|bulan&hari=1..7` (role admin/guru)

* `rentang=minggu` (default): Senin minggu ini sampai kemarin. `rentang=bulan`: 30 hari terakhir. Hari ini tidak dimasukkan (ada di `/api/sesi-aktif`).
* `hari`: 1=Senin … 7=Minggu. Kosong = semua hari.
* Guru hanya melihat kelas yang ia ampu; admin semua kelas.
* Data: `{ rentang, hari, mulai, sampai, groups: [{ tanggal, label, sesi: [{ id_sesi, judul, status, presensi_count, kelas: { nama, jenjang } }] }] }`.

Rekap per sesi tetap memakai `GET /api/sesi/{id}/rekap`.

## 3. Kelas Berjadwal (admin)

| Method | URL | Fungsi |
| :--- | :--- | :--- |
| GET | `/api/kelas` | Daftar kelas + jadwal, `aktif_hari_ini`, jumlah peserta, guru |
| GET | `/api/kelas/options` | `jenjang`, tingkat kelas yang tersedia, `guru`, `hari` untuk formulir |
| POST | `/api/kelas` | Buat kelas (sesi presensi hari ini ikut dibuat bila kelas aktif hari ini) |
| PUT | `/api/kelas/{id}` | Ubah kelas/jadwal/status aktif |
| POST | `/api/kelas/{id}/guru` | Tugaskan guru `{ "id_guru": 5 }` |
| DELETE | `/api/kelas/{id}/guru/{guru}` | Cabut penugasan |

Body `POST`: `nama`, `id_jenjang`, `id_tingkat_kelas`, dan `id_guru` (wajib); opsional `tahun_ajaran`, `deskripsi`, `hari` (array 1–7; kosong = setiap hari), `berlaku_dari`, `berlaku_sampai`, `jam_batas` (`HH:mm`), serta `jam_tutup_presensi` (`HH:mm`).

Body `PUT`: kirim `nama`, `id_jenjang`, dan `id_tingkat_kelas` (wajib), serta field kelas lain yang ingin dipertahankan/diperbarui. Field opsional yang tidak dikirim akan dikosongkan; `aktif` yang tidak dikirim mempertahankan status saat ini. Tingkat kelas harus aktif, sesuai jenjang, dan belum digunakan kelas lain. Satu kelas harus memiliki minimal satu guru pengampu; guru pertama ditetapkan saat kelas dibuat.

## 4. Pengujian
```bash
php artisan test --filter=MobileApiAbsensiTest
```
