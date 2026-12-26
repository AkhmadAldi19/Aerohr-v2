@extends('layouts.app')

@section('title', 'Profil ' . $member->name . ' — AEROHR v2')

@section('content')
<div class="aero-card p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div class="flex items-center gap-4">
        <div class="h-16 w-16 rounded-2xl overflow-hidden bg-slate-200 dark:bg-slate-800 flex items-center justify-center font-extrabold text-lg text-[#0B132B] dark:text-white shrink-0">
            @if (! empty($member->official_photo_path))
                <img src="{{ route('app.employees.photo.serve', ['member' => $member->id, 'variant' => 'thumb']) }}" alt="{{ $member->name }}" class="h-full w-full object-cover">
            @else
                {{ strtoupper(substr($member->name, 0, 2)) }}
            @endif
        </div>
        <div>
            <a href="{{ route('app.employees.index') }}" class="text-xs font-semibold text-[#0066FF] hover:underline">&larr; Kembali ke Direktori Karyawan</a>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-0.5">{{ $member->name }}</h1>
            <p class="text-xs text-[#475569] dark:text-slate-400">
                {{ $member->position_title }} &bull; {{ $member->employee_code }} &bull; {{ $member->department?->name ?? '-' }} &bull;
                <span class="font-semibold {{ $member->is_active ? 'text-emerald-600' : 'text-rose-600' }}">{{ $member->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                @if (($member->official_photo_status ?? 'approved') === 'pending_approval')
                    &bull; <span class="text-amber-600 font-semibold">Foto Menunggu Persetujuan HR</span>
                @endif
            </p>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2 text-xs">
        @if (! empty($hasCardTable) && ! empty($activeCard))
            <a href="{{ route('app.employees.id-card.print', $member) }}" target="_blank" class="px-3.5 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold">
                Kartu ID Digital (CR80)
            </a>
            <a href="{{ route('app.employees.id-card.pdf', $member) }}" class="px-3 py-2 rounded-xl border border-[#0066FF] text-[#0066FF] font-semibold">
                ID Card PDF
            </a>
        @endif
        <a href="{{ route('app.employees.biodata-pdf', $member) }}" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 font-semibold">
            Biodata PDF
        </a>
        @if (! empty($canManageIdentity) && ! empty($hasCardTable))
            <form method="POST" action="{{ route('app.employees.id-card.issue', $member) }}">
                @csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white font-semibold cursor-pointer">
                    {{ ! empty($activeCard) ? 'Terbitkan Ulang Kartu' : 'Terbitkan Kartu ID' }}
                </button>
            </form>
        @endif
        @if (! empty($canManageIdentity) || $user->id === $member->id)
            <form method="POST" action="{{ route('app.employees.photo.upload', $member) }}" enctype="multipart/form-data" class="flex items-center gap-1.5">
                @csrf
                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required class="aero-input px-2 py-1.5 text-[11px] w-40">
                <button type="submit" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 font-semibold cursor-pointer">Unggah Foto</button>
            </form>
        @endif
    </div>
</div>

{{-- Real Overview Metrics Strip --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
    <div class="aero-card p-4">
        <p class="text-[#475569] dark:text-slate-400">Kehadiran Bulan Ini</p>
        <p class="text-xl font-extrabold text-[#0B132B] dark:text-white mt-1 tabular-nums">{{ $overviewMetrics['attendance_month'] ?? 0 }} hari</p>
    </div>
    <div class="aero-card p-4">
        <p class="text-[#475569] dark:text-slate-400">Kuota Cuti Tahunan</p>
        <p class="text-xl font-extrabold text-[#0066FF] mt-1 tabular-nums">{{ $overviewMetrics['leave_quota'] ?? $member->annual_leave_quota }} hari</p>
    </div>
    <div class="aero-card p-4">
        <p class="text-[#475569] dark:text-slate-400">Tugas Aktif</p>
        <p class="text-xl font-extrabold text-[#0B132B] dark:text-white mt-1 tabular-nums">{{ $overviewMetrics['assigned_tasks'] ?? 0 }}</p>
    </div>
    <div class="aero-card p-4">
        <p class="text-[#475569] dark:text-slate-400">Status Kartu Digital</p>
        <p class="text-sm font-bold mt-1.5 {{ ! empty($activeCard) ? 'text-emerald-600' : 'text-slate-500' }}">
            {{ ! empty($activeCard) ? $activeCard->card_number : 'Belum Diterbitkan' }}
        </p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
    {{-- Edit Profile & Shift --}}
    <div class="lg:col-span-7 aero-card p-6 space-y-4">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Biodata, Shift &amp; Struktur</h2>
        <form method="POST" action="{{ route('app.employees.update', $member) }}" class="space-y-4 text-xs">
            @csrf
            @method('PATCH')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Lengkap</label>
                    <input type="text" name="name" value="{{ $member->name }}" required class="aero-input w-full px-3.5 py-2.5 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Jabatan</label>
                    <input type="text" name="position_title" value="{{ $member->position_title }}" required class="aero-input w-full px-3.5 py-2.5 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Divisi</label>
                    <select name="department_id" class="aero-input w-full px-3.5 py-2.5 mt-1">
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}" @selected($member->department_id === $d->id)>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Shift Kerja</label>
                    <select name="work_shift_id" class="aero-input w-full px-3.5 py-2.5 mt-1">
                        <option value="">Belum diatur</option>
                        @foreach ($shifts as $s)
                            <option value="{{ $s->id }}" @selected($member->work_shift_id === $s->id)>{{ $s->name }} ({{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Atasan Langsung</label>
                    <select name="manager_id" class="aero-input w-full px-3.5 py-2.5 mt-1">
                        <option value="">Otomatis (Owner/HR)</option>
                        @foreach ($managers as $m)
                            <option value="{{ $m->id }}" @selected($member->manager_id === $m->id)>{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Kuota Cuti Tahunan (Hari)</label>
                    <input type="number" name="annual_leave_quota" value="{{ $member->annual_leave_quota }}" min="0" max="60" class="aero-input w-full px-3.5 py-2.5 mt-1">
                </div>
                @if (! empty($canViewSalary))
                    <div class="sm:col-span-2">
                        <label class="font-semibold text-[#475569] dark:text-slate-300">Gaji Pokok (Rp)</label>
                        <input type="number" name="base_salary" value="{{ $member->base_salary }}" min="0" class="aero-input w-full px-3.5 py-2.5 mt-1">
                    </div>
                @else
                    <div class="sm:col-span-2 p-3 rounded-xl bg-slate-100 dark:bg-slate-800/70 text-[11px] text-slate-500">
                        🔒 Data Gaji Pokok &amp; Rekening Bank dilindungi RBAC (hanya HR Manager, Finance &amp; Owner).
                    </div>
                @endif
                @if (! empty($canViewBank))
                    <div>
                        <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Bank</label>
                        <input type="text" name="bank_name" value="{{ $member->bank_name }}" placeholder="BCA / Mandiri / BRI" class="aero-input w-full px-3.5 py-2.5 mt-1">
                    </div>
                    <div>
                        <label class="font-semibold text-[#475569] dark:text-slate-300">Nomor Rekening</label>
                        <input type="text" name="bank_account" value="{{ $member->bank_account }}" placeholder="1234567890" class="aero-input w-full px-3.5 py-2.5 mt-1">
                    </div>
                @endif
            </div>
            @if ($user->hasAnyPermission(['employees.manage', 'employees.create_edit']))
                <div class="flex justify-end pt-2">
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Simpan Perubahan</button>
                </div>
            @endif
        </form>
    </div>

    {{-- Career Log --}}
    <div class="lg:col-span-5 aero-card p-6 space-y-4">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Log Karir &amp; Catatan HR</h2>

        @if ($user->hasPermission('employees.manage'))
            <form method="POST" action="{{ route('app.employees.career-logs.store', $member) }}" class="space-y-3 text-xs pb-4 border-b border-slate-100 dark:border-slate-800">
                @csrf
                <div class="grid grid-cols-2 gap-2.5">
                    <select name="category" class="aero-input px-3 py-2">
                        <option value="Promosi">Promosi</option>
                        <option value="Mutasi">Mutasi</option>
                        <option value="Penghargaan">Penghargaan</option>
                        <option value="Catatan HR">Catatan HR</option>
                    </select>
                    <input type="date" name="effective_date" value="{{ now()->toDateString() }}" required class="aero-input px-3 py-2 dark:[color-scheme:dark]">
                </div>
                <input type="text" name="title" required placeholder="Judul / Perihal (cth. Promosi Supervisor)" class="aero-input w-full px-3 py-2">
                <textarea name="notes" rows="2" placeholder="Keterangan singkat (opsional)..." class="aero-input w-full px-3 py-2"></textarea>
                <button type="submit" class="w-full py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-semibold cursor-pointer">+ Catat Log Karir</button>
            </form>

            @if ($user->hasPermission('employees.manage'))
                <form method="POST" action="{{ route('app.employees.transfer', $member) }}" class="p-3.5 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] border border-[#0066FF]/20 space-y-2.5 text-xs">
                    @csrf
                    <p class="font-bold text-[#0B132B] dark:text-white">Proses Mutasi / Rotasi Karyawan</p>
                    <select name="department_id" required class="aero-input w-full px-3 py-2">
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}" @selected($member->department_id === $d->id)>{{ $d->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="position_title" required value="{{ $member->position_title }}" placeholder="Jabatan baru" class="aero-input w-full px-3 py-2">
                    <div class="grid grid-cols-2 gap-2">
                        <select name="manager_id" class="aero-input px-3 py-2">
                            <option value="">-- Atasan Baru --</option>
                            @foreach ($managers as $m)
                                <option value="{{ $m->id }}" @selected($member->manager_id === $m->id)>{{ $m->name }}</option>
                            @endforeach
                        </select>
                        <input type="date" name="effective_date" required value="{{ now()->toDateString() }}" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
                    </div>
                    <input type="text" name="reason" placeholder="Alasan mutasi / penempatan baru..." class="aero-input w-full px-3 py-2">
                    <button type="submit" class="w-full py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-bold cursor-pointer">Proses Mutasi &amp; Notifikasi</button>
                </form>
            @endif
        @endif

        <div class="space-y-3">
            @forelse ($member->careerLogs as $log)
                <div class="p-3.5 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2 py-0.5 rounded bg-[#0066FF]/10 text-[#0066FF] dark:text-[#FFA000] text-[10px] font-bold uppercase">{{ $log->category }}</span>
                        <span class="text-[11px] text-slate-400 tabular-nums">{{ $log->effective_date->translatedFormat('d M Y') }}</span>
                    </div>
                    <p class="font-bold text-[#0B132B] dark:text-white mt-1.5">{{ $log->title }}</p>
                    @if ($log->notes)
                        <p class="text-[#475569] dark:text-slate-400 mt-1">{{ $log->notes }}</p>
                    @endif
                </div>
            @empty
                <p class="text-xs text-slate-400 italic text-center py-4">Belum ada catatan log karir.</p>
            @endforelse
        </div>
    </div>
</div>

{{-- Phase 7M: Employment & Contract Section --}}
@if (! empty($hasContractTables))
    <div id="employment-contract" class="aero-card p-6 space-y-4 mt-5 text-xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-800 pb-3">
            <div>
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Kepegawaian &amp; Kontrak (Employment &amp; Contract)</h2>
                <p class="text-[11px] text-[#475569] dark:text-slate-400">Ringkasan perjanjian kerja aktif, periode training/probation, riwayat kontrak, dan hasil evaluasi terotorisasi.</p>
            </div>
            @if (! empty($canManageIdentity))
                <a href="{{ route('app.contracts.create', ['user_id' => $member->id]) }}" class="px-3.5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold">
                    + Buat Kontrak Baru
                </a>
            @endif
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="space-y-2">
                <p class="font-bold text-[#0B132B] dark:text-white">Riwayat Kontrak ({{ $employeeContracts->count() }})</p>
                @forelse ($employeeContracts as $ec)
                    <div class="p-3 rounded-xl border border-slate-200/70 dark:border-slate-800 flex items-center justify-between gap-2">
                        <div>
                            <a href="{{ route('app.contracts.show', $ec) }}" class="font-bold text-[#0066FF] hover:underline">{{ $ec->contract_number }}</a>
                            <p class="text-[11px] text-slate-500">{{ $ec->agreementTypeLabel() }} &bull; {{ $ec->start_date?->format('d M Y') }} &ndash; {{ $ec->end_date ? $ec->end_date->format('d M Y') : 'Tetap' }}</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800">{{ $ec->statusLabel() }}</span>
                    </div>
                @empty
                    <p class="text-slate-400">Belum ada kontrak tercatat.</p>
                @endforelse
            </div>

            <div class="space-y-2">
                <p class="font-bold text-[#0B132B] dark:text-white">Training &amp; Probation ({{ $employeeLifecyclePeriods->count() }})</p>
                @forelse ($employeeLifecyclePeriods as $lp)
                    <div class="p-3 rounded-xl border border-slate-200/70 dark:border-slate-800">
                        <p class="font-bold">{{ $lp->title }} <span class="text-[10px] uppercase text-indigo-600">({{ $lp->period_type }})</span></p>
                        <p class="text-[11px] text-slate-500">{{ $lp->start_date?->format('d M Y') }} &ndash; {{ $lp->planned_end_date?->format('d M Y') }} &bull; {{ $lp->statusLabel() }}</p>
                    </div>
                @empty
                    <p class="text-slate-400">Tidak ada periode training atau probation.</p>
                @endforelse
            </div>

            <div class="space-y-2">
                <p class="font-bold text-[#0B132B] dark:text-white">Evaluasi Terakhir ({{ $employeeEvaluations->count() }})</p>
                @forelse ($employeeEvaluations->take(4) as $ev)
                    <div class="p-3 rounded-xl border border-slate-200/70 dark:border-slate-800">
                        <div class="flex justify-between">
                            <span class="font-bold">{{ $ev->period_label }}</span>
                            <span class="font-bold text-[#0066FF]">{{ $ev->weighted_score ?? 'Draft' }}</span>
                        </div>
                        <p class="text-[11px] text-slate-500">{{ ucfirst($ev->status) }} &bull; oleh {{ $ev->evaluator?->name }}</p>
                    </div>
                @empty
                    <p class="text-slate-400">Belum ada evaluasi tercatat.</p>
                @endforelse
            </div>
        </div>
    </div>
@endif
@endsection
