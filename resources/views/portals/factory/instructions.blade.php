@extends('layouts.app')

@section('title', 'Rencana Shift & Instruksi Kerja — AEROHR v3')

@section('content')
<div class="space-y-5 max-w-4xl mx-auto">
    {{-- Mobile-First Header --}}
    <div class="rounded-2xl bg-gradient-to-br from-[#0B132B] to-[#0052CC] text-white p-5 sm:p-6">
        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#FFA000]/20 text-[#FFA000]">
            Tahap 1 &amp; 2 • Rencana Shift &amp; Instruksi Kerja (SOP)
        </span>
        <h1 class="text-xl sm:text-2xl font-extrabold mt-2">Instruksi Kerja Shift Pabrik</h1>
        <p class="text-xs sm:text-sm text-blue-100 mt-1">Area: <strong>{{ $user->department?->name ?? 'Produksi' }}</strong> &bull; Fokus eksekusi lapangan tanpa distraksi.</p>
        <div class="flex flex-wrap gap-2 mt-4">
            <a href="{{ route('factory.checklist') }}" class="px-4 py-2 rounded-xl bg-white text-[#0B132B] text-xs font-bold">Isi Output &amp; Checklist &rarr;</a>
            <a href="{{ route('factory.handover') }}" class="px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-semibold">Serah Terima Shift</a>
            @if ($canCreatePlan)
                <a href="{{ route('factory.monitoring') }}" class="px-4 py-2 rounded-xl bg-[#FFA000] text-[#0B132B] text-xs font-bold">Monitoring Produksi</a>
            @endif
        </div>
    </div>

    {{-- Stage 1: Create Shift Plan (Mandor / Owner Only) --}}
    @if ($canCreatePlan)
        <div class="aero-card p-5">
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">+ Buat Rencana Shift &amp; SOP Baru (Mandor)</h2>
            <form method="POST" action="{{ route('factory.plans.store') }}" class="mt-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                @csrf
                <input type="date" name="plan_date" required value="{{ now()->toDateString() }}" class="aero-input px-3 py-2.5">
                <select name="work_shift_id" required class="aero-input px-3 py-2.5">
                    @foreach ($shifts as $s)
                        <option value="{{ $s->id }}">{{ $s->name }} ({{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }})</option>
                    @endforeach
                </select>
                <input type="text" name="line_area" required placeholder="Area / Line (mis. Line A — Press & Packaging)" class="aero-input px-3 py-2.5">
                <select name="office_location_id" class="aero-input px-3 py-2.5">
                    <option value="">Lokasi Pabrik (Opsional)</option>
                    @foreach ($locations as $loc)
                        <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                    @endforeach
                </select>
                <div class="grid grid-cols-2 gap-2">
                    <input type="number" name="target_output" required min="1" value="1500" placeholder="Target Output" class="aero-input px-3 py-2.5">
                    <input type="text" name="output_unit" required value="Unit" placeholder="Satuan" class="aero-input px-3 py-2.5">
                </div>
                <input type="text" name="sop_title" required placeholder="Judul SOP / Instruksi Kerja" class="aero-input px-3 py-2.5">
                <div class="sm:col-span-2">
                    <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1">Personel Shift (Pilih Operator)</label>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($operators as $op)
                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-[#F0F5FF] dark:bg-[#111C3A] cursor-pointer">
                                <input type="checkbox" name="assigned_operator_ids[]" value="{{ $op->id }}" class="rounded text-[#0066FF]">
                                <span>{{ $op->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <textarea name="work_instructions" required rows="3" placeholder="Langkah instruksi kerja & SOP shift ini..." class="aero-input px-3 py-2.5 sm:col-span-2"></textarea>
                <input type="text" name="material_machine_notes" placeholder="Catatan kebutuhan material / mesin (opsional)" class="aero-input px-3 py-2.5">
                <input type="text" name="safety_notes" placeholder="Catatan K3 / APD wajib line ini (opsional)" class="aero-input px-3 py-2.5">
                <button type="submit" class="sm:col-span-2 py-3 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-bold cursor-pointer">
                    Terbitkan Rencana Shift
                </button>
            </form>
        </div>
    @endif

    {{-- Stage 2: Active Shift Plans & SOP Cards (Mobile-First Execution View) --}}
    <div class="space-y-4">
        @forelse ($plans as $plan)
            @php $totalActual = $plan->logs->sum('actual_output'); @endphp
            <div class="aero-card p-5 space-y-3 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-[#0066FF]/10 text-[#0066FF]">
                            {{ $plan->plan_date->format('d M Y') }} &bull; {{ $plan->shift?->name ?? 'Shift' }}
                        </span>
                        <h3 class="text-base font-extrabold text-[#0B132B] dark:text-white mt-1">{{ $plan->line_area }}</h3>
                    </div>
                    <div class="text-right">
                        <p class="text-[11px] text-[#475569] dark:text-slate-400">Realisasi / Target</p>
                        <p class="text-lg font-extrabold text-[#0066FF] tabular-nums">{{ number_format($totalActual) }} / {{ number_format($plan->target_output) }} {{ $plan->output_unit }}</p>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] space-y-1.5">
                    <p class="font-bold text-[#0B132B] dark:text-white">📋 SOP: {{ $plan->sop_title }}</p>
                    <p class="text-[#334155] dark:text-slate-300 whitespace-pre-line leading-relaxed">{{ $plan->work_instructions }}</p>
                    @if ($plan->material_machine_notes)
                        <p class="text-[11px] text-[#475569] dark:text-slate-400 pt-1"><strong>Material / Mesin:</strong> {{ $plan->material_machine_notes }}</p>
                    @endif
                    @if ($plan->safety_notes)
                        <p class="text-[11px] text-rose-600 dark:text-rose-400 font-semibold"><strong>⚠ Keselamatan K3:</strong> {{ $plan->safety_notes }}</p>
                    @endif
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-[#475569] dark:text-slate-400 pt-1">
                    <span>Mandor PJ: <strong class="text-[#0B132B] dark:text-white">{{ $plan->supervisor?->name }}</strong> @if($plan->location) &bull; {{ $plan->location->name }} @endif</span>
                    <a href="{{ route('factory.checklist') }}" class="px-3.5 py-1.5 rounded-lg bg-[#0066FF] text-white font-bold">Catat Output &amp; Checklist &rarr;</a>
                </div>
            </div>
        @empty
            <div class="aero-card p-8 text-center text-xs text-slate-400">Belum ada rencana shift yang diterbitkan untuk area Anda.</div>
        @endforelse
    </div>
</div>
@endsection
