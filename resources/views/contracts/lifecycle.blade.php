@extends('layouts.app')

@section('title', 'Monitoring Training & Probation — AEROHR')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">Monitoring Training &amp; Masa Percobaan (Probation)</h1>
            <p class="text-xs text-[#475569] dark:text-slate-400">Periode training dan probation dikelola terpisah dari status perjanjian kerja dan siap menerima sinyal terverifikasi dari Phase 7O LMS.</p>
        </div>
        <div class="flex gap-2 text-xs">
            <a href="{{ route('app.contracts.lifecycle', ['type' => 'all']) }}" class="px-3 py-2 rounded-xl {{ $activeType === 'all' ? 'bg-[#0066FF] text-white' : 'border border-slate-300 dark:border-slate-700' }} font-semibold">Semua</a>
            <a href="{{ route('app.contracts.lifecycle', ['type' => 'training']) }}" class="px-3 py-2 rounded-xl {{ $activeType === 'training' ? 'bg-[#0066FF] text-white' : 'border border-slate-300 dark:border-slate-700' }} font-semibold">Training</a>
            <a href="{{ route('app.contracts.lifecycle', ['type' => 'probation']) }}" class="px-3 py-2 rounded-xl {{ $activeType === 'probation' ? 'bg-[#0066FF] text-white' : 'border border-slate-300 dark:border-slate-700' }} font-semibold">Probation</a>
        </div>
    </div>

    @include('contracts._nav')

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        @if ($canManage)
            <div class="lg:col-span-4 aero-card p-5 text-xs">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white mb-3">Tambah Periode Training / Probation</h2>
                <form method="POST" action="{{ route('app.contracts.lifecycle.store') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="font-semibold">Karyawan *</label>
                        <select name="user_id" required class="aero-input w-full px-3 py-2 mt-1">
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}">{{ $e->name }} ({{ $e->employee_code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-semibold">Jenis Periode *</label>
                        <select name="period_type" required class="aero-input w-full px-3 py-2 mt-1">
                            <option value="training">Training / Pelatihan</option>
                            <option value="probation">Probation / Masa Percobaan</option>
                        </select>
                    </div>
                    <div>
                        <label class="font-semibold">Nama Program / Periode *</label>
                        <input type="text" name="title" required placeholder="Training Operasional Batch 1" class="aero-input w-full px-3 py-2 mt-1">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="font-semibold">Mulai *</label>
                            <input type="date" name="start_date" value="{{ now()->toDateString() }}" required class="aero-input w-full px-3 py-2 mt-1">
                        </div>
                        <div>
                            <label class="font-semibold">Target Selesai *</label>
                            <input type="date" name="planned_end_date" value="{{ now()->addMonths(3)->toDateString() }}" required class="aero-input w-full px-3 py-2 mt-1">
                        </div>
                    </div>
                    <div>
                        <label class="font-semibold">Batas Evaluasi</label>
                        <input type="date" name="review_deadline" class="aero-input w-full px-3 py-2 mt-1">
                    </div>
                    <div>
                        <label class="font-semibold">Tautkan Kontrak (Opsional)</label>
                        <select name="employee_contract_id" class="aero-input w-full px-3 py-2 mt-1">
                            <option value="">Tidak ditautkan</option>
                            @foreach ($contracts as $c)
                                <option value="{{ $c->id }}">{{ $c->contract_number }} ({{ $c->status }})</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Periode</button>
                </form>
            </div>
        @endif

        <div class="{{ $canManage ? 'lg:col-span-8' : 'lg:col-span-12' }} aero-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="px-4 py-3">Karyawan &amp; Program</th>
                            <th class="px-4 py-3">Tipe</th>
                            <th class="px-4 py-3">Jadwal &amp; Evaluasi</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Perbarui</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($periods as $p)
                            <tr>
                                <td class="px-4 py-3">
                                    <p class="font-bold text-[#0B132B] dark:text-white">{{ $p->employee?->name }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $p->title }} &bull; Sumber: {{ $p->lms_source_type === 'phase_7o_lms' ? 'LMS 7O' : 'Manual HR' }}</p>
                                </td>
                                <td class="px-4 py-3 uppercase font-semibold text-[11px]">{{ $p->period_type }}</td>
                                <td class="px-4 py-3">
                                    {{ $p->start_date?->format('d M Y') }} &ndash; {{ $p->planned_end_date?->format('d M Y') }}
                                    @if ($p->review_deadline)
                                        <div class="text-[11px] text-amber-600">Review: {{ $p->review_deadline->format('d M Y') }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-100 text-indigo-700">{{ $p->statusLabel() }}</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if ($canManage)
                                        <form method="POST" action="{{ route('app.contracts.lifecycle.update', $p) }}" class="inline-flex items-center gap-1">
                                            @csrf @method('PATCH')
                                            <select name="status" class="aero-input px-2 py-1 text-[11px]">
                                                @foreach (\App\Models\EmployeeLifecyclePeriod::STATUS_LABELS as $k => $v)
                                                    <option value="{{ $k }}" @selected($p->status === $k)>{{ $v }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-[#0B132B] text-white text-[11px] font-semibold cursor-pointer">OK</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada data periode training/probation.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
