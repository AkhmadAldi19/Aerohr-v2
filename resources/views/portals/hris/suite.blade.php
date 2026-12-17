@extends('layouts.app')

@section('title', 'HRIS Suite — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">AEROHR v3 • HRIS Governance Suite</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Struktur Organisasi, Dokumen, Kebijakan &amp; Sertifikasi</h1>
        </div>
        <div class="flex flex-wrap gap-1.5 p-1 rounded-xl bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-800 text-xs font-semibold">
            <a href="{{ route('hris.suite', ['tab' => 'org-chart']) }}" class="px-3 py-1.5 rounded-lg {{ $tab === 'org-chart' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Org Chart</a>
            <a href="{{ route('hris.suite', ['tab' => 'documents']) }}" class="px-3 py-1.5 rounded-lg {{ $tab === 'documents' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Dokumen &amp; Kontrak</a>
            @if ($canManageSensitiveHr)
                <a href="{{ route('hris.suite', ['tab' => 'leave-policies']) }}" class="px-3 py-1.5 rounded-lg {{ $tab === 'leave-policies' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Leave Policy &amp; Libur</a>
            @endif
            <a href="{{ route('hris.suite', ['tab' => 'certifications']) }}" class="px-3 py-1.5 rounded-lg {{ $tab === 'certifications' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Learning &amp; Sertifikasi</a>
        </div>
    </div>

    {{-- TAB 1: DYNAMIC ORGANIZATION CHART --}}
    @if ($tab === 'org-chart')
        <div class="aero-card p-5 space-y-4">
            <form method="GET" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="hidden" name="tab" value="org-chart">
                <select name="dept" onchange="this.form.submit()" class="aero-input px-3 py-2">
                    <option value="">Semua Divisi</option>
                    @foreach ($departments as $d) <option value="{{ $d->id }}" @selected(request('dept') == $d->id)>{{ $d->name }}</option> @endforeach
                </select>
                <select name="location" onchange="this.form.submit()" class="aero-input px-3 py-2">
                    <option value="">Semua Lokasi</option>
                    @foreach ($locations as $l) <option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->name }}</option> @endforeach
                </select>
            </form>

            @php
                $byManager = $employees->groupBy('manager_id');
                $roots = $employees->filter(fn ($e) => ! $e->manager_id || ! $employees->contains('id', $e->manager_id));
            @endphp

            <div class="space-y-4">
                @foreach ($roots as $root)
                    <div class="p-4 rounded-2xl border-2 border-[#0066FF]/30 bg-[#F0F5FF] dark:bg-[#111C3A]">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-sm font-extrabold text-[#0B132B] dark:text-white">{{ $root->name }}</p>
                                <p class="text-xs text-[#475569] dark:text-slate-400">{{ $root->position_title }} &bull; {{ $root->department?->name }} @if($root->officeLocation) &bull; 📍 {{ $root->officeLocation->name }} @endif</p>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-[#0066FF] text-white">{{ $root->roleLabel() }}</span>
                        </div>

                        @if ($byManager->has($root->id))
                            <div class="mt-4 pl-4 border-l-2 border-[#0066FF]/30 grid grid-cols-1 md:grid-cols-2 gap-3">
                                @foreach ($byManager->get($root->id) as $child)
                                    <div class="p-3.5 rounded-xl bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-800 space-y-2 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <div>
                                                <p class="font-bold text-[#0B132B] dark:text-white">{{ $child->name }}</p>
                                                <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $child->position_title }} &bull; {{ $child->department?->name }}</p>
                                            </div>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#0066FF]/10 text-[#0066FF]">{{ $child->roleLabel() }}</span>
                                        </div>
                                        @if ($byManager->has($child->id))
                                            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-1.5">
                                                @foreach ($byManager->get($child->id) as $leaf)
                                                    <div class="flex items-center justify-between text-[11px] pl-2 border-l-2 border-slate-300 dark:border-slate-700">
                                                        <span><strong>{{ $leaf->name }}</strong> — {{ $leaf->position_title }}</span>
                                                        <span class="text-slate-400">{{ $leaf->contract_type ?? 'PKWTT' }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

    {{-- TAB 2: DOCUMENT MANAGEMENT & LIFECYCLE --}}
    @elseif ($tab === 'documents')
        @if ($canEditDailyHr)
            <div class="aero-card p-5">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">+ Unggah Dokumen Karyawan &amp; Pelacakan Masa Berlaku</h2>
                <form method="POST" action="{{ route('hris.documents.store') }}" enctype="multipart/form-data" class="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                    @csrf
                    <select name="user_id" required class="aero-input px-3 py-2.5">
                        @foreach ($employees as $e) <option value="{{ $e->id }}">{{ $e->name }}</option> @endforeach
                    </select>
                    <input type="text" name="title" required placeholder="Judul Dokumen (mis. Kontrak PKWT 2026)" class="aero-input px-3 py-2.5">
                    <select name="category" class="aero-input px-3 py-2.5">
                        @foreach (['Kontrak', 'KTP/NPWP', 'Surat Resmi', 'Sertifikat', 'Paklaring', 'Lainnya'] as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                    <input type="date" name="expires_at" class="aero-input px-3 py-2.5" title="Tanggal Kadaluarsa (Opsional)">
                    <input type="file" name="file" required class="aero-input px-2.5 py-2 text-[11px] lg:col-span-2">
                    <label class="inline-flex items-center gap-2 font-semibold text-rose-600 dark:text-rose-400">
                        <input type="checkbox" name="is_sensitive" value="1" checked class="rounded">
                        <span>🔒 Dokumen Sensitif (Khusus HR Manager &amp; Owner)</span>
                    </label>
                    <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Unggah Dokumen</button>
                </form>
            </div>
        @endif

        <div class="aero-card overflow-hidden">
            <div class="p-4 border-b border-slate-100 dark:border-slate-800"><h2 class="text-sm font-bold">Arsip Dokumen Terproteksi ({{ $documents->count() }})</h2></div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                @forelse ($documents as $doc)
                    <div class="p-4 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-bold text-[#0B132B] dark:text-white">
                                {{ $doc->title }}
                                @if ($doc->is_sensitive) <span class="ml-1 px-2 py-0.5 rounded bg-rose-500/10 text-rose-600 text-[10px]">🔒 Sensitif</span> @endif
                            </p>
                            <p class="text-[11px] text-slate-400">
                                {{ $doc->employee?->name }} &bull; {{ $doc->category }}
                                @if ($doc->expires_at) &bull; Berlaku s.d. <strong>{{ $doc->expires_at->format('d M Y') }}</strong> @endif
                            </p>
                        </div>
                        <a href="{{ route('hris.documents.download', $doc) }}" class="px-3.5 py-1.5 rounded-lg bg-[#0066FF] text-white font-semibold">Unduh</a>
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-400">Belum ada dokumen yang dapat Anda akses.</div>
                @endforelse
            </div>
        </div>

    {{-- TAB 3: LEAVE POLICIES & HOLIDAYS --}}
    @elseif ($tab === 'leave-policies')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 text-xs">
            <div class="aero-card p-5 space-y-4">
                <h2 class="text-sm font-bold">Kebijakan Kuota &amp; Alur Cuti</h2>
                <form method="POST" action="{{ route('hris.leave-policies.store') }}" class="grid grid-cols-2 gap-2.5">
                    @csrf
                    <input type="text" name="name" required placeholder="Nama Cuti (Cuti Menikah)" class="aero-input px-3 py-2 col-span-2">
                    <input type="number" name="annual_quota" required min="0" value="12" placeholder="Kuota Hari" class="aero-input px-3 py-2">
                    <select name="accrual_type" class="aero-input px-3 py-2"><option value="Tahunan">Akrual Tahunan</option><option value="Bulanan">Akrual Bulanan</option></select>
                    <input type="text" name="approval_flow" required value="Manager L1 -> HR Final" class="aero-input px-3 py-2 col-span-2">
                    <label class="col-span-2 inline-flex items-center gap-2"><input type="checkbox" name="requires_attachment" value="1"> Wajib Lampiran Bukti</label>
                    <button type="submit" class="col-span-2 py-2.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">+ Tambah Kebijakan</button>
                </form>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($leavePolicies as $lp)
                        <div class="py-2.5 flex justify-between">
                            <div><strong>{{ $lp->name }}</strong><p class="text-[11px] text-slate-400">{{ $lp->approval_flow }} &bull; {{ $lp->accrual_type }}</p></div>
                            <span class="font-bold text-[#0066FF]">{{ $lp->annual_quota }} hari</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="aero-card p-5 space-y-4">
                <h2 class="text-sm font-bold">Kalender Hari Libur Perusahaan</h2>
                <form method="POST" action="{{ route('hris.holidays.store') }}" class="flex flex-wrap gap-2">
                    @csrf
                    <input type="text" name="name" required placeholder="Nama Hari Libur" class="aero-input px-3 py-2 flex-1">
                    <input type="date" name="holiday_date" required class="aero-input px-3 py-2">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">+ Tambah</button>
                </form>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($holidays as $hol)
                        <div class="py-2.5 flex justify-between">
                            <strong>{{ $hol->name }}</strong>
                            <span class="font-semibold text-[#0066FF]">{{ $hol->holiday_date->format('d M Y') }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

    {{-- TAB 4: LEARNING & CERTIFICATION --}}
    @else
        <div class="aero-card p-5 space-y-4 text-xs">
            <h2 class="text-sm font-bold">+ Catat Pelatihan &amp; Sertifikasi Karyawan</h2>
            <form method="POST" action="{{ route('hris.certifications.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                @csrf
                <select name="user_id" required class="aero-input px-3 py-2.5">
                    @foreach ($employees as $e) <option value="{{ $e->id }}">{{ $e->name }}</option> @endforeach
                </select>
                <input type="text" name="title" required placeholder="Nama Sertifikasi (mis. Ahli K3 Umum)" class="aero-input px-3 py-2.5">
                <input type="text" name="provider" placeholder="Lembaga Penyelenggara" class="aero-input px-3 py-2.5">
                <select name="category" class="aero-input px-3 py-2.5">
                    @foreach (['Teknis', 'K3', 'Kepemimpinan', 'Sertifikasi Profesi'] as $cat) <option value="{{ $cat }}">{{ $cat }}</option> @endforeach
                </select>
                <input type="text" name="credential_code" placeholder="Nomor Sertifikat" class="aero-input px-3 py-2.5">
                <input type="date" name="issued_at" class="aero-input px-3 py-2.5">
                <input type="date" name="expires_at" class="aero-input px-3 py-2.5">
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Sertifikasi</button>
            </form>

            <div class="divide-y divide-slate-100 dark:divide-slate-800 pt-2">
                @foreach ($certifications as $cert)
                    <div class="py-3 flex flex-wrap justify-between gap-2">
                        <div>
                            <p class="font-bold text-[#0B132B] dark:text-white">{{ $cert->title }} <span class="text-[#0066FF]">({{ $cert->category }})</span></p>
                            <p class="text-[11px] text-slate-400">{{ $cert->employee?->name }} &bull; {{ $cert->provider ?? '-' }} @if($cert->expires_at) &bull; Exp: {{ $cert->expires_at->format('d M Y') }} @endif</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full font-bold text-[10px] {{ $cert->statusLabel() === 'Aktif' || $cert->statusLabel() === 'Berlaku Selamanya' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-amber-500/15 text-amber-600' }}">
                            {{ $cert->statusLabel() }}
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
