@extends('layouts.app')

@section('title', 'Handover Shift Pabrik — AEROHR v3')

@section('content')
<div class="space-y-5 max-w-4xl mx-auto">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Tahap 5 • Serah Terima Shift Terstruktur</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Handover Shift Pabrik</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Teruskan progres pekerjaan dan kendala yang belum selesai secara terstruktur ke shift berikutnya.</p>
        </div>
        <a href="{{ route('factory.safety') }}" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">⚠ Laporan K3 &amp; Near Miss</a>
    </div>

    {{-- Create Handover Form --}}
    <div class="aero-card p-5">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">+ Buat Catatan Handover Shift</h2>
        @php
            $prefillIssues = $openIssues->map(fn ($l) => "[{$l->issue_category} • {$l->issue_status}] {$l->issue_description}")->implode("\n");
        @endphp
        <form method="POST" action="{{ route('factory.handover.store') }}" class="mt-4 space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <input type="date" name="handover_date" required value="{{ now()->toDateString() }}" class="aero-input px-3 py-2.5">
                <select name="from_shift_id" required class="aero-input px-3 py-2.5">
                    @foreach ($shifts as $s) <option value="{{ $s->id }}">Dari: {{ $s->name }}</option> @endforeach
                </select>
                <select name="to_shift_id" required class="aero-input px-3 py-2.5">
                    @foreach ($shifts as $s) <option value="{{ $s->id }}">Ke: {{ $s->name }}</option> @endforeach
                </select>
            </div>
            <textarea name="completed_summary" required rows="2" placeholder="Ringkasan pekerjaan selesai pada shift ini..." class="aero-input w-full px-3 py-2.5"></textarea>
            <textarea name="pending_tasks" rows="2" placeholder="Pekerjaan yang belum selesai & harus dilanjutkan shift berikutnya..." class="aero-input w-full px-3 py-2.5"></textarea>
            <textarea name="unresolved_issues" rows="2" placeholder="Kendala terbuka yang diteruskan..." class="aero-input w-full px-3 py-2.5">{{ $prefillIssues }}</textarea>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <input type="text" name="machine_condition" placeholder="Kondisi mesin (cth. Normal / Perlu cek)" class="aero-input px-3 py-2.5">
                <input type="text" name="quality_issues" placeholder="Masalah kualitas (opsional)" class="aero-input px-3 py-2.5">
                <input type="text" name="safety_issues" placeholder="Masalah keselamatan K3 (opsional)" class="aero-input px-3 py-2.5">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <input type="text" name="operator_notes" placeholder="Catatan operator (opsional)" class="aero-input px-3 py-2.5">
                <input type="text" name="supervisor_notes" placeholder="Catatan mandor (opsional)" class="aero-input px-3 py-2.5">
            </div>
            <button type="submit" class="w-full min-h-[44px] py-3 rounded-xl aero-btn-primary text-sm font-bold cursor-pointer">
                Kirim Handover ke Shift Berikutnya
            </button>
        </form>
    </div>

    {{-- Handover History --}}
    <div class="space-y-3">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Riwayat Serah Terima Shift ({{ $handovers->count() }})</h2>
        @forelse ($handovers as $h)
            <div class="aero-card p-5 space-y-2.5 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="font-extrabold text-sm text-[#0B132B] dark:text-white">
                            {{ $h->handover_date->format('d M Y') }} &bull; {{ $h->fromShift?->name }} &rarr; {{ $h->toShift?->name }}
                        </p>
                        <p class="text-[11px] text-slate-400">Diserahkan oleh {{ $h->creator?->name }} @if($h->receiver) &bull; Diterima oleh {{ $h->receiver->name }} ({{ $h->received_at?->format('H:i') }}) @endif</p>
                    </div>
                    <x-ui.badge :tone="$h->status === 'Diterima Shift Berikutnya' ? 'success' : 'warning'">
                        {{ $h->status === 'Diterima Shift Berikutnya' ? 'Diterima Shift Berikutnya (Acknowledged)' : 'Menunggu Konfirmasi Shift Berikutnya' }}
                    </x-ui.badge>
                </div>
                <p><strong>Selesai:</strong> {{ $h->completed_summary }}</p>
                @if ($h->pending_tasks) <p><strong>Dilanjutkan:</strong> {{ $h->pending_tasks }}</p> @endif
                @if ($h->unresolved_issues) <p class="text-amber-700 dark:text-amber-400"><strong>Kendala Terbuka:</strong> {{ $h->unresolved_issues }}</p> @endif
                @if ($h->machine_condition) <p><strong>Kondisi Mesin:</strong> {{ $h->machine_condition }}</p> @endif
                @if ($h->quality_issues) <p><strong>Masalah Kualitas:</strong> {{ $h->quality_issues }}</p> @endif
                @if ($h->safety_issues) <p class="text-rose-600 dark:text-rose-400"><strong>Masalah K3:</strong> {{ $h->safety_issues }}</p> @endif
                @if ($h->operator_notes) <p><strong>Catatan Operator:</strong> {{ $h->operator_notes }}</p> @endif
                @if ($h->supervisor_notes) <p><strong>Catatan Mandor:</strong> {{ $h->supervisor_notes }}</p> @endif

                @if ($h->status !== 'Diterima Shift Berikutnya')
                    <form method="POST" action="{{ route('factory.handover.ack', $h) }}" class="pt-2">
                        @csrf @method('PATCH')
                        <button type="submit" class="min-h-[44px] px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                            ✓ Konfirmasi Terima Handover Shift
                        </button>
                    </form>
                @endif
            </div>
        @empty
            <x-ui.empty-state title="Belum Ada Riwayat Handover Shift" description="Gunakan formulir di atas untuk meneruskan progres produksi, kondisi mesin, dan kendala terbuka ke shift berikutnya." />
        @endforelse
    </div>
</div>
@endsection
