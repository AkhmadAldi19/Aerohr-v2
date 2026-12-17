@extends('layouts.app')

@section('title', 'Profil ' . $member->name . ' — AEROHR v2')

@section('content')
<div class="flex items-center justify-between gap-4">
    <div>
        <a href="{{ route('app.employees.index') }}" class="text-xs font-semibold text-[#0066FF] hover:underline">&larr; Kembali ke Direktori Karyawan</a>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">{{ $member->name }}</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400">{{ $member->position_title }} &bull; {{ $member->employee_code }} &bull; {{ $member->roleLabel() }}</p>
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
@endsection
