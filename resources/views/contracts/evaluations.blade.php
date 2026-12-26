@extends('layouts.app')

@section('title', 'Evaluasi Kontrak, Training & Probation — AEROHR')

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">Mesin Evaluasi Karyawan (Bobot 100%)</h1>
        <p class="text-xs text-[#475569] dark:text-slate-400">Skor evaluasi membantu keputusan manusia yang terotorisasi dan tidak pernah memutus atau memperpanjang kontrak secara otomatis.</p>
    </div>

    @include('contracts._nav')

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        @if ($canEvaluate)
            <div class="lg:col-span-5 aero-card p-5 text-xs">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white mb-3">Formulir Evaluasi Berbobot</h2>
                <form method="POST" action="{{ route('app.contracts.evaluations.store') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="font-semibold">Karyawan *</label>
                        <select name="user_id" required class="aero-input w-full px-3 py-2 mt-1">
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}">{{ $e->name }} ({{ $e->employee_code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="font-semibold">Tipe Evaluasi *</label>
                            <select name="evaluation_type" required class="aero-input w-full px-3 py-2 mt-1">
                                <option value="contract_review">Review Kontrak</option>
                                <option value="training">Evaluasi Training</option>
                                <option value="probation">Evaluasi Probation</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">Label Periode *</label>
                            <input type="text" name="period_label" required value="Evaluasi {{ now()->format('M Y') }}" class="aero-input w-full px-3 py-2 mt-1">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="font-semibold">Kontrak Terkait</label>
                            <select name="employee_contract_id" class="aero-input w-full px-3 py-2 mt-1">
                                <option value="">Opsional</option>
                                @foreach ($contracts as $c)
                                    <option value="{{ $c->id }}">{{ $c->contract_number }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="font-semibold">Kebijakan Data Kosong *</label>
                            <select name="missing_data_policy" required class="aero-input w-full px-3 py-2 mt-1">
                                <option value="exclude_missing">Kecualikan kriteria kosong</option>
                                <option value="require_all">Wajib semua terisi saat finalisasi</option>
                                <option value="zero_if_missing">Hitung 0 secara eksplisit</option>
                            </select>
                        </div>
                    </div>

                    <div class="border-t border-slate-200 dark:border-slate-700 pt-3 space-y-2">
                        <p class="font-bold text-[#0B132B] dark:text-white">Kriteria Penilaian (Total Bobot Wajib 100%)</p>
                        @foreach ($defaultCriteria as $idx => $crit)
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 grid grid-cols-12 gap-2 items-center">
                                <input type="hidden" name="criteria[{{ $idx }}][key]" value="{{ $crit['key'] }}">
                                <div class="col-span-6">
                                    <input type="text" name="criteria[{{ $idx }}][label]" value="{{ $crit['label'] }}" required class="aero-input w-full px-2 py-1 text-[11px]">
                                </div>
                                <div class="col-span-3">
                                    <input type="number" step="0.5" name="criteria[{{ $idx }}][weight]" value="{{ $crit['weight'] }}" required placeholder="Bobot %" class="aero-input w-full px-2 py-1 text-[11px]">
                                </div>
                                <div class="col-span-3">
                                    <input type="number" step="0.5" min="0" max="100" name="criteria[{{ $idx }}][score]" placeholder="Skor 0-100" class="aero-input w-full px-2 py-1 text-[11px]">
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div>
                        <label class="font-semibold">Komentar Rahasia Evaluator (Tidak Tampil ke Karyawan)</label>
                        <textarea name="confidential_comments" rows="2" class="aero-input w-full px-3 py-2 mt-1"></textarea>
                    </div>
                    <div>
                        <label class="font-semibold">Ringkasan untuk Karyawan (Jika Diizinkan Tampil)</label>
                        <textarea name="employee_visible_summary" rows="2" class="aero-input w-full px-3 py-2 mt-1"></textarea>
                    </div>
                    <div class="flex flex-wrap gap-4">
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="is_visible_to_employee" value="1"> Tampilkan ringkasan ke ESS karyawan</label>
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="finalize" value="1"> Finalisasi evaluasi</label>
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Evaluasi</button>
                </form>
            </div>
        @endif

        <div class="{{ $canEvaluate ? 'lg:col-span-7' : 'lg:col-span-12' }} aero-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="px-4 py-3">Karyawan &amp; Periode</th>
                            <th class="px-4 py-3">Tipe</th>
                            <th class="px-4 py-3">Skor</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Penilai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($evaluations as $ev)
                            <tr>
                                <td class="px-4 py-3">
                                    <p class="font-bold text-[#0B132B] dark:text-white">{{ $ev->employee?->name }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $ev->period_label }} @if($ev->contract) &bull; {{ $ev->contract->contract_number }} @endif</p>
                                </td>
                                <td class="px-4 py-3 uppercase text-[11px]">{{ str_replace('_', ' ', $ev->evaluation_type) }}</td>
                                <td class="px-4 py-3 font-extrabold text-[#0066FF] tabular-nums">
                                    {{ $ev->weighted_score ?? 'Belum Dinilai' }}
                                    @php
                                        $cList = is_array($ev->criteria_snapshot) ? $ev->criteria_snapshot : [];
                                        $cScored = count(array_filter($cList, fn($c) => isset($c['score']) && $c['score'] !== null && $c['score'] !== ''));
                                        $policyLabels = ['exclude_missing' => 'Kecualikan Kosong', 'require_all' => 'Wajib Semua', 'zero_if_missing' => 'Kosong = 0'];
                                    @endphp
                                    <div class="text-[10px] font-medium text-slate-500 mt-0.5">
                                        {{ $policyLabels[$ev->missing_data_policy] ?? $ev->missing_data_policy }}
                                        @if (count($cList) > 0 && $cScored < count($cList))
                                            &bull; <span class="text-amber-600 dark:text-amber-400">Parsial ({{ $cScored }}/{{ count($cList) }})</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $ev->status === 'finalized' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $ev->status === 'finalized' ? 'Final (Rev ' . $ev->revision . ')' : 'Draft' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-500">{{ $ev->evaluator?->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada data evaluasi kontrak/training/probation.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
