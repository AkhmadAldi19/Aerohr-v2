@extends('layouts.app')

@section('title', 'Pusat Laporan (Reporting Center) — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div>
        <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Unified Reporting Center &bull; RBAC &amp; Audit Protected</span>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Pusat Laporan Terintegrasi AEROHR</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Unduh laporan operasional, HRIS, produksi, proyek, dan payroll sesuai kewenangan role Anda. Setiap ekspor tercatat di Audit Log.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse ($reports as $rep)
            <div class="aero-card p-5 flex flex-col justify-between gap-4 text-xs">
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-extrabold text-[#0B132B] dark:text-white">{{ $rep['label'] }}</h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-[#0066FF]/10 text-[#0066FF] dark:text-[#FFA000] font-bold tabular-nums">{{ $rep['count'] }} data</span>
                    </div>
                    <p class="text-[#475569] dark:text-slate-400 leading-relaxed">{{ $rep['desc'] }}</p>
                </div>
                <a href="{{ route('app.reports.export', $rep['key']) }}"
                    class="w-full py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-bold text-center transition">
                    Unduh Laporan CSV &rarr;
                </a>
            </div>
        @empty
            <div class="col-span-full aero-card p-8 text-center text-xs text-slate-400">Tidak ada laporan yang tersedia untuk role Anda.</div>
        @endforelse
    </div>
</div>
@endsection
