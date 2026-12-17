@extends('layouts.app')

@section('title', 'Slip Gaji Saya — AEROHR v2')

@section('content')
<div class="max-w-3xl mx-auto space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">Slip Gaji Digital</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Daftar slip gaji yang telah dibayarkan &amp; dirilis resmi oleh perusahaan.</p>
    </div>

    <div class="space-y-3">
        @forelse ($payslips as $slip)
            <div class="aero-card p-5 flex items-center justify-between gap-4">
                <div>
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 text-[11px] font-bold">Dibayar</span>
                    <h2 class="text-base font-bold text-[#0B132B] dark:text-white mt-1.5">Periode {{ $slip->run->period }}</h2>
                    <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5 tabular-nums">Take-Home Pay: <strong class="text-emerald-600 dark:text-emerald-400">Rp {{ number_format($slip->net_salary, 0, ',', '.') }}</strong></p>
                </div>
                <a href="{{ route('ess.payslips.show', $slip) }}" target="_blank"
                    class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold shadow-sm transition">
                    Buka &amp; Cetak PDF
                </a>
            </div>
        @empty
            <div class="aero-card p-10 text-center text-xs text-slate-400">
                Belum ada slip gaji yang dirilis. Slip gaji akan otomatis muncul di sini setelah Finance &amp; Owner menyelesaikan pembayaran payroll bulanan.
            </div>
        @endforelse
    </div>
</div>
@endsection
