@extends('layouts.app')

@section('title', 'Integrasi & Automasi — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Company Control • Integration &amp; Automation</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Integrasi Sistem &amp; Automasi Pengingat</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Hubungkan mesin absensi, transfer bank CSV, email/webhook, export kalender iCalendar (.ics), dan jalankan pengingat masa berlaku otomatis.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('app.integrations.ics') }}" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">
                📅 Export Kalender (.ics)
            </a>
            <form method="POST" action="{{ route('app.integrations.reminders') }}">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold cursor-pointer">
                    ⚡ Jalankan Pengingat Otomatis
                </button>
            </form>
        </div>
    </div>

    <div class="aero-card p-5">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">+ Konfigurasi Konektor Integrasi</h2>
        <form method="POST" action="{{ route('app.integrations.store') }}" class="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
            @csrf
            <select name="provider" class="aero-input px-3 py-2.5">
                <option value="fingerprint_machine">Mesin Absensi / Fingerprint API</option>
                <option value="bank_transfer">Transfer Bank (Payroll CSV)</option>
                <option value="email_smtp">Email / SMTP Gateway</option>
                <option value="calendar_ics">Sinkronisasi Kalender (.ics)</option>
                <option value="webhook_automation">Webhook Workflow Otomatis</option>
            </select>
            <input type="text" name="label" required placeholder="Label (mis. Mesin ZKTeco Pabrik Bekasi)" class="aero-input px-3 py-2.5">
            <input type="text" name="endpoint_url" placeholder="Endpoint URL (opsional)" class="aero-input px-3 py-2.5">
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Integrasi</button>
        </form>
    </div>

    <div class="aero-card overflow-hidden">
        <div class="p-4 border-b border-slate-100 dark:border-slate-800">
            <h2 class="text-sm font-bold">Daftar Konektor Aktif ({{ $configs->count() }})</h2>
            <p class="text-[11px] text-slate-400">Endpoint Push Mesin Absensi: <code>POST {{ url('/integrations/attendance-push') }}</code> dengan header <code>X-Aero-Integration-Key</code></p>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
            @forelse ($configs as $cfg)
                <div class="p-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-bold text-[#0B132B] dark:text-white">{{ $cfg->label }} <span class="text-[10px] font-mono text-[#0066FF]">({{ $cfg->provider }})</span></p>
                        <p class="text-[11px] text-slate-400">API Key: <code>{{ $cfg->api_key }}</code> @if($cfg->last_synced_at) &bull; Terakhir sinkron: {{ $cfg->last_synced_at->diffForHumans() }} @endif</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold {{ $cfg->is_enabled ? 'bg-emerald-500/10 text-emerald-600' : 'bg-slate-200 text-slate-500' }}">
                        {{ $cfg->is_enabled ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>
            @empty
                <div class="p-6 text-center text-slate-400">Belum ada konektor integrasi yang dikonfigurasi.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
