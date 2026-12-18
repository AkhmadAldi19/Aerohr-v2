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
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Identitas &amp; Branding Perusahaan</h2>
                @if ($tenant->logo_path)
                    <img src="{{ route('app.settings.logo') }}" alt="Logo {{ $tenant->display_name ?? $tenant->name }}" class="h-10 w-auto rounded-lg border border-slate-200 dark:border-slate-700 object-contain bg-white p-1">
                @endif
            </div>
            <form method="POST" action="{{ route('app.settings.company') }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                @csrf @method('PATCH')
                <div class="sm:col-span-2">
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Perusahaan</label>
                    <input type="text" name="name" value="{{ $tenant->name }}" required class="aero-input w-full px-3.5 py-2.5 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Badan Hukum (Legal Name)</label>
                    <input type="text" name="legal_name" value="{{ $tenant->legal_name }}" placeholder="PT ..." class="aero-input w-full px-3.5 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Tampilan / Brand</label>
                    <input type="text" name="display_name" value="{{ $tenant->display_name }}" placeholder="{{ $tenant->name }}" class="aero-input w-full px-3.5 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Email Resmi</label>
                    <input type="email" name="email" value="{{ $tenant->email }}" required class="aero-input w-full px-3.5 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Jenis Operasional</label>
                    <select name="industry_type" class="aero-input w-full px-3.5 py-2 mt-1 font-semibold">
                        <option value="office" @selected($tenant->industry_type === 'office')>Perkantoran / Agensi</option>
                        <option value="factory" @selected($tenant->industry_type === 'factory')>Pabrik / Manufaktur</option>
                        <option value="retail" @selected($tenant->industry_type === 'retail')>Retail / Multi-Cabang</option>
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Zona Waktu (Timezone)</label>
                    <select name="timezone" class="aero-input w-full px-3.5 py-2 mt-1">
                        @foreach (['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', 'Asia/Singapore', 'UTC'] as $tz)
                            <option value="{{ $tz }}" @selected(($tenant->timezone ?? 'Asia/Jakarta') === $tz)>{{ $tz }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Mata Uang &amp; Bahasa Default</label>
                    <div class="grid grid-cols-2 gap-2 mt-1">
                        <select name="currency" class="aero-input px-2.5 py-2">
                            @foreach (['IDR', 'USD', 'SGD', 'MYR'] as $cur)
                                <option value="{{ $cur }}" @selected(($tenant->currency ?? 'IDR') === $cur)>{{ $cur }}</option>
                            @endforeach
                        </select>
                        <select name="default_locale" class="aero-input px-2.5 py-2">
                            <option value="id" @selected(($tenant->default_locale ?? 'id') === 'id')>Indonesia</option>
                            <option value="en" @selected(($tenant->default_locale ?? 'id') === 'en')>English</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Warna Brand Utama / Aksen</label>
                    <div class="grid grid-cols-2 gap-2 mt-1">
                        <input type="text" name="brand_primary_color" value="{{ $tenant->brand_primary_color ?? '#0066FF' }}" placeholder="#0066FF" class="aero-input px-2.5 py-2">
                        <input type="text" name="brand_accent_color" value="{{ $tenant->brand_accent_color ?? '#FFA000' }}" placeholder="#FFA000" class="aero-input px-2.5 py-2">
                    </div>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Logo Perusahaan (PNG/JPG/WEBP, maks 2MB)</label>
                    <input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp" class="aero-input w-full px-3 py-1.5 mt-1">
                </div>
                <div class="sm:col-span-2 flex justify-end">
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Simpan Profil &amp; Branding</button>
                </div>
            </form>
        </div>

        @if (isset($allModules))
        <div class="aero-card p-6 space-y-4 text-xs">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Aktivasi Modul Perusahaan</h2>
                    <p class="text-[#475569] dark:text-slate-400 mt-0.5">Paket: <span class="font-semibold">{{ $tenant->subscriptionPlan?->name ?? 'Legacy Full Access' }}</span> @if(isset($quotaSummary)) • Kuota: {{ $quotaSummary['active_billable'] }}/{{ $quotaSummary['quota_limit'] }} karyawan aktif @endif</p>
                </div>
            </div>
            <form method="POST" action="{{ route('app.settings.modules') }}" class="space-y-3">
                @csrf @method('PATCH')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-64 overflow-y-auto pr-1">
                    @foreach ($allModules as $mKey => $mMeta)
                        @php $isEntitled = in_array($mKey, $entitledModules ?? [], true); @endphp
                        <label class="flex items-center justify-between gap-2 p-2.5 rounded-xl border border-slate-200/70 dark:border-slate-800 {{ $isEntitled ? 'bg-[#F8FAFC] dark:bg-[#111C3A]' : 'opacity-50 bg-slate-100 dark:bg-slate-900' }}">
                            <span class="flex items-center gap-2">
                                <input type="checkbox" name="modules[]" value="{{ $mKey }}" @checked(in_array($mKey, $effectiveModules ?? [], true)) @disabled(! $isEntitled || ($mMeta['core'] ?? false))>
                                <span class="font-medium text-[#0B132B] dark:text-slate-200">{{ $mMeta['label'] }}</span>
                            </span>
                            @if (! $isEntitled)
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">Upgrade</span>
                            @elseif ($mMeta['core'] ?? false)
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300">Core</span>
                            @endif
                        </label>
                    @endforeach
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Modul Aktif</button>
                </div>
            </form>
        </div>
        @endif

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
