@php
    $tabs = [
        ['key' => 'siswa', 'title' => $tabTitles['siswa'] ?? 'Siswa'],
        ['key' => 'guru', 'title' => $tabTitles['guru'] ?? 'Guru'],
    ];
@endphp

<div class="mx-auto w-full max-w-7xl px-4 pt-4 sm:px-8 sm:pt-8">
    <nav aria-label="Tampilan presensi" class="mb-6 flex w-full flex-wrap gap-2 rounded-2xl border-2 border-[#DCEFFF] bg-white p-2 shadow-[0_4px_0_#B2E7FC]">
        @foreach($tabs as $tab)
            @php $active = $activeTab === $tab['key']; @endphp
            <a href="{{ route('guru.presensi.index', ['tab' => $tab['key']]) }}"
               data-presensi-admin-tab="{{ $tab['key'] }}"
               aria-current="{{ $active ? 'page' : 'false' }}"
               class="min-w-[160px] rounded-xl border px-4 py-3 text-center transition {{ $active ? 'border-[#007FBE] bg-[#DDF3FF] text-[#007FBE] shadow-[0_2px_0_#B2E7FC]' : 'border-transparent text-[#465673] hover:border-[#DCEFFF] hover:bg-[#F0F6FF]' }}">
                <span class="block text-sm font-black">{{ $tab['title'] }}</span>
            </a>
        @endforeach
    </nav>
</div>
