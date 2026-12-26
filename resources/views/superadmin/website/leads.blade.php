@extends('layouts.app')

@section('title', 'Website Management — Demo Requests / Leads')
@section('page_title', 'Manajemen Demo Requests & Leads')

@section('content')
<div class="space-y-6">
    @if (session('status'))
        <div class="aero-card p-4 border-emerald-300 bg-emerald-50/70 text-emerald-800 text-sm font-medium">{{ session('status') }}</div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('superadmin.website.leads') }}" class="flex flex-wrap items-center gap-2">
            <input type="search" name="q" value="{{ $search }}" placeholder="Cari kode, nama, perusahaan, email..." class="aero-input text-xs w-64">
            <select name="status" class="aero-input text-xs">
                <option value="all">Semua Status</option>
                @foreach ($statuses as $sk => $sl)
                    <option value="{{ $sk }}" @selected($activeStatus === $sk)>{{ $sl }}</option>
                @endforeach
            </select>
            <button type="submit" class="aero-btn-primary px-4 py-2 text-xs font-semibold rounded-xl">Filter</button>
        </form>

        <a href="{{ route('superadmin.website.leads.export-csv') }}" class="aero-btn-secondary px-4 py-2 text-xs font-semibold rounded-xl">Ekspor CSV Aman</a>
    </div>

    <div class="space-y-3">
        @forelse ($leads as $lead)
            <div class="aero-card p-5 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-xs font-mono font-bold text-blue-600">{{ $lead->reference_code }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300">{{ $statuses[$lead->status] ?? $lead->status }}</span>
                            <span class="text-xs text-[var(--text-muted)]">{{ optional($lead->created_at)->format('d M Y H:i') }}</span>
                        </div>
                        <h3 class="text-base font-bold text-[var(--text-primary)] mt-1">{{ $lead->company_name }} — {{ $lead->contact_name }}</h3>
                        <p class="text-xs text-[var(--text-secondary)]">
                            {{ $lead->business_email }} @if ($lead->phone) · {{ $lead->phone }} @endif · Industri: {{ $lead->industry }} · {{ $lead->employee_count }} karyawan · Paket: <strong>{{ $lead->package_interest }}</strong>
                        </p>
                        @if ($lead->message)
                            <p class="text-xs text-[var(--text-muted)] mt-1.5 bg-[var(--bg-surface-muted)] p-2.5 rounded-lg">Pesan: {{ $lead->message }}</p>
                        @endif
                    </div>
                </div>

                <form method="POST" action="{{ route('superadmin.website.leads.update', $lead) }}" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end pt-2 border-t border-[var(--divider-color)]">
                    @csrf
                    @method('PATCH')
                    <div class="md:col-span-3">
                        <label class="block text-[11px] font-semibold mb-1">Status Tindak Lanjut</label>
                        <select name="status" class="aero-input w-full text-xs">
                            @foreach ($statuses as $sk => $sl)
                                <option value="{{ $sk }}" @selected($lead->status === $sk)>{{ $sl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-7">
                        <label class="block text-[11px] font-semibold mb-1">Catatan Internal Superadmin</label>
                        <input type="text" name="internal_notes" value="{{ $lead->internal_notes }}" placeholder="Catatan jadwal demo / tindak lanjut..." class="aero-input w-full text-xs">
                    </div>
                    <div class="md:col-span-2">
                        <button type="submit" class="aero-btn-primary w-full py-2 text-xs font-semibold rounded-xl">Simpan</button>
                    </div>
                </form>
            </div>
        @empty
            <div class="aero-card p-8 text-center text-sm text-[var(--text-muted)]">
                Belum ada permintaan demo yang cocok dengan filter.
            </div>
        @endforelse
    </div>

    <div>{{ $leads->links() }}</div>
</div>
@endsection
