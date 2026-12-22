<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Digital ID Card PDF — {{ $branding['legal_name'] ?? 'AEROHR' }}</title>
@php
    $primary = $cardBranding['primary_color'] ?? ($branding['primary_color'] ?? '#0B132B');
    $secondary = $cardBranding['secondary_color'] ?? ($branding['secondary_color'] ?? '#0066FF');
    $isPortrait = ($cardLayout ?? 'landscape') === 'portrait';
    $cardW = $mode === 'cr80' ? ($isPortrait ? '53.4mm' : '85.0mm') : ($isPortrait ? '53.98mm' : '85.60mm');
    $cardH = $mode === 'cr80' ? ($isPortrait ? '84.8mm' : '53.2mm') : ($isPortrait ? '85.60mm' : '53.98mm');
@endphp
<style>
    @page { margin: {{ $mode === 'cr80' ? '0mm' : '10mm' }}; }
    body { font-family: "DejaVu Sans", sans-serif; margin: 0; padding: 0; background: #FFFFFF; color: #0F172A; }
    .sheet-grid { width: 100%; border-collapse: separate; border-spacing: 6mm; }
    .card-wrap { display: inline-block; {{ $cropMarks ? 'border: 0.4pt dashed #94A3B8; padding: 1.5mm;' : '' }} page-break-inside: avoid; }
    .id-card {
        width: {{ $cardW }};
        height: {{ $cardH }};
        border: 0.5pt solid #CBD5E1;
        overflow: hidden;
        background: #FFFFFF;
        box-sizing: border-box;
    }
    .id-head { background: {{ $primary }}; color: #FFFFFF; padding: 2.5mm 3mm; font-size: 6.5pt; font-weight: bold; }
    .id-accent { height: 1.2mm; background: {{ $secondary }}; }
    .id-body { padding: 2.5mm 3mm; }
    .photo { width: 17mm; height: 21mm; object-fit: cover; border: 0.5pt solid #CBD5E1; border-radius: 2px; }
    .photo-empty { width: 17mm; height: 21mm; background: #E2E8F0; text-align: center; line-height: 21mm; font-size: 5.5pt; color: #64748B; }
    .qr { width: 17mm; height: 17mm; }
    .emp-name { font-size: 8pt; font-weight: bold; color: {{ $primary }}; margin: 0 0 1mm; }
    .emp-meta { font-size: 6pt; color: #475569; margin: 0.6mm 0; }
    .id-foot { font-size: 5pt; color: #64748B; border-top: 0.4pt solid #E2E8F0; padding: 1.2mm 3mm; }
</style>
</head>
<body>
@if ($mode === 'cr80')
    @php($c = $cards[0])
    <div class="id-card">
        <div class="id-head">{{ $branding['legal_name'] ?? 'AEROHR' }}</div>
        <div class="id-accent"></div>
        <div class="id-body">
            <table style="width:100%; border-collapse:collapse;">
                <tr>
                    <td style="width:19mm; vertical-align:top;">
                        @if (! empty($c['photo_data_uri']))
                            <img src="{{ $c['photo_data_uri'] }}" class="photo" alt="Foto">
                        @else
                            <div class="photo-empty">FOTO</div>
                        @endif
                    </td>
                    <td style="vertical-align:top; padding: 0 2mm;">
                        <p class="emp-name">{{ $c['employee']->name }}</p>
                        <p class="emp-meta"><strong>ID Karyawan:</strong> {{ $c['employee']->employee_code ?? '-' }}</p>
                        <p class="emp-meta">{{ $c['employee']->position_title ?? '-' }}</p>
                        <p class="emp-meta">{{ $c['employee']->department?->name ?? '-' }}</p>
                    </td>
                    <td style="width:18mm; text-align:right; vertical-align:top;">
                        <img src="{{ $c['qr_data_uri'] }}" class="qr" alt="QR">
                    </td>
                </tr>
            </table>
        </div>
        <div class="id-foot">{{ $cardBranding['footer_text'] ?? 'AEROHR Digital ID' }} &bull; {{ $c['card']?->card_number ?? 'CARD' }}</div>
    </div>
@else
    <table class="sheet-grid">
        @foreach (array_chunk($cards, 2) as $pair)
            <tr>
                @foreach ($pair as $c)
                    <td style="vertical-align:top;">
                        <div class="card-wrap">
                            <div class="id-card">
                                <div class="id-head">{{ $branding['legal_name'] ?? 'AEROHR' }}</div>
                                <div class="id-accent"></div>
                                <div class="id-body">
                                    <table style="width:100%; border-collapse:collapse;">
                                        <tr>
                                            <td style="width:19mm; vertical-align:top;">
                                                @if (! empty($c['photo_data_uri']))
                                                    <img src="{{ $c['photo_data_uri'] }}" class="photo" alt="Foto">
                                                @else
                                                    <div class="photo-empty">FOTO</div>
                                                @endif
                                            </td>
                                            <td style="vertical-align:top; padding: 0 2mm;">
                                                <p class="emp-name">{{ $c['employee']->name }}</p>
                                                <p class="emp-meta"><strong>ID Karyawan:</strong> {{ $c['employee']->employee_code ?? '-' }}</p>
                                                <p class="emp-meta">{{ $c['employee']->position_title ?? '-' }}</p>
                                                <p class="emp-meta">{{ $c['employee']->department?->name ?? '-' }}</p>
                                            </td>
                                            <td style="width:18mm; text-align:right; vertical-align:top;">
                                                <img src="{{ $c['qr_data_uri'] }}" class="qr" alt="QR">
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                                <div class="id-foot">{{ $cardBranding['footer_text'] ?? 'AEROHR Digital ID' }} &bull; {{ $c['card']?->card_number ?? 'CARD' }}</div>
                            </div>
                        </div>
                    </td>
                @endforeach
                @if (count($pair) === 1)<td></td>@endif
            </tr>
        @endforeach
    </table>
@endif
</body>
</html>
