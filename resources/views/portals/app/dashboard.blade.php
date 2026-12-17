@extends('layouts.app')

@section('title', 'Dashboard — AEROHR v3')

@section('content')
{{-- 1. OWNER / DIRECTOR: Executive Monitoring & Strategic Decision Dashboard (No Daily Clutter) --}}
@if ($roleSlug === 'owner')
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Executive Monitoring &amp; Decision Center</span>
                <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Ringkasan Eksekutif — {{ $tenant->name }}</h1>
                <p class="text-sm text-[#475569] dark:text-slate-400">Fokus pemantauan performa lintas divisi, persetujuan strategis &amp; kontrol perusahaan.</p>
            </div>
            <div class="flex flex-wrap gap-2 text-xs">
                <a href="{{ route('hris.suite', ['tab' => 'org-chart']) }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold hover:bg-white dark:hover:bg-slate-800">Org Chart</a>
                <a href="{{ route('app.integrations.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold hover:bg-white dark:hover:bg-slate-800">Integrasi</a>
                <a href="{{ route('app.billing.index') }}" class="px-3.5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold">Billing SaaS</a>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="aero-card p-5">
                <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Karyawan Aktif / Kuota</p>
                <p class="text-2xl font-extrabold text-[#0B132B] dark:text-white mt-1 tabular-nums">{{ $employees->count() }} <span class="text-sm font-medium text-slate-400">/ {{ $tenant->max_employees }}</span></p>
            </div>
            <div class="aero-card p-5">
                <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Komitmen Payroll Bulanan</p>
                <p class="text-2xl font-extrabold text-[#0066FF] mt-1 tabular-nums">Rp {{ number_format($totalPayrollEstimate / 1000000, 1, ',', '.') }} Jt</p>
            </div>
            <div class="aero-card p-5">
                <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Rata-rata KPI Perusahaan</p>
                <p class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 tabular-nums">{{ $roleData['avgKpi'] ?? 0 }}%</p>
            </div>
            <div class="aero-card p-5">
                <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Keputusan Payroll / Tagihan</p>
                <p class="text-2xl font-extrabold text-[#FFA000] mt-1 tabular-nums">{{ ($roleData['pendingOwnerPayrolls']?->count() ?? 0) + ($roleData['unpaidInvoicesCount'] ?? 0) }} Item</p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 text-xs">
            <div class="lg:col-span-7 aero-card p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Skor Kesehatan &amp; KPI Lintas Divisi</h2>
                    <a href="{{ route('app.roles') }}" class="text-[#0066FF] font-semibold hover:underline">Kelola Organisasi &rarr;</a>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($departments as $dept)
                        <div class="py-3 flex items-center justify-between">
                            <div>
                                <p class="font-bold text-[#0B132B] dark:text-white">{{ $dept->name }}</p>
                                <p class="text-[11px] text-slate-400">{{ $dept->users_count }} personel &bull; Mode {{ $dept->isFieldMode() ? 'Pabrik / Lapangan' : 'Perkantoran' }}</p>
                            </div>
                            <span class="px-3 py-1 rounded-full font-extrabold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">{{ $dept->kpi_score }}%</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="lg:col-span-5 aero-card p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Audit Log &amp; Kontrol Terbaru</h2>
                    <a href="{{ route('app.settings.index') }}" class="text-[#0066FF] font-semibold hover:underline">Semua Audit &rarr;</a>
                </div>
                <div class="space-y-2">
                    @forelse ($roleData['recentAudits'] ?? [] as $aud)
                        <div class="p-2.5 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A]">
                            <p class="font-bold text-[#0B132B] dark:text-white">{{ $aud->action }} — {{ $aud->target_label }}</p>
                            <p class="text-[11px] text-slate-400">{{ $aud->user?->name ?? 'Sistem' }} &bull; {{ $aud->created_at->diffForHumans() }}</p>
                        </div>
                    @empty
                        <p class="text-slate-400 py-4 text-center">Belum ada catatan audit terbaru.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

