@extends('layouts.public')

@section('before-main')
<div style="background:linear-gradient(160deg,#ecf8ff,#e2f0ff 60%,#ffffff);padding-bottom:32px">
    <x-public.navbar :settings="$settings" activePath="/resources" />
    <div class="pub-wrap" style="padding-top:42px">
        <span class="pub-eyebrow"><span class="pub-dot"></span> RESOURCE CENTER</span>
        <h1 style="font-size:clamp(30px,4vw,46px);font-weight:700;letter-spacing:-0.04em;margin:10px 0 10px">
            {{ ! empty($isDocsPage) ? 'Dokumentasi & Panduan AEROHR' : 'Blog, Dokumentasi & Panduan' }}
        </h1>
        <p style="color:var(--muted);max-width:640px;margin:0">
            Referensi operasional HRIS, panduan setiap portal pengguna, dan praktik terbaik pengelolaan SDM.
        </p>
    </div>
</div>
@endsection

@section('content')
<section class="pub-section" style="padding-top:28px">
    <div class="pub-wrap">
        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:24px">
            <a href="{{ route('public.resources.index') }}" class="pub-btn {{ ($activeType ?? 'all') === 'all' && empty($isDocsPage) ? 'pub-btn-primary' : 'pub-btn-secondary' }}" style="padding:8px 16px;font-size:13px">Semua</a>
            <a href="{{ route('public.resources.index', ['type' => 'blog']) }}" class="pub-btn {{ ($activeType ?? '') === 'blog' ? 'pub-btn-primary' : 'pub-btn-secondary' }}" style="padding:8px 16px;font-size:13px">Blog</a>
            <a href="{{ route('public.resources.docs') }}" class="pub-btn {{ ! empty($isDocsPage) || ($activeType ?? '') === 'documentation' ? 'pub-btn-primary' : 'pub-btn-secondary' }}" style="padding:8px 16px;font-size:13px">Dokumentasi</a>
            <a href="{{ route('public.resources.index', ['type' => 'guide']) }}" class="pub-btn {{ ($activeType ?? '') === 'guide' ? 'pub-btn-primary' : 'pub-btn-secondary' }}" style="padding:8px 16px;font-size:13px">Panduan Pengguna</a>
        </div>

        @if ($articles->isEmpty())
            <div style="background:#f8fbff;border:1px solid var(--line);border-radius:20px;padding:44px 24px;text-align:center">
                <h2 style="font-size:19px;font-weight:700;margin:0 0 6px">Belum ada konten yang dipublikasikan</h2>
                <p style="color:var(--muted);font-size:14px;margin:0">Artikel dan dokumentasi yang dipublikasikan akan tampil di halaman ini.</p>
            </div>
        @else
            <div class="pub-resources-grid">
                @foreach ($articles as $art)
                    <article class="pub-resource-card">
                        <div class="pub-resource-cover">
                            @if (! empty($art->coverMedia) && $art->coverMedia->is_approved_public)
                                <img src="{{ $art->coverMedia->publicUrl() }}" alt="{{ $art->coverMedia->alt_text }}" style="width:100%;height:100%;object-fit:cover;border-radius:12px" loading="lazy">
                            @else
                                <div class="pub-mini" style="width:100%;max-width:220px;margin:0;padding:11px">
                                    <div class="pub-mini-row"><strong>{{ $art->category }}</strong><span class="pub-tag neutral">{{ ucfirst($art->content_type) }}</span></div>
                                    <div class="pub-mini-row"><span>AEROHR</span><span>✓</span></div>
                                </div>
                            @endif
                        </div>
                        <div style="padding:22px;display:flex;flex-direction:column;flex:1">
                            <span style="color:var(--blue);font-size:12px;font-weight:600">{{ $art->category }}</span>
                            <h2 style="font-size:18px;font-weight:700;line-height:1.35;margin:8px 0">{{ $art->title }}</h2>
                            <p style="color:var(--muted);font-size:13px;margin:0 0 18px;flex:1">{{ $art->excerpt }}</p>
                            <a href="{{ route('public.resources.show', ['slug' => $art->slug]) }}" class="pub-btn pub-btn-secondary" style="align-self:flex-start;padding:9px 16px;font-size:13px">Baca selengkapnya</a>
                        </div>
                    </article>
                @endforeach
            </div>

            @if (method_exists($articles, 'links'))
                <div style="margin-top:28px">{{ $articles->links() }}</div>
            @endif
        @endif
    </div>
</section>
@endsection
