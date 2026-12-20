@extends('layouts.app')

@section('title', ($channel === 'audit' ? 'Security Audit Trail' : 'Operational Activity Log') . ' — AEROHR HRIS')

@section('content')
<x-ui.page-header
    :title="$channel === 'audit' ? 'Security Audit Trail (Append-Only)' : 'Operational Activity Log'"
    :subtitle="$channel === 'audit'
        ? 'Rekaman audit keamanan bersifat append-only dengan redaksi otomatis field sensitif (password, token, rekening, NIK/NPWP).'
        : 'Riwayat aktivitas operasional tenant yang terpisah dari notifikasi pengguna dan audit keamanan sensitif.'"
    :breadcrumb="'Governance / ' . ($channel === 'audit' ? 'Audit Trail' : 'Activity Log')"
>
    <x-slot:actions>
        @if ($user->hasAnyPermission(['employees.view', 'employees.manage', 'attendance.view_team', 'attendance.view_all', 'settings.manage']))
            <x-ui.button :href="route('app.activity-log.index')" :variant="$channel === 'activity' ? 'primary' : 'outline'" size="sm">Activity Log</x-ui.button>
        @endif
        @if ($user->hasAnyPermission(['settings.manage', 'roles.manage', 'payroll.approve_final']))
            <x-ui.button :href="route('app.audit-trail.index')" :variant="$channel === 'audit' ? 'primary' : 'outline'" size="sm">Audit Trail</x-ui.button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

<x-ui.card>
    <form method="GET" class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
        <input type="text" name="action" value="{{ $filters['action'] }}" placeholder="Filter aksi (cth. payroll, approval, role)..." class="aero-input px-3 py-2">
        <input type="date" name="date" value="{{ $filters['date'] }}" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
        <x-ui.button type="submit" variant="primary" size="sm">Filter Log</x-ui.button>
    </form>
</x-ui.card>

<x-ui.card :padded="false" title="Rekaman ({{ $logs->total() }})">
    @if ($logs->count() > 0)
        <x-ui.table>
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Aktor</th>
                    <th>Aksi</th>
                    <th>Target</th>
                    <th>Ringkasan Aman</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td class="aero-num whitespace-nowrap">{{ $log->created_at->format('Y-m-d H:i') }}</td>
                        <td class="font-semibold">{{ $log->user?->name ?? 'System' }}</td>
                        <td><code class="text-[11px]">{{ $log->action }}</code></td>
                        <td>{{ $log->target_label ?? '-' }}</td>
                        <td class="max-w-md truncate">{{ $log->details ?? '-' }}</td>
                        <td><x-ui.badge :tone="($log->outcome ?? 'success') === 'success' ? 'success' : 'danger'">{{ strtoupper($log->outcome ?? 'success') }}</x-ui.badge></td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
        @if ($logs->hasPages())
            <div class="p-4 border-t border-[var(--border-subtle)]">{{ $logs->links() }}</div>
        @endif
    @else
        <div class="p-6">
            <x-ui.empty-state title="Belum Ada Rekaman" description="Belum ada catatan log yang sesuai dengan filter saat ini." />
        </div>
    @endif
</x-ui.card>
@endsection
