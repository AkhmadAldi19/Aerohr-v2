@extends('layouts.app')

@section('title', 'Role & Hak Akses — AEROHR v2')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Role &amp; Hak Akses (RBAC v2)</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kelola 5 role baku, buat Custom Role, tetapkan atasan langsung, dan atur mode divisi (Perkantoran vs Pabrik).</p>
    </div>
    <button type="button" onclick="document.getElementById('v2RoleModal').classList.toggle('hidden')"
        class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold shadow-md shadow-[#0066FF]/20 transition cursor-pointer self-start sm:self-auto">
        + Buat Custom Role
    </button>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
    @foreach ($roles as $role)
        <div class="aero-card p-5 flex flex-col justify-between gap-3">
            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <span class="px-2.5 py-1 rounded-lg bg-[#F0F5FF] dark:bg-[#111C3A] text-[#0066FF] dark:text-[#FFA000] text-xs font-bold">{{ $role->name }}</span>
                    <span class="text-[11px] font-semibold text-[#475569] dark:text-slate-400 tabular-nums">{{ $role->users_count }} akun</span>
                </div>
                <p class="text-xs text-[#475569] dark:text-slate-400 leading-relaxed">{{ $role->description }}</p>
            </div>
            <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] font-semibold text-[#475569] dark:text-slate-400">
                <span>Portal: {{ $role->portal_access === 'management' ? 'Manajemen (/app)' : 'Karyawan (/ess)' }}</span>
                <span class="text-[#0066FF] dark:text-sky-400">{{ count($role->permissions ?? []) }} izin</span>
            </div>
        </div>
    @endforeach
</div>

{{-- Assign Role & Manager --}}
<div class="aero-card overflow-hidden">
    <div class="p-5 border-b border-slate-100 dark:border-slate-800">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Penugasan Role &amp; Atasan Langsung</h2>
    </div>
    <div class="divide-y divide-slate-100 dark:divide-slate-800">
        @foreach ($members as $m)
            <form method="POST" action="{{ route('app.roles.assign', $m) }}" class="p-4 sm:px-5 grid grid-cols-1 md:grid-cols-12 gap-3 items-center text-xs">
                @csrf
                @method('PATCH')
                <div class="md:col-span-4">
                    <p class="font-bold text-[#0B132B] dark:text-white">{{ $m->name }}</p>
                    <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $m->position_title }} &bull; {{ $m->department?->name ?? '-' }}</p>
                </div>
                <div class="md:col-span-3">
                    <select name="company_role_id" class="aero-input w-full px-3 py-2 text-xs font-semibold">
                        @foreach ($roles as $r)
                            <option value="{{ $r->id }}" @selected($m->company_role_id === $r->id)>{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-3">
                    <select name="manager_id" class="aero-input w-full px-3 py-2 text-xs">
                        <option value="">Atasan: Otomatis (Owner/HR)</option>
                        @foreach ($members as $mgr)
                            @if ($mgr->id !== $m->id)
                                <option value="{{ $mgr->id }}" @selected($m->manager_id === $mgr->id)>Atasan: {{ $mgr->name }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2 text-right">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Simpan</button>
                </div>
            </form>
        @endforeach
    </div>
</div>

{{-- Mode Perkantoran vs Pabrik per Divisi --}}
<div class="aero-card overflow-hidden">
    <div class="p-5 border-b border-slate-100 dark:border-slate-800">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Mode Ruang Kerja per Divisi</h2>
    </div>
    <div class="divide-y divide-slate-100 dark:divide-slate-800">
        @foreach ($departments as $dept)
            <form method="POST" action="{{ route('app.roles.department-mode', $dept) }}" class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                @csrf
                @method('PATCH')
                <div>
                    <p class="font-bold text-[#0B132B] dark:text-white">{{ $dept->name }}</p>
                    <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $dept->users_count }} anggota</p>
                </div>
                <div class="flex items-center gap-2">
                    <select name="workspace_mode" class="aero-input px-3 py-2 text-xs font-semibold">
                        <option value="full" @selected(! $dept->isFieldMode())>Mode Perkantoran (Board, List, Gantt, Aset)</option>
                        <option value="field" @selected($dept->isFieldMode())>Mode Pabrik / Lapangan (Shift &amp; Checklist Ringkas)</option>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-semibold cursor-pointer">Terapkan</button>
                </div>
            </form>
        @endforeach
    </div>
</div>

{{-- Create Custom Role Modal --}}
<div id="v2RoleModal" class="fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="aero-card w-full max-w-2xl max-h-[88vh] flex flex-col shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">Buat Custom Role Baru</h3>
            <button type="button" onclick="document.getElementById('v2RoleModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 cursor-pointer">&times;</button>
        </div>
        <form method="POST" action="{{ route('app.roles.store') }}" class="p-5 overflow-y-auto space-y-4 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Role *</label>
                    <input type="text" name="name" required placeholder="cth. Admin Absensi Pabrik" class="aero-input w-full px-3.5 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Portal Akses</label>
                    <select name="portal_access" class="aero-input w-full px-3.5 py-2 mt-1">
                        <option value="management">Portal Manajemen (/app)</option>
                        <option value="employee">Portal Karyawan (/ess)</option>
                    </select>
                </div>
            </div>
            <input type="hidden" name="badge_color" value="blue">
            <div>
                <label class="font-semibold text-[#475569] dark:text-slate-300">Deskripsi</label>
                <input type="text" name="description" placeholder="Tanggung jawab utama role ini..." class="aero-input w-full px-3.5 py-2 mt-1">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach ($permissionGroups as $group)
                    <div class="p-3.5 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800 space-y-2">
                        <p class="text-[11px] font-bold uppercase text-[#0066FF] dark:text-[#FFA000]">{{ $group['label'] }}</p>
                        @foreach ($group['items'] as $k => $lbl)
                            <label class="flex items-start gap-2 cursor-pointer text-[#0B132B] dark:text-slate-300">
                                <input type="checkbox" name="permissions[]" value="{{ $k }}" class="mt-0.5 rounded text-[#0066FF]">
                                <span>{{ $lbl }}</span>
                            </label>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('v2RoleModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold cursor-pointer">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Role</button>
            </div>
        </form>
    </div>
</div>
@endsection
