@extends('layouts.public')

@section('before-main')
<div style="background:linear-gradient(160deg,#ecf8ff,#e2f0ff 60%,#ffffff);padding-bottom:28px">
    <x-public.navbar :settings="$settings" activePath="/careers" />
    <div class="pub-wrap" style="padding-top:36px">
        <a href="{{ route('public.careers.index') }}" style="font-size:13px;font-weight:600;color:var(--blue)">← Kembali ke Daftar Lowongan</a>
        <h1 style="font-size:clamp(28px,3.8vw,42px);font-weight:700;letter-spacing:-0.04em;margin:12px 0 8px">{{ $vacancy->title }}</h1>
        <div style="font-size:14px;color:var(--muted);display:flex;flex-wrap:wrap;gap:12px">
            @if (($settings['career_portal_config']['show_company_name'] ?? true) && $vacancy->tenant)
                <span><strong>{{ $vacancy->tenant->name }}</strong></span>
            @endif
            <span>{{ $vacancy->location ?: 'Indonesia' }}</span>
            @if ($vacancy->employment_type)
                <span>· {{ $vacancy->employment_type }}</span>
            @endif
            @if ($vacancy->deadline_at)
                <span>· Batas lamaran: {{ $vacancy->deadline_at->format('d M Y') }}</span>
            @endif
        </div>
    </div>
</div>
@endsection

@section('content')
<section class="pub-section" style="padding-top:28px">
    <div class="pub-wrap" style="display:grid;grid-template-columns:2fr 1fr;gap:28px;align-items:start">
        <div style="background:#fff;border:1px solid var(--line);border-radius:20px;padding:28px">
            <h2 style="font-size:18px;font-weight:700;margin:0 0 10px">Deskripsi Pekerjaan</h2>
            <div class="pub-prose">
                {!! \App\Services\WebsiteContentService::renderSafeBody((string) ($vacancy->description ?: 'Detail deskripsi pekerjaan tersedia setelah masuk ke portal pelamar.')) !!}
            </div>

            @if ($vacancy->requirements)
                <h2 style="font-size:18px;font-weight:700;margin:22px 0 10px">Persyaratan</h2>
                <div class="pub-prose">
                    {!! \App\Services\WebsiteContentService::renderSafeBody((string) $vacancy->requirements) !!}
                </div>
            @endif
        </div>

        <aside style="background:#f7faff;border:1px solid var(--line);border-radius:20px;padding:24px">
            <h3 style="font-size:16px;font-weight:700;margin:0 0 12px">Lamar Posisi Ini</h3>
            <p style="font-size:13px;color:var(--muted);margin:0 0 16px">
                Pengajuan lamaran dan pemantauan status seleksi dilakukan melalui Portal Pelamar AEROHR.
            </p>
            @if ($vacancy->publish_salary && $vacancy->salary_range)
                <div style="background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px;margin-bottom:16px;font-size:13px">
                    <span style="color:var(--muted);display:block;font-size:11px">Kisaran Kompensasi</span>
                    <strong>{{ $vacancy->salary_range }}</strong>
                </div>
            @endif
            @if (auth()->check() && auth()->user()->roleSlug() === 'applicant')
                <a href="{{ route('public.careers.apply', ['jobOpening' => $vacancy->id]) }}" class="pub-btn pub-btn-primary" style="width:100%">Lamar di Portal Pelamar</a>
            @else
                <a href="{{ route('public.careers.apply', ['jobOpening' => $vacancy->id]) }}" class="pub-btn pub-btn-primary" style="width:100%">Masuk untuk Melamar</a>
            @endif
        </aside>
    </div>
</section>
@endsection
