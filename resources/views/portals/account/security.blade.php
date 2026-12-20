@extends('layouts.app')

@section('title', 'Keamanan Akun, 2FA & Sesi')
@section('page_title', 'Keamanan Akun')

@section('content')
<div class="space-y-6">
    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200">{{ session('success') }}</div>
    @endif
    @if (session('new_recovery_codes'))
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-100">
            <p class="font-bold">Simpan Kode Pemulihan 2FA Berikut (Hanya Ditampilkan Sekali):</p>
            <div class="mt-2 grid grid-cols-2 gap-2 font-mono sm:grid-cols-4">
                @foreach (session('new_recovery_codes') as $rc)
                    <span class="rounded bg-white px-2 py-1 text-center dark:bg-slate-900">{{ $rc }}</span>
                @endforeach
            </div>
        </div>
    @endif
    @if (session('new_integration_api_key'))
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-100">
            <p class="font-bold">API Key Baru (Hanya Ditampilkan Sekali):</p>
            <code class="mt-1 block break-all font-mono">{{ session('new_integration_api_key') }}</code>
        </div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-900/20 dark:text-rose-200">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <h1 class="text-xl font-bold text-slate-900 dark:text-white">Keamanan Akun, 2FA &amp; Manajemen Sesi</h1>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Two-Factor Authentication --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Autentikasi Dua Faktor (TOTP)</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Status: <strong class="{{ $user->two_factor_confirmed_at ? 'text-emerald-600' : 'text-slate-600 dark:text-slate-300' }}">{{ $user->two_factor_confirmed_at ? 'Aktif' : 'Opsional / Belum Aktif' }}</strong></p>

            @if (! $user->two_factor_confirmed_at && ! $pendingSecret)
                <form method="POST" action="{{ route('account.security.2fa.begin') }}" class="mt-4 space-y-3">
                    @csrf
                    <input type="password" name="current_password" required placeholder="Konfirmasi kata sandi saat ini" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white" />
                    <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">Mulai Aktivasi 2FA</button>
                </form>
            @elseif ($pendingSecret)
                <div class="mt-4 rounded-xl bg-slate-50 p-3 text-xs dark:bg-slate-800">
                    <p class="font-semibold">Setup Key Manual (Authenticator App):</p>
                    <code class="mt-1 block break-all font-mono text-blue-600 dark:text-blue-400">{{ $pendingSecret }}</code>
                </div>
                <form method="POST" action="{{ route('account.security.2fa.confirm') }}" class="mt-3 space-y-3">
                    @csrf
                    <input type="text" name="code" required maxlength="6" placeholder="Masukkan 6 digit kode TOTP" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-mono dark:border-slate-700 dark:bg-slate-800 dark:text-white" />
                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">Konfirmasi &amp; Aktifkan 2FA</button>
                </form>
            @else
                <div class="mt-4 space-y-3">
                    <form method="POST" action="{{ route('account.security.2fa.recovery') }}" class="flex gap-2">
                        @csrf
                        <input type="password" name="current_password" required placeholder="Kata sandi" class="flex-1 rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800 dark:text-white" />
                        <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold dark:border-slate-700">Buat Ulang Kode Pemulihan</button>
                    </form>
                    <form method="POST" action="{{ route('account.security.2fa.disable') }}" class="flex gap-2">
                        @csrf
                        @method('DELETE')
                        <input type="password" name="current_password" required placeholder="Kata sandi untuk menonaktifkan 2FA" class="flex-1 rounded-lg border border-rose-200 px-3 py-2 text-xs dark:border-rose-800 dark:bg-slate-800 dark:text-white" />
                        <button type="submit" class="rounded-lg bg-rose-600 px-3 py-2 text-xs font-semibold text-white hover:bg-rose-700">Nonaktifkan 2FA</button>
                    </form>
                </div>
            @endif
        </section>

        {{-- Active Sessions --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Sesi &amp; Perangkat Aktif</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Token sesi mentah tidak pernah ditampilkan. Informasi perangkat &amp; IP bersifat perkiraan.</p>
            <div class="mt-3 space-y-2 text-xs">
                @forelse ($sessions as $s)
                    <div class="flex items-center justify-between rounded-lg border border-slate-100 p-3 dark:border-slate-800">
                        <div>
                            <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $s->device_summary ?? 'Web Client' }} @if ($s->session_id_hash === $currentHash) <span class="ml-1 rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] text-emerald-700">Sesi Ini</span> @endif</div>
                            <div class="text-slate-400">IP: {{ $s->ip_address ?? '-' }} &middot; Aktif: {{ $s->last_active_at?->diffForHumans() }}</div>
                        </div>
                        @if ($s->session_id_hash !== $currentHash)
                            <form method="POST" action="{{ route('account.security.sessions.revoke', $s) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded border border-rose-300 px-2.5 py-1 text-rose-600 hover:bg-rose-50">Cabut</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-slate-400">Hanya sesi aktif saat ini yang tercatat.</p>
                @endforelse
            </div>
            <form method="POST" action="{{ route('account.security.sessions.revoke-others') }}" class="mt-4 flex gap-2">
                @csrf
                <input type="password" name="current_password" required placeholder="Konfirmasi kata sandi" class="flex-1 rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800 dark:text-white" />
                <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white dark:bg-slate-700">Keluar Semua Sesi Lain</button>
            </form>
        </section>
    </div>

    @if ($integrations->isNotEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Siklus Hidup Kredensial API Integrasi</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Legacy plaintext terdeteksi: <strong>{{ $legacyPlaintextCount }}</strong> &middot; Fallback plaintext aktif: <strong>{{ $allowLegacyFallback ? 'Ya (Dev/Transisi)' : 'Tidak (Fail-Closed)' }}</strong>.</p>
            <div class="mt-3 space-y-2 text-xs">
                @foreach ($integrations as $cfg)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 p-3 dark:border-slate-800">
                        <div>
                            <div class="font-semibold">{{ $cfg->label }} ({{ $cfg->provider }})</div>
                            <div class="text-slate-400">ID: {{ $cfg->key_identifier ?? (str_starts_with((string)$cfg->api_key, 'hmac:') ? 'HMAC-SHA256' : 'LEGACY-PLAINTEXT') }} &middot; Status: {{ $cfg->is_enabled ? 'Aktif' : 'Nonaktif/Dicabut' }}</div>
                        </div>
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('account.security.api.rotate', $cfg) }}">@csrf<button type="submit" class="rounded bg-blue-600 px-2.5 py-1 font-semibold text-white">Rotasi Key</button></form>
                            <form method="POST" action="{{ route('account.security.api.revoke', $cfg) }}">@csrf<button type="submit" class="rounded border border-rose-300 px-2.5 py-1 text-rose-600">Cabut</button></form>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
