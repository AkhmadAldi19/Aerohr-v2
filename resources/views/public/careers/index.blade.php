@extends('layouts.public')

@section('before-main')
<div style="background:linear-gradient(160deg,#ecf8ff,#e2f0ff 60%,#ffffff);padding-bottom:36px">
    <x-public.navbar :settings="$settings" activePath="/careers" />
    <div class="pub-wrap" style="padding-top:44px">
        <span class="pub-eyebrow"><span class="pub-dot"></span> PORTAL KARIR RESMI</span>
        <h1 style="font-size:clamp(30px,4vw,46px);font-weight:700;letter-spacing:-0.04em;margin:10px 0 10px">Lowongan Kerja Aktif</h1>
        <p style="color:var(--muted);max-width:640px;margin:0">
            Temukan lowongan resmi yang sedang dibuka oleh perusahaan pengguna {{ $settings['site_name'] ?? 'AEROHR' }}.
        </p>
    </div>
</div>
@endsection

@section('content')
<section class="pub-section" style="padding-top:32px">
    <div class="pub-wrap">
        <form method="GET" action="{{ route('public.careers.index') }}"
              style="display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:10px;background:#f7faff;border:1px solid var(--line);border-radius:16px;padding:16px;margin-bottom:24px">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari posisi pekerjaan..." aria-label="Cari posisi" class="pub-field">
            <select name="location" aria-label="Filter lokasi" class="pub-field">
                <option value="">Semua lokasi</option>
                @foreach ($locations as $loc)
                    <option value="{{ $loc }}" @selected(($filters['location'] ?? '') === $loc)>{{ $loc }}</option>
                @endforeach
            </select>
            <select name="type" aria-label="Filter tipe kerja" class="pub-field">
                <option value="">Semua tipe</option>
                @foreach ($employmentTypes as $et)
                    <option value="{{ $et }}" @selected(($filters['type'] ?? '') === $et)>{{ $et }}</option>
                @endforeach
            </select>
            <button type="submit" class="pub-btn pub-btn-primary" style="padding:10px 20px">Filter</button>
        </form>

        @if ($vacancies->isEmpty())
            <div style="background:#f8fbff;border:1px solid var(--line);border-radius:20px;padding:44px 24px;text-align:center">
                <h2 style="font-size:20px;font-weight:700;margin:0 0 8px">Belum ada lowongan publik yang sesuai</h2>
                <p style="color:var(--muted);max-width:520px;margin:0 auto 18px;font-size:14px">
                    Saat ini belum ada lowongan terbuka yang dipublikasikan atau cocok dengan filter pencarian Anda.
                </p>
                <a href="{{ route('login') }}" class="pub-btn pub-btn-secondary">Masuk ke Portal Pelamar</a>
            </div>
        @else
            <div style="display:grid;gap:14px">
                @foreach ($vacancies as $job)
                    <article class="pub-job-item" style="padding:20px">
                        <div style="min-width:0">
                            <h2 style="font-size:18px;font-weight:700;margin:0 0 4px">{{ $job->title }}</h2>
                            <div style="font-size:13px;color:var(--muted)">
                                @if (($settings['career_portal_config']['show_company_name'] ?? true) && $job->tenant)
                                    {{ $job->tenant->name }} ·
                                @endif
                                {{ $job->location ?: 'Indonesia' }}
                                @if ($job->work_arrangement)
                                    · {{ $job->work_arrangement }}
                                @endif
                            </div>
                            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">
                                @if ($job->employment_type)
                                    <span class="pub-tag neutral">{{ $job->employment_type }}</span>
                                @endif
                                @if ($job->deadline_at)
                                    <span class="pub-tag wait">Batas: {{ $job->deadline_at->format('d M Y') }}</span>
                                @endif
                            </div>
                        </div>
                        <a href="{{ route('public.careers.show', ['jobOpening' => $job->id]) }}" class="pub-btn pub-btn-primary" style="padding:10px 18px;font-size:13px">Lihat Detail</a>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endsection
