@extends('layouts.app')

@section('header')
    <h1 class="text-lg font-bold text-slate-800">Tambah Kelas</h1>
@endsection

@section('content')
    <div class="mx-auto max-w-4xl space-y-6 p-4 pb-24 sm:p-8">
        @include('guru.presensi._flash')

        <div>
            <a href="{{ route('guru.presensi.index', ['tab' => 'kelas']) }}"
                class="text-sm font-bold text-[#007FBE] hover:text-[#00679A]">← Kembali ke Manajemen Kelas</a>
            <h2 class="mt-3 text-2xl font-heading font-black text-[#082765]">Buat Kelas</h2>
            <p class="mt-1 text-sm font-medium text-[#72839E]">
                Buat kelas untuk satu tingkat dan tahun ajaran. Jadwal mata pelajaran diatur setelah kelas dibuat.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.kelas.store') }}"
            class="grid gap-5 rounded-2xl border-2 border-[#DCEFFF] bg-white p-4 shadow-[0_4px_0_#B2E7FC] sm:grid-cols-2 sm:p-6">
            @csrf

            <div class="sm:col-span-2">
                <label for="nama_kelas" class="mb-1 block text-sm font-bold text-[#465673]">
                    Nama kelas <span class="text-rose-500">*</span>
                </label>
                <input id="nama_kelas" name="nama_kelas" value="{{ old('nama_kelas') }}" required maxlength="50"
                    placeholder="Contoh: Kelas Bimbingan Matematika"
                    class="h-12 w-full rounded-xl border border-[#B2E7FC] px-4 text-base text-[#082765] outline-none transition focus:border-[#007FBE] focus:ring-2 focus:ring-[#B2E7FC]">
                @error('nama_kelas') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="kode_jenjang" class="mb-1 block text-sm font-bold text-[#465673]">
                    Jenjang <span class="text-rose-500">*</span>
                </label>
                <select id="kode_jenjang" name="kode_jenjang" required
                    class="h-12 w-full rounded-xl border border-[#B2E7FC] bg-white px-3 text-base text-[#082765] outline-none transition focus:border-[#007FBE] focus:ring-2 focus:ring-[#B2E7FC]">
                    <option value="">Pilih jenjang</option>
                    @foreach($jenjangList as $jenjang)
                        <option value="{{ $jenjang->kode_referensi }}"
                            @selected(old('kode_jenjang') === $jenjang->kode_referensi)>
                            {{ $jenjang->nama_referensi }}
                        </option>
                    @endforeach
                </select>
                @error('kode_jenjang') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="kode_tingkat_kelas" class="mb-1 block text-sm font-bold text-[#465673]">
                    Tingkat kelas <span class="text-rose-500">*</span>
                </label>
                <select id="kode_tingkat_kelas" name="kode_tingkat_kelas" required
                    class="h-12 w-full rounded-xl border border-[#B2E7FC] bg-white px-3 text-base text-[#082765] outline-none transition focus:border-[#007FBE] focus:ring-2 focus:ring-[#B2E7FC]">
                    <option value="">Pilih jenjang terlebih dahulu</option>
                    @foreach($tingkatKelasList as $tingkat)
                        <option value="{{ $tingkat->kode_tingkat_kelas }}"
                            data-jenjang="{{ $tingkat->kode_jenjang }}"
                            @selected(old('kode_tingkat_kelas') === $tingkat->kode_tingkat_kelas)>
                            {{ $tingkat->nama_tingkat_kelas }}
                        </option>
                    @endforeach
                </select>
                @error('kode_tingkat_kelas') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                @if($tingkatKelasList->isEmpty())
                    <p class="mt-1 text-xs font-semibold text-amber-700">Tidak ada tingkat kelas aktif.</p>
                @endif
            </div>

            <div>
                <label for="id_guru" class="mb-1 block text-sm font-bold text-[#465673]">
                    Guru pengampu awal <span class="text-rose-500">*</span>
                </label>
                <select id="id_guru" name="id_guru" required
                    class="h-12 w-full rounded-xl border border-[#B2E7FC] bg-white px-3 text-base text-[#082765] outline-none transition focus:border-[#007FBE] focus:ring-2 focus:ring-[#B2E7FC]">
                    <option value="">Pilih guru</option>
                    @foreach($guruList as $guru)
                        <option value="{{ $guru->id_pengguna }}" @selected(old('id_guru') === $guru->id_pengguna)>
                            {{ $guru->nama_pengguna }}
                        </option>
                    @endforeach
                </select>
                @error('id_guru') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                @if($guruList->isEmpty())
                    <p class="mt-1 text-xs font-semibold text-amber-700">Tambahkan data guru terlebih dahulu.</p>
                @endif
            </div>

            <div>
                <label for="tahun_ajaran" class="mb-1 block text-sm font-bold text-[#465673]">
                    Tahun ajaran <span class="text-rose-500">*</span>
                </label>
                <input id="tahun_ajaran" name="tahun_ajaran" value="{{ old('tahun_ajaran') }}" maxlength="10" required
                    placeholder="Contoh: 2026/2027"
                    class="h-12 w-full rounded-xl border border-[#B2E7FC] px-4 text-base text-[#082765] outline-none transition focus:border-[#007FBE] focus:ring-2 focus:ring-[#B2E7FC]">
                @error('tahun_ajaran') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="deskripsi_kelas" class="mb-1 block text-sm font-bold text-[#465673]">Deskripsi (opsional)</label>
                <textarea id="deskripsi_kelas" name="deskripsi_kelas" rows="3" maxlength="5000"
                    class="w-full rounded-xl border border-[#B2E7FC] px-4 py-3 text-sm text-[#082765] outline-none transition focus:border-[#007FBE] focus:ring-2 focus:ring-[#B2E7FC]">{{ old('deskripsi_kelas') }}</textarea>
                @error('deskripsi_kelas') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            @if($guruList->isEmpty() || $tingkatKelasList->isEmpty())
                <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm font-semibold text-amber-800 sm:col-span-2">
                    Kelas belum dapat dibuat. Pastikan sudah ada guru dan tingkat kelas aktif.
                </p>
            @endif

            <div class="flex flex-wrap justify-end gap-3 sm:col-span-2">
                <a href="{{ route('guru.presensi.index', ['tab' => 'kelas']) }}"
                    class="inline-flex h-11 items-center rounded-xl border-2 border-[#B2E7FC] bg-white px-5 text-sm font-bold text-[#007FBE] transition hover:bg-[#F0F6FF]">
                    Batal
                </a>
                <button type="submit" @disabled($guruList->isEmpty() || $tingkatKelasList->isEmpty())
                    class="h-11 rounded-xl bg-[#007FBE] px-5 text-sm font-black text-white shadow-[0_3px_0_#005580] transition hover:bg-[#00679A] disabled:cursor-not-allowed disabled:opacity-50">
                    Buat Kelas
                </button>
            </div>
        </form>

        <p class="rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm font-medium text-blue-900">
            Setelah kelas tersimpan, Anda akan diarahkan ke halaman kelola kelas. Tambahkan jadwal mengajar guru di sana;
            sesi presensi siswa dan QR presensi guru akan dibuat otomatis dari jadwal.
        </p>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const jenjang = document.getElementById('kode_jenjang');
            const tingkat = document.getElementById('kode_tingkat_kelas');
            if (!jenjang || !tingkat) return;

            const options = Array.from(tingkat.options);
            function filterTingkat() {
                const kodeJenjang = jenjang.value;
                let pilihanMasihValid = false;

                options.forEach(function (option, index) {
                    if (index === 0) return;
                    const cocok = option.dataset.jenjang === kodeJenjang;
                    option.hidden = !cocok;
                    option.disabled = !cocok;
                    if (cocok && option.selected) pilihanMasihValid = true;
                });

                if (!pilihanMasihValid) tingkat.value = '';
                options[0].textContent = kodeJenjang ? 'Pilih tingkat kelas' : 'Pilih jenjang terlebih dahulu';
            }

            jenjang.addEventListener('change', filterTingkat);
            filterTingkat();
        });
    </script>
@endsection
