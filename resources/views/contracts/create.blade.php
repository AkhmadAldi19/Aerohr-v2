@extends('layouts.app')

@section('title', 'Buat Draft Kontrak Karyawan — AEROHR')

@section('content')
<div class="space-y-5 max-w-4xl">
    <div>
        <a href="{{ route('app.contracts.index') }}" class="text-xs font-semibold text-[#0066FF] hover:underline">&larr; Kembali ke Daftar Kontrak</a>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Buat Draft Perjanjian Kerja</h1>
        <p class="text-xs text-[#475569] dark:text-slate-400">Kontrak baru dibuat sebagai Draft terlebih dahulu dan memerlukan review/persetujuan terotorisasi sebelum aktif.</p>
    </div>

    @include('contracts._nav')

    <form method="POST" action="{{ route('app.contracts.store') }}" enctype="multipart/form-data" class="aero-card p-6 space-y-4 text-xs">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Karyawan *</label>
                <select name="user_id" required class="aero-input w-full px-3.5 py-2.5 mt-1">
                    <option value="">-- Pilih Karyawan --</option>
                    @foreach ($employees as $emp)
                        <option value="{{ $emp->id }}" @selected(old('user_id', $preselectedEmployeeId) == $emp->id)>
                            {{ $emp->name }} ({{ $emp->employee_code }}) &ndash; {{ $emp->position_title }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Nomor Kontrak (Opsional, otomatis jika kosong)</label>
                <input type="text" name="contract_number" value="{{ old('contract_number') }}" placeholder="CTR-2026-0001" class="aero-input w-full px-3.5 py-2.5 mt-1">
            </div>
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Jenis Perjanjian *</label>
                <select name="agreement_type" required class="aero-input w-full px-3.5 py-2.5 mt-1">
                    @foreach (\App\Models\EmployeeContract::AGREEMENT_TYPES as $k => $v)
                        <option value="{{ $k }}" @selected(old('agreement_type', 'fixed_term') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Label Klasifikasi Khusus (Opsional)</label>
                <input type="text" name="agreement_label" value="{{ old('agreement_label') }}" placeholder="Misal: PKWT Proyek 12 Bulan" class="aero-input w-full px-3.5 py-2.5 mt-1">
            </div>
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Tanggal Mulai *</label>
                <input type="date" name="start_date" value="{{ old('start_date', now()->toDateString()) }}" required class="aero-input w-full px-3.5 py-2.5 mt-1">
            </div>
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Tanggal Berakhir (Kosongkan untuk PKWTT / Tetap)</label>
                <input type="date" name="end_date" value="{{ old('end_date') }}" class="aero-input w-full px-3.5 py-2.5 mt-1">
            </div>
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Divisi</label>
                <select name="department_id" class="aero-input w-full px-3.5 py-2.5 mt-1">
                    <option value="">Ikuti profil karyawan</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Peninjau (Reviewer HR/Atasan)</label>
                <select name="reviewer_id" class="aero-input w-full px-3.5 py-2.5 mt-1">
                    <option value="">Ikuti atasan langsung</option>
                    @foreach ($reviewers as $rv)
                        <option value="{{ $rv->id }}" @selected(old('reviewer_id') == $rv->id)>{{ $rv->name }} ({{ $rv->position_title }})</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Lampiran Dokumen Kontrak (PDF/PNG/JPG, maks 5 MB — disimpan privat)</label>
                <input type="file" name="document" accept=".pdf,image/png,image/jpeg" class="aero-input w-full px-3 py-2 mt-1">
            </div>
            <div class="sm:col-span-2">
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Ringkasan Ketentuan Kerja (Opsional)</label>
                <textarea name="employment_terms" rows="2" class="aero-input w-full px-3.5 py-2.5 mt-1" placeholder="Jam kerja, lokasi penempatan, dan catatan umum perjanjian...">{{ old('employment_terms') }}</textarea>
            </div>
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Catatan Internal HR (Rahasia — Tidak Tampil di ESS)</label>
                <textarea name="internal_notes" rows="3" class="aero-input w-full px-3.5 py-2.5 mt-1">{{ old('internal_notes') }}</textarea>
            </div>
            <div>
                <label class="font-semibold text-[#0B132B] dark:text-slate-200">Catatan untuk Karyawan (Tampil di Profil Mandiri)</label>
                <textarea name="employee_visible_notes" rows="3" class="aero-input w-full px-3.5 py-2.5 mt-1">{{ old('employee_visible_notes') }}</textarea>
            </div>
        </div>
        <div class="flex items-center justify-end gap-2 pt-2">
            <a href="{{ route('app.contracts.index') }}" class="px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 font-semibold">Batal</a>
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Simpan Draft Kontrak</button>
        </div>
    </form>
</div>
@endsection
