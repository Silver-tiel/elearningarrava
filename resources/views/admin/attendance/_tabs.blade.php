@php
    $tabs = [
        ['key' => 'overview', 'title' => 'Overview', 'description' => 'Ringkasan presensi'],
        ['key' => 'siswa', 'title' => 'Siswa', 'description' => 'Presensi kelas dan siswa'],
        ['key' => 'guru', 'title' => 'Guru', 'description' => 'Presensi mentor dan guru'],
    ];
@endphp

<nav aria-label="Kategori presensi" class="mb-6 overflow-x-auto rounded-2xl border border-[#DCEFFF] bg-white p-1.5 shadow-sm">
    <div class="flex min-w-max gap-1">
        @foreach($tabs as $tab)
            @php $active = $activeTab === $tab['key']; @endphp
            <a href="{{ route('guru.presensi.index', ['tab' => $tab['key']]) }}"
               @if($active) aria-current="page" @endif
               class="min-w-[160px] rounded-2xl border px-5 py-3 transition {{ $active ? 'border-[#007FBE] bg-[#DDF3FF] text-[#007FBE] shadow-[0_2px_0_#B2E7FC]' : 'border-transparent text-[#465673] hover:bg-[#F0F6FF] hover:text-[#007FBE]' }}">
                <span class="block text-base font-black">{{ $tab['title'] }}</span>
                <span class="mt-0.5 block text-xs font-medium {{ $active ? 'text-[#007FBE]' : 'text-[#72839E]' }}">{{ $tab['description'] }}</span>
            </a>
        @endforeach
    </div>
</nav>
