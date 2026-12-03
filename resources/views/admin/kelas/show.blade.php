@extends('layouts.app')

@section('header')
    <a href="{{ route('guru.presensi.index', ['tab' => 'kelas']) }}"
        class="inline-flex items-center text-sm font-bold text-[#007FBE] hover:text-[#00679A]">← Kembali ke Manajemen Kelas</a>
@endsection

@section('content')
    <div class="mx-auto max-w-7xl space-y-6 p-4 pb-24 sm:p-8">
        @include('guru.presensi._flash')

        <form method="POST" action="{{ route('admin.kelas.update', $kelas->kode_kelas) }}"
            class="grid gap-4 rounded-2xl border-2 border-[#DCEFFF] bg-white p-4 shadow-[0_4px_0_#B2E7FC] sm:grid-cols-4 sm:p-6">
            @csrf @method('PUT')
            <h2 class="text-xl font-heading font-black text-[#082765] sm:col-span-4">{{ $kelas->nama_tampilan }}</h2>
            <div class="sm:col-span-2">
                <label for="nama_kelas" class="mb-1 block text-sm font-bold text-[#465673]">Nama kelas <span class="text-rose-500">*</span></label>
                <input id="nama_kelas" name="nama_kelas" value="{{ old('nama_kelas', $kelas->nama_kelas) }}" required maxlength="50"
                    class="h-12 w-full rounded-xl border border-[#B2E7FC] px-4 text-base text-[#082765]">
                @error('nama_kelas') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="kode_jenjang" class="mb-1 block text-sm font-bold text-[#465673]">Jenjang <span class="text-rose-500">*</span></label>
                <select id="kode_jenjang" name="kode_jenjang" required class="h-12 w-full rounded-xl border border-[#B2E7FC] bg-white px-3 text-base text-[#082765]">
                    <option value="">Pilih jenjang</option>
                    @foreach($jenjangList as $jenjang)
                        <option value="{{ $jenjang->kode_referensi }}" @selected(old('kode_jenjang', $kelas->kode_jenjang) == $jenjang->kode_referensi)>
                            {{ $jenjang->nama_referensi }}
                        </option>
                    @endforeach
                </select>
                @error('kode_jenjang') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="kode_tingkat_kelas" class="mb-1 block text-sm font-bold text-[#465673]">Tingkat kelas <span class="text-rose-500">*</span></label>
                <select id="kode_tingkat_kelas" name="kode_tingkat_kelas" required class="h-12 w-full rounded-xl border border-[#B2E7FC] bg-white px-3 text-base text-[#082765]">
                    <option value="">Pilih tingkat</option>
                    @foreach($tingkatKelasList as $tingkat)
                        <option value="{{ $tingkat->kode_tingkat_kelas }}" data-jenjang="{{ $tingkat->kode_jenjang }}"
                            @selected(old('kode_tingkat_kelas', $kelas->kode_tingkat_kelas) == $tingkat->kode_tingkat_kelas)>
                            {{ $tingkat->nama_tingkat_kelas }} ({{ $tingkat->jenjang?->nama_referensi }})
                        </option>
                    @endforeach
                </select>
                @error('kode_tingkat_kelas') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                <p class="mt-1 text-[11px] text-[#72839E]">Peserta kelas mengikuti siswa aktif pada tingkat ini.</p>
            </div>
            <div>
                <label for="tahun_ajaran" class="mb-1 block text-sm font-bold text-[#465673]">Tahun ajaran <span class="text-rose-500">*</span></label>
                <input id="tahun_ajaran" name="tahun_ajaran" value="{{ old('tahun_ajaran', $kelas->tahun_ajaran) }}"
                    maxlength="10" required placeholder="Contoh: 2026/2027"
                    class="h-12 w-full rounded-xl border border-[#B2E7FC] px-4 text-base text-[#082765]">
                @error('tahun_ajaran') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <label for="deskripsi_kelas" class="mb-1 block text-sm font-bold text-[#465673]">Deskripsi kelas (opsional)</label>
                <textarea id="deskripsi_kelas" name="deskripsi_kelas" rows="3" maxlength="5000"
                    class="w-full rounded-xl border border-[#B2E7FC] px-4 py-3 text-sm text-[#082765]">{{ old('deskripsi_kelas', $kelas->deskripsi_kelas) }}</textarea>
                @error('deskripsi_kelas') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <label class="flex items-center gap-3 text-sm font-bold text-[#465673] sm:col-span-2">
                <input type="checkbox" name="status_aktif" value="1" @checked($kelas->status_aktif)
                    class="h-5 w-5 rounded border-[#B2E7FC] text-[#007FBE] focus:ring-[#007FBE]"> Kelas aktif
            </label>
            <div class="flex justify-end sm:col-span-2">
                <button type="submit" class="h-11 rounded-xl bg-[#007FBE] px-6 text-sm font-black text-white shadow-[0_3px_0_#005580] hover:bg-[#00679A]">Simpan</button>
            </div>
        </form>

        <section class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-[#DCEFFF] bg-[#F0F6FF]/60 p-4 sm:p-6">
            <div>
                <h3 class="font-heading font-black text-[#082765]">Jadwal kelas</h3>
                <p class="mt-1 text-sm font-medium text-[#72839E]">Jadwal per tanggal dikelola di tab Manajemen Kelas.</p>
            </div>
            <a href="{{ route('guru.presensi.index', ['tab' => 'kelas']) }}"
                class="inline-flex h-10 items-center rounded-xl bg-[#007FBE] px-4 text-sm font-bold text-white hover:bg-[#00679A]">Atur Jadwal</a>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-4 shadow-[0_4px_0_#B2E7FC] sm:p-6" aria-labelledby="judul-guru">
                <h3 id="judul-guru" class="mb-3 font-heading font-black text-[#082765]">Guru pengampu ({{ $kelas->guru->count() }})</h3>
                <form method="POST" action="{{ route('admin.kelas.guru.tambah', $kelas->kode_kelas) }}" class="mb-4 flex gap-2">
                    @csrf
                    <label for="id_guru" class="sr-only">Pilih guru</label>
                    <select id="id_guru" name="id_guru" required class="h-12 flex-1 rounded-xl border border-[#B2E7FC] bg-white px-3 text-[#082765]">
                        <option value="">Pilih guru</option>
                        @foreach($guruTersedia as $guru)
                            <option value="{{ $guru->id_pengguna }}">{{ $guru->nama_pengguna }}</option>
                        @endforeach
                    </select>
                    <button class="h-12 rounded-xl bg-[#007FBE] px-4 text-sm font-black text-white shadow-[0_3px_0_#005580]">Tugaskan</button>
                </form>
                @error('id_guru') <p class="mb-2 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                <ul class="divide-y divide-[#DCEFFF]">
                    @forelse($kelas->guru as $guru)
                        <li class="flex items-center justify-between py-2">
                            <span class="text-sm font-bold text-[#465673]">{{ $guru->nama_pengguna }}</span>
                            @if($kelas->guru->count() > 1)
                                <form method="POST" action="{{ route('admin.kelas.guru.hapus', [$kelas->kode_kelas, $guru->id_pengguna]) }}"
                                    onsubmit="return confirm('Cabut penugasan guru ini?')">
                                    @csrf @method('DELETE')
                                    <button class="h-9 rounded-xl px-3 text-xs font-bold text-rose-600 hover:bg-rose-50">Cabut</button>
                                </form>
                            @else
                                <span class="text-[11px] font-semibold text-slate-400">Guru utama</span>
                            @endif
                        </li>
                    @empty
                        <li class="py-3 text-sm font-medium text-[#72839E]">Belum ada guru yang ditugaskan.</li>
                    @endforelse
                </ul>
            </section>

            <section class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-4 shadow-[0_4px_0_#B2E7FC] sm:p-6" aria-labelledby="judul-siswa">
                <h3 id="judul-siswa" class="mb-1 font-heading font-black text-[#082765]">Peserta otomatis ({{ $peserta->count() }})</h3>
                @if($kelas->tingkatKelas)
                    <p class="mb-3 text-xs font-medium text-[#72839E] sm:text-sm">Siswa aktif di tingkat <b class="text-[#465673]">{{ $kelas->tingkatKelas->nama_tingkat_kelas }}</b> menjadi peserta.</p>
                @else
                    <p class="mb-3 text-xs font-medium text-amber-700 sm:text-sm">Kelas ini belum ditautkan ke tingkat kelas.</p>
                @endif
                <ul class="max-h-96 divide-y divide-[#DCEFFF] overflow-y-auto">
                    @forelse($peserta as $siswa)
                        <li class="py-2 text-sm font-medium text-[#465673]">{{ $siswa->nama_pengguna }}</li>
                    @empty
                        <li class="py-3 text-sm font-medium text-[#72839E]">Belum ada siswa aktif pada tingkat ini.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <form method="POST" action="{{ route('admin.kelas.destroy', $kelas->kode_kelas) }}"
            onsubmit="return confirm('Hapus kelas ini beserta seluruh riwayat presensinya?')">
            @csrf @method('DELETE')
            <button class="h-11 rounded-xl border-2 border-rose-200 px-5 text-sm font-bold text-rose-600 hover:bg-rose-50">Hapus kelas</button>
        </form>
    </div>
    <script>
        (() => {
            const jenjang = document.getElementById('kode_jenjang');
            const tingkat = document.getElementById('kode_tingkat_kelas');
            if (!jenjang || !tingkat) return;

            const filterTingkat = () => {
                Array.from(tingkat.options).forEach((option) => {
                    if (!option.value) return;
                    const cocok = option.dataset.jenjang === jenjang.value;
                    option.hidden = !cocok;
                    option.disabled = !cocok;
                });
                if (tingkat.selectedOptions[0]?.disabled) tingkat.value = '';
            };

            jenjang.addEventListener('change', filterTingkat);
            filterTingkat();
        })();
    </script>
@endsection
