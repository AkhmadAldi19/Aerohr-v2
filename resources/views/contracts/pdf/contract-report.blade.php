<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Kontrak {{ $reportType }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1e293b; margin: 20px; }
        .header { border-bottom: 2px solid #0B132B; padding-bottom: 8px; margin-bottom: 12px; }
        .title { font-size: 15px; font-weight: bold; color: #0B132B; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
        th { background: #f1f5f9; }
        .footer { margin-top: 18px; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $branding['legal_name'] ?? 'AEROHR' }} &mdash; Laporan Kontrak ({{ $reportType }})</div>
        <div>Total Terfilter: {{ $contracts->count() }} kontrak &bull; Dicetak: {{ $generatedAt->format('d M Y H:i') }} WIB oleh {{ $generatedBy->name }}</div>
    </div>
    <table>
        <thead>
            <tr><th>No. Kontrak</th><th>Karyawan</th><th>Divisi</th><th>Jenis</th><th>Mulai</th><th>Berakhir</th><th>Status</th></tr>
        </thead>
        <tbody>
            @forelse ($contracts as $c)
                <tr>
                    <td>{{ $c->contract_number }}</td>
                    <td>{{ $c->employee?->name }} ({{ $c->employee?->employee_code }})</td>
                    <td>{{ $c->department?->name ?? '-' }}</td>
                    <td>{{ $c->agreementTypeLabel() }}</td>
                    <td>{{ $c->start_date?->format('d M Y') }}</td>
                    <td>{{ $c->end_date ? $c->end_date->format('d M Y') : 'Tetap' }}</td>
                    <td>{{ $c->statusLabel() }}</td>
                </tr>
            @empty
                <tr><td colspan="7">Tidak ada data kontrak sesuai filter.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">{{ $branding['footer_text'] ?? 'AEROHR Enterprise HRIS' }} &bull; Dokumen laporan internal perusahaan.</div>
</body>
</html>
