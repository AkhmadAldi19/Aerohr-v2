<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Biodata Karyawan — {{ $employee->name }}</title>
@php
    $p = $preset ?? 'corporate_formal';
    $isBw = $p === 'black_and_white';
    $primary = $isBw ? '#111111' : ($branding['primary_color'] ?? '#0B132B');
@endphp
<style>
    @page { margin: 15mm 15mm 16mm 15mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1E293B; margin: 0; line-height: 1.5; }
    .watermark { position: fixed; top: 40%; left: 10%; width: 80%; text-align: center; font-size: 54pt; font-weight: bold; color: rgba(148,163,184,0.16); transform: rotate(-28deg); z-index: -1; }
    .header { width: 100%; border-collapse: collapse; border-bottom: 2px solid {{ $primary }}; padding-bottom: 8px; margin-bottom: 14px; }
    .photo { width: 88px; height: 108px; object-fit: cover; border: 1px solid #CBD5E1; border-radius: 6px; }
    .photo-placeholder { width: 88px; height: 108px; border: 1px dashed #94A3B8; text-align: center; line-height: 108px; font-size: 8pt; color: #64748B; }
    .sec-title { font-size: 10.5pt; font-weight: bold; color: {{ $primary }}; border-bottom: 1px solid #CBD5E1; padding-bottom: 3px; margin: 14px 0 8px; text-transform: uppercase; }
    table.kv { width: 100%; border-collapse: collapse; font-size: 9pt; }
    table.kv td { padding: 4px 6px; border-bottom: 1px solid #E2E8F0; vertical-align: top; }
    table.kv td.k { width: 170px; font-weight: bold; color: #475569; }
    .footer-bar { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #64748B; border-top: 1px solid #CBD5E1; padding-top: 4px; }
</style>
</head>
<body>
@if (! empty($watermark))
    <div class="watermark">{{ $watermark }}</div>
@endif

<table class="header">
    <tr>
        <td>
            <div style="font-size: 13pt; font-weight: bold; color: {{ $primary }};">{{ $branding['legal_name'] ?? 'Perusahaan' }}</div>
            <div style="font-size: 10pt; font-weight: bold; margin-top: 2px;">BIODATA RESMI KARYAWAN ({{ strtoupper($variant) }})</div>
            <div style="font-size: 7.5pt; color: #64748B;">Dicetak: {{ $generatedAt }} oleh {{ $generatedBy }}</div>
        </td>
        <td style="width: 96px; text-align: right;">
            @if (! empty($photoDataUri))
                <img src="{{ $photoDataUri }}" class="photo" alt="Foto Resmi">
            @else
                <div class="photo-placeholder">Tanpa Foto</div>
            @endif
        </td>
    </tr>
</table>

<div class="sec-title">Identitas Kepegawaian</div>
<table class="kv">
    <tr><td class="k">Nama Lengkap</td><td>{{ $employee->name }}</td></tr>
    <tr><td class="k">ID Karyawan</td><td>{{ $employee->employee_code ?? '-' }}</td></tr>
    <tr><td class="k">Jabatan</td><td>{{ $employee->position_title ?? '-' }}</td></tr>
    <tr><td class="k">Divisi / Departemen</td><td>{{ $employee->department?->name ?? '-' }}</td></tr>
    <tr><td class="k">Status Kepegawaian</td><td>{{ $employee->contract_type ?? 'PKWTT' }} &bull; {{ $employee->is_active ? 'Aktif' : 'Nonaktif' }}</td></tr>
    <tr><td class="k">Tanggal Bergabung</td><td>{{ $employee->join_date?->format('d M Y') ?? ($employee->created_at?->format('d M Y') ?? '-') }}</td></tr>
    <tr><td class="k">Lokasi Kerja</td><td>{{ $employee->officeLocation?->name ?? '-' }}</td></tr>
    <tr><td class="k">Shift Kerja</td><td>{{ $employee->workShift?->name ?? '-' }}</td></tr>
</table>

@if ($variant !== 'compact' && $showContact)
<div class="sec-title">Informasi Kontak Terotorisasi</div>
<table class="kv">
    <tr><td class="k">Email Kerja</td><td>{{ $employee->email }}</td></tr>
    <tr><td class="k">No. Telepon</td><td>{{ $employee->phone ?? '-' }}</td></tr>
</table>
@endif

<div style="margin-top: 16px; font-size: 7.5pt; color: #64748B; border-top: 1px dashed #CBD5E1; padding-top: 6px;">
    Proteksi Privasi AEROHR: Nomor identitas kependudukan (NIK/KTP), rekening bank, gaji pokok, data medis, dan foto selfie absensi dikecualikan secara default dari cetakan biodata ini.
</div>

<div class="footer-bar">
    {{ $branding['footer_text'] ?? 'AEROHR Enterprise HRIS' }} &bull; {{ $generatedAt }}
</div>
</body>
</html>
