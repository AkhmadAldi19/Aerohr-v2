@extends('layouts.app')

@section('title', 'Pratinjau Cetak: '.$dataset['meta']['label'].' — AEROHR v3')

@section('content')
<div class="space-y-4">
    {{-- Print Preview Control Toolbar --}}
    <div class="aero-card p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3 text-xs print:hidden">
        <div class="flex items-center gap-3">
            <a href="{{ route('app.reports.index') }}" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 font-semibold">&larr; Kembali</a>
            <div>
                <h1 class="text-sm font-bold text-[#0B132B] dark:text-white">{{ $dataset['meta']['label'] }}</h1>
                <p class="text-[11px] text-slate-400">{{ $dataset['row_count'] }} baris &bull; Klasifikasi: {{ strtoupper($dataset['meta']['classification']) }}</p>
            </div>
        </div>

        <form method="GET" action="{{ route('app.reports.preview', $type) }}" class="flex flex-wrap items-center gap-2">
            @foreach ($dataset['applied_filters'] as $fk => $fv)
                <input type="hidden" name="{{ $fk }}" value="{{ $fv }}">
            @endforeach
            <select name="preset" onchange="this.form.submit()" class="aero-input px-2.5 py-1.5 text-xs">
                @foreach ($presets as $p)
                    <option value="{{ $p }}" @selected($preset === $p)>{{ ucwords(str_replace('_', ' ', $p)) }}</option>
                @endforeach
            </select>
            <select name="paper" onchange="this.form.submit()" class="aero-input px-2.5 py-1.5 text-xs">
                @foreach ($paperSizes as $ps)
                    <option value="{{ $ps }}" @selected($paper === $ps)>{{ $ps }}</option>
                @endforeach
            </select>
            <select name="orientation" onchange="this.form.submit()" class="aero-input px-2.5 py-1.5 text-xs">
                <option value="portrait" @selected($orientation === 'portrait')>Portrait</option>
                <option value="landscape" @selected($orientation === 'landscape')>Landscape</option>
            </select>
            <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 font-semibold cursor-pointer">Cetak</button>
            <a href="{{ route('app.reports.pdf', array_merge(['type' => $type, 'preset' => $preset, 'paper' => $paper, 'orientation' => $orientation], $dataset['applied_filters'])) }}"
                class="px-3.5 py-1.5 rounded-lg bg-[#0066FF] text-white font-bold">Unduh PDF</a>
            <a href="{{ route('app.reports.export', array_merge(['type' => $type, 'format' => 'xlsx'], $dataset['applied_filters'])) }}"
                class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold">XLSX</a>
            <a href="{{ route('app.reports.export', array_merge(['type' => $type, 'format' => 'csv'], $dataset['applied_filters'])) }}"
                class="px-3 py-1.5 rounded-lg bg-slate-700 text-white font-semibold">CSV</a>
        </form>
    </div>

    {{-- Print-Friendly Light Paper Canvas --}}
    <div class="bg-white text-slate-900 rounded-xl shadow-lg border border-slate-200 p-6 sm:p-8 max-w-5xl mx-auto relative overflow-x-auto">
        @if (! empty($watermark))
            <div class="pointer-events-none select-none absolute inset-0 flex items-center justify-center opacity-10 text-6xl font-black tracking-widest -rotate-12 text-slate-500">
                {{ $watermark }}
            </div>
        @endif

        <div class="flex items-center justify-between border-b-2 pb-3 mb-4" style="border-color: {{ $preset === 'black_and_white' ? '#111' : ($branding['primary_color'] ?? '#0B132B') }};">
            <div class="flex items-center gap-3">
                @if (! empty($branding['logo_data_uri']))
                    <img src="{{ $branding['logo_data_uri'] }}" alt="Logo" class="h-10 max-w-[110px] object-contain">
                @endif
                <div>
                    <p class="text-base font-extrabold text-slate-900">{{ $branding['legal_name'] }}</p>
                    <p class="text-[11px] text-slate-500">{{ $branding['address'] }}</p>
                </div>
            </div>
            <div class="text-right text-[11px] text-slate-500">
                <p><strong>{{ strtoupper($dataset['meta']['classification']) }}</strong></p>
                <p>{{ now()->format('d M Y H:i') }}</p>
            </div>
        </div>

        <h2 class="text-lg font-bold text-slate-900 mb-2">{{ $dataset['meta']['label'] }}</h2>

        @if (! empty($dataset['summary_metrics']))
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-4">
                @foreach ($dataset['summary_metrics'] as $m)
                    <div class="border border-slate-200 rounded-lg p-3 bg-slate-50">
                        <div class="text-[10px] uppercase text-slate-500">{{ $m['label'] }}</div>
                        <div class="text-base font-extrabold text-slate-900">{{ $m['value'] }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($dataset['row_count'] === 0)
            <div class="p-8 text-center text-xs text-slate-500 border border-dashed border-slate-300 rounded-lg">
                Tidak ada data aktual yang cocok dengan filter saat ini.
            </div>
        @else
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-900 text-white">
                        <th class="p-2 border border-slate-700 text-left">#</th>
                        @foreach ($dataset['headers'] as $h)
                            <th class="p-2 border border-slate-700 text-left">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dataset['rows'] as $i => $row)
                        <tr class="{{ $i % 2 === 1 ? 'bg-slate-50' : 'bg-white' }}">
                            <td class="p-2 border border-slate-200">{{ $i + 1 }}</td>
                            @foreach ($row as $cell)
                                <td class="p-2 border border-slate-200">{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
@endsection
