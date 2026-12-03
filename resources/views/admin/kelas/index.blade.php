@extends('layouts.app')

@section('header')
    <h1 class="text-lg font-bold text-slate-800">Kelas</h1>
@endsection

@section('content')
    @include('admin.kelas._list', ['kelasList' => $kelasList])
@endsection