@extends('layouts.app', ['title' => 'Register'])

@section('content')
<div class="card" style="max-width:760px; margin:0 auto;">
    <div class="section-head">
        <h1 class="title">Buat Akun Baru</h1>
        <p class="subtitle">Daftar sekali untuk akses deteksi, riwayat, profil kesehatan, dan chat AI secara terpadu.</p>
    </div>

    <form method="POST" action="{{ route('register.post') }}">
        @csrf
        <div class="grid grid-2">
            <div class="field">
                <label class="label" for="name">Nama</label>
                <input class="input" id="name" name="name" type="text" value="{{ old('name') }}" required>
            </div>
            <div class="field">
                <label class="label" for="phone">No. HP</label>
                <input class="input" id="phone" name="phone" type="text" value="{{ old('phone') }}">
            </div>
        </div>

        <div class="field">
            <label class="label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" value="{{ old('email') }}" required>
        </div>

        <div class="grid grid-2">
            <div class="field">
                <label class="label" for="password">Password</label>
                <input class="input" id="password" name="password" type="password" required>
            </div>
            <div class="field">
                <label class="label" for="password_confirmation">Konfirmasi Password</label>
                <input class="input" id="password_confirmation" name="password_confirmation" type="password" required>
            </div>
        </div>

        <div class="cta-row">
            <button class="btn btn-primary" type="submit">Daftar Sekarang</button>
            <a class="btn btn-secondary" href="{{ route('login') }}">Sudah punya akun?</a>
        </div>
    </form>
</div>
@endsection
