@extends('layouts.app')

@section('title', 'Project Management — AEROHR v2')

@section('content')
@php
    $total = $tasks->count();
    $todoCount = $tasks->where('status', 'Belum Mulai')->count();
    $progCount = $tasks->where('status', 'Dikerjakan')->count();
    $revCount = $tasks->where('status', 'Review')->count();
    $doneCount = $tasks->where('status', 'Selesai')->count();
    $overdueCount = $tasks->filter(fn ($t) => $t->isOverdue())->count();
    $pct = $total > 0 ? (int) round(($doneCount / $total) * 100) : 0;
    $circ = 2 * 3.14159265 * 52;
    $dashOffset = $circ * (1 - ($pct / 100));
@endphp

{{-- Top Header + 5-Tab Monu Switcher --}}
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div>
        <div class="inline-flex items-center gap-2 text-xs font-semibold text-[#0066FF] dark:text-[#FFA000] mb-1">
            <span class="w-2 h-2 rounded-full bg-[#FFA000]"></span>
            <span>Project Suite (Shared Task Foundation) &bull; {{ $pct }}% Selesai &bull; {{ $tasks->where('is_milestone', true)->count() }} Milestone &bull; {{ $assets->count() }} Aset</span>
        </div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">
            @if ($activeProject)
                {{ $activeProject->name }} <span class="text-sm font-mono font-bold text-[#0066FF]">({{ $activeProject->code }})</span>
            @else
                Ruang Proyek: {{ $activeDept?->name ?? 'Pilih Divisi' }}
            @endif
        </h1>
        @if ($activeProject)
            <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">
                Project Manager: <strong>{{ $activeProject->projectManager?->name ?? '-' }}</strong>
                &bull; Status: <strong>{{ $activeProject->status }}</strong>
                &bull; Anggota: <strong>{{ $activeProject->members->count() }} orang</strong>
                &bull; Target: <strong>{{ $activeProject->target_end_date?->format('d M Y') ?? '-' }}</strong>
            </p>
        @endif
    </div>

    <div class="flex flex-wrap items-center gap-2">
        @if ($projects->isNotEmpty())
            <form method="GET">
                <input type="hidden" name="view" value="{{ $viewMode }}">
                <select name="project" onchange="this.form.submit()" class="aero-input px-3 py-2 text-xs font-semibold">
                    <option value="">-- Semua Proyek Divisi --</option>
                    @foreach ($projects as $prj)
                        <option value="{{ $prj->id }}" @selected($activeProject && $activeProject->id === $prj->id)>{{ $prj->code }} &bull; {{ $prj->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif

        @if ($activeProject)
            <a href="{{ route('projects.workspaces.report-csv', $activeProject) }}"
                class="px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111C3A] text-xs font-semibold text-[#0B132B] dark:text-slate-200 hover:border-[#0066FF]">
                Ekspor Laporan Proyek CSV
            </a>
        @endif

        @if ($departments->count() > 1 && ! $activeProject)
            <form method="GET">
                <input type="hidden" name="view" value="{{ $viewMode }}">
                <select name="dept" onchange="this.form.submit()" class="aero-input px-3 py-2 text-xs font-semibold">
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected($activeDept && $activeDept->id === $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif

        @if ($activeDept)
            <button type="button" onclick="document.getElementById('newTaskModal').classList.remove('hidden')"
                class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold shadow-md shadow-[#0066FF]/20 transition cursor-pointer">
                + Tugas Baru
            </button>
        @endif
    </div>
</div>

{{-- Project Workspace Creation & Cross-Division Member Bar --}}
<details class="aero-card p-4 text-xs">
    <summary class="cursor-pointer font-bold text-[#0066FF] dark:text-[#FFA000]">+ Buat Project Workspace Lintas Divisi / Kelola Anggota Proyek</summary>
    <div class="mt-3 grid grid-cols-1 lg:grid-cols-2 gap-4 pt-3 border-t border-slate-100 dark:border-slate-800">
        <form method="POST" action="{{ route('projects.workspaces.store') }}" class="space-y-2.5">
            @csrf
            <p class="font-bold text-[#0B132B] dark:text-white">Buat Workspace Proyek Baru</p>
            <input type="text" name="name" required placeholder="Nama Proyek (cth. Implementasi ERP Pabrik Q3)" class="aero-input w-full px-3 py-2">
            <div class="grid grid-cols-2 gap-2">
                <select name="project_manager_id" class="aero-input px-3 py-2">
                    <option value="">Project Manager (Default: Anda)</option>
                    @foreach ($allEmployees as $emp)
                        <option value="{{ $emp->id }}">PM: {{ $emp->name }}</option>
                    @endforeach
                </select>
                <input type="date" name="target_end_date" value="{{ now()->addMonth()->toDateString() }}" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
            </div>
            <textarea name="description" rows="2" placeholder="Tujuan & ruang lingkup proyek..." class="aero-input w-full px-3 py-2"></textarea>
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Project Workspace</button>
        </form>

        @if ($activeProject)
            <form method="POST" action="{{ route('projects.workspaces.members.store', $activeProject) }}" class="space-y-2.5">
                @csrf
                <p class="font-bold text-[#0B132B] dark:text-white">Tambah Anggota ke {{ $activeProject->name }}</p>
                <div class="grid grid-cols-2 gap-2">
                    <select name="user_id" required class="aero-input px-3 py-2">
                        @foreach ($allEmployees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->department?->name }})</option>
                        @endforeach
                    </select>
                    <select name="member_role" class="aero-input px-3 py-2">
                        <option value="Member">Member</option>
                        <option value="Project Manager">Project Manager</option>
                        <option value="Viewer">Viewer</option>
                    </select>
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white font-semibold cursor-pointer">+ Tambah Anggota</button>
            </form>
        @endif
    </div>
</details>

{{-- 5 Modular Tabs --}}
<div class="aero-card p-1.5 overflow-x-auto">
    <div class="flex items-center gap-1 min-w-max text-xs font-semibold">
        @foreach ([
            'overview' => 'Ringkasan (Overview)',
            'board' => 'Board Kanban (' . $total . ')',
            'list' => 'List View',
            'gantt' => 'Gantt Timeline',
            'assets' => 'Aset & File (' . $assets->count() . ')',
        ] as $k => $lbl)
            <a href="{{ route('projects.index', ['dept' => $activeDept?->id, 'view' => $k]) }}"
                class="px-4 py-2 rounded-xl transition whitespace-nowrap {{ $viewMode === $k ? 'bg-[#0066FF] text-white shadow-sm' : 'text-[#475569] dark:text-slate-400 hover:bg-[#F0F5FF] dark:hover:bg-white/5' }}">
                {{ $lbl }}
            </a>
        @endforeach
    </div>
</div>

{{-- TAB 1: OVERVIEW (Monu Donut + Workload + Priority Tasks) --}}
@if ($viewMode === 'overview')
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Total Tugas</p>
            <p class="text-2xl font-extrabold text-[#0B132B] dark:text-white mt-1.5 tabular-nums">{{ $total }}</p>
        </div>
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Berjalan &amp; Review</p>
            <p class="text-2xl font-extrabold text-[#0066FF] mt-1.5 tabular-nums">{{ $progCount + $revCount }}</p>
        </div>
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Selesai</p>
            <p class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1.5 tabular-nums">{{ $doneCount }}</p>
        </div>
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Lewat Deadline</p>
            <p class="text-2xl font-extrabold {{ $overdueCount > 0 ? 'text-rose-600' : 'text-emerald-600 dark:text-emerald-400' }} mt-1.5 tabular-nums">{{ $overdueCount }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Donut Progress Ring --}}
        <div class="lg:col-span-5 aero-card p-6 flex flex-col justify-between">
            <div>
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Progres Penyelesaian Proyek</h2>
                <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">Persentase tugas selesai di divisi {{ $activeDept?->name }}.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-center gap-6 my-5">
                <div class="relative w-32 h-32 shrink-0 flex items-center justify-center">
                    <svg class="w-32 h-32 -rotate-90" viewBox="0 0 120 120">
                        <circle cx="60" cy="60" r="52" stroke-width="11" class="fill-none stroke-slate-100 dark:stroke-slate-800" />
                        <circle cx="60" cy="60" r="52" stroke-width="11" stroke-linecap="round" class="fill-none stroke-[#0066FF]"
                            stroke-dasharray="{{ number_format($circ, 2, '.', '') }}" stroke-dashoffset="{{ number_format($dashOffset, 2, '.', '') }}" />
                    </svg>
                    <div class="absolute inset-0 flex flex-col items-center justify-center">
                        <span class="text-2xl font-extrabold text-[#0B132B] dark:text-white tabular-nums">{{ $pct }}%</span>
                        <span class="text-[10px] font-bold uppercase text-slate-400">Selesai</span>
                    </div>
                </div>
                <div class="flex-1 w-full space-y-2 text-xs">
                    <div class="flex justify-between"><span class="text-[#475569] dark:text-slate-400">Belum Mulai</span><strong class="tabular-nums">{{ $todoCount }}</strong></div>
                    <div class="flex justify-between"><span class="text-[#0066FF]">Dikerjakan</span><strong class="tabular-nums">{{ $progCount }}</strong></div>
                    <div class="flex justify-between"><span class="text-[#FFA000]">Review</span><strong class="tabular-nums">{{ $revCount }}</strong></div>
                    <div class="flex justify-between"><span class="text-emerald-600 dark:text-emerald-400">Selesai</span><strong class="tabular-nums">{{ $doneCount }}</strong></div>
                </div>
            </div>
        </div>

        {{-- Team Workload + Priority List --}}
        <div class="lg:col-span-7 aero-card p-6 space-y-4">
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Tugas Aktif Terbaru (Klik untuk Detail)</h2>
            <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                @forelse ($tasks->take(6) as $t)
                    <button type="button" onclick="openP2TaskDrawer({{ $t->id }})"
                        class="w-full text-left py-3 flex items-center justify-between gap-3 hover:bg-[#F0F5FF]/50 dark:hover:bg-white/[0.02] px-2 -mx-2 rounded-xl transition cursor-pointer">
                        <div class="min-w-0">
                            <p class="font-bold text-[#0B132B] dark:text-white truncate">{{ $t->title }}</p>
                            <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $t->status }} &bull; PIC: {{ $t->assignee?->name ?? 'Belum ditunjuk' }} &bull; {{ $t->progressPercent() }}%</p>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-md text-[10px] font-bold shrink-0 {{ $t->priority === 'Urgent' ? 'bg-rose-500/15 text-rose-600' : 'bg-[#F0F5FF] dark:bg-[#111C3A] text-[#0066FF] dark:text-[#FFA000]' }}">{{ $t->priority }}</span>
                    </button>
                @empty
                    <p class="text-slate-400 italic py-6 text-center">Belum ada tugas.</p>
                @endforelse
            </div>
        </div>
    </div>

