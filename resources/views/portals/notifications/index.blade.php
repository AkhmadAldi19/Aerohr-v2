@extends('layouts.app')

@section('title', 'Pusat Notifikasi & Preferensi — AEROHR HRIS')

@section('content')
<x-ui.page-header
    title="Pusat Notifikasi"
    subtitle="Kelola notifikasi terotorisasi, filter kategori/prioritas, arsipkan pesan lama, dan atur preferensi pengiriman pribadi."
    breadcrumb="Global / Pusat Notifikasi"
>
    <x-slot:actions>
        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <x-ui.button type="submit" variant="secondary" size="sm">Tandai Semua Dibaca ({{ $unreadCount }})</x-ui.button>
            </form>
        @endif
    </x-slot:actions>
</x-ui.page-header>

{{-- Filter Bar --}}
<x-ui.card>
    <form method="GET" class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
        <select name="status" aria-label="Status Notifikasi" class="aero-input px-3 py-2">
            <option value="all" @selected($filters['status'] === 'all')>Semua Aktif</option>
            <option value="unread" @selected($filters['status'] === 'unread')>Belum Dibaca</option>
            <option value="read" @selected($filters['status'] === 'read')>Sudah Dibaca</option>
            <option value="archived" @selected($filters['status'] === 'archived')>Diarsipkan</option>
        </select>
        <select name="category" aria-label="Kategori" class="aero-input px-3 py-2">
            <option value="">Semua Kategori</option>
            @foreach (['approval', 'attendance', 'leave', 'overtime', 'payroll', 'recruitment', 'task', 'project', 'work_request', 'factory', 'safety_k3', 'calendar', 'security', 'reminder', 'hr', 'system'] as $cat)
                <option value="{{ $cat }}" @selected($filters['category'] === $cat)>{{ strtoupper($cat) }}</option>
            @endforeach
        </select>
        <select name="priority" aria-label="Prioritas" class="aero-input px-3 py-2">
            <option value="">Semua Prioritas</option>
            @foreach (['info' => 'Informational', 'normal' => 'Normal', 'important' => 'Important', 'urgent' => 'Urgent'] as $pk => $pl)
                <option value="{{ $pk }}" @selected($filters['priority'] === $pk)>{{ $pl }}</option>
            @endforeach
        </select>
        <input type="date" name="date" value="{{ $filters['date'] }}" aria-label="Tanggal" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
        <x-ui.button type="submit" variant="primary" size="sm">Terapkan Filter</x-ui.button>
    </form>
</x-ui.card>

{{-- Notification List --}}
<x-ui.card :padded="false" title="Daftar Notifikasi ({{ $notifications->total() }})">
    <div class="divide-y divide-[var(--divider-color)]">
        @forelse ($notifications as $n)
            @php
                $prio = $n->priority ?? 'normal';
                $prioTone = match ($prio) { 'urgent' => 'danger', 'important' => 'warning', 'info' => 'info', default => 'neutral' };
            @endphp
            <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 {{ $n->read_at ? 'opacity-80' : 'bg-[var(--brand-primary)]/[0.03]' }}">
                <div class="space-y-1 min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.badge :tone="$prioTone">{{ strtoupper($n->category) }}</x-ui.badge>
                        <x-ui.badge :tone="$prioTone">{{ strtoupper($prio) }}</x-ui.badge>
                        @if (! $n->read_at)
                            <x-ui.badge tone="info">Baru</x-ui.badge>
                        @endif
                        <span class="text-[11px] text-[var(--text-muted)]">{{ $n->created_at->diffForHumans() }}</span>
                    </div>
                    <p class="text-sm font-bold text-[var(--text-primary)]">{{ $n->title }}</p>
                    <p class="text-xs text-[var(--text-secondary)]">{{ $n->message }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if ($n->action_url)
                        <form method="POST" action="{{ route('notifications.read', $n) }}">
                            @csrf
                            <x-ui.button type="submit" variant="primary" size="sm">Buka</x-ui.button>
                        </form>
                    @endif
                    @if (! $n->read_at)
                        <form method="POST" action="{{ route('notifications.read', $n) }}">
                            @csrf
                            <input type="hidden" name="stay" value="1">
                            <x-ui.button type="submit" variant="secondary" size="sm">Tandai Dibaca</x-ui.button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('notifications.unread', $n) }}">
                            @csrf
                            <x-ui.button type="submit" variant="outline" size="sm">Belum Dibaca</x-ui.button>
                        </form>
                    @endif
                    @if (! ($n->archived_at ?? null))
                        <form method="POST" action="{{ route('notifications.archive', $n) }}">
                            @csrf
                            <x-ui.button type="submit" variant="ghost" size="sm">Arsipkan</x-ui.button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="p-6">
                <x-ui.empty-state title="Tidak Ada Notifikasi" description="Tidak ada notifikasi yang cocok dengan filter saat ini." />
            </div>
        @endforelse
    </div>
    @if ($notifications->hasPages())
        <div class="p-4 border-t border-[var(--border-subtle)]">
            {{ $notifications->links() }}
        </div>
    @endif
</x-ui.card>

{{-- Notification Preferences --}}
<x-ui.card title="Preferensi Notifikasi Pribadi" subtitle="Peringatan keamanan & keselamatan K3 wajib tetap dikirim sesuai kebijakan perusahaan.">
    <form method="POST" action="{{ route('notifications.preferences.update') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
        @csrf @method('PATCH')
        <label class="flex items-center gap-2 font-semibold">
            <input type="checkbox" name="in_app_enabled" value="1" @checked($preference->in_app_enabled) class="rounded">
            <span>Aktifkan Notifikasi In-App</span>
        </label>
        <label class="flex items-center gap-2 font-semibold">
            <input type="checkbox" name="email_enabled" value="1" @checked($preference->email_enabled) class="rounded">
            <span>Aktifkan Email (Jika Diizinkan Tenant)</span>
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Mode Pengiriman</span>
            <select name="digest_mode" class="aero-input w-full px-3 py-2">
                <option value="immediate" @selected($preference->digest_mode === 'immediate')>Immediate</option>
                <option value="daily_digest" @selected($preference->digest_mode === 'daily_digest')>Daily Digest</option>
            </select>
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Quiet Hours Mulai (HH:MM)</span>
            <input type="time" name="quiet_hours_start" value="{{ $preference->quiet_hours_start }}" class="aero-input w-full px-3 py-2">
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Quiet Hours Selesai (HH:MM)</span>
            <input type="time" name="quiet_hours_end" value="{{ $preference->quiet_hours_end }}" class="aero-input w-full px-3 py-2">
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Bahasa Template Notifikasi</span>
            <select name="locale" class="aero-input w-full px-3 py-2">
                <option value="id" @selected(($preference->locale ?? 'id') === 'id')>Bahasa Indonesia</option>
                <option value="en" @selected(($preference->locale ?? 'id') === 'en')>English</option>
            </select>
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Offset Pengingat (Menit)</span>
            <input type="number" name="reminder_offset_minutes" min="0" max="10080" value="{{ $preference->reminder_offset_minutes ?? 60 }}" class="aero-input w-full px-3 py-2">
        </label>
        <label class="space-y-1">
            <span class="font-semibold">Zona Waktu</span>
            <input type="text" name="timezone" value="{{ $preference->timezone ?? 'Asia/Jakarta' }}" class="aero-input w-full px-3 py-2">
        </label>
        <div class="flex items-end">
            <x-ui.button type="submit" variant="primary" size="sm" class="w-full">Simpan Preferensi</x-ui.button>
        </div>
    </form>
</x-ui.card>
@endsection
