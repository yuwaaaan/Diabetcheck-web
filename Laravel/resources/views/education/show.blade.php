@extends('layouts.app', ['title' => 'Artikel'])

@section('content')
<div class="card education-article-card">
    @php
        $rawContent = trim((string) ($article['content'] ?? ''));
        $contentBlocks = preg_split('/\R{2,}/u', $rawContent) ?: [];
        $contentBlocks = array_values(array_filter(array_map(static fn ($block) => trim((string) $block), $contentBlocks), static fn ($block) => $block !== ''));
        $coverImage = trim((string) ($article['image_url'] ?? ''));
    @endphp

    <a class="btn btn-secondary education-back-btn" href="{{ route('education.index') }}">Kembali ke Edukasi</a>
    <div><span class="badge badge-success">{{ $article['category'] }}</span></div>
    <h1 class="title education-title">{{ $article['title'] }}</h1>

    <div class="education-meta-row">
        @if(!empty($article['source']))
            <span class="badge badge-success">Sumber: {{ $article['source'] }}</span>
        @endif
        @if(!empty($article['published_at']))
            <span class="badge badge-warning">{{ \Carbon\Carbon::parse($article['published_at'])->format('d M Y H:i') }}</span>
        @endif
        @if(!empty($article['is_offline']))
            <span class="badge badge-warning">Konten Offline</span>
        @endif
    </div>

    @if($coverImage !== '')
        <figure class="article-cover">
            <img src="{{ $coverImage }}" alt="Gambar artikel {{ $article['title'] }}" loading="lazy" referrerpolicy="no-referrer" />
        </figure>
    @endif

    <div class="article-content">
        @forelse($contentBlocks as $block)
            @php
                $lines = preg_split('/\R/u', $block) ?: [];
                $isList = count($lines) >= 2;

                if ($isList) {
                    foreach ($lines as $line) {
                        if (!preg_match('/^(?:\-|\*|•|\d+[\.|\)])\s+/u', trim((string) $line))) {
                            $isList = false;
                            break;
                        }
                    }
                }
            @endphp

            @if($isList)
                <ul class="article-list">
                    @foreach($lines as $line)
                        <li>{{ preg_replace('/^(?:\-|\*|•|\d+[\.|\)])\s+/u', '', trim((string) $line)) }}</li>
                    @endforeach
                </ul>
            @else
                <p class="article-body">{{ $block }}</p>
            @endif
        @empty
            <p class="article-body">Konten artikel belum tersedia.</p>
        @endforelse
    </div>

    @if(!empty($article['url']))
        <div class="cta-row">
            <a class="btn btn-primary" href="{{ $article['url'] }}" target="_blank" rel="noopener noreferrer">Buka Artikel Asli</a>
        </div>
    @endif
</div>
@endsection
