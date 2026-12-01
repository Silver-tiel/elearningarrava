@extends('layouts.app')

@section('header')
<h1 class="text-lg font-bold text-slate-800">Presensi</h1>
@endsection

@section('content')
<div class="p-4 sm:p-8 max-w-6xl">
    @include('admin.attendance._tabs', ['activeTab' => 'guru'])
    @include('admin.attendance._sessions', ['sessions' => $sessions])
</div>
@endsection