{{-- 2. HR MANAGER: HR Governance, Approvals & HR Staff Review Dashboard --}}
@elseif ($roleSlug === 'hr_manager')
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">HR Governance &amp; Operations</span>
                <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">HR Dashboard — {{ $user->name }}</h1>
                <p class="text-sm text-[#475569] dark:text-slate-400">Pantau approval final HR, supervisi tugas HR Staff, rekrutmen AI, dokumen sensitif &amp; sertifikasi.</p>
            </div>
            <div class="flex flex-wrap gap-2 text-xs">
                <a href="{{ route('hr.workspace') }}" class="px-3.5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold">Review HR Staff</a>
                <a href="{{ route('hris.suite', ['tab' => 'documents']) }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold">Dokumen &amp; Policy</a>
                <a href="{{ route('app.offboarding.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold">Offboarding</a>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Total Karyawan Aktif</p><p class="text-2xl font-extrabold mt-1 tabular-nums">{{ $employees->count() }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Menunggu Final HR</p><p class="text-2xl font-extrabold text-[#FFA000] mt-1 tabular-nums">{{ $roleData['pendingHrApprovals'] ?? 0 }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Kandidat Aktif ATS</p><p class="text-2xl font-extrabold text-[#0066FF] mt-1 tabular-nums">{{ $roleData['activeApplicants'] ?? 0 }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Tugas HR Staff Perlu Review</p><p class="text-2xl font-extrabold text-purple-600 mt-1 tabular-nums">{{ $roleData['hrTasksToReview']?->count() ?? 0 }}</p></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 text-xs">
            <div class="aero-card p-5 space-y-3">
                <div class="flex justify-between items-center"><h2 class="text-sm font-bold">Tugas HR Staff Menunggu Review</h2><a href="{{ route('hr.workspace') }}" class="text-[#0066FF] font-semibold">Buka HR Workspace &rarr;</a></div>
                @forelse ($roleData['hrTasksToReview'] ?? [] as $ht)
                    <div class="p-3 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] flex justify-between items-center">
                        <div><p class="font-bold">{{ $ht->title }}</p><p class="text-[11px] text-slate-400">PIC: {{ $ht->assignee?->name }}</p></div>
                        <span class="px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-600 font-bold">Review</span>
                    </div>
                @empty
                    <p class="text-slate-400 py-4 text-center">Semua tugas HR Staff sudah direview.</p>
                @endforelse
            </div>
            <div class="aero-card p-5 space-y-3">
                <div class="flex justify-between items-center"><h2 class="text-sm font-bold">Sertifikasi Akan Kadaluarsa (&le; 30 Hari)</h2><a href="{{ route('hris.suite', ['tab' => 'certifications']) }}" class="text-[#0066FF] font-semibold">Kelola Sertifikasi &rarr;</a></div>
                @forelse ($roleData['expiringCerts'] ?? [] as $cert)
                    <div class="p-3 rounded-xl bg-amber-500/10 flex justify-between items-center">
                        <div><p class="font-bold">{{ $cert->title }}</p><p class="text-[11px] text-slate-500">{{ $cert->employee?->name }}</p></div>
                        <span class="font-bold text-amber-700">{{ $cert->expires_at?->format('d M Y') }}</span>
                    </div>
                @empty
                    <p class="text-slate-400 py-4 text-center">Tidak ada sertifikasi yang segera kadaluarsa.</p>
                @endforelse
            </div>
        </div>
    </div>

{{-- 3. FINANCE & PAYROLL: Payroll Control, Claims & SaaS Billing Dashboard --}}
@elseif ($roleSlug === 'finance_payroll')
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-emerald-600">Finance &amp; Payroll Control</span>
                <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Finance Dashboard — {{ $user->name }}</h1>
                <p class="text-sm text-[#475569] dark:text-slate-400">Kontrol penggajian, rekonsiliasi rekening bank, pencairan klaim &amp; tagihan SaaS.</p>
            </div>
            <div class="flex gap-2 text-xs">
                <a href="{{ route('app.payroll.index') }}" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-semibold">Kelola Payroll</a>
                <a href="{{ route('app.billing.index') }}" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold">Tagihan SaaS</a>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Estimasi Gaji Pokok</p><p class="text-2xl font-extrabold text-[#0066FF] mt-1 tabular-nums">Rp {{ number_format($totalPayrollEstimate / 1000000, 1, ',', '.') }} Jt</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Klaim Menunggu Proses</p><p class="text-2xl font-extrabold text-[#FFA000] mt-1 tabular-nums">{{ $roleData['pendingClaims']?->count() ?? 0 }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Belum Ada No. Rekening</p><p class="text-2xl font-extrabold {{ ($roleData['missingBankCount'] ?? 0) > 0 ? 'text-rose-600' : 'text-emerald-600' }} mt-1 tabular-nums">{{ $roleData['missingBankCount'] ?? 0 }} Staf</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Tagihan SaaS Belum Lunas</p><p class="text-2xl font-extrabold mt-1 tabular-nums">{{ $roleData['unpaidInvoices']?->count() ?? 0 }} Invoice</p></div>
        </div>

        <div class="aero-card p-5 space-y-3 text-xs">
            <div class="flex justify-between items-center"><h2 class="text-sm font-bold">Antrean Klaim &amp; Reimbursement</h2><a href="{{ route('app.approvals.index', ['tab' => 'claims']) }}" class="text-[#0066FF] font-semibold">Proses Klaim &rarr;</a></div>
            @forelse ($roleData['pendingClaims'] ?? [] as $cl)
                <div class="p-3 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] flex justify-between items-center">
                    <div><p class="font-bold">{{ $cl->user?->name }} — {{ $cl->category }}</p><p class="text-[11px] text-slate-400">{{ $cl->description }}</p></div>
                    <strong class="text-[#0066FF]">Rp {{ number_format($cl->amount, 0, ',', '.') }}</strong>
                </div>
            @empty
                <p class="text-slate-400 py-4 text-center">Tidak ada klaim yang menunggu pencairan.</p>
            @endforelse
        </div>
    </div>

{{-- 4. MANAGER KANTOR: Office Team Operations, Tasks & Work Requests Dashboard --}}
@elseif ($roleSlug === 'office_manager')
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-purple-600">Team Operations • {{ $user->department?->name }}</span>
                <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Team Dashboard — {{ $user->name }}</h1>
                <p class="text-sm text-[#475569] dark:text-slate-400">Kelola tugas tim, approval L1 bawahan langsung, work request lintas divisi &amp; KPI.</p>
            </div>
            <div class="flex gap-2 text-xs">
                <a href="{{ route('tasks.index', ['view' => 'team']) }}" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-semibold">Team Tasks</a>
                <a href="{{ route('projects.index') }}" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold">Projects</a>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Anggota Divisi</p><p class="text-2xl font-extrabold mt-1 tabular-nums">{{ $employees->count() }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Hadir Hari Ini</p><p class="text-2xl font-extrabold text-emerald-600 mt-1 tabular-nums">{{ $roleData['teamAttendanceToday'] ?? 0 }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Approval L1 Menunggu</p><p class="text-2xl font-extrabold text-[#FFA000] mt-1 tabular-nums">{{ $roleData['pendingL1'] ?? 0 }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Work Request Masuk</p><p class="text-2xl font-extrabold text-[#0066FF] mt-1 tabular-nums">{{ $roleData['incomingWorkRequests']?->count() ?? 0 }}</p></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 text-xs">
            <div class="aero-card p-5 space-y-2.5">
                <div class="flex justify-between"><h2 class="text-sm font-bold">Tugas Tim Aktif</h2><a href="{{ route('tasks.index', ['view' => 'team']) }}" class="text-[#0066FF] font-semibold">Lihat Semua &rarr;</a></div>
                @forelse ($roleData['teamTasks'] ?? [] as $t)
                    <div class="p-3 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] flex justify-between">
                        <div><p class="font-bold">{{ $t->title }}</p><p class="text-[11px] text-slate-400">PIC: {{ $t->assignee?->name ?? '-' }}</p></div>
                        <span class="font-semibold text-[#0066FF]">{{ $t->status }}</span>
                    </div>
                @empty
                    <p class="text-slate-400 py-4 text-center">Belum ada tugas tim aktif.</p>
                @endforelse
            </div>
            <div class="aero-card p-5 space-y-2.5">
                <div class="flex justify-between"><h2 class="text-sm font-bold">Work Request Lintas Divisi Masuk</h2><a href="{{ route('work-requests.index', ['box' => 'incoming']) }}" class="text-[#0066FF] font-semibold">Buka Tiket &rarr;</a></div>
                @forelse ($roleData['incomingWorkRequests'] ?? [] as $wr)
                    <div class="p-3 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] flex justify-between">
                        <div><p class="font-bold">{{ $wr->ticket_code }} — {{ $wr->title }}</p><p class="text-[11px] text-slate-400">Dari: {{ $wr->requesterDepartment?->name }}</p></div>
                        <span class="font-bold text-purple-600">{{ $wr->status }}</span>
                    </div>
                @empty
                    <p class="text-slate-400 py-4 text-center">Tidak ada work request masuk.</p>
                @endforelse
            </div>
        </div>
    </div>

{{-- 5. MANDOR PABRIK: Factory Shift, Output, K3 & Handover Dashboard --}}
@elseif ($roleSlug === 'factory_supervisor')
    @php
        $plan = $roleData['activeShiftPlan'] ?? null;
        $actualOut = $plan ? $plan->logs->sum('actual_output') : 0;
    @endphp
    <div class="space-y-5">
        <div class="rounded-2xl bg-gradient-to-br from-[#0B132B] to-[#0052CC] text-white p-6">
            <span class="text-[11px] font-bold uppercase tracking-wider text-[#FFA000]">Factory Shift Management • {{ $user->department?->name }}</span>
            <h1 class="text-2xl font-extrabold mt-1">Panel Mandor — {{ $user->name }}</h1>
            <p class="text-xs sm:text-sm text-blue-100 mt-1">Atur Rencana Shift &amp; SOP, review output operator, tindak lanjuti K3 &amp; serah terima shift.</p>
            <div class="flex flex-wrap gap-2 mt-4 text-xs">
                <a href="{{ route('factory.instructions') }}" class="px-4 py-2 rounded-xl bg-white text-[#0B132B] font-bold">Rencana &amp; SOP</a>
                <a href="{{ route('factory.checklist') }}" class="px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 font-semibold">Review Checklist</a>
                <a href="{{ route('factory.safety') }}" class="px-4 py-2 rounded-xl bg-rose-500 hover:bg-rose-600 font-bold">Laporan K3</a>
                <a href="{{ route('factory.handover') }}" class="px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 font-semibold">Handover Shift</a>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Output / Target Shift</p><p class="text-xl font-extrabold text-[#0066FF] mt-1 tabular-nums">{{ number_format($actualOut) }} / {{ number_format($plan?->target_output ?? 0) }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Kendala Terbuka</p><p class="text-2xl font-extrabold text-[#FFA000] mt-1 tabular-nums">{{ $roleData['openFactoryIssues']?->count() ?? 0 }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Insiden K3 Aktif</p><p class="text-2xl font-extrabold text-rose-600 mt-1 tabular-nums">{{ $roleData['openSafetyIncidents'] ?? 0 }}</p></div>
            <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Status Handover Terakhir</p><p class="text-sm font-extrabold text-emerald-600 mt-2">{{ $roleData['latestHandover']?->status ?? 'Belum Ada' }}</p></div>
        </div>
    </div>

{{-- 6. FALLBACK / HR STAFF / CUSTOM MANAGEMENT ROLES --}}
@else
    <div class="space-y-5">
        <div class="aero-card p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">{{ $user->roleLabel() }}</span>
                <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Selamat Datang, {{ $user->name }}</h1>
                <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kelola pekerjaan operasional harian sesuai hak akses &amp; cakupan role Anda.</p>
            </div>
            @if ($roleSlug === 'hr_staff')
                <a href="{{ route('hr.workspace') }}" class="px-5 py-2.5 rounded-xl bg-[#0066FF] text-white text-xs font-bold self-start">Buka HR Workspace &rarr;</a>
            @endif
        </div>
    </div>
@endif
@endsection
