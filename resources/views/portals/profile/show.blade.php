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

                {{-- Phase 7M: Employee Self-Service Employment & Contract (Strict Privacy: zero internal HR notes or confidential comments) --}}
                @if (! empty($hasContractTables))
                    <div id="my-contracts" class="aero-card p-6 space-y-4 text-xs">
                        <div>
                            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Kepegawaian &amp; Kontrak Saya</h2>
                            <p class="text-[11px] text-[#475569] dark:text-slate-400 mt-0.5">Ringkasan perjanjian kerja, masa training/probation, dokumen yang diizinkan, serta ringkasan evaluasi resmi Anda.</p>
                        </div>

                        <div class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($myContracts as $mc)
                                <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div>
                                        <p class="font-bold text-[#0B132B] dark:text-white">{{ $mc->contract_number }} &bull; {{ $mc->agreementTypeLabel() }}</p>
                                        <p class="text-[11px] text-[#475569] dark:text-slate-400">
                                            Berlaku: {{ $mc->start_date?->format('d M Y') }} &ndash; {{ $mc->end_date ? $mc->end_date->format('d M Y') : 'Tidak Terbatas (Tetap)' }} &bull; Status: <strong>{{ $mc->statusLabel() }}</strong>
                                        </p>
                                        @if ($mc->employee_visible_notes)
                                            <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-1">{{ $mc->employee_visible_notes }}</p>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <a href="{{ route('app.contracts.show', $mc) }}" class="px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 font-semibold">Detail</a>
                                        <a href="{{ route('app.contracts.pdf', ['contract' => $mc->id, 'type' => 'summary']) }}" class="px-2.5 py-1.5 rounded-lg bg-[#0066FF] text-white font-semibold">PDF</a>
                                    </div>
                                </div>
                            @empty
                                <p class="py-3 text-slate-400">Belum ada dokumen kontrak aktif yang dipublikasikan untuk akun Anda.</p>
                            @endforelse
                        </div>

                        @if ($myLifecyclePeriods->isNotEmpty())
                            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-2">
                                <p class="font-bold text-[#0B132B] dark:text-white">Periode Training &amp; Masa Percobaan</p>
                                @foreach ($myLifecyclePeriods as $mlp)
                                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60">
                                        <p class="font-semibold">{{ $mlp->title }} ({{ ucfirst($mlp->period_type) }}) &ndash; {{ $mlp->statusLabel() }}</p>
                                        <p class="text-[11px] text-slate-500">{{ $mlp->start_date?->format('d M Y') }} &ndash; {{ $mlp->planned_end_date?->format('d M Y') }}</p>
                                        @if ($mlp->employee_visible_summary)
                                            <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $mlp->employee_visible_summary }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @if ($myAuthorizedEvaluations->isNotEmpty())
                            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-2">
                                <p class="font-bold text-[#0B132B] dark:text-white">Ringkasan Evaluasi Resmi</p>
                                @foreach ($myAuthorizedEvaluations as $mev)
                                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60">
                                        <div class="flex justify-between">
                                            <span class="font-semibold">{{ $mev->period_label }}</span>
                                            <span class="font-bold text-[#0066FF]">Skor: {{ $mev->weighted_score ?? '-' }}</span>
                                        </div>
                                        @if ($mev->employee_visible_summary)
                                            <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $mev->employee_visible_summary }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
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
