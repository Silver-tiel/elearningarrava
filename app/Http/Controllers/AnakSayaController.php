<?php

namespace App\Http\Controllers;

use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\OrangtuaSiswa;
use App\Models\PencapaianUser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AnakSayaController extends Controller
{
    public function index(Request $request)
    {
        $orangtuaId = Auth::id();

        $siswaIds = OrangtuaSiswa::where('id_orangtua', $orangtuaId)
            ->pluck('id_siswa');

        $query = User::query()
            ->whereIn('id_pengguna', $siswaIds)
            ->where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->with('jenjang');

        if ($request->filled('jenjang')) {
            $query->where('kode_jenjang', $request->jenjang);
        }

        $siswaList = $query->get();

        $jenjangList = MasterReferensi::jenjang()
            ->whereIn('kode_referensi', function ($query) use ($siswaIds) {
                $query->select('kode_jenjang')
                    ->from('pengguna')
                    ->whereIn('id_pengguna', $siswaIds)
                    ->whereNotNull('kode_jenjang');
            })
            ->get();

        $totalModul = Modul::count();

        $siswaList->transform(function ($siswa) use ($totalModul) {
            $hasilQuiz = HasilQuizModul::where('id_pengguna', $siswa->id_pengguna)
                ->with('quiz')
                ->orderByDesc('waktu_pengerjaan')
                ->get();

            $nilaiList = $hasilQuiz->map(function ($hasil) {
                return (float) $hasil->total_poin > 0
                    ? ($hasil->poin_didapat / $hasil->total_poin) * 100
                    : 0;
            });

            $siswa->rata_rata_nilai = round(
                $nilaiList->isNotEmpty() ? $nilaiList->avg() : 0,
                1
            );

            $quizLulus = $hasilQuiz
                ->where('status_lulus', true)
                ->pluck('kode_kuis')
                ->unique();

            $modulSelesai = $totalModul > 0
                ? Modul::whereIn('kode_kuis', $quizLulus)
                    ->distinct()
                    ->count('kode_modul')
                : 0;

            $siswa->modul_selesai = $modulSelesai;
            $siswa->total_modul = $totalModul;

            $siswa->progres_modul = $totalModul > 0
                ? min(100, (int) round(($modulSelesai / $totalModul) * 100))
                : 0;

            $siswa->jumlah_kuis = $hasilQuiz->count();
            $siswa->aktivitas_terakhir = $hasilQuiz->first()?->waktu_pengerjaan;

            $totalPoin = (int) ($siswa->total_poin ?? 0);
            $siswa->peringkat = DB::table('pengguna')
                ->leftJoin('v_total_poin_pengguna as vtp', 'vtp.id_pengguna', '=', 'pengguna.id_pengguna')
                ->where('pengguna.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->where('pengguna.kode_jenjang', $siswa->kode_jenjang)
                ->whereRaw('COALESCE(vtp.total_poin, 0) > ?', [$totalPoin])
                ->count() + 1;

            $totalKuisDikerjakan = $hasilQuiz->count();
            $kuisLulus = $hasilQuiz->where('status_lulus', true)->count();
            $siswa->presensi_persen = $totalKuisDikerjakan > 0
                ? min(100, (int) round(($kuisLulus / $totalKuisDikerjakan) * 100))
                : 0;

            if ($siswa->presensi_persen >= 90) {
                $siswa->label_kehadiran = 'Kehadiran Baik';
            } elseif ($siswa->presensi_persen >= 70) {
                $siswa->label_kehadiran = 'Cukup Baik';
            } else {
                $siswa->label_kehadiran = 'Perlu Perhatian';
            }

            $siswa->jumlah_lencana = PencapaianUser::where('id_pengguna', $siswa->id_pengguna)->count();

            $kkm = 75;
            $selisih = round($siswa->rata_rata_nilai - $kkm, 1);
            $siswa->kkm_selisih = $selisih;
            $siswa->di_atas_target = $siswa->rata_rata_nilai >= $kkm;

            return $siswa;
        });

        return view('orangtua.anak_saya', [
            'orangtua' => Auth::user(),
            'siswaList' => $siswaList,
            'jenjangList' => $jenjangList,
            'jenjangAktif' => $request->jenjang,
        ]);
    }
}
