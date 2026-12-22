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

        <x-dashboard.kpi-grid :cols="4">
            <x-dashboard.kpi-primary
                label="Komitmen Payroll Bulanan"
                :value="'Rp ' . number_format($totalPayrollEstimate / 1000000, 1, ',', '.') . ' Jt'"
                icon="wallet"
                accent="purple"
                description="Estimasi gaji pokok aktif"
                :href="route('app.payroll.index')"
            />
            <x-dashboard.kpi-progress
                label="Karyawan Aktif / Kuota"
                :actual="$employees->count()"
                :target="$tenant->max_employees"
                unit="staf"
                variant="linear"
                accent="blue"
                icon="users"
                :href="route('app.employees.index')"
                empty-label="Kuota karyawan belum diatur"
            />
            <x-dashboard.kpi-progress
                label="Rata-rata KPI Perusahaan"
                :actual="$departments->count() ? ($roleData['avgKpi'] ?? 0) : null"
                :target="$departments->count() ? 100 : null"
                unit="poin"
                variant="circular"
                accent="green"
                icon="trending-up"
                :href="route('app.roles')"
                empty-label="Belum ada data departemen"
            />
            @php $ownerPending = ($roleData['pendingOwnerPayrolls']?->count() ?? 0) + ($roleData['unpaidInvoicesCount'] ?? 0); @endphp
            <x-dashboard.kpi-standard
                label="Keputusan Payroll / Tagihan"
                :value="$ownerPending . ' Item'"
                icon="check-circle-2"
                :accent="$ownerPending > 0 ? 'orange' : 'green'"
                :status="$ownerPending > 0 ? 'Menunggu Persetujuan' : 'Terkendali'"
                :href="route('app.billing.index')"
            />
        </x-dashboard.kpi-grid>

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

        <x-dashboard.kpi-grid :cols="4">
            <x-dashboard.kpi-primary
                label="Total Karyawan Aktif"
                :value="$employees->count()"
                icon="users"
                accent="blue"
                description="Personel aktif dalam cakupan tenant"
                :href="route('app.employees.index')"
            />
            <x-dashboard.kpi-standard
                label="Menunggu Final HR"
                :value="$roleData['pendingHrApprovals'] ?? 0"
                icon="clock"
                :accent="($roleData['pendingHrApprovals'] ?? 0) > 0 ? 'orange' : 'green'"
                description="Cuti, lembur & koreksi absensi"
                :href="route('app.approvals.index')"
            />
            <x-dashboard.kpi-standard
                label="Kandidat Aktif ATS"
                :value="$roleData['activeApplicants'] ?? 0"
                icon="briefcase"
                accent="blue"
                description="Pipeline rekrutmen & asesmen"
                :href="route('app.recruitment.index')"
            />
            <x-dashboard.kpi-standard
                label="Tugas HR Staff Perlu Review"
                :value="$roleData['hrTasksToReview']?->count() ?? 0"
                icon="clipboard-check"
                accent="purple"
                description="Supervisi operasional HR Staff"
                :href="route('hr.workspace')"
            />
        </x-dashboard.kpi-grid>

        <x-dashboard.kpi-grid :cols="3">
            <x-dashboard.kpi-progress
                label="Kehadiran Hari Ini"
                :actual="$roleData['attendanceTodayCount'] ?? 0"
                :target="$employees->count()"
                unit="staf"
                variant="linear"
                accent="green"
                icon="user-check"
                empty-label="Belum ada karyawan aktif"
            />
            <x-dashboard.kpi-standard
                label="Onboarding &amp; Pre-Boarding"
                :value="$roleData['onboardingProgressCount'] ?? 0"
                icon="user-plus"
                accent="cyan"
                description="Karyawan tahap Pre-Boarding / Probation"
                :href="route('app.recruitment.index')"
            />
            <x-dashboard.kpi-standard
                label="Kontrak Berakhir (&le; 30 Hari)"
                :value="$roleData['expiringContractsCount'] ?? 0"
                icon="file-text"
                :accent="($roleData['expiringContractsCount'] ?? 0) > 0 ? 'orange' : 'green'"
                description="Perlu tinjauan perpanjangan"
                :href="route('app.employees.index')"
            />
        </x-dashboard.kpi-grid>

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

        <x-dashboard.kpi-grid :cols="4">
            <x-dashboard.kpi-primary
                label="Estimasi Gaji Pokok"
                :value="'Rp ' . number_format($totalPayrollEstimate / 1000000, 1, ',', '.') . ' Jt'"
                icon="wallet"
                accent="purple"
                description="Komitmen payroll periode aktif"
                :href="route('app.payroll.index')"
            />
            <x-dashboard.kpi-standard
                label="Klaim Menunggu Proses"
                :value="$roleData['pendingClaims']?->count() ?? 0"
                icon="receipt"
                :accent="($roleData['pendingClaims']?->count() ?? 0) > 0 ? 'orange' : 'green'"
                description="Antrean reimbursement karyawan"
                :href="route('app.approvals.index', ['tab' => 'claims'])"
            />
            <x-dashboard.kpi-standard
                label="Belum Ada No. Rekening"
                :value="($roleData['missingBankCount'] ?? 0) . ' Staf'"
                icon="credit-card"
                :accent="($roleData['missingBankCount'] ?? 0) > 0 ? 'red' : 'green'"
                :status="($roleData['missingBankCount'] ?? 0) > 0 ? 'Perlu Lengkapi' : 'Lengkap'"
            />
            <x-dashboard.kpi-standard
                label="Tagihan SaaS Belum Lunas"
                :value="($roleData['unpaidInvoices']?->count() ?? 0) . ' Invoice'"
                icon="alert-triangle"
                :accent="(($roleData['unpaidInvoices']?->count() ?? 0) + ($roleData['failedTransfersCount'] ?? 0)) > 0 ? 'orange' : 'green'"
                :description="'Transfer gagal: ' . ($roleData['failedTransfersCount'] ?? 0) . ' • Menunggu Owner: ' . ($roleData['pendingApprovalPayrollsCount'] ?? 0)"
                :href="route('app.billing.index')"
            />
        </x-dashboard.kpi-grid>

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

        <x-dashboard.kpi-grid :cols="4">
            <x-dashboard.kpi-primary
                label="Anggota Divisi"
                :value="$employees->count()"
                icon="users"
                accent="blue"
                description="Tim aktif dalam cakupan divisi"
                :href="route('tasks.index', ['view' => 'team'])"
            />
            <x-dashboard.kpi-progress
                label="Hadir Hari Ini"
                :actual="$roleData['teamAttendanceToday'] ?? 0"
                :target="$employees->count()"
                unit="staf"
                variant="circular"
                accent="green"
                icon="user-check"
                empty-label="Belum ada anggota divisi"
            />
            <x-dashboard.kpi-standard
                label="Approval L1 Menunggu"
                :value="$roleData['pendingL1'] ?? 0"
                icon="check-circle-2"
                :accent="($roleData['pendingL1'] ?? 0) > 0 ? 'orange' : 'green'"
                description="Cuti & klaim bawahan langsung"
                :href="route('app.approvals.index')"
            />
            <x-dashboard.kpi-standard
                label="Work Request Masuk"
                :value="$roleData['incomingWorkRequests']?->count() ?? 0"
                icon="arrow-left-right"
                accent="purple"
                :description="'Tugas tim overdue: ' . ($roleData['overdueTeamTasksCount'] ?? 0)"
                :href="route('work-requests.index', ['box' => 'incoming'])"
            />
        </x-dashboard.kpi-grid>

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

        <x-dashboard.kpi-grid :cols="4">
            <x-dashboard.kpi-progress
                label="Output / Target Shift"
                :actual="$plan ? $actualOut : null"
                :target="$plan?->target_output"
                unit="unit"
                variant="linear"
                accent="cyan"
                icon="factory"
                :href="route('factory.monitoring')"
                empty-label="Target shift belum ditetapkan"
            />
            <x-dashboard.kpi-standard
                label="Kendala Terbuka"
                :value="$roleData['openFactoryIssues']?->count() ?? 0"
                icon="wrench"
                :accent="($roleData['openFactoryIssues']?->count() ?? 0) > 0 ? 'orange' : 'green'"
                :description="'Downtime hari ini: ' . ($roleData['totalDowntimeToday'] ?? 0) . ' menit'"
                :href="route('factory.checklist')"
            />
            <x-dashboard.kpi-standard
                label="Insiden K3 Aktif"
                :value="$roleData['openSafetyIncidents'] ?? 0"
                icon="shield-alert"
                :accent="($roleData['openSafetyIncidents'] ?? 0) > 0 ? 'red' : 'green'"
                :status="($roleData['openSafetyIncidents'] ?? 0) > 0 ? 'Prioritas Keselamatan' : 'Aman'"
                :href="route('factory.safety')"
            />
            <x-dashboard.kpi-standard
                label="Status Handover Terakhir"
                :value="$roleData['latestHandover']?->status ?? 'Belum Ada'"
                icon="repeat"
                :accent="$roleData['latestHandover'] ? 'green' : 'slate'"
                description="Serah terima antar shift"
                :href="route('factory.handover')"
            />
        </x-dashboard.kpi-grid>
    </div>

