@extends('layouts.app')

@section('header')
    <a href="{{ route('guru.presensi.index', ['tab' => 'siswa']) }}"
        class="inline-flex items-center text-sm text-[#007FBE] font-bold hover:text-[#00679A]">← Kembali ke Presensi</a>
@endsection

@section('content')
    <div class="p-4 sm:p-8 max-w-7xl pb-24 space-y-8">
        @include('guru.presensi._flash')

        <form method="POST" action="{{ route('admin.kelas.update', $kelas->kode_kelas) }}"
            class="bg-white rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] p-4 sm:p-6 grid gap-4 sm:grid-cols-4 shadow-[0_4px_0_#B2E7FC]">
            @csrf @method('PUT')
            <h2 class="sm:col-span-4 text-xl font-heading font-black text-[#082765]">{{ $kelas->nama_tampilan }}</h2>
            <div class="sm:col-span-2">
                <label for="nama_kelas" class="block text-sm font-bold text-[#465673] mb-1">Nama kelas <span class="text-rose-500">*</span></label>
                <input id="nama_kelas" name="nama_kelas" value="{{ old('nama_kelas', $kelas->nama_kelas) }}" required maxlength="50"
                    placeholder="Contoh: 5 SD – Tematik & Berhitung"
                    class="w-full h-12 rounded-xl border border-[#B2E7FC] px-4 text-base text-[#082765] focus:ring-2 focus:ring-[#B2E7FC] focus:border-[#007FBE] outline-none transition">
                <p class="mt-1 text-[11px] text-[#72839E]">Nama ditampilkan pada kartu presensi dengan awalan “Kelas” jika belum ada.</p>
            </div>
            <div>
                <label for="kode_jenjang" class="block text-sm font-bold text-[#465673] mb-1">Jenjang</label>
                <select id="kode_jenjang" name="kode_jenjang" required
                    class="w-full h-12 rounded-xl border border-[#B2E7FC] px-3 text-base text-[#082765] bg-white focus:ring-2 focus:ring-[#B2E7FC] focus:border-[#007FBE] outline-none transition">
                    <option value="">— Pilih —</option>
                    @foreach($jenjangList as $j)
                        <option value="{{ $j->kode_referensi }}" @selected(old('kode_jenjang', $kelas->kode_jenjang) == $j->kode_referensi)>
                            {{ $j->nama_referensi }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="kode_tingkat_kelas" class="block text-sm font-bold text-[#465673] mb-1">Tingkat kelas</label>
                <select id="kode_tingkat_kelas" name="kode_tingkat_kelas" required
                    class="w-full h-12 rounded-xl border border-[#B2E7FC] px-3 text-base text-[#082765] bg-white focus:ring-2 focus:ring-[#B2E7FC] focus:border-[#007FBE] outline-none transition">
                    <option value="">— Pilih tingkat —</option>
                    @foreach($tingkatKelasList as $tingkat)
                        <option value="{{ $tingkat->kode_tingkat_kelas }}" data-jenjang="{{ $tingkat->kode_jenjang }}"
                            @selected(old('kode_tingkat_kelas', $kelas->kode_tingkat_kelas) == $tingkat->kode_tingkat_kelas)>
                            {{ $tingkat->nama_tingkat_kelas }} ({{ $tingkat->jenjang?->nama_referensi }})
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-[11px] text-[#72839E]">Setiap tingkat hanya memiliki satu kelas; siswa pada tingkat terpilih otomatis menjadi peserta.</p>
            </div>
            <div>
                <label for="tahun_ajaran" class="block text-sm font-bold text-[#465673] mb-1">Tahun ajaran</label>
                <input id="tahun_ajaran" name="tahun_ajaran" value="{{ old('tahun_ajaran', $kelas->tahun_ajaran) }}"
                    maxlength="20"
                    class="w-full h-12 rounded-xl border border-[#B2E7FC] px-4 text-base text-[#082765] focus:ring-2 focus:ring-[#B2E7FC] focus:border-[#007FBE] outline-none transition">
            </div>
            <div class="sm:col-span-2">
                <label for="deskripsi_kelas" class="block text-sm font-bold text-[#465673] mb-1">Deskripsi kelas (opsional)</label>
                <textarea id="deskripsi_kelas" name="deskripsi_kelas" rows="3" maxlength="5000"
                    class="w-full rounded-xl border border-[#B2E7FC] px-4 py-3 text-sm text-[#082765] focus:ring-2 focus:ring-[#B2E7FC] focus:border-[#007FBE] outline-none transition">{{ old('deskripsi_kelas', $kelas->deskripsi_kelas) }}</textarea>
            </div>
            @include('admin.kelas._jadwal')
            <label class="sm:col-span-2 flex items-center gap-3 text-sm font-bold text-[#465673]">
                <input type="checkbox" name="status_aktif" value="1" @checked($kelas->status_aktif)
                    class="h-5 w-5 rounded border-[#B2E7FC] text-[#007FBE] focus:ring-[#007FBE]"> Kelas aktif
            </label>
            <div class="sm:col-span-2 flex justify-end gap-3">
                <button type="submit"
                    class="h-12 px-6 inline-flex items-center rounded-xl bg-[#007FBE] hover:bg-[#00679A] text-white text-sm font-black shadow-[0_3px_0_#005580] active:translate-y-0.5 active:shadow-none transition">Simpan</button>
            </div>
        </form>

        <div class="grid gap-6 lg:grid-cols-2">
            {{-- GURU --}}
            <section
                class="bg-white rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] p-4 sm:p-6 shadow-[0_4px_0_#B2E7FC]"
                aria-labelledby="judul-guru">
                <h3 id="judul-guru" class="font-heading font-black text-[#082765] mb-3">Guru pengampu
                    ({{ $kelas->guru->count() }})</h3>
                <form method="POST" action="{{ route('admin.kelas.guru.tambah', $kelas->kode_kelas) }}"
                    class="flex gap-2 mb-4">
                    @csrf
                    <label for="id_guru" class="sr-only">Pilih guru</label>
                    <select id="id_guru" name="id_guru" required
                        class="flex-1 h-12 rounded-xl border border-[#B2E7FC] px-3 bg-white text-[#082765] focus:ring-2 focus:ring-[#B2E7FC] focus:border-[#007FBE] outline-none transition">
                        <option value="">— Pilih guru —</option>
                        @foreach($guruTersedia as $g)
                            <option value="{{ $g->id_pengguna }}">{{ $g->nama_pengguna }}</option>
                        @endforeach
                    </select>
                    <button
                        class="h-12 px-4 rounded-xl bg-[#007FBE] hover:bg-[#00679A] text-white text-sm font-black shadow-[0_3px_0_#005580] active:translate-y-0.5 active:shadow-none transition">Tugaskan</button>
                </form>
                <ul class="divide-y divide-[#DCEFFF]">
                    @forelse($kelas->guru as $g)
                        <li class="flex items-center justify-between py-2">
                            <span class="text-sm font-bold text-[#465673]">{{ $g->nama_pengguna }}</span>
                            @if($kelas->guru->count() > 1)
                                <form method="POST" action="{{ route('admin.kelas.guru.hapus', [$kelas->kode_kelas, $g->id_pengguna]) }}"
                                    onsubmit="return confirm('Cabut penugasan guru ini?')">
                                    @csrf @method('DELETE')
                                    <button
                                        class="h-9 px-3 rounded-xl text-rose-600 hover:bg-rose-50 text-xs font-bold transition">Cabut</button>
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

            {{-- PESERTA PER KELAS --}}
            <section
                class="bg-white rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] p-4 sm:p-6 shadow-[0_4px_0_#B2E7FC]"
                aria-labelledby="judul-siswa">
                <h3 id="judul-siswa" class="font-heading font-black text-[#082765] mb-1">Peserta otomatis ({{ $peserta->count() }})
                </h3>
                @if($kelas->tingkatKelas)
                    <p class="text-xs sm:text-sm font-medium text-[#72839E] mb-3">Semua siswa aktif di tingkat <b class="text-[#465673]">{{ $kelas->tingkatKelas->nama_tingkat_kelas }}</b> otomatis menjadi peserta kelas.</p>
                @else
                    <p class="text-xs sm:text-sm font-medium text-amber-700 mb-3">Kelas lama belum ditautkan ke tingkat kelas. Daftar peserta sebelumnya tetap digunakan sampai tingkat dipilih.</p>
                @endif
                <ul class="divide-y divide-[#DCEFFF] max-h-96 overflow-y-auto">
                    @forelse($peserta as $s)
                        <li class="py-2 text-sm font-medium text-[#465673]">{{ $s->nama_pengguna }}</li>
                    @empty
                        <li class="py-3 text-sm font-medium text-[#72839E]">Belum ada siswa aktif pada tingkat ini.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <form method="POST" action="{{ route('admin.kelas.destroy', $kelas->kode_kelas) }}"
            onsubmit="return confirm('Hapus kelas ini beserta seluruh riwayat presensinya?')">
            @csrf @method('DELETE')
            <button
                class="h-11 px-5 rounded-xl border-2 border-rose-200 text-rose-600 text-sm font-bold hover:bg-rose-50 transition">Hapus
                kelas</button>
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