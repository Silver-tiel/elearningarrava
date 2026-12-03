<div class="mx-auto max-w-7xl space-y-5 px-4 pb-24 sm:px-8">
    @include('guru.presensi._flash')

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h2 class="text-2xl font-heading font-black text-[#082765]">Manajemen Kelas</h2>
            <p class="mt-1 text-xs font-medium leading-relaxed text-[#72839E] sm:text-sm">
                Atur kelas, peserta, dan jadwal pada tanggal tertentu.
            </p>
        </div>
        <a href="{{ route('admin.kelas.create') }}"
            class="inline-flex h-10 items-center rounded-xl bg-[#007FBE] px-4 text-sm font-bold text-white shadow-[0_3px_0_#005580] transition hover:bg-[#00679A]">
            Tambah Kelas
        </a>
    </div>

    <section class="space-y-4 rounded-2xl border-2 border-[#DCEFFF] bg-white p-4 shadow-[0_4px_0_#B2E7FC] sm:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h3 class="font-heading text-lg font-black text-[#082765]">Jadwal kelas</h3>
                <p class="mt-1 text-xs font-medium text-[#72839E]">Jadwal hanya berlaku pada tanggal yang dipilih. Jam setiap sesi sudah tetap.</p>
            </div>
            <form method="GET" action="{{ route('guru.presensi.index') }}" class="flex flex-wrap items-end gap-2">
                <input type="hidden" name="tab" value="kelas">
                <label for="tanggal-jadwal-filter" class="text-xs font-bold text-[#465673]">
                    Tampilkan tanggal
                    <input id="tanggal-jadwal-filter" name="tanggal_jadwal" type="date" value="{{ $tanggalJadwal }}"
                        class="mt-1 block h-10 rounded-lg border border-[#B2E7FC] px-3 text-sm text-[#082765]">
                </label>
                <button class="h-10 rounded-lg border border-[#B2E7FC] px-4 text-sm font-bold text-[#007FBE] hover:bg-[#F0F6FF]">Tampilkan</button>
            </form>
        </div>

        @if($jadwalEdit && ! $jadwalEdit->canBeEdited())
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm font-semibold text-amber-800">
                Sesi sudah dimulai, jadwal tidak dapat diedit. Batalkan jadwal dan buat jadwal pengganti bila diperlukan.
            </p>
        @endif

        @if(! $jadwalEdit || $jadwalEdit->canBeEdited())
        <form method="POST"
            action="{{ $jadwalEdit ? route('admin.jadwal-guru.update', $jadwalEdit->kode_jadwal_guru) : route('admin.jadwal-guru.store') }}"
            class="grid gap-3 rounded-xl bg-[#F0F6FF]/60 p-4 md:grid-cols-3">
            @csrf
            @if($jadwalEdit && $jadwalEdit->canBeEdited())
                @method('PUT')
            @endif

            <div>
                <label for="jadwal-kelas" class="mb-1 block text-xs font-bold text-[#465673]">Kelas</label>
                <select id="jadwal-kelas" name="kode_kelas" required class="h-11 w-full rounded-lg border border-[#B2E7FC] bg-white px-3">
                    <option value="">Pilih kelas</option>
                    @foreach($kelasList as $kelas)
                        <option value="{{ $kelas->kode_kelas }}"
                            data-jenjang="{{ $kelas->kode_jenjang }}"
                            data-gurus="{{ $kelas->guru->pluck('id_pengguna')->implode(',') }}"
                            @selected(old('kode_kelas', $jadwalEdit?->kode_kelas) === $kelas->kode_kelas)
                            @disabled(! $kelas->status_aktif || $kelas->guru->isEmpty())>
                            {{ $kelas->nama_tampilan }} · {{ $kelas->tingkatKelas?->nama_tingkat_kelas ?? 'Tingkat belum diatur' }} · {{ $kelas->tahun_ajaran ?? 'Tahun ajaran belum diatur' }}
                        </option>
                    @endforeach
                </select>
                @error('kode_kelas') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                @if($kelasList->where('status_aktif', true)->where('guru_count', '>', 0)->isEmpty())
                    <p class="mt-1 text-xs font-semibold text-amber-700">Buat kelas aktif dan tugaskan guru sebelum menambah jadwal.</p>
                @endif
            </div>

            <div>
                <label for="jadwal-guru" class="mb-1 block text-xs font-bold text-[#465673]">Guru</label>
                <select id="jadwal-guru" name="id_guru" required class="h-11 w-full rounded-lg border border-[#B2E7FC] bg-white px-3">
                    <option value="">Pilih guru</option>
                    @foreach($guruList as $guru)
                        <option value="{{ $guru->id_pengguna }}" @selected(old('id_guru', $jadwalEdit?->id_guru) === $guru->id_pengguna)>
                            {{ $guru->nama_pengguna }}
                        </option>
                    @endforeach
                </select>
                @error('id_guru') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="jadwal-mapel" class="mb-1 block text-xs font-bold text-[#465673]">Mata pelajaran</label>
                <select id="jadwal-mapel" name="kode_mapel" required class="h-11 w-full rounded-lg border border-[#B2E7FC] bg-white px-3">
                    <option value="">Pilih mapel</option>
                    @foreach($mapelList as $mapel)
                        <option value="{{ $mapel->kode_mapel }}" data-jenjang="{{ $mapel->kode_jenjang }}"
                            @selected(old('kode_mapel', $jadwalEdit?->kode_mapel) === $mapel->kode_mapel)>
                            {{ $mapel->nama_mapel }}
                        </option>
                    @endforeach
                </select>
                @error('kode_mapel') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="jadwal-tanggal" class="mb-1 block text-xs font-bold text-[#465673]">Tanggal</label>
                <input id="jadwal-tanggal" name="tanggal_sesi" type="date"
                    value="{{ old('tanggal_sesi', $jadwalEdit?->tanggal_sesi?->toDateString() ?? $tanggalJadwal) }}"
                    min="{{ now()->toDateString() }}" required
                    class="h-11 w-full rounded-lg border border-[#B2E7FC] bg-white px-3">
                @error('tanggal_sesi') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="jadwal-sesi" class="mb-1 block text-xs font-bold text-[#465673]">Sesi</label>
                <select id="jadwal-sesi" name="nomor_sesi" required class="h-11 w-full rounded-lg border border-[#B2E7FC] bg-white px-3">
                    <option value="">Pilih sesi</option>
                    @foreach(\App\Models\JadwalGuru::SESI as $nomor => $sesi)
                        <option value="{{ $nomor }}"
                            @selected((string) old('nomor_sesi', $jadwalEdit?->nomor_sesi) === (string) $nomor)>
                            {{ $sesi['nama'] }} · {{ $sesi['tampilan'] }}
                        </option>
                    @endforeach
                </select>
                @error('nomor_sesi') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="jadwal-bobot" class="mb-1 block text-xs font-bold text-[#465673]">Bobot kehadiran</label>
                <select id="jadwal-bobot" name="bobot_sesi" required class="h-11 w-full rounded-lg border border-[#B2E7FC] bg-white px-3">
                    <option value="1" @selected(old('bobot_sesi', $jadwalEdit?->bobot_sesi ?? '1') == '1')>Sesi penuh (1)</option>
                    <option value="0.5" @selected(old('bobot_sesi', $jadwalEdit?->bobot_sesi) == '0.5')>Setengah sesi (0,5)</option>
                </select>
                @error('bobot_sesi') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="jadwal-toleransi" class="mb-1 block text-xs font-bold text-[#465673]">Toleransi terlambat (menit)</label>
                <input id="jadwal-toleransi" name="toleransi_telat_menit" type="number" min="0" max="15"
                    value="{{ old('toleransi_telat_menit', $jadwalEdit?->toleransi_telat_menit ?? 5) }}" required
                    class="h-11 w-full rounded-lg border border-[#B2E7FC] bg-white px-3">
                @error('toleransi_telat_menit') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-end gap-2 md:col-span-3 md:justify-end">
                @if($jadwalEdit && $jadwalEdit->canBeEdited())
                    <a href="{{ route('guru.presensi.index', ['tab' => 'kelas', 'tanggal_jadwal' => $tanggalJadwal]) }}"
                        class="inline-flex h-11 items-center rounded-xl border border-[#B2E7FC] px-5 text-sm font-bold text-[#007FBE]">Batal edit</a>
                    <button class="h-11 rounded-xl bg-[#007FBE] px-5 font-bold text-white shadow-[0_3px_0_#005580] hover:bg-[#00679A]">Simpan Perubahan</button>
                @elseif(! $jadwalEdit)
                    <button class="h-11 rounded-xl bg-[#007FBE] px-5 font-bold text-white shadow-[0_3px_0_#005580] hover:bg-[#00679A]">Tambah Jadwal</button>
                @endif
            </div>
        </form>
        @endif
        @error('jadwal') <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm font-semibold text-amber-800">{{ $message }}</p> @enderror

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-[#F0F6FF] text-left text-xs font-black text-[#465673]">
                    <tr>
                        <th class="px-3 py-2">Sesi</th>
                        <th class="px-3 py-2">Tingkat &amp; Mapel</th>
                        <th class="px-3 py-2">Guru</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#DCEFFF]">
                    @forelse($jadwalList as $jadwal)
                        <tr>
                            <td class="whitespace-nowrap px-3 py-2 font-semibold">
                                {{ \App\Models\JadwalGuru::SESI[$jadwal->nomor_sesi]['nama'] ?? 'Sesi' }}
                                <span class="block text-xs font-normal text-[#72839E]">{{ $jadwal->waktuSesi() }}</span>
                            </td>
                            <td class="px-3 py-2">
                                {{ $jadwal->kelas?->tingkatKelas?->nama_tingkat_kelas ?? 'Tingkat tidak tersedia' }}
                                <span class="block text-xs text-[#72839E]">{{ $jadwal->mapel?->nama_mapel ?? 'Mapel tidak tersedia' }}</span>
                            </td>
                            <td class="px-3 py-2">{{ $jadwal->guru?->nama_pengguna ?? '—' }}</td>
                            <td class="px-3 py-2">
                                @if($jadwal->status_aktif)
                                    <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700">Terjadwal</span>
                                @else
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-600">Dibatalkan</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-right">
                                @if($jadwal->status_aktif)
                                    @if($jadwal->canBeEdited())
                                        <a href="{{ route('guru.presensi.index', ['tab' => 'kelas', 'tanggal_jadwal' => $tanggalJadwal, 'edit_jadwal' => $jadwal->kode_jadwal_guru]) }}"
                                            class="mr-2 text-xs font-bold text-[#007FBE] hover:underline">Edit</a>
                                    @else
                                        <span class="mr-2 text-xs font-semibold text-slate-400">Terkunci</span>
                                    @endif
                                    <form method="POST" action="{{ route('admin.jadwal-guru.cancel', $jadwal->kode_jadwal_guru) }}"
                                        class="inline" onsubmit="return confirm('Batalkan jadwal ini? Riwayat tetap disimpan dan tidak dihitung untuk presensi/gaji.')">
                                        @csrf @method('PATCH')
                                        <button class="text-xs font-bold text-rose-600 hover:underline">Batalkan</button>
                                    </form>
                                @else
                                    <span class="text-xs text-slate-400">Riwayat tersimpan</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-sm font-semibold text-[#72839E]">Belum ada jadwal untuk tanggal ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="overflow-x-auto rounded-2xl border-2 border-[#DCEFFF] bg-white shadow-[0_4px_0_#B2E7FC]">
        <table class="w-full text-sm">
            <thead class="bg-[#F0F6FF] text-left text-xs font-black text-[#465673]">
                <tr>
                    <th class="px-4 py-3">Kelas</th>
                    <th class="px-4 py-3">Jenjang &amp; Tingkat</th>
                    <th class="px-4 py-3">Tahun ajaran</th>
                    <th class="px-4 py-3 text-center">Peserta</th>
                    <th class="px-4 py-3 text-center">Guru</th>
                    <th class="px-4 py-3 text-center">Jadwal aktif</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#DCEFFF]">
                @forelse($kelasList as $kelas)
                    <tr class="transition hover:bg-[#F0F6FF]/60">
                        <td class="px-4 py-3 font-heading font-black text-[#082765]">{{ $kelas->nama_tampilan }}</td>
                        <td class="px-4 py-3 text-[#465673]">{{ $kelas->jenjang->nama_referensi ?? '—' }} · {{ $kelas->tingkatKelas->nama_tingkat_kelas ?? '—' }}</td>
                        <td class="px-4 py-3 text-[#465673]">{{ $kelas->tahun_ajaran ?? '—' }}</td>
                        <td class="px-4 py-3 text-center font-bold text-[#082765]">{{ $kelas->peserta_count }}</td>
                        <td class="px-4 py-3 text-center font-bold text-[#082765]">{{ $kelas->guru_count }}</td>
                        <td class="px-4 py-3 text-center font-bold text-[#082765]">{{ $kelas->jadwal_aktif_count }}</td>
                        <td class="px-4 py-3">
                            @if(!$kelas->status_aktif)
                                <span class="inline-block rounded-full border border-slate-200 bg-slate-100 px-2.5 py-1 text-[11px] font-black text-slate-600">Nonaktif</span>
                            @else
                                <span class="inline-block rounded-full border border-[#BBF7D0] bg-[#DCFCE7] px-2.5 py-1 text-[11px] font-black text-[#059669]">Aktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.kelas.show', $kelas->kode_kelas) }}"
                                class="inline-flex h-9 items-center rounded-xl border-2 border-[#B2E7FC] bg-white px-3.5 text-xs font-bold text-[#007FBE] shadow-[0_2px_0_#B2E7FC] transition hover:bg-[#F0F6FF]">
                                Kelola
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-sm font-bold text-[#72839E]">
                            Belum ada kelas. Pilih <b>Tambah Kelas</b> untuk memulai.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
    (() => {
        const kelas = document.getElementById('jadwal-kelas');
        const guru = document.getElementById('jadwal-guru');
        const mapel = document.getElementById('jadwal-mapel');
        if (!kelas || !guru || !mapel) return;

        const filterPilihan = () => {
            const kelasTerpilih = kelas.selectedOptions[0];
            const guruDiKelas = new Set((kelasTerpilih?.dataset.gurus || '').split(',').filter(Boolean));
            const jenjang = kelasTerpilih?.dataset.jenjang || '';

            Array.from(guru.options).forEach((option) => {
                if (!option.value) return;
                const tersedia = guruDiKelas.has(option.value);
                option.hidden = !tersedia;
                option.disabled = !tersedia;
            });
            if (guru.selectedOptions[0]?.disabled) guru.value = '';

            Array.from(mapel.options).forEach((option) => {
                if (!option.value) return;
                const tersedia = option.dataset.jenjang === jenjang;
                option.hidden = !tersedia;
                option.disabled = !tersedia;
            });
            if (mapel.selectedOptions[0]?.disabled) mapel.value = '';
        };

        kelas.addEventListener('change', filterPilihan);
        filterPilihan();
    })();
</script>
