@extends('layouts.app')

@section('header')
    <h1 class="text-lg font-bold text-slate-800">Presensi Guru</h1>
@endsection

@section('content')
    @include('admin.attendance._tabs', [
        'activeTab' => 'guru',
        'tabTitles' => ['siswa' => 'Presensi Siswa', 'guru' => 'Presensi Guru'],
    ])
    @include('admin.attendance._scheduled-presences', [
        'presensiHariIni' => $presensiHariIni,
        'tanggal' => $tanggal,
    ])
@endsection
