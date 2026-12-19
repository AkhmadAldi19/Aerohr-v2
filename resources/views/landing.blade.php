@extends('layouts.guest')

@section('title', 'AEROHR HRIS — Platform HRIS & Ruang Kerja Adaptif')

@section('content')
<div class="min-h-screen flex flex-col">
    {{-- Minimalist Top Navbar --}}
    <header class="sticky top-0 z-30 bg-white/85 dark:bg-[#0B132B]/85 backdrop-blur-md border-b border-slate-200/70 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                <img src="{{ asset('images/logos/Untitled-1-03.png') }}" alt="AEROHR" class="h-8 w-8 object-contain scale-125">
                <span class="text-[18px] tracking-[0.12em] text-[#0066FF] dark:text-white leading-none">
                    <span class="font-medium">AERO</span><span class="font-extrabold">HR</span>
                </span>
            </a>

            <div class="flex items-center gap-2.5">
                <button type="button" onclick="toggleAeroV2Theme()" title="Ganti Mode Siang / Malam"
                    class="w-9 h-9 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-700 flex items-center justify-center text-[#0066FF] dark:text-[#FFA000] cursor-pointer">
                    <svg class="w-4 h-4 hidden dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                    <svg class="w-4 h-4 dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                </button>
                <a href="{{ route('login') }}" class="px-4 py-2 rounded-xl text-xs font-semibold text-[#0B132B] dark:text-slate-200 hover:bg-[#F0F5FF] dark:hover:bg-white/5 transition">Masuk</a>
                <a href="{{ route('register') }}" class="px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold shadow-md shadow-[#0066FF]/20 transition">Daftar Gratis</a>
            </div>
        </div>
    </header>

    {{-- Clean Hero --}}
    <main class="flex-1 flex items-center">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 py-16 lg:py-24 grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
            <div class="lg:col-span-7 space-y-6">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#FFA000]/15 text-[#FFA000] text-xs font-semibold tracking-wide">
                    <span class="w-2 h-2 rounded-full bg-[#FFA000]"></span>
                    AEROHR HRIS • Seamless Hiring, Effortless Managing
                </span>

                <h1 class="text-4xl sm:text-5xl lg:text-[56px] font-extrabold tracking-[-0.02em] leading-[1.12] text-[#0B132B] dark:text-white">
                    HRIS &amp; Ruang Kerja <span class="text-[#0066FF]">Adaptif</span> untuk Kantor &amp; Pabrik
                </h1>

                <p class="text-base sm:text-lg text-[#475569] dark:text-slate-400 max-w-2xl leading-relaxed">
                    Satu platform multi-tenant terpadu dengan <strong>10 Role RBAC yang jelas</strong> — Superadmin, Owner, HR Manager, HR Staff, Finance &amp; Payroll, Manager Kantor, Mandor Pabrik, Karyawan Kantor, Operator Pabrik, hingga Pelamar — fleksibel untuk perkantoran maupun pabrik.
                </p>

                <div class="flex flex-wrap items-center gap-3 pt-2">
                    <a href="{{ route('login') }}" class="px-6 py-3.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-sm font-semibold shadow-lg shadow-[#0066FF]/25 transition">
                        Masuk ke AEROHR HRIS &rarr;
                    </a>
                    <a href="{{ route('register') }}" class="px-6 py-3.5 rounded-xl bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-700 text-[#0B132B] dark:text-white text-sm font-semibold hover:border-[#0066FF] transition">
                        Daftarkan Perusahaan
                    </a>
                </div>
            </div>

            <div class="lg:col-span-5">
                <div class="aero-card p-6 space-y-3 shadow-xl shadow-[#0066FF]/5">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#0066FF] dark:text-[#FFA000]">Arsitektur 10 Role AEROHR HRIS</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-2 text-xs">
                        @foreach ([
                            ['Superadmin Platform', 'Kelola Multi-Tenant, Paket SaaS, & Pengaturan Platform', 'bg-indigo-500'],
                            ['Owner / Direktur', 'Executive Dashboard, Organisasi, Approval Final', 'bg-purple-500'],
                            ['HR Manager & HR Staff', 'Karyawan, Absensi, Rekrutmen, & Operasional Harian HR', 'bg-[#0066FF]'],
                            ['Finance & Payroll', 'Payroll Groups Multi-Frekuensi, Klaim, & Slip Gaji', 'bg-emerald-500'],
                            ['Manager Kantor & Mandor Pabrik', 'Tugas/Proyek Kantor & Shift/K3/Handover Pabrik', 'bg-[#FFA000]'],
                            ['Karyawan Kantor & Operator Pabrik', 'ESS Kantor & Checklist Mobile-First Pabrik', 'bg-slate-500'],
                            ['Pelamar Kerja', 'Portal Karier, Status Lamaran, & Jadwal Interview', 'bg-sky-500'],
                        ] as [$rName, $rDesc, $dot])
                            <div class="flex items-start gap-3 p-3 rounded-xl bg-[#F0F5FF]/70 dark:bg-[#111C3A]">
                                <span class="w-2.5 h-2.5 rounded-full {{ $dot }} mt-1 shrink-0"></span>
                                <div>
                                    <p class="font-bold text-[#0B132B] dark:text-white">{{ $rName }}</p>
                                    <p class="text-[11px] text-[#475569] dark:text-slate-400 mt-0.5">{{ $rDesc }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>
@endsection
