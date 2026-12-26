@extends('layouts.app')

@section('title', 'Pengaturan Pengingat Pintar Kontrak — AEROHR')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">Pengaturan Smart Alert &amp; Pengingat Kontrak</h1>
            <p class="text-xs text-[#475569] dark:text-slate-400">Konfigurasikan jadwal pengingat operasional perusahaan (H-90 s/d H-0), zona waktu, peran penerima, dan jalankan pengecekan manual secara idempoten.</p>
        </div>
        <form method="POST" action="{{ route('app.contracts.reminders.run') }}">
            @csrf
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold cursor-pointer">
                Jalankan Pengecekan Pengingat Sekarang
            </button>
        </form>
    </div>

    @include('contracts._nav')

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-6 aero-card p-6 text-xs">
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white mb-4">Konfigurasi Pengingat Perusahaan</h2>
            <form method="POST" action="{{ route('app.contracts.reminders.update') }}" class="space-y-3.5">
                @csrf @method('PUT')
                <label class="flex items-center gap-2 font-semibold">
                    <input type="checkbox" name="is_enabled" value="1" @checked($setting->is_enabled)>
                    Aktifkan Smart Alert Engine untuk perusahaan ini
                </label>
                <div>
                    <label class="font-semibold">Offset Pengingat Kontrak (hari sebelum berakhir, pisahkan koma)</label>
                    <input type="text" name="contract_offsets" value="{{ implode(',', $setting->resolvedContractOffsets()) }}" required class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold">Offset Pengingat Evaluasi Training (hari)</label>
                    <input type="text" name="training_offsets" value="{{ implode(',', $setting->resolvedTrainingOffsets()) }}" required class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold">Offset Pengingat Evaluasi Probation (hari)</label>
                    <input type="text" name="probation_offsets" value="{{ implode(',', $setting->resolvedProbationOffsets()) }}" required class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-semibold">Batas Catch-Up Missed Run (Hari, 0–30)</label>
                        <input type="number" name="catch_up_window_days" min="0" max="30" value="{{ $setting->catch_up_window_days }}" required class="aero-input w-full px-3 py-2 mt-1">
                    </div>
                    <div>
                        <label class="font-semibold">Zona Waktu Perusahaan</label>
                        <input type="text" name="timezone" value="{{ $setting->timezone ?: 'Asia/Jakarta' }}" required class="aero-input w-full px-3 py-2 mt-1">
                    </div>
                </div>
                <div>
                    <p class="font-semibold mb-1.5">Peran Penerima Notifikasi</p>
                    @php $roles = is_array($setting->recipient_roles) ? $setting->recipient_roles : ['hr_manager', 'hr_staff', 'manager']; @endphp
                    <div class="flex flex-wrap gap-3">
                        @foreach (['owner' => 'Owner', 'hr_manager' => 'HR Manager', 'hr_staff' => 'HR Staff', 'manager' => 'Atasan Langsung', 'reviewer' => 'Reviewer Kontrak'] as $rk => $rl)
                            <label class="inline-flex items-center gap-1.5">
                                <input type="checkbox" name="recipient_roles[]" value="{{ $rk }}" @checked(in_array($rk, $roles, true))> {{ $rl }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="flex flex-wrap gap-4 pt-1">
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="notify_employee" value="1" @checked($setting->notify_employee)> Kirim notifikasi ke karyawan terkait</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="email_enabled" value="1" @checked($setting->email_enabled)> Aktifkan kanal email (opsional; gagal SMTP tidak memblokir in-app)</label>
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Pengaturan</button>
            </form>
        </div>

        <div class="lg:col-span-6 aero-card p-6 text-xs">
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white mb-3">Log Pengiriman Pengingat Terbaru (Idempoten)</h2>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($recentDeliveries as $del)
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <div>
                            <p class="font-bold">{{ $del->event_type }} (H-{{ $del->offset_days }}) &bull; {{ $del->recipient?->name }}</p>
                            <p class="text-[11px] text-slate-500">Target: {{ $del->effective_date?->format('d M Y') }} &bull; Pemicu: {{ $del->triggered_by }} &bull; Kanal: {{ $del->channel }}</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700">{{ $del->status }}</span>
                    </div>
                @empty
                    <p class="py-6 text-center text-slate-400">Belum ada pengingat yang dikirim.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
