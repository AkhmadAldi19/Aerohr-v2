@extends('layouts.app')

@section('title', 'Pengingat & Otomasi Terkendali — AEROHR HRIS')

@section('content')
<x-ui.page-header
    title="Pengingat & Otomasi Terkendali"
    subtitle="Jadwalkan pengingat satu kali atau berulang (harian, mingguan, 2-mingguan, semi-bulanan, bulanan) dan pengingat Payroll Group."
    breadcrumb="Company Settings / Automations"
/>

<x-ui.alert tone="info" title="Batasan Keamanan Otomasi (Phase 4)">
    Aturan otomasi hanya menjalankan aksi notifikasi &amp; pengingat aman. Sistem <strong>tidak pernah</strong> menyetujui/menolak pengajuan, mengenerate/merilis payroll, mentransfer dana, atau mengubah saldo cuti secara otomatis.
</x-ui.alert>

<x-ui.card title="Buat Aturan Pengingat Baru">
    <form method="POST" action="{{ route('app.automations.rules.store') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
        @csrf
        <label class="space-y-1">
            <span class="font-semibold">Nama Aturan *</span>
            <input type="text" name="name" required placeholder="cth. Pengingat Persiapan Payroll Bulanan" class="aero-input w-full px-3 py-2">
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Frekuensi Pengulangan *</span>
            <select name="recurrence_type" class="aero-input w-full px-3 py-2">
                <option value="monthly">Bulanan (Monthly)</option>
                <option value="semi_monthly">Semi-Bulanan (2x/Bulan)</option>
                <option value="biweekly">2-Mingguan (14 Hari Kontinyu)</option>
                <option value="weekly">Mingguan (7 Hari Kontinyu)</option>
                <option value="daily">Harian (Daily)</option>
                <option value="once">Satu Kali (One-Time)</option>
            </select>
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Aksi Aman *</span>
            <select name="action_type" class="aero-input w-full px-3 py-2">
                <option value="in_app_notification">In-App Notification</option>
                <option value="reminder">Scheduled Reminder</option>
                <option value="email_notification">Queue Email Notification (If Enabled)</option>
                <option value="digest">Authorized Digest</option>
                <option value="escalation_notify">Informational Escalation Notify</option>
            </select>
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Kategori *</span>
            <input type="text" name="category" value="reminder" required class="aero-input w-full px-3 py-2">
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Prioritas *</span>
            <select name="priority" class="aero-input w-full px-3 py-2">
                <option value="normal">Normal</option>
                <option value="important">Important</option>
                <option value="info">Informational</option>
                <option value="urgent">Urgent</option>
            </select>
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Payroll Group (Opsional)</span>
            <select name="payroll_group_id" class="aero-input w-full px-3 py-2">
                <option value="">-- Tidak Terkait Grup --</option>
                @foreach ($payrollGroups as $pg)
                    <option value="{{ $pg->id }}">{{ $pg->name }} ({{ $pg->payroll_frequency }})</option>
                @endforeach
            </select>
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Tanggal Jangkar (Anchor) *</span>
            <input type="date" name="anchor_date" value="{{ now()->toDateString() }}" required class="aero-input w-full px-3 py-2">
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Jam Eksekusi (HH:MM) *</span>
            <input type="time" name="run_time" value="09:00" required class="aero-input w-full px-3 py-2">
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Zona Waktu *</span>
            <input type="text" name="timezone" value="{{ $user->tenant?->timezone ?: 'Asia/Jakarta' }}" required class="aero-input w-full px-3 py-2">
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Short-Month Policy</span>
            <select name="short_month_policy" class="aero-input w-full px-3 py-2">
                <option value="last_day">Gunakan Hari Terakhir Bulan</option>
                <option value="skip">Lewati Bulan Pendek</option>
            </select>
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Penyesuaian Akhir Pekan</span>
            <select name="weekend_adjustment" class="aero-input w-full px-3 py-2">
                <option value="none">Tidak Ada</option>
                <option value="previous_working_day">Hari Kerja Sebelumnya</option>
                <option value="next_working_day">Hari Kerja Berikutnya</option>
            </select>
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Misfire Policy</span>
            <select name="misfire_policy" class="aero-input w-full px-3 py-2">
                <option value="run_once">Jalankan Sekali (Run Once)</option>
                <option value="skip">Lewati (Skip)</option>
            </select>
        </label>
        <input type="hidden" name="holiday_adjustment" value="none">
        <label class="space-y-1 sm:col-span-3">
            <span class="font-semibold">Judul Notifikasi *</span>
            <input type="text" name="title_template" required placeholder="cth. Pengingat Validasi Payroll Periode Ini" class="aero-input w-full px-3 py-2">
        </label>
        <label class="space-y-1 sm:col-span-3">
            <span class="font-semibold">Pesan Notifikasi *</span>
            <textarea name="message_template" rows="2" required placeholder="cth. Mohon periksa kehadiran & kesiapan data payroll sebelum jadwal pembayaran." class="aero-input w-full px-3 py-2"></textarea>
        </label>
        <div class="sm:col-span-3 flex justify-end">
            <x-ui.button type="submit" variant="primary" size="sm">Simpan Aturan Pengingat</x-ui.button>
        </div>
    </form>
</x-ui.card>

<x-ui.card :padded="false" title="Daftar Aturan Pengingat ({{ $rules->count() }})">
    @if ($rules->count() > 0)
        <x-ui.table>
            <thead>
                <tr>
                    <th>Nama Aturan</th>
                    <th>Frekuensi</th>
                    <th>Aksi</th>
                    <th>Jadwal Berikutnya (UTC)</th>
                    <th>Status</th>
                    <th class="text-right">Kontrol</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rules as $rule)
                    <tr>
                        <td>
                            <p class="font-bold">{{ $rule->name }}</p>
                            <p class="text-[11px] text-[var(--text-muted)]">{{ $rule->title_template }}</p>
                        </td>
                        <td><x-ui.badge tone="info">{{ strtoupper($rule->recurrence_type) }}</x-ui.badge></td>
                        <td><code>{{ $rule->action_type }}</code></td>
                        <td class="aero-num">{{ $rule->next_run_at?->format('Y-m-d H:i') ?? '-' }}</td>
                        <td><x-ui.badge :tone="$rule->is_active ? 'success' : 'neutral'">{{ $rule->is_active ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('app.automations.rules.toggle', $rule) }}">
                                @csrf @method('PATCH')
                                <x-ui.button type="submit" variant="secondary" size="sm">{{ $rule->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</x-ui.button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    @else
        <div class="p-6">
            <x-ui.empty-state title="Belum Ada Aturan Pengingat" description="Tambahkan aturan pengingat berulang di atas untuk menjadwalkan notifikasi aman." />
        </div>
    @endif
</x-ui.card>
@endsection
