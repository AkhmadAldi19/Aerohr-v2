@extends('layouts.app')

@section('title', 'Pengaturan & Audit Log — AEROHR v2')

@section('content')
<div>
    <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Pengaturan Perusahaan, Geofence &amp; Audit Log</h1>
    <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Atur identitas perusahaan, titik lokasi GPS multi-cabang/pabrik, dan pantau seluruh jejak aktivitas sensitif.</p>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
    {{-- Left: Company Profile & Multi-Location GPS Geofence --}}
    <div class="lg:col-span-7 space-y-5">
        <div class="aero-card p-6 space-y-4 text-xs">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Identitas Perusahaan</h2>
            <form method="POST" action="{{ route('app.settings.company') }}" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                @csrf @method('PATCH')
                <div class="sm:col-span-2">
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Perusahaan</label>
                    <input type="text" name="name" value="{{ $tenant->name }}" required class="aero-input w-full px-3.5 py-2.5 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Email Resmi</label>
                    <input type="email" name="email" value="{{ $tenant->email }}" required class="aero-input w-full px-3.5 py-2.5 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Jenis Operasional</label>
                    <select name="industry_type" class="aero-input w-full px-3.5 py-2.5 mt-1 font-semibold">
                        <option value="office" @selected($tenant->industry_type === 'office')>Perkantoran / Agensi</option>
                        <option value="factory" @selected($tenant->industry_type === 'factory')>Pabrik / Manufaktur</option>
                        <option value="retail" @selected($tenant->industry_type === 'retail')>Retail / Multi-Cabang</option>
                    </select>
                </div>
                <div class="sm:col-span-2 flex justify-end">
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Simpan Profil</button>
                </div>
            </form>
        </div>

        <div class="aero-card p-6 space-y-4 text-xs">
            <div>
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Lokasi GPS Geofence (Multi-Cabang / Pabrik)</h2>
                <p class="text-[#475569] dark:text-slate-400 mt-0.5">Karyawan wajib berada di dalam radius salah satu lokasi aktif berikut saat absen GPS.</p>
            </div>

            <div class="space-y-2.5">
                @forelse ($locations as $loc)
                    <div class="p-3.5 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800 flex items-center justify-between gap-3">
                        <div>
                            <p class="font-bold text-[#0B132B] dark:text-white">{{ $loc->name }} <span class="text-[#0066FF] dark:text-[#FFA000]">(Radius {{ $loc->radius_meters }}m)</span></p>
                            <p class="text-[11px] text-[#475569] dark:text-slate-400 tabular-nums">{{ $loc->latitude }}, {{ $loc->longitude }} {{ $loc->address ? '• ' . $loc->address : '' }}</p>
                        </div>
                        <form method="POST" action="{{ route('app.settings.locations.destroy', $loc) }}" onsubmit="return confirm('Hapus lokasi GPS ini?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-rose-500 font-semibold hover:underline cursor-pointer">Hapus</button>
                        </form>
                    </div>
                @empty
                    <p class="text-slate-400 italic">Belum ada lokasi geofence diatur (absen GPS bebas lokasi).</p>
                @endforelse
            </div>

            <form method="POST" action="{{ route('app.settings.locations.store') }}" class="pt-4 border-t border-slate-100 dark:border-slate-800 grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <div class="sm:col-span-2">
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Lokasi Baru *</label>
                    <input type="text" name="name" required placeholder="cth. Pabrik Cikarang / Kantor Cabang Surabaya" class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Latitude *</label>
                    <input type="number" step="0.0000001" name="latitude" required placeholder="-6.2000000" class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Longitude *</label>
                    <input type="number" step="0.0000001" name="longitude" required placeholder="106.8166660" class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Radius (Meter) *</label>
                    <input type="number" name="radius_meters" value="150" min="30" max="5000" required class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Alamat Singkat</label>
                    <input type="text" name="address" placeholder="Kawasan Industri..." class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div class="sm:col-span-2 flex justify-end">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-semibold cursor-pointer">+ Tambah Lokasi GPS</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Right: Audit Log --}}
    <div class="lg:col-span-5 aero-card p-6 space-y-4">
        <div>
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Audit Log Aktivitas</h2>
            <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">Rekam jejak otomatis perubahan pengaturan, approval, payroll, &amp; offboarding.</p>
        </div>
        <div class="space-y-2.5 max-h-[540px] overflow-y-auto text-xs">
            @forelse ($auditLogs as $log)
                <div class="p-3 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800">
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2 py-0.5 rounded bg-[#0066FF]/10 text-[#0066FF] dark:text-[#FFA000] text-[10px] font-bold">{{ $log->action }}</span>
                        <span class="text-[10px] text-slate-400">{{ $log->created_at->diffForHumans() }}</span>
                    </div>
                    <p class="font-bold text-[#0B132B] dark:text-white mt-1">{{ $log->user?->name ?? 'Sistem' }} &rarr; {{ $log->target_label }}</p>
                    @if ($log->details)
                        <p class="text-[11px] text-[#475569] dark:text-slate-400 mt-0.5">{{ $log->details }}</p>
                    @endif
                </div>
            @empty
                <p class="text-slate-400 italic py-6 text-center">Belum ada catatan audit log.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
