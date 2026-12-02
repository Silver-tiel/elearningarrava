<?php

namespace App\Exports;

use App\Models\MasterReferensi;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class SiswaExport
{
    protected array $filters;

    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    public function query(): Builder
    {
        $query = User::query()
            ->where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->with(['jenjang', 'tingkatKelas']);

        if (!empty($this->filters['search'])) {
            $search = trim($this->filters['search']);

            $query->where(function ($q) use ($search) {
                $q->where('nama_pengguna', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        if (!empty($this->filters['kelas'])) {
            $kelas = $this->filters['kelas'];

            if (strcasecmp($kelas, 'Umum') === 0) {
                $query->where(function ($q) {
                    $q->whereNull('kode_jenjang')
                        ->orWhereHas('jenjang', function ($j) {
                            $j->whereRaw('LOWER(nama_referensi) = ?', ['umum']);
                        });
                });
            } else {
                $query->whereHas('jenjang', function ($q) use ($kelas) {
                    $q->where('nama_referensi', $kelas);
                });
            }
        }

        if (!empty($this->filters['status'])) {
            $status = $this->filters['status'];

            $query->where(function ($q) use ($status) {
                $q->where('status_akun', $status);

                if ($status === 'Aktif') {
                    $q->orWhereNull('status_akun');
                }
            });
        }

        return $query->orderBy('nama_pengguna');
    }

    public function headings(): array
    {
        return [
            'No',
            'ID Siswa',
            'Nama Lengkap',
            'NISN',
            'Email',
            'Jenjang',
            'Tingkat Kelas',
            'Status Akun',
            'Tanggal Terdaftar',
        ];
    }

    public function map($siswa, int $no): array
    {
        return [
            $no,
            $siswa->id_pengguna,
            $siswa->nama_pengguna,
            (string) ($siswa->nisn ?? '-'),
            $siswa->email,
            $siswa->jenjang->nama_referensi ?? 'Umum',
            $siswa->tingkatKelas->nama_tingkat_kelas ?? '-',
            $siswa->status_akun ?? 'Aktif',
            $siswa->created_at ? $siswa->created_at->format('d/m/Y') : '-',
        ];
    }
}
