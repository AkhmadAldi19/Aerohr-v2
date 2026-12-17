@extends('layouts.guest')

@section('title', 'Daftar Perusahaan — AEROHR v2')

@section('content')
<div class="min-h-screen flex items-center justify-center p-4 sm:p-6">
    <div class="w-full max-w-xl aero-card p-7 sm:p-9 shadow-xl space-y-6">
        <div class="flex items-center justify-between">
            <a href="{{ route('home') }}" class="flex items-center gap-2">
                <img src="{{ asset('images/logos/Untitled-1-03.png') }}" alt="AEROHR" class="h-7 w-7 object-contain scale-125">
                <span class="text-base tracking-[0.12em] text-[#0066FF] dark:text-white"><span class="font-medium">AERO</span><span class="font-extrabold">HR</span></span>
            </a>
            <a href="{{ route('login') }}" class="text-xs font-semibold text-[#0066FF] hover:underline">Sudah punya akun? Masuk</a>
        </div>

        <div>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">Daftarkan Perusahaan Anda</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-1">Otomatis menyiapkan 5 Role RBAC bawaan dan ruang kerja sesuai jenis bisnis Anda.</p>
        </div>

        @if ($errors->any())
            <div class="px-4 py-3 rounded-xl bg-rose-500/10 border border-rose-500/25 text-rose-600 dark:text-rose-300 text-xs font-semibold">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('register.attempt') }}" class="space-y-4 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1.5">Nama Perusahaan *</label>
                    <input type="text" name="company_name" value="{{ old('company_name') }}" required placeholder="PT Maju Bersama"
                        class="aero-input w-full px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1.5">Jenis Operasional *</label>
                    <select name="industry_type" class="aero-input w-full px-3.5 py-2.5 text-sm font-medium">
                        <option value="office">Perkantoran / Startup / Agensi</option>
                        <option value="factory">Pabrik / Manufaktur / Gudang</option>
                        <option value="retail">Retail / F&amp;B / Multi-Cabang</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1.5">Nama Lengkap Owner / PIC *</label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="Nama Anda"
                    class="aero-input w-full px-3.5 py-2.5 text-sm">
            </div>

            <div>
                <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1.5">Email Perusahaan *</label>
                <input type="email" name="email" value="{{ old('email') }}" required placeholder="owner@perusahaan.id"
                    class="aero-input w-full px-3.5 py-2.5 text-sm">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1.5">Kata Sandi *</label>
                    <input type="password" name="password" required minlength="8" class="aero-input w-full px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1.5">Konfirmasi Kata Sandi *</label>
                    <input type="password" name="password_confirmation" required minlength="8" class="aero-input w-full px-3.5 py-2.5 text-sm">
                </div>
            </div>

            <button type="submit" class="w-full py-3.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-sm font-semibold shadow-lg shadow-[#0066FF]/25 transition cursor-pointer">
                Buat Workspace AEROHR v2 &rarr;
            </button>
        </form>
    </div>
</div>
@endsection
