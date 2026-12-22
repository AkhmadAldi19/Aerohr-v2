<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Slip Gaji — {{ $run?->period ?? 'Periode' }}</title>
<style>
    @page { margin: 15mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1E293B; margin: 0; }
    .watermark { position: fixed; top: 38%; left: 10%; width: 80%; text-align: center; font-size: 52pt; font-weight: bold; color: rgba(148,163,184,0.16); transform: rotate(-28deg); z-index: -1; }
    .head { border-bottom: 2px solid {{ $branding['primary_color'] ?? '#0B132B' }}; padding-bottom: 8px; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    th, td { padding: 5px 6px; border: 1px solid #CBD5E1; font-size: 9pt; }
    th { background: #F1F5F9; text-align: left; }
    .num { text-align: right; }
    .net { font-size: 11pt; font-weight: bold; background: #EFF6FF; color: #0B132B; }
</style>
</head>
<body>
@if (! empty($watermark))<div class="watermark">{{ $watermark }}</div>@endif
<div class="head">
    <strong style="font-size: 13pt;">{{ $branding['legal_name'] ?? 'Perusahaan' }}</strong><br>
    <span style="font-size: 9pt; color: #475569;">SLIP GAJI KARYAWAN (CONFIDENTIAL) &bull; Periode: {{ $run?->period ?? '-' }}</span>
</div>
<table>
    <tr><th>Nama Karyawan</th><td>{{ $employee?->name ?? '-' }}</td><th>ID Karyawan</th><td>{{ $employee?->employee_code ?? '-' }}</td></tr>
    <tr><th>Divisi</th><td>{{ $employee?->department?->name ?? '-' }}</td><th>Jabatan</th><td>{{ $employee?->position_title ?? '-' }}</td></tr>
</table>
<table>
    <thead><tr><th>Komponen</th><th class="num">Jumlah (IDR)</th></tr></thead>
    <tbody>
        <tr><td>Gaji Pokok</td><td class="num">{{ number_format((float) ($item->base_salary ?? 0), 0, ',', '.') }}</td></tr>
        <tr><td>Tunjangan &amp; Lembur</td><td class="num">{{ number_format((float) ($item->allowances ?? 0) + (float) ($item->overtime_pay ?? 0), 0, ',', '.') }}</td></tr>
        <tr><td>Total Potongan</td><td class="num">-{{ number_format((float) ($item->deductions ?? 0), 0, ',', '.') }}</td></tr>
        <tr class="net"><td>Gaji Bersih (Take Home Pay)</td><td class="num">Rp {{ number_format((float) ($item->net_salary ?? 0), 0, ',', '.') }}</td></tr>
    </tbody>
</table>
<p style="font-size: 7.5pt; color: #64748B;">Dicetak melalui AEROHR pada {{ $generatedAt }}. Dokumen ini bersifat rahasia (Confidential).</p>
</body>
</html>
