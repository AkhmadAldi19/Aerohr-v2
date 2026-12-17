@extends('layouts.app')

@section('title', 'Profil & Keamanan Akun — AEROHR v2')

@section('content')
<div class="space-y-5">
    <div>
        <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Akun Pribadi</span>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Profil &amp; Keamanan Akun</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kelola identitas pribadi, informasi rekening bank penggajian, kata sandi, dan aset perusahaan yang Anda pegang.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Left: Profile & Bank Form --}}
        <div class="lg:col-span-7 space-y-5">
            <div class="aero-card p-6">
                <div class="flex items-center gap-4 pb-5 border-b border-slate-100 dark:border-slate-800">
                    <span class="w-14 h-14 rounded-2xl bg-[#0066FF] text-white text-lg font-extrabold flex items-center justify-center shrink-0">
                        {{ $user->initials() }}
                    </span>
                    <div>
                        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">{{ $user->name }}</h2>
                        <p class="text-xs text-[#475569] dark:text-slate-400">{{ $user->email }} &bull; <strong class="text-[#0066FF]">{{ $user->roleLabel() }}</strong></p>
                        @if ($user->department)
                            <p class="text-[11px] text-[#475569] dark:text-slate-400 mt-0.5">
                                Divisi: {{ $user->department->name }}
                                @if ($user->workShift) &bull; Shift: {{ $user->workShift->name }} @endif
                            </p>
                        @endif
                    </div>
                </div>

                <form method="POST" action="{{ route('profile.update') }}" class="mt-5 space-y-4 text-xs">
                    @csrf @method('PATCH')
                    <div>
                        <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1.5">Nama Lengkap</label>
                        <input type="text" name="name" required value="{{ old('name', $user->name) }}" class="aero-input w-full px-3.5 py-2.5 text-xs">
                    </div>

                    @if ($user->account_type === 'company')
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1.5">Nama Bank (Transfer Gaji)</label>
                                <input type="text" name="bank_name" value="{{ old('bank_name', $user->bank_name) }}" placeholder="BCA / Mandiri / BRI / BNI" class="aero-input w-full px-3.5 py-2.5 text-xs">
                            </div>
                            <div>
                                <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1.5">Nomor Rekening</label>
                                <input type="text" name="bank_account" value="{{ old('bank_account', $user->bank_account) }}" placeholder="Nomor rekening aktif" class="aero-input w-full px-3.5 py-2.5 text-xs">
                            </div>
                        </div>
                    @endif

                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">
                        Simpan Perubahan Profil
                    </button>
                </form>
            </div>

            {{-- Assigned Company Assets --}}
            @if ($user->account_type === 'company')
                <div class="aero-card p-6">
                    <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Aset Perusahaan yang Anda Pegang ({{ $assignedAssets->count() }})</h2>
                    <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">Daftar inventaris kerja yang tercatat atas nama Anda.</p>

                    <div class="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($assignedAssets as $asset)
                            <div class="py-3 flex items-center justify-between gap-3 text-xs">
                                <div>
                                    <p class="font-bold text-[#0B132B] dark:text-white">{{ $asset->name }} <span class="text-[11px] font-semibold text-[#0066FF]">({{ $asset->asset_code }})</span></p>
                                    <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $asset->category }} @if($asset->serial_number) &bull; SN: {{ $asset->serial_number }} @endif</p>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">{{ $asset->condition }}</span>
                            </div>
                        @empty
                            <p class="py-4 text-xs text-slate-400">Tidak ada aset perusahaan yang sedang dipinjamkan kepada Anda.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>

        {{-- Right: Change Password --}}
        <div class="lg:col-span-5">
            <div class="aero-card p-6">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Ganti Kata Sandi</h2>
                <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">Gunakan minimal 6 karakter untuk menjaga keamanan akun AEROHR Anda.</p>

                <form method="POST" action="{{ route('profile.password') }}" class="mt-5 space-y-4 text-xs">
                    @csrf @method('PATCH')
                    <div>
                        <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1.5">Kata Sandi Saat Ini</label>
                        <input type="password" name="current_password" required class="aero-input w-full px-3.5 py-2.5 text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1.5">Kata Sandi Baru</label>
                        <input type="password" name="password" required minlength="6" class="aero-input w-full px-3.5 py-2.5 text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1.5">Konfirmasi Kata Sandi Baru</label>
                        <input type="password" name="password_confirmation" required minlength="6" class="aero-input w-full px-3.5 py-2.5 text-xs">
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] hover:opacity-90 text-white font-semibold cursor-pointer">
                        Perbarui Kata Sandi
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
