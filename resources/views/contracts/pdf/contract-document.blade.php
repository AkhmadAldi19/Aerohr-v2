<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $resolvedTemplate['subject'] ?? ('Ringkasan Kontrak ' . $contract->contract_number) }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1e293b; margin: 24px; }
        .watermark { position: fixed; top: 42%; left: 10%; width: 80%; text-align: center; font-size: 28px; font-weight: bold; color: rgba(148, 163, 184, 0.22); transform: rotate(-28deg); z-index: -1; }
        .header { border-bottom: 2px solid {{ $branding['primary_color'] ?? '#0B132B' }}; padding-bottom: 10px; margin-bottom: 14px; }
        .company { font-size: 16px; font-weight: bold; color: {{ $branding['primary_color'] ?? '#0B132B' }}; }
        .meta { font-size: 9px; color: #64748b; margin-top: 2px; }
        .banner { background: #fef3c7; border: 1px solid #f59e0b; padding: 8px 10px; font-size: 9.5px; margin-bottom: 14px; color: #92400e; }
        .tpl-copy { background: #f8fafc; border-left: 3px solid {{ $branding['secondary_color'] ?? '#0066FF' }}; padding: 8px 10px; margin-bottom: 12px; font-size: 10.5px; line-height: 1.5; }
        h2 { font-size: 12.5px; margin: 14px 0 6px; color: #0B132B; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; page-break-inside: auto; }
        tr { page-break-inside: avoid; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; font-size: 10px; }
        .sig-grid { margin-top: 26px; width: 100%; border-collapse: collapse; }
        .sig-grid td { border: none; width: 50%; text-align: center; padding-top: 36px; vertical-align: bottom; }
        .footer { margin-top: 22px; border-top: 1px solid #e2e8f0; padding-top: 8px; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @php
        $df = $dateFormat ?? ($branding['date_format'] ?? 'd M Y');
        $isDraftDoc = $docType === 'draft_renewal' || in_array($contract->status, ['draft', 'under_review'], true);
    @endphp

    @if (! empty($branding['enable_watermark']))
        <div class="watermark">{{ $isDraftDoc ? 'DRAFT — BELUM DITANDATANGANI' : 'DOKUMEN ADMINISTRATIF HRIS' }}</div>
    @endif

    <div class="header">
        @if (! empty($branding['logo_data_uri']))
            <img src="{{ $branding['logo_data_uri'] }}" alt="Logo" style="height:30px; margin-bottom:6px;">
        @endif
        <div class="company">{{ $branding['legal_name'] ?? $contract->tenant?->name }}</div>
        <div class="meta">
            {{ $branding['address'] ?? '' }}
            @if (! empty($branding['phone'])) &bull; {{ $branding['phone'] }} @endif
            @if (! empty($branding['email'])) &bull; {{ $branding['email'] }} @endif
        </div>
        <div class="meta">Template: {{ $resolvedTemplate['label'] ?? 'Ringkasan Kontrak' }} ({{ $resolvedTemplate['key'] ?? 'contract_summary' }}) &bull; Referensi: {{ $contract->contract_number }} (v{{ $contract->version }})</div>
    </div>

    <div class="banner">
        <strong>{{ $isDraftDoc ? 'DRAFT DOKUMEN — BELUM DITANDATANGANI:' : 'CATATAN DOKUMEN ADMINISTRATIF:' }}</strong>
        {{ $resolvedTemplate['closing'] ?? 'Dokumen ini dihasilkan oleh sistem AEROHR untuk keperluan administrasi internal dan bukan pengganti kontrak tertandatangani secara hukum.' }}
    </div>

    @if (! empty($resolvedTemplate['opening']) || ! empty($resolvedTemplate['body']))
        <div class="tpl-copy">
            @if (! empty($resolvedTemplate['opening'])) <div>{{ $resolvedTemplate['opening'] }}</div> @endif
            @if (! empty($resolvedTemplate['body'])) <div style="margin-top:4px;">{{ $resolvedTemplate['body'] }}</div> @endif
        </div>
    @endif

    <h2>1. Identitas Karyawan &amp; Perjanjian Kerja</h2>
    <table>
        <tr><th style="width:30%">Nama Karyawan</th><td>{{ $contract->employee?->name }} ({{ $contract->employee?->employee_code }})</td></tr>
        <tr><th>Divisi / Jabatan</th><td>{{ $contract->department?->name ?? '-' }} / {{ $contract->position?->name ?? $contract->employee?->position_title }}</td></tr>
        <tr><th>Nomor Perjanjian</th><td>{{ $contract->contract_number }}</td></tr>
        <tr><th>Jenis Perjanjian</th><td>{{ $contract->agreementTypeLabel() }}</td></tr>
        <tr><th>Periode Berlaku</th><td>{{ $contract->start_date?->format($df) }} s/d {{ $contract->end_date ? $contract->end_date->format($df) : 'Tidak Terbatas (PKWTT)' }}</td></tr>
        <tr><th>Status Kontrak</th><td>{{ $contract->statusLabel() }}</td></tr>
        @if ($contract->previousContract && (! $isSelfOnly || in_array($contract->previousContract->status, \App\Services\ContractLifecycleService::EMPLOYEE_VISIBLE_STATUSES, true)))
            <tr><th>Kontrak Sebelumnya</th><td>{{ $contract->previousContract->contract_number }} ({{ $contract->previousContract->statusLabel() }})</td></tr>
        @endif
    </table>

    @php
        $visibleEvaluations = $isSelfOnly
            ? $contract->evaluations->filter(fn ($ev) => $ev->is_visible_to_employee && $ev->status === 'finalized')
            : $contract->evaluations;
    @endphp
    @if ($visibleEvaluations->isNotEmpty())
        <h2>2. Ringkasan Evaluasi Terkait</h2>
        <table>
            <thead><tr><th>Periode</th><th>Tipe</th><th>Kebijakan Data</th><th>Skor</th><th>Status</th></tr></thead>
            <tbody>
                @foreach ($visibleEvaluations as $ev)
                    <tr>
                        <td>{{ $ev->period_label }}</td>
                        <td>{{ $ev->evaluation_type }}</td>
                        <td>{{ $ev->missing_data_policy }}</td>
                        <td>{{ $ev->weighted_score ?? '-' }}</td>
                        <td>{{ ucfirst($ev->status) }} (Rev {{ $ev->revision }})</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (! empty($branding['show_signature_block']))
        <table class="sig-grid">
            <tr>
                <td>
                    <div>Disiapkan / Dikonfirmasi Perusahaan</div>
                    <div style="margin-top:42px; font-weight:bold;">( {{ $isSelfOnly ? 'Pejabat Berwenang HR' : ($contract->approver?->name ?? 'Pejabat Berwenang HR') }} )</div>
                </td>
                <td>
                    <div>Karyawan Terkait</div>
                    <div style="margin-top:42px; font-weight:bold;">( {{ $contract->employee?->name ?? 'Karyawan' }} )</div>
                </td>
            </tr>
        </table>
    @endif

    <div class="footer">
        {{ $branding['footer_text'] ?? 'AEROHR Enterprise HRIS' }} &bull; Dicetak oleh {{ $generatedBy->name }} pada {{ $generatedAt->format($df . ' H:i') }} WIB.
    </div>
</body>
</html>
