@extends('layouts.app')

@section('header')
    <a href="{{ route('guru.presensi.index', ['tab' => 'guru']) }}" class="text-sm font-bold text-blue-600">← Presensi Guru</a>
@endsection

@section('content')
    @php
        $statusLabel = [
            \App\Models\PresensiGuru::STATUS_TERJADWAL => 'Menunggu check-in',
            \App\Models\PresensiGuru::STATUS_BELUM_PULANG => 'Menunggu check-out',
            \App\Models\PresensiGuru::STATUS_SELESAI => 'Selesai',
            \App\Models\PresensiGuru::STATUS_PERLU_VERIFIKASI => 'Perlu verifikasi',
            \App\Models\PresensiGuru::STATUS_TIDAK_HADIR => 'Tidak hadir',
            \App\Models\PresensiGuru::STATUS_DIBATALKAN => 'Dibatalkan',
        ];
        $qrAktif = in_array($presensi->status_presensi, [
            \App\Models\PresensiGuru::STATUS_TERJADWAL,
            \App\Models\PresensiGuru::STATUS_BELUM_PULANG,
        ], true);
    @endphp
    <div class="mx-auto max-w-3xl p-4 sm:p-8">
        @include('guru.presensi._flash')
        <section class="rounded-3xl border-2 border-[#DCEFFF] bg-white p-6 text-center shadow-[0_4px_0_#B2E7FC] sm:p-10">
            <p class="text-sm font-bold text-[#72839E]">QR presensi khusus untuk</p>
            <h2 class="mt-1 text-2xl font-heading font-black text-[#082765]">{{ $presensi->guru?->nama_pengguna }}</h2>
            <p class="mt-2 font-semibold text-[#465673]">
                {{ $presensi->jadwalGuru?->kelas?->nama_tampilan }} · {{ $presensi->jadwalGuru?->mapel?->nama_mapel }}
            </p>
            <p class="mt-1 text-sm text-[#72839E]">
                {{ $presensi->tanggal_sesi->translatedFormat('d F Y') }} ·
                {{ $presensi->jadwalGuru?->waktuSesi() ?? (substr((string) $presensi->waktu_mulai_rencana, 0, 5).'–'.substr((string) $presensi->waktu_selesai_rencana, 0, 5)) }}
            </p>
            <span class="mt-4 inline-flex rounded-full bg-blue-50 px-3 py-1 text-sm font-bold text-blue-800">
                {{ $statusLabel[$presensi->status_presensi] ?? 'Status tidak diketahui' }}
            </span>

            @if($qrAktif)
                <div class="mx-auto my-6 w-full max-w-md">{!! $svg !!}</div>
                <p class="text-sm font-semibold text-[#465673]">
                    Guru yang ditugaskan memindai QR ini saat datang dan memindai QR yang sama saat pulang sebelum jadwal berakhir.
                </p>
            @else
                <p class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">
                    QR sesi ini sudah tidak dapat digunakan.
                </p>
            @endif

            @if($presensi->status_presensi === \App\Models\PresensiGuru::STATUS_PERLU_VERIFIKASI && $presensi->waktu_check_in)
                <form method="POST" action="{{ route('admin.attendance.scheduled.correct-check-out', $presensi) }}" class="mt-8 grid gap-3 text-left">
                    @csrf @method('PATCH')
                    <h3 class="font-bold text-[#082765]">Koreksi waktu pulang</h3>
                    <label class="text-sm font-semibold text-[#465673]" for="waktu_check_out">Waktu pulang yang diverifikasi</label>
                    <input id="waktu_check_out" name="waktu_check_out" type="datetime-local"
                           min="{{ $presensi->waktu_check_in->format('Y-m-d\TH:i') }}" max="{{ now()->format('Y-m-d\TH:i') }}"
                           required class="h-12 rounded-xl border border-slate-300 px-3">
                    <label class="text-sm font-semibold text-[#465673]" for="alasan_koreksi">Alasan koreksi</label>
                    <textarea id="alasan_koreksi" name="alasan_koreksi" required maxlength="1000" rows="2"
                              class="rounded-xl border border-slate-300 px-3 py-2"></textarea>
                    <button class="h-11 rounded-xl bg-amber-600 px-4 font-bold text-white hover:bg-amber-700">Simpan koreksi</button>
                </form>
            @endif
        </section>
    </div>
@endsection
