@extends('layouts.app')

@section('title', ($isHrWorkspace ? 'HR Staff Workspace' : 'Task Management') . ' — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">
                {{ $isHrWorkspace ? 'HR Operations Workspace • Shared Task Foundation' : 'Task Management • Shared Task Foundation' }}
            </span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">
                {{ $isHrWorkspace ? 'HR Workspace & Review Operasional' : 'Manajemen Tugas Harian & Rutin' }}
            </h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">
                {{ $isHrWorkspace
                    ? 'Eksekusi tugas operasional HR harian (data karyawan, cuti/absensi, onboarding) dengan alur review oleh HR Manager.'
                    : 'Kelola My Tasks, Team Tasks, board status, recurring tasks, checklist, relasi entitas & riwayat aktivitas dalam satu fondasi terpadu.' }}
            </p>
        </div>
        @if (! $isHrWorkspace)
            <div class="flex items-center gap-1.5 p-1 rounded-xl bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-800 text-xs font-semibold self-start">
                <a href="{{ route('tasks.index', ['view' => 'my']) }}" class="px-3 py-1.5 rounded-lg {{ $view === 'my' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">My Tasks</a>
                <a href="{{ route('tasks.index', ['view' => 'team']) }}" class="px-3 py-1.5 rounded-lg {{ $view === 'team' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Team Tasks</a>
                <a href="{{ route('tasks.index', ['view' => 'board']) }}" class="px-3 py-1.5 rounded-lg {{ $view === 'board' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Board Status</a>
                <a href="{{ route('tasks.index', ['view' => 'overdue']) }}" class="px-3 py-1.5 rounded-lg {{ $view === 'overdue' ? 'bg-rose-600 text-white' : 'text-rose-600 dark:text-rose-400' }}">Overdue &amp; Eskalasi ({{ $overdueCount ?? 0 }})</a>
            </div>
        @endif
    </div>

    {{-- Create Task Form --}}
    <div class="aero-card p-5">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">
            {{ $isHrWorkspace ? '+ Tugaskan Pekerjaan Operasional HR' : '+ Buat Tugas Harian / Berulang' }}
        </h2>
        <form method="POST" action="{{ route('tasks.store') }}" enctype="multipart/form-data" class="mt-3.5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
            @csrf
            <input type="hidden" name="task_kind" value="{{ $isHrWorkspace ? 'hr_ops' : 'daily' }}">
            <input type="text" name="title" required placeholder="Judul tugas (mis. Update BPJS Karyawan Baru)" class="aero-input px-3 py-2.5 lg:col-span-2">
            <select name="assigned_to" class="aero-input px-3 py-2.5">
                @foreach ($employees as $emp)
                    <option value="{{ $emp->id }}" @selected($emp->id === $user->id)>PIC: {{ $emp->name }} ({{ $emp->roleLabel() }})</option>
                @endforeach
            </select>
            <select name="reviewer_id" class="aero-input px-3 py-2.5">
                <option value="">Reviewer (Opsional)</option>
                @foreach ($employees as $emp)
                    <option value="{{ $emp->id }}">Reviewer: {{ $emp->name }}</option>
                @endforeach
            </select>

            <select name="priority" class="aero-input px-3 py-2.5">
                <option value="Rendah">Prioritas: Rendah</option>
                <option value="Normal" selected>Prioritas: Normal</option>
                <option value="Tinggi">Prioritas: Tinggi</option>
                <option value="Urgent">Prioritas: Urgent</option>
            </select>
            <input type="date" name="due_date" value="{{ now()->addDays(2)->toDateString() }}" class="aero-input px-3 py-2.5">
            <select name="recurrence_rule" class="aero-input px-3 py-2.5">
                <option value="none">Sekali Jalan (Non-Recurring)</option>
                <option value="daily">Berulang: Harian</option>
                <option value="weekly">Berulang: Mingguan</option>
                <option value="monthly">Berulang: Bulanan</option>
            </select>
            <select name="visibility" class="aero-input px-3 py-2.5">
                <option value="division">Visibilitas: Tim / Divisi</option>
                <option value="involved">Visibilitas: Pihak Terlibat</option>
                <option value="private">Visibilitas: Pribadi</option>
            </select>

            {{-- Entity Link --}}
            <select name="linked_entity_type" id="linkedEntityType" onchange="syncLinkedEntities()" class="aero-input px-3 py-2.5">
                <option value="">Tautkan ke Entitas (Opsional)</option>
                <option value="employee">Karyawan</option>
                <option value="leave_request">Pengajuan Cuti</option>
                <option value="payroll_run">Periode Payroll</option>
                <option value="department">Divisi</option>
                <option value="office_location">Lokasi Kantor/Pabrik</option>
            </select>
            <select name="linked_entity_id" id="linkedEntityId" class="aero-input px-3 py-2.5">
                <option value="">-- Pilih Entitas --</option>
            </select>
            <input type="file" name="attachment" class="aero-input px-2.5 py-2 text-[11px]">
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">
                + Simpan Tugas
            </button>

            <textarea name="description" rows="2" placeholder="Deskripsi singkat tugas..." class="aero-input px-3 py-2 lg:col-span-2"></textarea>
            <textarea name="checklist_lines" rows="2" placeholder="Checklist (1 item per baris)..." class="aero-input px-3 py-2 lg:col-span-2"></textarea>
        </form>
    </div>

    {{-- Board View OR List View --}}
    @if ($view === 'board')
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
            @foreach (['Belum Mulai', 'Dikerjakan', 'Review', 'Selesai'] as $colStatus)
                @php $colTasks = $tasks->where('status', $colStatus); @endphp
                <div class="aero-card p-4 space-y-3">
                    <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-slate-800">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-[#0B132B] dark:text-white">{{ $colStatus }}</span>
                        <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-[#0066FF]/10 text-[#0066FF]">{{ $colTasks->count() }}</span>
                    </div>
                    @forelse ($colTasks as $t)
                        <div class="p-3.5 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] space-y-2 text-xs">
                            <p class="font-bold text-[#0B132B] dark:text-white">{{ $t->title }}</p>
                            <div class="flex flex-wrap gap-1 text-[10px]">
                                <span class="px-2 py-0.5 rounded bg-white dark:bg-[#0B132B] font-semibold">{{ $t->priority }}</span>
                                @if ($t->recurrence_rule && $t->recurrence_rule !== 'none')
                                    <span class="px-2 py-0.5 rounded bg-purple-500/15 text-purple-600 dark:text-purple-300 font-bold">↻ {{ $t->recurrence_rule }}</span>
                                @endif
                                @if ($t->linked_entity_label)
                                    <span class="px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-semibold">🔗 {{ $t->linked_entity_label }}</span>
                                @endif
                            </div>
                            <p class="text-[11px] text-[#475569] dark:text-slate-400">PIC: {{ $t->assignee?->name ?? '-' }} @if($t->due_date) &bull; {{ $t->due_date->format('d M') }} @endif</p>
                            <form method="POST" action="{{ route('tasks.status', $t) }}" class="flex gap-1.5">
                                @csrf @method('PATCH')
                                <select name="status" class="aero-input px-2 py-1 text-[11px] flex-1">
                                    @foreach (['Belum Mulai', 'Dikerjakan', 'Review', 'Selesai'] as $st)
                                        <option value="{{ $st }}" @selected($t->status === $st)>{{ $st }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-[#0066FF] text-white text-[11px] font-semibold cursor-pointer">OK</button>
                            </form>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400 text-center py-4">Kosong</p>
                    @endforelse
                </div>
            @endforeach
        </div>
    @else
        <div class="space-y-4">
            @forelse ($tasks as $t)
                <div class="aero-card p-5 space-y-3 text-xs">
                    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-extrabold text-[#0B132B] dark:text-white">{{ $t->title }}</h3>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#0066FF]/10 text-[#0066FF]">{{ $t->status }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-[#475569] dark:text-slate-300">{{ $t->priority }}</span>
                                @if ($t->recurrence_rule && $t->recurrence_rule !== 'none')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-500/10 text-purple-600 dark:text-purple-300">↻ {{ ucfirst($t->recurrence_rule) }}</span>
                                @endif
                                @if ($t->review_status)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $t->review_status === 'Approved' ? 'bg-emerald-500/15 text-emerald-600' : 'bg-amber-500/15 text-amber-600' }}">{{ $t->review_status }}</span>
                                @endif
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-500">👁 {{ $t->visibility }}</span>
                            </div>
                            <p class="text-[#475569] dark:text-slate-400">
                                PIC: <strong class="text-[#0B132B] dark:text-white">{{ $t->assignee?->name ?? '-' }}</strong>
                                @if ($t->reviewer) &bull; Reviewer: <strong>{{ $t->reviewer->name }}</strong> @endif
                                @if ($t->due_date) &bull; Deadline: <strong>{{ $t->due_date->format('d M Y') }}</strong> @endif
                                @if ($t->linked_entity_label) &bull; <span class="text-[#0066FF] font-semibold">🔗 {{ $t->linked_entity_label }}</span> @endif
                            </p>
                            @if ($t->description)
                                <p class="text-[#334155] dark:text-slate-300 pt-1">{{ $t->description }}</p>
                            @endif
                            @if ($t->review_note)
                                <p class="text-amber-600 dark:text-amber-400 font-semibold">Catatan Review: {{ $t->review_note }}</p>
                            @endif
                            @if ($t->escalated_at)
                                <p class="text-rose-600 dark:text-rose-400 font-bold">⚠ Dieskalasi ke {{ $t->escalatedToUser?->name ?? 'Manajemen' }}: {{ $t->escalation_reason }}</p>
                            @endif
                            @if ($t->attachment_path)
                                <a href="{{ route('tasks.attachment', $t) }}" class="inline-flex items-center gap-1 text-[#0066FF] font-semibold hover:underline">📎 Unduh Lampiran: {{ $t->attachment_name }}</a>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <form method="POST" action="{{ route('tasks.status', $t) }}" class="flex flex-wrap items-center gap-1.5">
                                @csrf @method('PATCH')
                                <select name="status" class="aero-input px-2.5 py-1.5 text-xs">
                                    @foreach (['Belum Mulai', 'Dikerjakan', 'Review', 'Selesai'] as $st)
                                        <option value="{{ $st }}" @selected($t->status === $st)>{{ $st }}</option>
                                    @endforeach
                                </select>
                                @if ($canAssignTeam)
                                    <select name="assigned_to" class="aero-input px-2.5 py-1.5 text-xs">
                                        @foreach ($employees as $emp)
                                            <option value="{{ $emp->id }}" @selected($t->assigned_to === $emp->id)>{{ $emp->name }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#0066FF] text-white font-semibold cursor-pointer">Update</button>
                            </form>
                            @if ($t->status !== 'Selesai')
                                <form method="POST" action="{{ route('tasks.remind', $t) }}">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-amber-500/15 text-amber-700 dark:text-[#FFA000] font-semibold cursor-pointer" title="Kirim pengingat deadline ke PIC">🔔 Remind</button>
                                </form>
                                <form method="POST" action="{{ route('tasks.escalate', $t) }}" class="flex items-center gap-1">
                                    @csrf
                                    <input type="text" name="escalation_reason" required placeholder="Alasan eskalasi..." class="aero-input px-2 py-1 text-[11px] w-32">
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-600 text-white font-semibold cursor-pointer">Eskalasi</button>
                                </form>
                            @endif
                        </div>
                    </div>

                    {{-- Checklist --}}
                    @if (! empty($t->checklist))
                        <div class="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-1.5">
                            <p class="text-[11px] font-bold text-[#475569] dark:text-slate-400">Checklist ({{ $t->progressPercent() }}%)</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($t->checklist as $idx => $chk)
                                    <form method="POST" action="{{ route('tasks.checklist', $t) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="index" value="{{ $idx }}">
                                        <button type="submit" class="px-2.5 py-1 rounded-lg border text-[11px] cursor-pointer {{ ! empty($chk['done']) ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-300 line-through' : 'bg-white dark:bg-[#0B132B] border-slate-200 dark:border-slate-700' }}">
                                            {{ ! empty($chk['done']) ? '✓' : '○' }} {{ $chk['text'] }}
                                        </button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- HR Manager / Reviewer Action Bar --}}
                    @if ($canReviewHr && ($t->status === 'Review' || $t->review_status === 'Pending Review'))
                        <div class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/20 flex flex-col sm:flex-row sm:items-center gap-2">
                            <span class="font-bold text-amber-700 dark:text-amber-300">Review Tugas:</span>
                            <form method="POST" action="{{ route('tasks.review', $t) }}" class="flex flex-wrap items-center gap-2 flex-1">
                                @csrf
                                <input type="text" name="review_note" placeholder="Catatan review / alasan revisi..." class="aero-input px-3 py-1.5 text-xs flex-1 min-w-[180px]">
                                <button type="submit" name="decision" value="approve" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer">✓ Setujui</button>
                                <button type="submit" name="decision" value="revision" class="px-3 py-1.5 rounded-lg bg-amber-600 text-white font-semibold cursor-pointer">↺ Minta Revisi</button>
                            </form>
                        </div>
                    @endif

                    {{-- Comments & Activity Log --}}
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <div class="space-y-2">
                            <p class="text-[11px] font-bold text-[#475569] dark:text-slate-400">Komentar ({{ $t->comments->count() }})</p>
                            @foreach ($t->comments as $c)
                                <div class="p-2.5 rounded-lg bg-[#F0F5FF] dark:bg-[#111C3A]">
                                    <span class="font-bold text-[#0B132B] dark:text-white">{{ $c->user?->name }}:</span>
                                    <span class="text-[#334155] dark:text-slate-300">{{ $c->body }}</span>
                                </div>
                            @endforeach
                            <form method="POST" action="{{ route('tasks.comments.store', $t) }}" class="flex gap-2">
                                @csrf
                                <input type="text" name="body" required placeholder="Tulis komentar..." class="aero-input px-3 py-1.5 text-xs flex-1">
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 dark:bg-[#0066FF] text-white font-semibold cursor-pointer">Kirim</button>
                            </form>
                        </div>
                        <div class="space-y-1.5">
                            <p class="text-[11px] font-bold text-[#475569] dark:text-slate-400">Riwayat Aktivitas ({{ $t->activities->count() }})</p>
                            @foreach ($t->activities->take(4) as $act)
                                <p class="text-[11px] text-[#475569] dark:text-slate-400">
                                    <strong class="text-[#0B132B] dark:text-slate-200">{{ $act->actor?->name ?? 'Sistem' }}</strong>: {{ $act->details }}
                                    <span class="text-slate-400">({{ $act->created_at->diffForHumans() }})</span>
                                </p>
                            @endforeach
                        </div>
                    </div>
                </div>
            @empty
                <div class="aero-card p-8 text-center text-xs text-slate-400">Belum ada tugas pada tampilan ini.</div>
            @endforelse
        </div>
    @endif
</div>

<script>
    const linkedCatalog = {
        employee: @json($employees->map(fn($e) => ['id' => $e->id, 'label' => $e->name . ' (' . ($e->employee_code ?: 'EMP') . ')'])->values()),
        leave_request: @json($leaveRequests->map(fn($l) => ['id' => $l->id, 'label' => ($l->user?->name ?? '-') . ' — ' . $l->type])->values()),
        payroll_run: @json($payrollRuns->map(fn($p) => ['id' => $p->id, 'label' => 'Periode ' . $p->period . ' (' . $p->status . ')'])->values()),
        department: @json($departments->map(fn($d) => ['id' => $d->id, 'label' => $d->name])->values()),
        office_location: @json($locations->map(fn($o) => ['id' => $o->id, 'label' => $o->name])->values()),
    };
    function syncLinkedEntities() {
        const type = document.getElementById('linkedEntityType').value;
        const select = document.getElementById('linkedEntityId');
        const list = linkedCatalog[type] || [];
        select.innerHTML = '<option value="">-- Pilih Entitas --</option>' + list.map(i => `<option value="${i.id}">${i.label}</option>`).join('');
    }
</script>
@endsection