{{-- 6. HR STAFF: Dedicated Operational HR Workspace Dashboard (7K.11) --}}
@elseif ($roleSlug === 'hr_staff')
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">HR Operations &amp; Administration</span>
                <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">HR Staff Dashboard — {{ $user->name }}</h1>
                <p class="text-sm text-[#475569] dark:text-slate-400">Kelola administrasi karyawan, verifikasi dokumen onboarding, koreksi absensi &amp; tugas operasional HR.</p>
            </div>
            <div class="flex flex-wrap gap-2 text-xs">
                <a href="{{ route('hr.workspace') }}" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-semibold">Buka HR Workspace</a>
                <a href="{{ route('app.recruitment.index') }}" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold">Rekrutmen</a>
            </div>
        </div>

        <x-dashboard.kpi-grid :cols="4">
            <x-dashboard.kpi-primary
                label="Tugas Operasional HR"
                :value="$roleData['hrOpsTasks']?->count() ?? 0"
                icon="clipboard-list"
                accent="blue"
                description="Tugas aktif di HR Workspace"
                :href="route('hr.workspace')"
            />
            <x-dashboard.kpi-standard
                label="Dokumen Onboarding Pending"
                :value="$roleData['pendingOnboardingDocs'] ?? 0"
                icon="file-check"
                :accent="($roleData['pendingOnboardingDocs'] ?? 0) > 0 ? 'orange' : 'green'"
                description="Menunggu verifikasi berkas"
                :href="route('app.recruitment.index')"
            />
            <x-dashboard.kpi-standard
                label="Koreksi Absensi Menunggu"
                :value="$roleData['pendingAttendanceCorrections'] ?? 0"
                icon="calendar-clock"
                :accent="($roleData['pendingAttendanceCorrections'] ?? 0) > 0 ? 'orange' : 'green'"
                description="Antrean administrasi absensi"
                :href="route('app.approvals.index')"
            />
            <x-dashboard.kpi-standard
                label="Tugas Overdue"
                :value="$roleData['overdueTasksCount'] ?? 0"
                icon="alert-triangle"
                :accent="($roleData['overdueTasksCount'] ?? 0) > 0 ? 'red' : 'green'"
                :status="($roleData['overdueTasksCount'] ?? 0) > 0 ? 'Perlu Tindakan' : 'Tepat Waktu'"
                :href="route('hr.workspace')"
            />
        </x-dashboard.kpi-grid>

        <div class="aero-card p-5 space-y-3 text-xs">
            <div class="flex justify-between items-center">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Daftar Tugas HR Operasional Aktif</h2>
                <a href="{{ route('hr.workspace') }}" class="text-[#0066FF] font-semibold hover:underline">Kelola di HR Workspace &rarr;</a>
            </div>
            @forelse ($roleData['hrOpsTasks'] ?? [] as $task)
                <div class="p-3 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] flex justify-between items-center gap-2">
                    <div>
                        <p class="font-bold text-[#0B132B] dark:text-white">{{ $task->title }}</p>
                        <p class="text-[11px] text-slate-400">Prioritas: {{ $task->priority ?? 'Normal' }} @if($task->due_date) &bull; Tenggat {{ $task->due_date->format('d M Y') }} @endif</p>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full bg-blue-500/15 text-blue-700 dark:text-blue-300 font-bold">{{ $task->status }}</span>
                </div>
            @empty
                <p class="text-slate-400 py-4 text-center">Semua tugas operasional HR telah selesai.</p>
            @endforelse
        </div>
    </div>

{{-- 7. FALLBACK / CUSTOM MANAGEMENT ROLES --}}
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
