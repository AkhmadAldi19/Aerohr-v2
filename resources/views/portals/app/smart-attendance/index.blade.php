@extends('layouts.app')

@section('title', 'Smart Attendance & Perangkat Kiosk — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Smart Attendance &amp; Digital ID</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Kebijakan 7 Metode Absensi &amp; Perangkat Kiosk</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400">Kelola metode absensi, perangkat scanner/kiosk, dan pantau antrean verifikasi Two-Step.</p>
        </div>
        <a href="{{ route('kiosk.scanner') }}" target="_blank" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white text-xs font-semibold">
            Buka Mode Kiosk
        </a>
    </div>

    @if (session('enrolled_device_secret'))
        <div class="rounded-xl border border-amber-400 bg-amber-50 dark:bg-amber-950/40 p-4 text-xs">
            <p class="font-bold text-amber-900 dark:text-amber-200">Kredensial Perangkat Satu Kali Tampil ({{ session('enrolled_device_code') }})</p>
            <code class="block mt-1 p-2 rounded bg-white dark:bg-slate-900 select-all">{{ session('enrolled_device_secret') }}</code>
        </div>
    @endif

    @if (! $hasTables)
        <x-ui.alert tone="warning">Tabel Smart Attendance Phase 7H belum dimigrasi pada database aktif.</x-ui.alert>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            {{-- Policy Configuration --}}
            <div class="aero-card p-5 space-y-4">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Kebijakan Metode Absensi Perusahaan</h2>
                <form method="POST" action="{{ route('app.smart-attendance.policy.save') }}" class="space-y-3 text-xs">
                    @csrf
                    @php($enabled = $companyPolicy?->enabled_methods ?? ['personal_selfie', 'personal_selfie_gps', 'manual_authorized'])
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach ($allMethods as $m)
                            <label class="flex items-center gap-2 p-2 rounded-lg border border-slate-200 dark:border-slate-700">
                                <input type="checkbox" name="enabled_methods[]" value="{{ $m }}" @checked(in_array($m, $enabled, true))>
                                <span class="font-medium">{{ $m }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold mb-1">Metode Wajib (Opsional)</label>
                            <select name="required_method" class="aero-input w-full px-3 py-2 text-xs">
                                <option value="">Tidak dikunci</option>
                                @foreach ($allMethods as $m)
                                    <option value="{{ $m }}" @selected($companyPolicy?->required_method === $m)>{{ $m }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Timeout Two-Step (Menit)</label>
                            <select name="verification_timeout_min" class="aero-input w-full px-3 py-2 text-xs">
                                @foreach ([1, 3, 5, 10, 15] as $min)
                                    <option value="{{ $min }}" @selected(($companyPolicy?->verification_timeout_min ?? 5) == $min)>{{ $min }} menit</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Radius Geofence (m)</label>
                            <input type="number" name="geofence_radius_m" value="{{ $companyPolicy?->geofence_radius_m ?? 150 }}" min="20" max="5000" class="aero-input w-full px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Maks Akurasi GPS (m)</label>
                            <input type="number" name="max_gps_accuracy_m" value="{{ $companyPolicy?->max_gps_accuracy_m ?? 100 }}" min="10" max="1000" class="aero-input w-full px-3 py-2 text-xs">
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Preset Template ID Card</label>
                            <select name="card_preset" class="aero-input w-full px-3 py-2 text-xs">
                                @foreach ($cardPresets as $pKey => $pMeta)
                                    <option value="{{ $pKey }}" @selected(($cardBranding['preset'] ?? 'corporate_professional') === $pKey)>{{ $pMeta['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Kebijakan Waktu Absensi Efektif</label>
                            <select name="effective_timestamp_policy" class="aero-input w-full px-3 py-2 text-xs">
                                <option value="scan_time" @selected(($companyPolicy?->effective_timestamp_policy ?? 'scan_time') === 'scan_time')>Waktu Scan QR (Rekomendasi Two-Step)</option>
                                <option value="completion_time" @selected(($companyPolicy?->effective_timestamp_policy ?? 'scan_time') === 'completion_time')>Waktu Selesai Selfie/GPS</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Layout Kartu CR80</label>
                            <select name="card_layout" class="aero-input w-full px-3 py-2 text-xs">
                                <option value="landscape" @selected(($cardBranding['layout'] ?? 'landscape') === 'landscape')>Landscape (85.60 × 53.98 mm)</option>
                                <option value="portrait" @selected(($cardBranding['layout'] ?? 'landscape') === 'portrait')>Portrait (53.98 × 85.60 mm)</option>
                            </select>
                        </div>
                    </div>
                    <input type="hidden" name="grace_period_min" value="{{ $companyPolicy?->grace_period_min ?? 15 }}">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Simpan Kebijakan</button>
                </form>
            </div>

            {{-- Device Enrollment --}}
            <div class="aero-card p-5 space-y-4">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Perangkat Scanner / Kiosk ({{ $devices->count() }})</h2>
                <form method="POST" action="{{ route('app.smart-attendance.devices.enroll') }}" class="flex flex-wrap gap-2 text-xs">
                    @csrf
                    <input type="text" name="name" required placeholder="Nama Perangkat (cth: Tablet Lobby)" class="aero-input px-3 py-2 flex-1">
                    <select name="office_location_id" class="aero-input px-3 py-2">
                        <option value="">Lokasi Default</option>
                        @foreach ($locations as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">+ Daftarkan</button>
                </form>
                <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                    @forelse ($devices as $dev)
                        <div class="py-2.5 flex items-center justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $dev->name }} <span class="text-[#0066FF]">({{ $dev->device_code }})</span></p>
                                <p class="text-[11px] text-[#475569] dark:text-slate-400">Status: {{ $dev->isUsable() ? 'Aktif' : 'Dicabut' }} &bull; Terakhir aktif: {{ $dev->last_seen_at?->diffForHumans() ?? 'Belum pernah' }}</p>
                            </div>
                            <div class="flex gap-1.5">
                                <form method="POST" action="{{ route('app.smart-attendance.devices.rotate', $dev) }}">@csrf<button class="px-2.5 py-1 rounded-lg bg-slate-200 dark:bg-slate-700 font-semibold cursor-pointer">Rotasi</button></form>
                                @if ($dev->isUsable())
                                    <form method="POST" action="{{ route('app.smart-attendance.devices.revoke', $dev) }}">@csrf<button class="px-2.5 py-1 rounded-lg bg-rose-600 text-white font-semibold cursor-pointer">Cabut</button></form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="py-4 text-[#475569] dark:text-slate-400">Belum ada perangkat scanner terdaftar.</p>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Monitoring Table --}}
        <div class="aero-card overflow-hidden">
            <div class="p-5 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Monitoring Verifikasi Two-Step Terbaru</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 text-[#475569] dark:text-slate-300">
                        <tr>
                            <th class="px-4 py-3">Karyawan</th>
                            <th class="px-4 py-3">Aksi</th>
                            <th class="px-4 py-3">Perangkat</th>
                            <th class="px-4 py-3">Scan</th>
                            <th class="px-4 py-3">Selesai</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($recentPending as $pv)
                            <tr>
                                <td class="px-4 py-3 font-semibold">{{ $pv->employee?->name ?? '-' }}</td>
                                <td class="px-4 py-3 uppercase">{{ $pv->action }}</td>
                                <td class="px-4 py-3">{{ $pv->device?->name ?? '-' }}</td>
                                <td class="px-4 py-3">{{ $pv->scanned_at?->format('d/m H:i:s') }}</td>
                                <td class="px-4 py-3">{{ $pv->completed_at?->format('H:i:s') ?? '-' }}</td>
                                <td class="px-4 py-3 font-bold">{{ $pv->status }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-6 text-center text-[#475569] dark:text-slate-400">Belum ada transaksi verifikasi Two-Step.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($recentPending)
                <div class="p-4">{{ $recentPending->links() }}</div>
            @endif
        </div>
    @endif
</div>
@endsection
