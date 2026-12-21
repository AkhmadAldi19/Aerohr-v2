<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Verifikasi Kartu Identitas — AEROHR</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #0B132B; color: #f8fafc; margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 18px; padding: 28px; max-width: 420px; width: 100%; }
        .badge { display: inline-block; padding: 5px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .valid { background: rgba(16, 185, 129, .18); color: #34d399; }
        .invalid { background: rgba(239, 68, 68, .18); color: #f87171; }
        .row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #334155; font-size: 13px; }
        .label { color: #94a3b8; }
    </style>
</head>
<body>
    <div class="card">
        <div style="margin-bottom:14px;">
            <span class="badge {{ $verification['valid'] ? 'valid' : 'invalid' }}">
                {{ $verification['valid'] ? 'Kartu Valid & Aktif' : 'Kartu Tidak Valid' }}
            </span>
        </div>
        <h1 style="font-size:18px;margin:0 0 8px;">Verifikasi Identitas Digital</h1>
        <p style="font-size:12px;color:#94a3b8;margin:0 0 18px;">
            Halaman verifikasi publik ini menerapkan prinsip pengungkapan minimum dan tidak mencatat absensi.
        </p>

        @if ($verification['valid'])
            <div class="row"><span class="label">Perusahaan</span><strong>{{ $verification['company_name'] }}</strong></div>
            <div class="row"><span class="label">Nomor Kartu</span><strong>{{ $verification['card_number'] }}</strong></div>
            @if (! empty($verification['employee_name']))
                <div class="row"><span class="label">Nama</span><strong>{{ $verification['employee_name'] }}</strong></div>
            @endif
            @if (! empty($verification['employee_code']))
                <div class="row"><span class="label">ID Karyawan</span><strong>{{ $verification['employee_code'] }}</strong></div>
            @endif
            @if (! empty($verification['position_title']))
                <div class="row"><span class="label">Jabatan</span><strong>{{ $verification['position_title'] }}</strong></div>
            @endif
            @if (! empty($verification['department_name']))
                <div class="row"><span class="label">Divisi</span><strong>{{ $verification['department_name'] }}</strong></div>
            @endif
            <div class="row" style="border:0;"><span class="label">Diterbitkan</span><span>{{ $verification['issued_at'] ?? '-' }}</span></div>
        @else
            <p style="font-size:13px;color:#fca5a5;">{{ $verification['message'] ?? 'Kartu tidak valid.' }}</p>
        @endif
    </div>
</body>
</html>
