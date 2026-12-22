<!DOCTYPE html>
<html lang="{{ $branding['default_language'] ?? 'id' }}">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
@php
    $p = $preset ?? 'corporate_formal';
    $isBw = $p === 'black_and_white';
    $primary = $isBw ? '#111111' : ($branding['primary_color'] ?? '#0B132B');
    $accent = $isBw ? '#333333' : ($branding['secondary_color'] ?? '#0066FF');
    $headerBg = match ($p) {
        'modern_professional' => $accent,
        'minimalist' => '#F8FAFC',
        'black_and_white' => '#FFFFFF',
        default => $primary,
    };
    $headerText = in_array($p, ['minimalist', 'black_and_white'], true) ? '#111111' : '#FFFFFF';
@endphp
<style>
    @page { margin: 12mm 12mm 14mm 12mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #1E293B; margin: 0; line-height: 1.3; }
    .watermark { position: fixed; top: 38%; left: 10%; width: 80%; text-align: center; font-size: 54pt; font-weight: bold; color: rgba(148,163,184,0.16); transform: rotate(-28deg); z-index: -1; }
    .letterhead { width: 100%; border-collapse: collapse; margin-bottom: 8px; border-bottom: {{ $p === 'minimalist' ? '1px solid #CBD5E1' : '2px solid '.$primary }}; padding-bottom: 6px; }
    .letterhead td { vertical-align: middle; }
    .logo { max-height: 38px; max-width: 110px; }
    .co-name { font-size: 13pt; font-weight: bold; color: {{ $primary }}; margin: 0; }
    .co-meta { font-size: 7.5pt; color: #475569; margin: 1px 0 0; }
    .doc-banner { background: {{ $headerBg }}; color: {{ $headerText }}; padding: 6px 10px; border-radius: {{ $p === 'modern_professional' ? '5px' : '0' }}; border: {{ $isBw ? '1px solid #111111' : 'none' }}; margin-bottom: 8px; }
    .doc-title { font-size: 11.5pt; font-weight: bold; margin: 0; }
    .doc-sub { font-size: 7.5pt; margin: 1px 0 0; opacity: 0.9; }
    .metrics { width: 100%; border-collapse: separate; border-spacing: 5px 0; margin: 0 -5px 8px -5px; }
    .metric-cell { border: 1px solid {{ $isBw ? '#333' : '#CBD5E1' }}; background: {{ $isBw ? '#FFF' : '#F8FAFC' }}; padding: 4px 7px; }
    .metric-label { font-size: 7pt; color: #64748B; text-transform: uppercase; }
    .metric-val { font-size: 10pt; font-weight: bold; color: {{ $primary }}; margin-top: 1px; }
    table.data { width: 100%; border-collapse: collapse; font-size: 8pt; }
    table.data thead { display: table-header-group; }
    table.data tr { page-break-inside: avoid; }
    table.data th { background: {{ $isBw ? '#E5E7EB' : $primary }}; color: {{ $isBw ? '#111111' : '#FFFFFF' }}; text-align: left; padding: 4px 5px; font-weight: bold; border: 1px solid {{ $isBw ? '#111111' : $primary }}; }
    table.data td { padding: 3.5px 5px; border: 1px solid #CBD5E1; word-wrap: break-word; }
    table.data tbody tr:nth-child(even) { background: {{ $isBw ? '#F9FAFB' : '#F8FAFC' }}; }
    .num { text-align: right; }
    .footer-bar { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #64748B; border-top: 1px solid #CBD5E1; padding-top: 4px; }
    .empty-box { padding: 20px; text-align: center; border: 1px dashed #94A3B8; color: #64748B; font-size: 9pt; }
</style>
</head>
<body>
@if (! empty($watermark))
    <div class="watermark">{{ $watermark }}</div>
@endif

<table class="letterhead">
    <tr>
        @if (! empty($branding['logo_data_uri']))
            <td style="width: 70px; padding-right: 10px;">
                <img src="{{ $branding['logo_data_uri'] }}" class="logo" alt="Logo">
            </td>
        @endif
        <td>
            <p class="co-name">{{ $branding['legal_name'] ?? 'Perusahaan' }}</p>
            <p class="co-meta">
                {{ $branding['address'] ?: '' }}
                @if (! empty($branding['phone'])) &bull; {{ $branding['phone'] }} @endif
                @if (! empty($branding['email'])) &bull; {{ $branding['email'] }} @endif
            </p>
        </td>
        <td style="text-align: right; width: 150px; font-size: 7.5pt; color: #475569;">
            <strong>Klasifikasi:</strong> {{ strtoupper($classification ?? 'INTERNAL') }}<br>
            <strong>Dicetak:</strong> {{ $generatedAt }}<br>
            <strong>Oleh:</strong> {{ $generatedBy }}
        </td>
    </tr>
</table>

<div class="doc-banner">
    <p class="doc-title">{{ $title }}</p>
    <p class="doc-sub">
        Preset: {{ strtoupper(str_replace('_', ' ', $p)) }} &bull; Total Baris: {{ count($rows) }}
        @if (! empty($appliedFilters))
            &bull; Filter:
            @foreach ($appliedFilters as $fk => $fv)
                {{ $fk }}={{ $fv }}@if (! $loop->last), @endif
            @endforeach
        @endif
    </p>
</div>

@if (! empty($summaryMetrics))
<table class="metrics">
    <tr>
        @foreach ($summaryMetrics as $m)
            <td class="metric-cell">
                <div class="metric-label">{{ $m['label'] }}</div>
                <div class="metric-val">{{ $m['value'] }}</div>
            </td>
        @endforeach
    </tr>
</table>
@endif

@if (count($rows) === 0)
    <div class="empty-box">Tidak ada data aktual yang cocok dengan filter dan cakupan otorisasi Anda.</div>
@else
    <table class="data">
        <thead>
            <tr>
                <th style="width: 24px;">#</th>
                @foreach ($headers as $idx => $h)
                    <th class="{{ in_array($idx, $numericIndexes ?? [], true) ? 'num' : '' }}">{{ $h }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $rIdx => $row)
                <tr>
                    <td>{{ $rIdx + 1 }}</td>
                    @foreach ($row as $cIdx => $cell)
                        <td class="{{ in_array($cIdx, $numericIndexes ?? [], true) ? 'num' : '' }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<div class="footer-bar">
    {{ $branding['footer_text'] ?? 'AEROHR Enterprise HRIS' }} &bull; {{ $generatedAt }}
</div>
</body>
</html>
