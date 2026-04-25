@extends('layouts.app', ['title' => 'Hasil Deteksi'])

@section('content')
<div class="split">
    <div class="card">
        <h2 style="margin-top:0;">Gambar</h2>
        <img class="preview" src="/{{ $result->image_path }}" alt="Hasil deteksi">
    </div>

    <div class="card">
        <h2 style="margin-top:0;">Hasil Analisis</h2>
        <div class="result-stat">
            <div class="result-pill"><strong>Status</strong><br>{{ $result->class_name === 'diabetes' ? 'Indikasi Diabetes Terdeteksi' : 'Tidak Ada Indikasi Diabetes' }}</div>
            <div class="result-pill"><strong>Confidence</strong><br>{{ number_format($result->confidence * 100, 3) }}%</div>
            <div class="result-pill"><strong>Risk Level</strong><br>{{ $result->risk_level }}</div>
            <div class="result-pill"><strong>Waktu</strong><br>{{ $result->detected_at?->format('d M Y H:i') }}</div>
        </div>

        <h3>Probabilitas</h3>
        <ul>
            <li>Diabetes: {{ number_format((data_get($result->all_probabilities, 'diabetes', 0) * 100), 3) }}%</li>
            <li>Non-Diabetes: {{ number_format((data_get($result->all_probabilities, 'non_diabetes', 0) * 100), 3) }}%</li>
        </ul>

        <h3>Rekomendasi</h3>
        <ul>
            @foreach(($result->recommendations ?? []) as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>

        @if($result->ai_explanation)
            <div class="ai-summary">
                <strong>Penjelasan AI Otomatis</strong>
                <div class="subtitle" style="margin-top:6px;">
                    Sumber: {{ $result->ai_provider ?? 'n/a' }}
                </div>
                <p style="margin:10px 0 0; white-space:pre-line;">{{ $result->ai_explanation }}</p>
            </div>
        @endif

        <div class="cta-row">
            <a class="btn btn-primary" href="{{ route('chat.fromDetection', $result) }}">Buat Chat AI dari Hasil Ini</a>
            <a class="btn btn-secondary" href="{{ route('chat.index') }}">Buka Chat Terakhir</a>
            <a class="btn btn-secondary" href="{{ route('history.index') }}">Lihat Riwayat</a>
        </div>
    </div>
</div>
@endsection
