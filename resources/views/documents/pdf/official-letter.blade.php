<!DOCTYPE html>
<html lang="{{ $branding['default_language'] ?? 'id' }}">
<head>
<meta charset="utf-8">
<title>{{ $document->title }}</title>
@php
    $p = $preset ?? 'corporate_formal';
    $isBw = $p === 'black_and_white';
    $primary = $isBw ? '#111111' : ($branding['primary_color'] ?? '#0B132B');
    $accent = $isBw ? '#333333' : ($branding['secondary_color'] ?? '#0066FF');
@endphp
<style>
    @page { margin: 18mm 18mm 18mm 18mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #1E293B; margin: 0; line-height: 1.6; }
    .watermark { position: fixed; top: 38%; left: 10%; width: 80%; text-align: center; font-size: 56pt; font-weight: bold; color: rgba(148,163,184,0.18); transform: rotate(-28deg); z-index: -1; }
    .letterhead { width: 100%; border-collapse: collapse; border-bottom: {{ $p === 'minimalist' ? '1px solid #CBD5E1' : '3px double '.$primary }}; padding-bottom: 10px; margin-bottom: 16px; }
    .logo { max-height: 52px; max-width: 130px; }
    .co-name { font-size: 15pt; font-weight: bold; color: {{ $primary }}; margin: 0; }
    .co-meta { font-size: 8pt; color: #475569; margin: 3px 0 0; }
    .doc-heading { text-align: center; margin-bottom: 16px; }
    .doc-heading h1 { font-size: 13.5pt; font-weight: bold; text-transform: uppercase; color: {{ $primary }}; margin: 0; text-decoration: {{ $p === 'corporate_formal' ? 'underline' : 'none' }}; }
    .doc-num { font-size: 9pt; color: #475569; margin-top: 4px; }
    .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 9.5pt; }
    .meta-table td { padding: 3px 4px; vertical-align: top; }
    .body-block { margin: 12px 0; text-align: justify; white-space: pre-line; }
    .sig-table { width: 100%; border-collapse: collapse; margin-top: 28px; page-break-inside: avoid; }
    .sig-table td { width: 33%; vertical-align: top; text-align: center; padding: 6px; font-size: 9pt; }
    .sig-space { height: 52px; }
    .sig-name { font-weight: bold; text-decoration: underline; color: {{ $primary }}; }
    .sig-role { font-size: 8pt; color: #475569; }
    .verify-box { margin-top: 20px; padding: 8px 10px; border: 1px solid #CBD5E1; background: {{ $isBw ? '#FFF' : '#F8FAFC' }}; page-break-inside: avoid; }
    .verify-table { width: 100%; border-collapse: collapse; font-size: 7.5pt; color: #475569; }
    .footer-bar { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #64748B; border-top: 1px solid #CBD5E1; padding-top: 4px; }
</style>
</head>
<body>
@if (! empty($watermark))
    <div class="watermark">{{ $watermark }}</div>
@endif

<table class="letterhead">
    <tr>
        @if (! empty($branding['logo_data_uri']))
            <td style="width: 78px; padding-right: 12px;">
                <img src="{{ $branding['logo_data_uri'] }}" class="logo" alt="Logo">
            </td>
        @endif
        <td>
            <p class="co-name">{{ $branding['legal_name'] ?? 'Perusahaan' }}</p>
            <p class="co-meta">
                {{ $branding['address'] ?: '' }}
                @if (! empty($branding['phone'])) &bull; Telp: {{ $branding['phone'] }} @endif
                @if (! empty($branding['email'])) &bull; Email: {{ $branding['email'] }} @endif
            </p>
        </td>
        <td style="text-align: right; width: 120px; font-size: 7.5pt; color: #64748B;">
            {{ strtoupper($document->classification) }}<br>
            v{{ $document->version }}
        </td>
    </tr>
</table>

<div class="doc-heading">
    <h1>{{ $document->title }}</h1>
    <div class="doc-num">Nomor: <strong>{{ $documentNumber }}</strong></div>
</div>

<table class="meta-table">
    <tr><td style="width: 110px;"><strong>Perihal</strong></td><td>: {{ $document->subject ?: $document->title }}</td></tr>
    <tr><td><strong>Status</strong></td><td>: {{ strtoupper($document->status) }}</td></tr>
    <tr><td><strong>Tanggal</strong></td><td>: {{ $document->issued_at?->format('d M Y') ?? now()->format('d M Y') }}</td></tr>
</table>

<div class="body-block">{{ $openingText }}</div>
<div class="body-block">{{ $bodyText }}</div>
<div class="body-block">{{ $closingText }}</div>

<table class="sig-table">
    <tr>
        <td>
            <div>Disusun oleh,</div>
            <div class="sig-space"></div>
            <div class="sig-name">{{ $signatories['prepared_by']['name'] ?? '-' }}</div>
            <div class="sig-role">{{ $signatories['prepared_by']['title'] ?? 'HR Administration' }}</div>
        </td>
        <td>
            @if (! empty($signatories['approved_by']))
                <div>Disetujui oleh,</div>
                <div class="sig-space"></div>
                <div class="sig-name">{{ $signatories['approved_by']['name'] }}</div>
                <div class="sig-role">{{ $signatories['approved_by']['title'] ?? 'Authorized Approver' }}</div>
            @endif
        </td>
        <td>
            <div>Mengetahui / Penerima,</div>
            <div class="sig-space"></div>
            <div class="sig-name">{{ $document->content_snapshot['candidate_name'] ?: ($document->content_snapshot['employee_name'] ?? '________________') }}</div>
            <div class="sig-role">Tanda Tangan Basah / Konfirmasi</div>
        </td>
    </tr>
</table>

@if (! empty($qrDataUri))
<div class="verify-box">
    <table class="verify-table">
        <tr>
            <td style="width: 68px;">
                <img src="{{ $qrDataUri }}" style="width: 60px; height: 60px;" alt="QR Verification">
            </td>
            <td>
                <strong>Verifikasi Keabsahan Penerbitan Dokumen</strong><br>
                Pindai QR ini untuk memverifikasi status penerbitan nomor <strong>{{ $documentNumber }}</strong> pada sistem AEROHR.<br>
                <em>Catatan: QR ini adalah verifikasi catatan penerbitan internal, bukan tanda tangan elektronik tersertifikasi.</em>
            </td>
        </tr>
    </table>
</div>
@endif

<div class="footer-bar">
    {{ $branding['footer_text'] ?? 'AEROHR Enterprise HRIS' }} &bull; {{ $generatedAt }}
</div>
</body>
</html>
