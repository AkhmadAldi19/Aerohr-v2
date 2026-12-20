@extends('layouts.app')

@section('title', 'Verifikasi Dua Faktor (2FA)')
@section('page_title', 'Verifikasi 2FA')

@section('content')
<div class="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <h1 class="text-lg font-bold text-slate-900 dark:text-white">Verifikasi Dua Faktor (2FA)</h1>
    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Masukkan kode 6 digit dari aplikasi Authenticator Anda atau gunakan kode pemulihan sekali pakai.</p>

    @if ($errors->any())
        <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('two-factor.verify') }}" class="mt-4 space-y-3">
        @csrf
        <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Kode TOTP (6 Digit)</label>
            <input type="text" name="code" maxlength="6" autocomplete="one-time-code" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-mono dark:border-slate-700 dark:bg-slate-800 dark:text-white" placeholder="123456" />
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Atau Kode Pemulihan</label>
            <input type="text" name="recovery_code" maxlength="20" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-mono dark:border-slate-700 dark:bg-slate-800 dark:text-white" placeholder="ABCD-1234" />
        </div>
        <button type="submit" class="w-full rounded-lg bg-blue-600 py-2 text-xs font-semibold text-white hover:bg-blue-700">Verifikasi &amp; Lanjutkan</button>
    </form>
</div>
@endsection