{{-- TAB 2: KANBAN BOARD (Drag & Drop + Slide-over) --}}
@elseif ($viewMode === 'board')
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 items-start">
        @foreach ([
            ['key' => 'Belum Mulai', 'dot' => 'bg-slate-400'],
            ['key' => 'Dikerjakan', 'dot' => 'bg-[#0066FF]'],
            ['key' => 'Review', 'dot' => 'bg-[#FFA000]'],
            ['key' => 'Selesai', 'dot' => 'bg-emerald-500'],
        ] as $col)
            @php $colTasks = $tasks->where('status', $col['key']); @endphp
            <div class="aero-card p-3.5 space-y-3 min-h-[260px]" data-status="{{ $col['key'] }}"
                ondragover="event.preventDefault(); this.classList.add('ring-2','ring-[#0066FF]/50')"
                ondragleave="this.classList.remove('ring-2','ring-[#0066FF]/50')"
                ondrop="dropP2Card(event, this)">
                <div class="flex items-center justify-between px-1">
                    <span class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[#0B132B] dark:text-white">
                        <span class="w-2.5 h-2.5 rounded-full {{ $col['dot'] }}"></span>{{ $col['key'] }}
                    </span>
                    <span class="px-2 py-0.5 rounded-full bg-[#F0F5FF] dark:bg-[#111C3A] text-[11px] font-bold text-[#0066FF] dark:text-[#FFA000] tabular-nums">{{ $colTasks->count() }}</span>
                </div>

                <div class="space-y-2.5">
                    @foreach ($colTasks as $task)
                        <div draggable="true" ondragstart="dragP2Card(event, {{ $task->id }})" onclick="openP2TaskDrawer({{ $task->id }})"
                            class="p-3.5 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800 hover:border-[#0066FF] space-y-2.5 text-xs cursor-pointer transition">
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-bold text-[#0B132B] dark:text-white leading-snug">{{ $task->title }}</p>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold shrink-0 {{ $task->priority === 'Urgent' ? 'bg-rose-500/15 text-rose-600' : 'bg-[#0066FF]/10 text-[#0066FF] dark:text-[#FFA000]' }}">{{ $task->priority }}</span>
                            </div>
                            @if ($task->project_group)
                                <span class="inline-block px-2 py-0.5 rounded bg-white dark:bg-[#0B132B] text-[10px] font-semibold text-[#475569] dark:text-slate-300">{{ $task->project_group }}</span>
                            @endif
                            <div class="w-full h-1.5 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                                <div class="h-full bg-[#0066FF]" style="width: {{ $task->progressPercent() }}%"></div>
                            </div>
                            <div class="flex items-center justify-between text-[11px] text-[#475569] dark:text-slate-400 tabular-nums">
                                <span class="truncate">{{ $task->assignee?->name ?? 'Belum ada PIC' }}</span>
                                <span class="flex items-center gap-2 shrink-0">
                                    @if ($task->comments_count > 0) <span>💬 {{ $task->comments_count }}</span> @endif
                                    @if ($task->assets_count > 0) <span>📎 {{ $task->assets_count }}</span> @endif
                                    @if ($task->due_date) <span>{{ $task->due_date->translatedFormat('d M') }}</span> @endif
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

{{-- TAB 3: LIST VIEW --}}
@elseif ($viewMode === 'list')
    <div class="aero-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-[#F8FAFC] dark:bg-[#111C3A] border-b border-slate-100 dark:border-slate-800 text-[11px] font-bold uppercase text-[#475569] dark:text-slate-400">
                        <th class="py-3.5 px-5">Tugas &amp; Proyek</th>
                        <th class="py-3.5 px-4">PIC</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4">Progres</th>
                        <th class="py-3.5 px-4">Jadwal</th>
                        <th class="py-3.5 px-5 text-right">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($tasks as $task)
                        <tr onclick="openP2TaskDrawer({{ $task->id }})" class="hover:bg-[#F0F5FF]/50 dark:hover:bg-white/[0.02] cursor-pointer">
                            <td class="py-3.5 px-5">
                                <p class="font-bold text-[#0B132B] dark:text-white">{{ $task->title }}</p>
                                <p class="text-[11px] text-[#0066FF] dark:text-[#FFA000]">{{ $task->project_group ?? '-' }}</p>
                            </td>
                            <td class="py-3.5 px-4 text-[#475569] dark:text-slate-300">{{ $task->assignee?->name ?? '-' }}</td>
                            <td class="py-3.5 px-4 font-semibold">{{ $task->status }}</td>
                            <td class="py-3.5 px-4 min-w-[120px]">
                                @php $p = $task->progressPercent(); @endphp
                                <div class="flex items-center gap-2"><div class="flex-1 h-1.5 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden"><div class="h-full bg-[#0066FF]" style="width: {{ $p }}%"></div></div><span class="tabular-nums font-bold">{{ $p }}%</span></div>
                            </td>
                            <td class="py-3.5 px-4 tabular-nums text-[#475569] dark:text-slate-400">{{ $task->start_date?->translatedFormat('d M') ?? '-' }} &ndash; {{ $task->due_date?->translatedFormat('d M') ?? '-' }}</td>
                            <td class="py-3.5 px-5 text-right text-[#0066FF] font-semibold">Buka &rarr;</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-400">Belum ada tugas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

{{-- TAB 4: INTERACTIVE MONU GANTT TIMELINE (Expandable Subtasks + Weekly Nav) --}}
@elseif ($viewMode === 'gantt')
    @php
        $ganttData = $tasks->map(fn ($t) => [
            'id' => $t->id,
            'title' => $t->title,
            'assignee' => $t->assignee?->name ?? 'Belum ada PIC',
            'status' => $t->status,
            'pct' => $t->progressPercent(),
            'start' => ($t->start_date ?? now())->format('Y-m-d'),
            'end' => ($t->due_date ?? now()->addDays(3))->format('Y-m-d'),
            'checklist' => array_values($t->checklist ?? []),
        ])->values()->all();
    @endphp
    <div class="aero-card overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Gantt Chart &amp; Expandable Subtasks</h2>
            <div class="flex items-center gap-2 text-xs font-semibold">
                <button type="button" onclick="shiftP2Gantt(-7)" class="px-3 py-1.5 rounded-lg bg-[#F0F5FF] dark:bg-[#111C3A] cursor-pointer">&larr; 1 Mgg</button>
                <button type="button" onclick="resetP2Gantt()" class="px-3 py-1.5 rounded-lg bg-[#0066FF] text-white cursor-pointer">Hari Ini</button>
                <button type="button" onclick="shiftP2Gantt(7)" class="px-3 py-1.5 rounded-lg bg-[#F0F5FF] dark:bg-[#111C3A] cursor-pointer">1 Mgg &rarr;</button>
            </div>
        </div>
        <div class="overflow-x-auto"><div id="p2GanttGrid" class="min-w-[860px]"></div></div>
    </div>

    <script>
    (function () {
        const tasks = @json($ganttData);
        const expanded = new Set();
        let startWin = new Date(); startWin.setHours(0,0,0,0); startWin.setDate(startWin.getDate() - 3);
        const dayNames = ['Min','Sen','Sel','Rab','Kam','Jum','Sab'];
        const parse = (s) => { const [y,m,d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (m) => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[m]));

        function render() {
            const box = document.getElementById('p2GanttGrid');
            const today = new Date(); today.setHours(0,0,0,0);
            const days = Array.from({ length: 14 }, (_, i) => { const d = new Date(startWin); d.setDate(startWin.getDate() + i); return d; });
            const todayIdx = Math.round((today - days[0]) / 86400000);
            const todayLine = (todayIdx >= 0 && todayIdx < 14) ? `<div class="absolute top-0 bottom-0 w-0.5 bg-rose-500/80 z-20 pointer-events-none" style="left:${((todayIdx+0.5)/14)*100}%"></div>` : '';

            let html = `<div class="grid grid-cols-[260px_1fr] bg-[#F8FAFC] dark:bg-[#111C3A] border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-[#475569] dark:text-slate-400">
                <div class="px-4 py-3 border-r border-slate-200 dark:border-slate-800 uppercase">Tugas &amp; Subtugas</div>
                <div class="grid" style="grid-template-columns:repeat(14,minmax(0,1fr))">${days.map((d) => `<div class="py-2 text-center border-r last:border-r-0 border-slate-200/70 dark:border-slate-800 ${d.getTime()===today.getTime()?'bg-[#0066FF]/15 text-[#0066FF] dark:text-[#FFA000]':''}"><div>${dayNames[d.getDay()]}</div><div>${d.getDate()}</div></div>`).join('')}</div>
            </div>`;

            html += tasks.map((t) => {
                const s = parse(t.start), e = parse(t.end);
                const offS = Math.max(0, Math.min(13, Math.round((s - days[0]) / 86400000)));
                const offE = Math.max(offS, Math.min(13, Math.round((e - days[0]) / 86400000)));
                const left = (offS / 14) * 100, width = Math.max(((offE - offS + 1) / 14) * 100, 100 / 14);
                const clr = t.status === 'Selesai' ? 'bg-emerald-500 text-white' : (t.status === 'Review' ? 'bg-[#FFA000] text-[#0B132B]' : (t.status === 'Dikerjakan' ? 'bg-[#0066FF] text-white' : 'bg-slate-400 text-white'));
                const hasSub = t.checklist && t.checklist.length > 0;
                const isExp = expanded.has(t.id);

                let row = `<div class="grid grid-cols-[260px_1fr] border-b border-slate-100 dark:border-slate-800/80 text-xs">
                    <div class="px-4 py-3 border-r border-slate-200/70 dark:border-slate-800 flex items-center gap-2 min-w-0">
                        ${hasSub ? `<button type="button" onclick="toggleP2Gantt(${t.id})" class="w-5 h-5 rounded hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer shrink-0">${isExp ? '▾' : '▸'}</button>` : '<span class="w-5 shrink-0"></span>'}
                        <button type="button" onclick="openP2TaskDrawer(${t.id})" class="text-left min-w-0 flex-1 cursor-pointer">
                            <p class="font-bold text-[#0B132B] dark:text-white truncate hover:text-[#0066FF]">${esc(t.title)}</p>
                            <p class="text-[10px] text-slate-400 truncate">${esc(t.assignee)} &bull; ${t.pct}%</p>
                        </button>
                    </div>
                    <div class="relative py-2.5">${todayLine}
                        <button type="button" onclick="openP2TaskDrawer(${t.id})" style="left:${left}%;width:${width}%"
                            class="relative z-10 h-7 px-2.5 rounded-lg ${clr} text-[11px] font-bold flex items-center justify-between shadow-xs cursor-pointer overflow-hidden whitespace-nowrap">
                            <span class="truncate">${esc(t.title)}</span><span class="text-[10px] ml-2">${t.pct}%</span>
                        </button>
                    </div>
                </div>`;

                if (hasSub && isExp) {
                    row += t.checklist.map((sub, i) => `<div class="grid grid-cols-[260px_1fr] border-b border-slate-100/60 dark:border-slate-800/50 bg-[#F8FAFC] dark:bg-[#111C3A]/50 text-[11px]">
                        <div class="pl-11 pr-4 py-2 border-r border-slate-200/70 dark:border-slate-800 ${sub.done ? 'line-through text-slate-400' : 'text-[#475569] dark:text-slate-300'} truncate">${sub.done ? '✓' : '○'} ${i+1}. ${esc(sub.text)}</div>
                        <div class="relative py-2">${todayLine}<div style="left:${left}%;width:${Math.max(width*0.75, 100/14)}%" class="relative z-10 h-3.5 rounded ${sub.done ? 'bg-emerald-500/40' : 'bg-[#0066FF]/25'}"></div></div>
                    </div>`).join('');
                }
                return row;
            }).join('');
            box.innerHTML = html;
        }

        window.shiftP2Gantt = (d) => { startWin.setDate(startWin.getDate() + d); render(); };
        window.resetP2Gantt = () => { startWin = new Date(); startWin.setHours(0,0,0,0); startWin.setDate(startWin.getDate() - 3); render(); };
        window.toggleP2Gantt = (id) => { expanded.has(id) ? expanded.delete(id) : expanded.add(id); render(); };
        render();
    })();
    </script>

{{-- TAB 5: MONU ASSETS LIBRARY --}}
@else
    <div class="aero-card overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Pustaka Aset &amp; File Divisi</h2>
                <p class="text-xs text-[#475569] dark:text-slate-400">Semua SOP, desain, dan lampiran tugas tersimpan rapi di sini (maks. 10 MB/file).</p>
            </div>
            @if ($activeDept)
                <form method="POST" action="{{ route('projects.assets.store') }}" enctype="multipart/form-data" class="flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="department_id" value="{{ $activeDept->id }}">
                    <input type="text" name="title" placeholder="Judul file (opsional)" class="aero-input px-3 py-2 text-xs w-44">
                    <label class="px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold cursor-pointer">
                        + Unggah Aset
                        <input type="file" name="file" required class="hidden" onchange="this.form.submit()" accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt,.zip">
                    </label>
                </form>
            @endif
        </div>

        <div class="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            @forelse ($assets as $asset)
                <div class="rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-[#F8FAFC] dark:bg-[#111C3A] overflow-hidden flex flex-col justify-between text-xs">
                    <div class="h-28 bg-slate-100 dark:bg-[#070B18] flex items-center justify-center overflow-hidden">
                        @if ($asset->isImage())
                            <img src="{{ route('projects.assets.download', ['asset' => $asset, 'inline' => 1]) }}" class="w-full h-full object-cover">
                        @else
                            <span class="px-3 py-1 rounded-lg bg-[#0066FF]/15 text-[#0066FF] dark:text-[#FFA000] font-extrabold uppercase">{{ $asset->category }}</span>
                        @endif
                    </div>
                    <div class="p-3.5 space-y-1.5">
                        <p class="font-bold text-[#0B132B] dark:text-white truncate">{{ $asset->title }}</p>
                        <p class="text-[11px] text-slate-400 truncate">{{ $asset->formattedSize() }} &bull; {{ $asset->uploader?->name }}</p>
                        <div class="pt-2 border-t border-slate-200/70 dark:border-slate-800 flex items-center justify-between">
                            <a href="{{ route('projects.assets.download', $asset) }}" class="text-[#0066FF] font-semibold hover:underline">Unduh</a>
                            <form method="POST" action="{{ route('projects.assets.destroy', $asset) }}" onsubmit="return confirm('Hapus file ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-rose-500 font-semibold cursor-pointer">Hapus</button>
                            </form>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-span-full py-10 text-center text-xs text-slate-400">Belum ada file aset di divisi ini.</div>
            @endforelse
        </div>
    </div>
@endif

{{-- Create Task Modal --}}
@if ($activeDept)
<div id="newTaskModal" class="fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="aero-card w-full max-w-lg shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">Tambah Tugas Proyek — {{ $activeDept->name }}</h3>
            <button type="button" onclick="document.getElementById('newTaskModal').classList.add('hidden')" class="text-slate-400 cursor-pointer">&times;</button>
        </div>
        <form method="POST" action="{{ route('projects.tasks.store') }}" class="p-5 space-y-3 text-xs">
            @csrf
            <input type="hidden" name="department_id" value="{{ $activeDept->id }}">
            <div>
                <label class="font-semibold text-[#475569] dark:text-slate-300">Judul Tugas *</label>
                <input type="text" name="title" required class="aero-input w-full px-3.5 py-2 mt-1">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="font-semibold text-[#475569] dark:text-slate-300">Grup Proyek</label><input type="text" name="project_group" placeholder="cth. Sprint Q4" class="aero-input w-full px-3 py-2 mt-1"></div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">PIC</label>
                    <select name="assigned_to" class="aero-input w-full px-3 py-2 mt-1">
                        <option value="">Pilih Anggota</option>
                        @foreach ($members as $m) <option value="{{ $m->id }}">{{ $m->name }}</option> @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Prioritas</label>
                    <select name="priority" class="aero-input w-full px-3 py-2 mt-1"><option value="Normal">Normal</option><option value="Tinggi">Tinggi</option><option value="Urgent">Urgent</option></select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Status</label>
                    <select name="status" class="aero-input w-full px-3 py-2 mt-1"><option value="Belum Mulai">Belum Mulai</option><option value="Dikerjakan">Dikerjakan</option><option value="Review">Review</option><option value="Selesai">Selesai</option></select>
                </div>
                <div><label class="font-semibold text-[#475569] dark:text-slate-300">Mulai</label><input type="date" name="start_date" value="{{ now()->toDateString() }}" class="aero-input w-full px-3 py-2 mt-1 dark:[color-scheme:dark]"></div>
                <div><label class="font-semibold text-[#475569] dark:text-slate-300">Deadline</label><input type="date" name="due_date" value="{{ now()->addDays(4)->toDateString() }}" class="aero-input w-full px-3 py-2 mt-1 dark:[color-scheme:dark]"></div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Dependensi (Menunggu Tugas)</label>
                    <select name="depends_on_task_id" class="aero-input w-full px-3 py-2 mt-1">
                        <option value="">Tidak ada dependensi</option>
                        @foreach ($tasks as $pt) <option value="{{ $pt->id }}">{{ $pt->title }}</option> @endforeach
                    </select>
                </div>
                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center gap-2 font-semibold text-[#0B132B] dark:text-slate-200 cursor-pointer">
                        <input type="checkbox" name="is_milestone" value="1" class="rounded border-slate-300 text-[#0066FF]">
                        <span>◆ Tandai sebagai Milestone</span>
                    </label>
                </div>
            </div>
            <div><label class="font-semibold text-[#475569] dark:text-slate-300">Subtugas (1 baris = 1 item)</label><textarea name="checklist_text" rows="2" class="aero-input w-full px-3 py-2 mt-1"></textarea></div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('newTaskModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold cursor-pointer">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Tugas</button>
            </div>
        </form>
    </div>
</div>
@endif

@include('portals.projects.task-drawer')

<script>
    let __draggedP2 = null;
    function dragP2Card(e, id) { __draggedP2 = id; }
    async function dropP2Card(e, col) {
        e.preventDefault();
        col.classList.remove('ring-2','ring-[#0066FF]/50');
        if (!__draggedP2) return;
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const res = await fetch(`/projects/tasks/${__draggedP2}/status`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ status: col.dataset.status }),
        });
        __draggedP2 = null;
        if (res.ok) window.location.reload();
    }
</script>
@endsection
