<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Verifikasi Dokumen Resmi — AEROHR</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #0B132B; color: #f8fafc; margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 18px; padding: 26px; max-width: 480px; width: 100%; }
        .badge { display: inline-block; padding: 5px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .ok { background: rgba(16,185,129,.2); color: #6ee7b7; border: 1px solid #10b981; }
        .bad { background: rgba(239,68,68,.2); color: #fca5a5; border: 1px solid #ef4444; }
        .row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #334155; font-size: 13px; }
        .k { color: #94a3b8; }
        .note { margin-top: 14px; font-size: 11px; color: #94a3b8; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="card">
        <div style="font-size:11px;font-weight:700;letter-spacing:1px;color:#38bdf8;margin-bottom:8px;">AEROHR DOCUMENT VERIFICATION</div>
        @if (! $verification)
            <span class="badge bad">TIDAK DITEMUKAN / TIDAK VALID</span>
            <p style="font-size:13px;color:#cbd5e1;margin-top:12px;">Token verifikasi dokumen tidak ditemukan atau tidak valid.</p>
        @else
            <span class="badge {{ $verification['valid'] ? 'ok' : 'bad' }}">
                {{ $verification['valid'] ? 'TERVERIFIKASI — DOKUMEN RESMI AKTIF' : 'TIDAK AKTIF ('.strtoupper($verification['status']).')' }}
            </span>
            <div style="margin-top:16px;">
                <div class="row"><span class="k">Penerbit</span><strong>{{ $verification['company_name'] }}</strong></div>
                <div class="row"><span class="k">Jenis Dokumen</span><strong>{{ $verification['document_type'] }}</strong></div>
                <div class="row"><span class="k">Nomor Referensi</span><strong>{{ $verification['masked_number'] }}</strong></div>
                <div class="row"><span class="k">Versi</span><strong>v{{ $verification['version'] }}</strong></div>
                <div class="row"><span class="k">Tanggal Terbit</span><strong>{{ $verification['issued_date'] ?? '-' }}</strong></div>
                <div class="row"><span class="k">Klasifikasi</span><strong>{{ strtoupper($verification['classification']) }}</strong></div>
                @if (! empty($verification['pdf_sha256_prefix']))
                    <div class="row"><span class="k">Hash PDF (Prefix)</span><code>{{ $verification['pdf_sha256_prefix'] }}</code></div>
                @endif
            </div>
            <p class="note">{{ $verification['disclaimer'] }}</p>
        @endif
    </div>
</body>
</html>
