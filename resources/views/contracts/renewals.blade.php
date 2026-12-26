@extends('layouts.app')

@section('title', 'Alur Perpanjangan & Keputusan Kontrak — AEROHR')

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">Pengajuan &amp; Persetujuan Perpanjangan Kontrak</h1>
        <p class="text-xs text-[#475569] dark:text-slate-400">Setiap persetujuan menyertakan alasan teraudit, mencegah self-approval/duplikat, dan menjaga kontrak lama tetap utuh dalam arsip.</p>
    </div>

    @include('contracts._nav')

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        @if ($canManage)
            <div class="lg:col-span-4 aero-card p-5 text-xs">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white mb-3">Ajukan Keputusan Kontrak</h2>
                <form method="POST" action="{{ route('app.contracts.renewals.store') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="font-semibold">Kontrak Aktif / Berakhir *</label>
                        <select name="employee_contract_id" required class="aero-input w-full px-3 py-2 mt-1">
                            @foreach ($activeContracts as $c)
                                <option value="{{ $c->id }}">{{ $c->contract_number }} &ndash; {{ $c->employee?->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-semibold">Jenis Keputusan *</label>
                        <select name="decision_type" required class="aero-input w-full px-3 py-2 mt-1">
                            @foreach (\App\Models\ContractRenewalRequest::DECISION_TYPES as $k => $v)
                                <option value="{{ $k }}">{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-semibold">Tautkan Evaluasi Final (Opsional)</label>
                        <select name="evaluation_id" class="aero-input w-full px-3 py-2 mt-1">
                            <option value="">Tidak ditautkan</option>
                            @foreach ($evaluations as $ev)
                                <option value="{{ $ev->id }}">{{ $ev->period_label }} (Skor {{ $ev->weighted_score }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="font-semibold">Usulan Mulai</label>
                            <input type="date" name="proposed_start_date" class="aero-input w-full px-3 py-2 mt-1">
                        </div>
                        <div>
                            <label class="font-semibold">Usulan Berakhir</label>
                            <input type="date" name="proposed_end_date" class="aero-input w-full px-3 py-2 mt-1">
                        </div>
                    </div>
                    <div>
                        <label class="font-semibold">Rekomendasi HR</label>
                        <textarea name="hr_recommendation" rows="2" class="aero-input w-full px-3 py-2 mt-1" placeholder="Ringkasan rekomendasi berdasarkan evaluasi dan kebutuhan tim..."></textarea>
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Kirim Pengajuan</button>
                </form>
            </div>
        @endif

        <div class="{{ $canManage ? 'lg:col-span-8' : 'lg:col-span-12' }} aero-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="px-4 py-3">Karyawan &amp; Kontrak</th>
                            <th class="px-4 py-3">Usulan Keputusan</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Tindakan Approver</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($renewals as $r)
                            <tr>
                                <td class="px-4 py-3">
                                    <p class="font-bold text-[#0B132B] dark:text-white">{{ $r->employee?->name }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $r->contract?->contract_number }} &bull; Pengaju: {{ $r->requester?->name }}</p>
                                    @if ($r->resultingContract)
                                        <a href="{{ route('app.contracts.show', $r->resultingContract) }}" class="text-[11px] font-semibold text-emerald-600 hover:underline">Kontrak Baru: {{ $r->resultingContract->contract_number }} ({{ $r->resultingContract->status }})</a>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-semibold">{{ $r->decisionLabel() }}</p>
                                    @if ($r->evaluation)
                                        <p class="text-[11px] text-[#0066FF]">Evaluasi: {{ $r->evaluation->weighted_score }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $r->status === 'approved' ? 'bg-emerald-100 text-emerald-700' : ($r->status === 'rejected' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800') }}">
                                        {{ $r->statusLabel() }}
                                    </span>
                                    @if ($r->decision_reason)
                                        <p class="text-[11px] text-slate-500 mt-1">{{ \Illuminate\Support\Str::limit($r->decision_reason, 70) }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($canApprove && in_array($r->status, ['pending_review', 'evaluation_completed', 'recommended', 'deferred'], true))
                                        <form method="POST" action="{{ route('app.contracts.renewals.decide', $r) }}" class="space-y-1.5" onsubmit="return confirm('Konfirmasi keputusan perpanjangan kontrak ini?');">
                                            @csrf
                                            <input type="hidden" name="expected_version" value="{{ $r->version }}">
                                            <input type="text" name="decision_reason" required placeholder="Alasan keputusan wajib..." class="aero-input w-full px-2 py-1 text-[11px]">
                                            <div class="flex gap-1">
                                                <button type="submit" name="outcome" value="approved" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-[11px] font-semibold cursor-pointer">Setujui</button>
                                                <button type="submit" name="outcome" value="rejected" class="px-2.5 py-1 rounded-lg bg-rose-600 text-white text-[11px] font-semibold cursor-pointer">Tolak</button>
                                                <button type="submit" name="outcome" value="deferred" class="px-2.5 py-1 rounded-lg bg-slate-600 text-white text-[11px] font-semibold cursor-pointer">Tunda</button>
                                            </div>
                                        </form>
                                    @else
                                        <span class="text-[11px] text-slate-400">{{ $r->decider?->name ? 'Oleh ' . $r->decider->name : 'Selesai' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">Belum ada pengajuan perpanjangan kontrak.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
