@extends('layouts.app', ['title' => 'Welcome'])

@section('content')
<div class="card" style="max-width:760px; margin:24px auto; text-align:center;">
    <h1 class="title">DiabetCheck</h1>
    <p class="subtitle" style="margin-bottom:14px;">Halaman default Laravel telah diganti. Gunakan halaman splash aplikasi.</p>
    <a class="btn btn-primary" href="{{ route('splash') }}">Ke Halaman Utama</a>
</div>
@endsection
