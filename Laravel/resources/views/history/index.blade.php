@extends('layouts.app', ['title' => 'Riwayat'])

@section('content')
<div class="card">
    <div class="section-head">
        <h1 class="title">Riwayat Deteksi</h1>
        <p class="subtitle">Seluruh hasil screening tersimpan otomatis dan siap ditinjau kembali kapan saja.</p>
    </div>

    @if($results->isEmpty())
        <p class="subtitle">Belum ada data. Silakan lakukan deteksi pertama Anda.</p>
        <a class="btn btn-primary" href="{{ route('detection.index') }}">Mulai Deteksi</a>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Status</th>
                    <th>Confidence</th>
                    <th>Risk</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($results as $row)
                    <tr>
                        <td>{{ $row->detected_at?->format('d M Y H:i') }}</td>
                        <td>{{ $row->class_name === 'diabetes' ? 'Indikasi Diabetes' : 'Non-Diabetes' }}</td>
                        <td>{{ number_format($row->confidence * 100, 3) }}%</td>
                        <td>{{ $row->risk_level }}</td>
                        <td>
                            <div class="table-actions">
                                <a class="btn btn-secondary" href="{{ route('detection.result', $row) }}">Detail</a>
                                <a class="btn btn-primary" href="{{ route('chat.fromDetection', $row) }}">Chat AI Baru</a>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="pagination-wrap">{{ $results->links('vendor.pagination.diabetcheck') }}</div>
    @endif
</div>
@endsection
