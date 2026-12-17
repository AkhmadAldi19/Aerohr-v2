@extends('layouts.app')

@section('title', 'Direktori Karyawan — AEROHR v2')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Direktori Karyawan</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kelola biodata, divisi, shift kerja, atasan langsung, dan riwayat karir tim.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
        @if ($user->hasAnyPermission(['employees.manage', 'employees.create_edit', 'employees.view']))
            <a href="{{ route('app.hr-reports.export-csv') }}"
                class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111C3A] text-[#0B132B] dark:text-slate-200 hover:border-[#0066FF] text-xs font-semibold transition">
                Ekspor Laporan CSV
            </a>
        @endif
        @if ($user->hasAnyPermission(['employees.manage', 'employees.create_edit']))
            <button type="button" onclick="document.getElementById('addEmpModal').classList.remove('hidden')"
                class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold shadow-md shadow-[#0066FF]/20 transition cursor-pointer">
                + Tambah Karyawan
            </button>
        @endif
    </div>
</div>

<div class="aero-card overflow-hidden">
    <div class="p-4 sm:p-5 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center gap-3">
        <input type="text" id="dirSearch" oninput="filterDir()" placeholder="Cari nama, NIP, email, jabatan..." class="aero-input px-3.5 py-2 text-xs flex-1 min-w-[200px] max-w-xs">
        <select id="dirDept" onchange="filterDir()" class="aero-input px-3 py-2 text-xs font-medium">
            <option value="ALL">Semua Divisi</option>
            @foreach ($departments as $d)
                <option value="{{ $d->id }}">{{ $d->name }}</option>
            @endforeach
        </select>
        <select id="dirStatus" onchange="filterDir()" class="aero-input px-3 py-2 text-xs font-semibold">
            <option value="ACTIVE">Karyawan Aktif</option>
            <option value="ARCHIVED">Arsip / Mantan Karyawan</option>
            <option value="ALL">Semua Status</option>
        </select>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
            <thead>
                <tr class="bg-[#F8FAFC] dark:bg-[#111C3A] border-b border-slate-100 dark:border-slate-800 text-[11px] font-bold uppercase tracking-wider text-[#475569] dark:text-slate-400">
                    <th class="py-3.5 px-5">Karyawan</th>
                    <th class="py-3.5 px-4">Divisi &amp; Shift</th>
                    <th class="py-3.5 px-4">Role Akses</th>
                    <th class="py-3.5 px-4">Atasan</th>
                    <th class="py-3.5 px-4">Status</th>
                    <th class="py-3.5 px-5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                @foreach ($employees as $emp)
                    <tr data-dir-row data-q="{{ strtolower($emp->name.' '.$emp->email.' '.$emp->employee_code.' '.$emp->position_title) }}" data-dept="{{ $emp->department_id }}" data-active="{{ $emp->is_active ? '1' : '0' }}"
                        class="hover:bg-[#F0F5FF]/50 dark:hover:bg-white/[0.02] transition {{ ! $emp->is_active ? 'hidden' : '' }}">
                        <td class="py-3.5 px-5">
                            <div class="flex items-center gap-3">
                                <span class="w-9 h-9 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] text-[#0066FF] dark:text-[#FFA000] font-bold text-xs flex items-center justify-center shrink-0">{{ $emp->initials() }}</span>
                                <div>
                                    <p class="font-bold text-[#0B132B] dark:text-white">{{ $emp->name }}</p>
                                    <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $emp->position_title }} &bull; {{ $emp->employee_code }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="py-3.5 px-4">
                            <p class="font-semibold text-[#0B132B] dark:text-slate-200">{{ $emp->department?->name ?? '-' }}</p>
                            <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $emp->workShift?->name ?? 'Belum diatur' }}</p>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="px-2.5 py-1 rounded-lg bg-[#F0F5FF] dark:bg-[#111C3A] text-[#0066FF] dark:text-sky-300 font-semibold">{{ $emp->roleLabel() }}</span>
                        </td>
                        <td class="py-3.5 px-4 text-[#475569] dark:text-slate-300">{{ $emp->manager?->name ?? 'Owner / HR' }}</td>
                        <td class="py-3.5 px-4">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full {{ $emp->is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : 'bg-rose-500/10 text-rose-600' }} font-semibold text-[11px]">
                                <span class="w-1.5 h-1.5 rounded-full {{ $emp->is_active ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                                {{ $emp->employment_status ?: ($emp->is_active ? 'Aktif' : 'Nonaktif') }}
                            </span>
                        </td>
                        <td class="py-3.5 px-5 text-right">
                            <a href="{{ route('app.employees.show', $emp) }}"
                                class="px-3 py-1.5 rounded-lg bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold transition">Detail</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@if ($user->hasPermission('employees.manage'))
<div id="addEmpModal" class="fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="aero-card w-full max-w-xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">Tambah Karyawan Baru</h3>
            <button type="button" onclick="document.getElementById('addEmpModal').classList.add('hidden')" class="text-slate-400 cursor-pointer">&times;</button>
        </div>
        <form method="POST" action="{{ route('app.employees.store') }}" class="p-5 overflow-y-auto space-y-3.5 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Lengkap *</label>
                    <input type="text" name="name" required class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Jabatan *</label>
                    <input type="text" name="position_title" required placeholder="cth. Operator Line A / Staff IT" class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Email *</label>
                    <input type="email" name="email" required class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Password Awal *</label>
                    <input type="text" name="password" value="password" required class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Divisi *</label>
                    <select name="department_id" required class="aero-input w-full px-3 py-2 mt-1">
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}">{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Role Akses *</label>
                    <select name="company_role_id" required class="aero-input w-full px-3 py-2 mt-1">
                        @foreach ($roles as $r)
                            <option value="{{ $r->id }}" @selected($r->slug === 'employee')>{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Shift Kerja</label>
                    <select name="work_shift_id" class="aero-input w-full px-3 py-2 mt-1">
                        <option value="">Pilih Shift</option>
                        @foreach ($shifts as $s)
                            <option value="{{ $s->id }}">{{ $s->name }} ({{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Atasan Langsung</label>
                    <select name="manager_id" class="aero-input w-full px-3 py-2 mt-1">
                        <option value="">Otomatis (Owner/HR)</option>
                        @foreach ($employees as $m)
                            <option value="{{ $m->id }}">{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Gaji Pokok (Rp)</label>
                    <input type="number" name="base_salary" value="6000000" min="0" class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Kuota Cuti Tahunan</label>
                    <input type="number" name="annual_leave_quota" value="12" min="0" max="60" class="aero-input w-full px-3 py-2 mt-1">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('addEmpModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold cursor-pointer">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Karyawan</button>
            </div>
        </form>
    </div>
</div>
@endif

<script>
    function filterDir() {
        const q = (document.getElementById('dirSearch')?.value || '').trim().toLowerCase();
        const dept = document.getElementById('dirDept')?.value || 'ALL';
        const st = document.getElementById('dirStatus')?.value || 'ACTIVE';
        document.querySelectorAll('[data-dir-row]').forEach((row) => {
            const okQ = !q || (row.dataset.q || '').includes(q);
            const okD = dept === 'ALL' || row.dataset.dept === dept;
            const okS = st === 'ALL' || (st === 'ACTIVE' && row.dataset.active === '1') || (st === 'ARCHIVED' && row.dataset.active === '0');
            row.classList.toggle('hidden', !(okQ && okD && okS));
        });
    }
</script>
@endsection
