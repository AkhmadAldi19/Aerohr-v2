@extends('layouts.app')

@section('title', 'Daftar Kontrak Karyawan — AEROHR')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">Daftar Perjanjian Kerja Karyawan</h1>
            <p class="text-xs text-[#475569] dark:text-slate-400">Kelola draft, review, persetujuan, aktivasi, dan riwayat lengkap perjanjian kerja tanpa menimpa arsip historis.</p>
        </div>
        @if ($canManage)
            <a href="{{ route('app.contracts.create') }}" class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold">
                + Buat Draft Kontrak
            </a>
        @endif
    </div>

    @include('contracts._nav')

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('app.contracts.index') }}" class="aero-card p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / nomor kontrak..." class="aero-input px-3 py-2">
        <select name="department_id" class="aero-input px-3 py-2">
            <option value="">Semua Divisi</option>
            @foreach ($departments as $d)
                <option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>
            @endforeach
        </select>
        <select name="agreement_type" class="aero-input px-3 py-2">
            <option value="">Semua Jenis</option>
            @foreach (\App\Models\EmployeeContract::AGREEMENT_TYPES as $k => $v)
                <option value="{{ $k }}" @selected(request('agreement_type') === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <select name="status" class="aero-input px-3 py-2">
            <option value="">Semua Status</option>
            @foreach (\App\Models\EmployeeContract::STATUS_LABELS as $k => $v)
                <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <select name="expiring" class="aero-input px-3 py-2">
            <option value="">Semua Masa Berlaku</option>
            <option value="7" @selected(request('expiring') === '7')>Berakhir &le; 7 Hari</option>
            <option value="30" @selected(request('expiring') === '30')>Berakhir &le; 30 Hari</option>
            <option value="60" @selected(request('expiring') === '60')>Berakhir &le; 60 Hari</option>
            <option value="90" @selected(request('expiring') === '90')>Berakhir &le; 90 Hari</option>
            <option value="expired" @selected(request('expiring') === 'expired')>Sudah Melewati Tanggal Akhir</option>
        </select>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-semibold cursor-pointer">Filter</button>
    </form>

    <div class="aero-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700 text-[#475569] dark:text-slate-300">
                    <tr>
                        <th class="px-4 py-3">Karyawan</th>
                        <th class="px-4 py-3">No. Kontrak &amp; Jenis</th>
                        <th class="px-4 py-3">Periode</th>
                        <th class="px-4 py-3">Sisa Hari</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($contracts as $c)
                        @php $days = $c->daysRemaining(null, $timezone); @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3">
                                <p class="font-bold text-[#0B132B] dark:text-white">{{ $c->employee?->name }}</p>
                                <p class="text-[11px] text-slate-500">{{ $c->employee?->employee_code }} &bull; {{ $c->department?->name ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-mono font-semibold text-[#0B132B] dark:text-white">{{ $c->contract_number }}</p>
                                <p class="text-[11px] text-slate-500">{{ $c->agreementTypeLabel() }}</p>
                            </td>
                            <td class="px-4 py-3">
                                {{ $c->start_date?->format('d M Y') }} &ndash; {{ $c->end_date ? $c->end_date->format('d M Y') : 'Tidak Terbatas' }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($days === null)
                                    <span class="text-slate-400">Open-ended</span>
                                @elseif ($days < 0)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700">Lewat {{ abs($days) }} hr</span>
                                @elseif ($days <= 30)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">H-{{ $days }}</span>
                                @else
                                    <span class="text-slate-600 dark:text-slate-300">{{ $days }} hari</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $c->status === 'active' ? 'bg-emerald-100 text-emerald-700' : ($c->status === 'draft' ? 'bg-slate-100 text-slate-700' : 'bg-blue-100 text-blue-700') }}">
                                    {{ $c->statusLabel() }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('app.contracts.show', $c) }}" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 font-semibold hover:border-[#0066FF] hover:text-[#0066FF]">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada data perjanjian kerja yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($contracts->hasPages())
            <div class="p-4 border-t border-slate-100 dark:border-slate-800">{{ $contracts->links() }}</div>
        @endif
    </div>
</div>
@endsection
