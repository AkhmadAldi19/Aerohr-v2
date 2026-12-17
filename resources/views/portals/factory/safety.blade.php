@extends('layouts.app')

@section('title', 'Keselamatan Kerja K3 & Near Miss — AEROHR v3')

@section('content')
<div class="space-y-5 max-w-4xl mx-auto">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-rose-600">Factory Safety • K3 &amp; Near Miss</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Pelaporan Insiden K3 &amp; Near Miss Pabrik</h1>
        </div>
        <a href="{{ route('factory.handover') }}" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold">&larr; Kembali ke Handover Shift</a>
    </div>

    <div class="aero-card p-5">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">+ Laporkan Insiden K3 / Near Miss</h2>
        <form method="POST" action="{{ route('factory.safety.store') }}" class="mt-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
            @csrf
            <select name="incident_type" class="aero-input px-3 py-2.5">
                @foreach (['Kerusakan Mesin', 'Masalah Produksi', 'Near Miss', 'Kecelakaan Ringan', 'Bahaya K3', 'Kerusakan APD'] as $it) <option value="{{ $it }}">{{ $it }}</option> @endforeach
            </select>
            <select name="severity" class="aero-input px-3 py-2.5">
                @foreach (['Rendah', 'Sedang', 'Tinggi', 'Kritis'] as $sv) <option value="{{ $sv }}">Tingkat: {{ $sv }}</option> @endforeach
            </select>
            <input type="text" name="location_detail" required placeholder="Lokasi spesifik (mis. Mesin Press #2 Jalur A)" class="aero-input px-3 py-2.5 sm:col-span-2">
            <textarea name="description" required rows="2" placeholder="Kronologi kejadian atau potensi bahaya..." class="aero-input px-3 py-2.5 sm:col-span-2"></textarea>
            <input type="text" name="immediate_action" placeholder="Tindakan pengamanan awal yang sudah dilakukan..." class="aero-input px-3 py-2.5 sm:col-span-2">
            <button type="submit" class="sm:col-span-2 py-3 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold cursor-pointer">
                Kirim Laporan Keselamatan K3
            </button>
        </form>
    </div>

    <div class="space-y-3">
        @forelse ($incidents as $inc)
            <div class="aero-card p-5 space-y-2.5 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/15 text-rose-600">{{ $inc->incident_type }} &bull; {{ $inc->severity }}</span>
                        <p class="font-extrabold text-sm text-[#0B132B] dark:text-white mt-1">{{ $inc->location_detail }}</p>
                        <p class="text-[11px] text-slate-400">
                            Pelapor: {{ $inc->reporter?->name }}
                            @if ($inc->pic) &bull; PIC Tindak Lanjut: <strong class="text-[#0066FF]">{{ $inc->pic->name }}</strong> @endif
                            &bull; {{ $inc->created_at->format('d M Y H:i') }}
                        </p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full font-bold text-[11px] {{ $inc->status === 'Ditutup' ? 'bg-emerald-500/15 text-emerald-600' : 'bg-amber-500/15 text-amber-600' }}">{{ $inc->status }}</span>
                </div>
                <p>{{ $inc->description }}</p>
                @if ($inc->immediate_action) <p class="text-[#475569] dark:text-slate-400"><strong>Tindakan Awal:</strong> {{ $inc->immediate_action }}</p> @endif
                @if ($inc->follow_up_note) <p class="text-emerald-700 dark:text-emerald-400 font-semibold">Tindak Lanjut: {{ $inc->follow_up_note }}</p> @endif

                @if ($canManage && $inc->status !== 'Ditutup')
                    <form method="POST" action="{{ route('factory.safety.update', $inc) }}" class="flex flex-wrap gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        @csrf @method('PATCH')
                        <select name="status" class="aero-input px-2.5 py-1.5 text-xs font-semibold">
                            @foreach (['Investigasi', 'Tindak Lanjut', 'Ditutup'] as $st) <option value="{{ $st }}">{{ $st }}</option> @endforeach
                        </select>
                        <select name="pic_id" class="aero-input px-2.5 py-1.5 text-xs">
                            <option value="">-- PIC Tindak Lanjut --</option>
                            @foreach ($teamMembers ?? [] as $tm)
                                <option value="{{ $tm->id }}" @selected($inc->pic_id === $tm->id)>{{ $tm->name }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="follow_up_note" required placeholder="Catatan perbaikan & pencegahan K3..." class="aero-input px-3 py-1.5 flex-1">
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-[#0066FF] text-white font-semibold cursor-pointer">Update K3</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="aero-card p-6 text-center text-xs text-slate-400">Zero incident — belum ada laporan K3/Near Miss.</div>
        @endforelse
    </div>
</div>
@endsection
