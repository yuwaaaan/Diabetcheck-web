@extends('layouts.app', ['title' => 'Deteksi Diabetes AI'])

@section('content')
<section class="hero splash-hero">
    <div class="card splash-main-card">
        <div class="splash-eyebrow">Bantu cek risiko diabetes lebih awal</div>
        <h1 class="title">Cek Risiko Diabetes dari Foto Lidah, Lebih Praktis</h1>
        <p class="subtitle">Unggah foto, dapatkan ringkasan hasil yang mudah dipahami, lalu lanjutkan konsultasi di satu tempat yang sama.</p>

        <ul class="hero-list splash-list">
            <li><strong>Hasil jelas:</strong> sistem menampilkan tingkat risiko dan tingkat keyakinan prediksi.</li>
            <li><strong>Penjelasan langsung:</strong> Anda bisa memahami arti hasil tanpa istilah medis yang rumit.</li>
            <li><strong>Semua tersambung:</strong> deteksi, riwayat, edukasi, dan chat tersedia dalam satu akun.</li>
        </ul>

        <div class="cta-row">
            <a href="{{ route('register') }}" class="btn btn-primary">Coba Sekarang</a>
            <a href="{{ route('login') }}" class="btn btn-secondary">Masuk</a>
        </div>

        <div class="kpis">
            <span class="kpi-chip badge-success">Proses cepat</span>
            <span class="kpi-chip badge-warning">Hasil mudah dibaca</span>
            <span class="kpi-chip badge-success">Riwayat dan chat tersambung</span>
        </div>
    </div>
</section>

<section class="grid grid-3 splash-flow-grid">
    <div class="menu-card splash-flow-card">
        <div class="menu-icon">1</div>
        <h3>Unggah Foto</h3>
        <p>Ambil atau unggah foto lidah dengan pencahayaan yang cukup untuk pemeriksaan awal.</p>
    </div>
    <div class="menu-card splash-flow-card">
        <div class="menu-icon">2</div>
        <h3>Lihat Hasil</h3>
        <p>Sistem menampilkan prediksi risiko dan penjelasan ringkas agar hasil lebih mudah dipahami.</p>
    </div>
    <div class="menu-card splash-flow-card">
        <div class="menu-icon">3</div>
        <h3>Lanjutkan Konsultasi</h3>
        <p>Hasil tersimpan di riwayat dan bisa dilanjutkan melalui chat serta artikel edukasi kesehatan.</p>
    </div>
</section>
@endsection
