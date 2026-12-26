@extends('layouts.public')

@section('before-main')
<div style="background:linear-gradient(160deg,#ecf8ff,#e2f0ff 60%,#ffffff);padding-bottom:28px">
    <x-public.navbar :settings="$settings" activePath="/resources" />
    <div class="pub-wrap" style="padding-top:36px;max-width:860px">
        <a href="{{ route('public.resources.index') }}" style="font-size:13px;font-weight:600;color:var(--blue)">← Kembali ke Resource Center</a>
        <div style="margin-top:14px">
            <span class="pub-tag neutral">{{ $article->category }}</span>
        </div>
        <h1 style="font-size:clamp(28px,3.8vw,40px);font-weight:700;letter-spacing:-0.03em;margin:12px 0 10px">{{ $article->title }}</h1>
        <p style="color:var(--muted);font-size:15px;margin:0">{{ $article->excerpt }}</p>
    </div>
</div>
@endsection

@section('content')
<section class="pub-section" style="padding-top:28px">
    <div class="pub-wrap" style="max-width:860px">
        @if (! empty($article->coverMedia) && $article->coverMedia->is_approved_public)
            <div style="margin-bottom:24px;border-radius:20px;overflow:hidden;border:1px solid var(--line)">
                <img src="{{ $article->coverMedia->publicUrl() }}" alt="{{ $article->coverMedia->alt_text }}" style="width:100%;max-height:380px;object-fit:cover;display:block">
            </div>
        @endif

        <article class="pub-prose" style="background:#fff;border:1px solid var(--line);border-radius:20px;padding:30px">
            {!! $renderedBody !!}
        </article>
    </div>
</section>
@endsection
