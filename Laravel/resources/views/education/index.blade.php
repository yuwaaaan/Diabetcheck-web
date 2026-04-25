@extends('layouts.app', ['title' => 'Edukasi'])

@section('content')
<div class="card education-head-card">
    <h1 class="title">Edukasi Diabetes</h1>
    <p class="subtitle">Artikel diambil dari API dengan fallback offline agar tetap tersedia saat jaringan bermasalah.</p>
    <div class="education-head-actions">
        <span class="badge badge-success">{{ $articleCount }} artikel tersedia</span>
        @if($isRefreshed)
            <span class="badge badge-warning">Daftar baru disinkronkan</span>
        @endif
        <a href="{{ route('education.index', ['refresh' => 1]) }}" class="btn btn-secondary">Update dari API</a>
    </div>
</div>

<div class="grid grid-3 education-grid">
    @forelse($articles as $article)
        <a href="{{ route('education.show', $article['slug']) }}" class="menu-card">
            <span class="menu-icon">E</span>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <span class="badge badge-success">{{ $article['category'] }}</span>
                @if(!empty($article['is_offline']))
                    <span class="badge badge-warning">Offline</span>
                @else
                    <span class="badge badge-success">API</span>
                @endif
            </div>
            <h3 style="margin-top:10px;">{{ $article['title'] }}</h3>
            <p>{{ \Illuminate\Support\Str::limit($article['summary'] ?? $article['content'] ?? '', 130) }}</p>
            @if(!empty($article['source']))
                <p class="subtitle" style="font-size:12px; margin-top:8px;">Sumber: {{ $article['source'] }}</p>
            @endif
        </a>
    @empty
        <div class="card">
            <h3 style="margin-top:0;">Belum ada artikel</h3>
            <p class="subtitle">Saat ini artikel belum tersedia. Silakan refresh beberapa saat lagi.</p>
        </div>
    @endforelse
</div>

@if($articles->hasPages())
    <div class="pagination-wrap">{{ $articles->links('vendor.pagination.diabetcheck') }}</div>
@endif
@endsection
