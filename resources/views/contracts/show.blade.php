@extends('layouts.app')

@section('title', 'Detail Kontrak ' . $contract->contract_number . ' — AEROHR')

@section('content')
@php $days = $contract->daysRemaining(null, $timezone); @endphp
<div class="space-y-5">
    <div class="aero-card p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <a href="{{ $isSelfOnly ? route('profile.show') : route('app.contracts.index') }}" class="text-xs font-semibold text-[#0066FF] hover:underline">&larr; Kembali</a>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-0.5">{{ $contract->contract_number }}</h1>
            <p class="text-xs text-[#475569] dark:text-slate-400">
                {{ $contract->employee?->name }} ({{ $contract->employee?->employee_code }}) &bull; {{ $contract->agreementTypeLabel() }} &bull;
                <span class="font-bold text-[#0066FF]">{{ $contract->statusLabel() }}</span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <a href="{{ route('app.contracts.pdf', ['contract' => $contract->id, 'type' => 'summary', 'preview' => 1]) }}" target="_blank" class="px-3.5 py-2 rounded-xl border border-[#0066FF] text-[#0066FF] font-semibold">Pratinjau PDF</a>
            <a href="{{ route('app.contracts.pdf', ['contract' => $contract->id, 'type' => 'summary']) }}" class="px-3.5 py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white font-semibold">Unduh Ringkasan PDF</a>
            @if ($contract->document_path)
                <a href="{{ route('app.contracts.document', $contract) }}" class="px-3.5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold">Unduh Lampiran</a>
                @if (! $isSelfOnly && $canManage && in_array($contract->status, ['draft', 'under_review'], true))
                    <form method="POST" action="{{ route('app.contracts.document.delete', $contract) }}" onsubmit="return confirm('Hapus lampiran dokumen kontrak ini?');">
                        @csrf @method('DELETE')
                        <input type="hidden" name="expected_version" value="{{ $contract->version }}">
                        <button type="submit" class="px-3 py-2 rounded-xl border border-rose-400 text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">Hapus Lampiran</button>
                    </form>
                @endif
            @endif
        </div>
    </div>

    @if (! $isSelfOnly)
        @include('contracts._nav')
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-7 space-y-5">
            <div class="aero-card p-5 space-y-3 text-xs">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Informasi Perjanjian Kerja</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div><span class="text-slate-500">Tanggal Mulai:</span><p class="font-semibold">{{ $contract->start_date?->format('d M Y') }}</p></div>
                    <div><span class="text-slate-500">Tanggal Berakhir:</span><p class="font-semibold">{{ $contract->end_date ? $contract->end_date->format('d M Y') : 'Tidak Terbatas (Open-ended)' }}</p></div>
                    <div><span class="text-slate-500">Sisa Masa Berlaku:</span><p class="font-semibold">{{ $days === null ? 'Tidak Terbatas' : ($days < 0 ? 'Lewat ' . abs($days) . ' hari (memerlukan keputusan HR)' : $days . ' hari') }}</p></div>
                    <div><span class="text-slate-500">Divisi / Lokasi:</span><p class="font-semibold">{{ $contract->department?->name ?? '-' }} / {{ $contract->officeLocation?->name ?? '-' }}</p></div>
                    <div><span class="text-slate-500">Status Akun Karyawan:</span><p class="font-semibold">{{ $contract->employee?->is_active ? 'Aktif' : 'Nonaktif' }} (terpisah dari status kontrak)</p></div>
                    <div><span class="text-slate-500">Kontrak Sebelumnya:</span><p class="font-semibold">{{ $contract->previousContract?->contract_number ?? '-' }}</p></div>
                </div>

                @if ($contract->employee_visible_notes)
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60">
                        <p class="font-semibold text-[#0B132B] dark:text-white">Catatan untuk Karyawan</p>
                        <p class="mt-1 text-[#475569] dark:text-slate-300">{{ $contract->employee_visible_notes }}</p>
                    </div>
                @endif

                @if (! $isSelfOnly && $contract->internal_notes)
                    <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800">
                        <p class="font-semibold text-amber-900 dark:text-amber-300">Catatan Internal HR (Rahasia)</p>
                        <p class="mt-1 text-amber-800 dark:text-amber-200">{{ $contract->internal_notes }}</p>
                    </div>
                @endif
            </div>

            {{-- Authorized Workflow Transitions --}}
            @if (! $isSelfOnly && ($canManage || $canApprove))
                <div class="aero-card p-5 space-y-3 text-xs">
                    <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Alur Status Kontrak Terotorisasi</h2>
                    <div class="flex flex-wrap gap-2">
                        @if ($contract->status === 'draft' && $canManage)
                            <form method="POST" action="{{ route('app.contracts.transition', $contract) }}">
                                @csrf
                                <input type="hidden" name="expected_version" value="{{ $contract->version }}">
                                <input type="hidden" name="target_status" value="under_review">
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-500 text-white font-semibold cursor-pointer">Ajukan Review</button>
                            </form>
                        @endif
                        @if (in_array($contract->status, ['draft', 'under_review'], true) && $canApprove)
                            <form method="POST" action="{{ route('app.contracts.transition', $contract) }}">
                                @csrf
                                <input type="hidden" name="expected_version" value="{{ $contract->version }}">
                                <input type="hidden" name="target_status" value="approved">
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer">Setujui Kontrak</button>
                            </form>
                        @endif
                        @if ($contract->status === 'approved' && $canApprove)
                            <form method="POST" action="{{ route('app.contracts.transition', $contract) }}" onsubmit="return confirm('Aktifkan kontrak ini sekarang? Kontrak sebelumnya yang tertaut akan ditandai Digantikan secara non-destruktif.');">
                                @csrf
                                <input type="hidden" name="expected_version" value="{{ $contract->version }}">
                                <input type="hidden" name="target_status" value="active">
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-emerald-600 text-white font-semibold cursor-pointer">Aktifkan Kontrak</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Contract History Timeline --}}
            <div class="aero-card p-5 text-xs">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white mb-3">Jejak Riwayat Perubahan Status</h2>
                <div class="space-y-2.5">
                    @forelse ($contract->histories as $h)
                        @if ($isSelfOnly)
                            <div class="p-3 rounded-xl border border-slate-100 dark:border-slate-800 flex items-start justify-between gap-2">
                                <div>
                                    <p class="font-semibold text-[#0B132B] dark:text-white">
                                        Status: {{ \App\Models\EmployeeContract::STATUS_LABELS[$h->to_status] ?? $h->to_status }}
                                    </p>
                                    <p class="text-[11px] text-slate-500">Pembaruan status resmi perjanjian kerja</p>
                                </div>
                                <span class="text-[11px] text-slate-400 shrink-0">{{ $h->created_at?->format('d M Y H:i') }}</span>
                            </div>
                        @else
                            <div class="p-3 rounded-xl border border-slate-100 dark:border-slate-800 flex items-start justify-between gap-2">
                                <div>
                                    <p class="font-semibold text-[#0B132B] dark:text-white">{{ $h->from_status ? "{$h->from_status} -> {$h->to_status}" : $h->to_status }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $h->reason }} &bull; oleh {{ $h->actor?->name ?? 'Sistem' }}</p>
                                </div>
                                <span class="text-[11px] text-slate-400 shrink-0">{{ $h->created_at?->format('d M Y H:i') }}</span>
                            </div>
                        @endif
                    @empty
                        <p class="text-slate-400">Belum ada riwayat status.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="lg:col-span-5 space-y-5">
            <div class="aero-card p-5 text-xs">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white mb-3">Seluruh Riwayat Kontrak Karyawan ({{ $employeeContractsHistory->count() }})</h2>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($employeeContractsHistory as $hc)
                        @if ($isSelfOnly && ! in_array($hc->status, \App\Services\ContractLifecycleService::EMPLOYEE_VISIBLE_STATUSES, true))
                            @continue
                        @endif
                        <div class="py-2.5 flex items-center justify-between gap-2">
                            <div>
                                <a href="{{ route('app.contracts.show', $hc) }}" class="font-bold text-[#0B132B] dark:text-white hover:text-[#0066FF]">{{ $hc->contract_number }}</a>
                                <p class="text-[11px] text-slate-500">{{ $hc->start_date?->format('d M Y') }} &ndash; {{ $hc->end_date ? $hc->end_date->format('d M Y') : 'Tetap' }}</p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-slate-800">{{ $hc->statusLabel() }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="aero-card p-5 text-xs">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white mb-3">Evaluasi Terkait</h2>
                @forelse ($contract->evaluations as $ev)
                    @if ($isSelfOnly && (! $ev->is_visible_to_employee || $ev->status !== 'finalized'))
                        @continue
                    @endif
                    <div class="p-3 rounded-xl border border-slate-100 dark:border-slate-800 mb-2">
                        <div class="flex justify-between">
                            <span class="font-bold">{{ $ev->period_label }}</span>
                            <span class="font-bold text-[#0066FF]">Skor: {{ $ev->weighted_score ?? '-' }}</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Status: {{ ucfirst($ev->status) }}@if (! $isSelfOnly) &bull; Penilai: {{ $ev->evaluator?->name }}@endif</p>
                        @if ($ev->employee_visible_summary)
                            <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $ev->employee_visible_summary }}</p>
                        @endif
                        @if (! $isSelfOnly && $ev->confidential_comments)
                            <p class="mt-1 text-[11px] text-amber-700 dark:text-amber-300">Rahasia HR: {{ $ev->confidential_comments }}</p>
                        @endif
                    </div>
                @empty
                    <p class="text-slate-400">Belum ada evaluasi yang tertaut ke kontrak ini.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
