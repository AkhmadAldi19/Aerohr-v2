<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kartu Identitas Digital (CR80) — {{ $member->name }}</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 24px; }
        .actions { max-width: 720px; margin: 0 auto 20px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .btn { background: #0066FF; color: #fff; border: 0; padding: 10px 16px; border-radius: 10px; font-weight: 600; font-size: 13px; cursor: pointer; text-decoration: none; }
        .sheet { display: flex; flex-wrap: wrap; gap: 24px; justify-content: center; }
        .cr80 {
            width: 85.60mm; height: 53.98mm; border-radius: 3.18mm; overflow: hidden;
            box-shadow: 0 10px 25px rgba(15, 23, 42, .15); background: #fff; display: flex; flex-direction: column;
            border: 1px solid #cbd5e1;
        }
        .cr80-header { background: {{ $branding['primary_color'] }}; color: {{ $branding['text_color'] }}; padding: 3mm 4mm; display: flex; justify-content: space-between; align-items: center; }
        .cr80-body { flex: 1; padding: 3.5mm 4mm; display: flex; gap: 3.5mm; align-items: center; }
        .photo { width: 20mm; height: 24mm; border-radius: 2mm; object-fit: cover; background: #e2e8f0; display: flex; align-items: center; justify-content: center; font-weight: 800; color: #475569; font-size: 16px; overflow: hidden; flex-shrink: 0; }
        .meta { flex: 1; min-width: 0; }
        .name { font-size: 11pt; font-weight: 800; color: #0B132B; margin: 0 0 1mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .role { font-size: 8pt; font-weight: 600; color: {{ $branding['secondary_color'] }}; margin: 0 0 1.5mm; }
        .sub { font-size: 7pt; color: #475569; margin: 0.4mm 0; }
        .qr-box { width: 20mm; height: 20mm; flex-shrink: 0; }
        .qr-box svg { width: 100%; height: 100%; }
        .cr80-footer { background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 1.5mm 4mm; font-size: 6.5pt; color: #64748b; display: flex; justify-content: space-between; }
        @media print {
            body { background: #fff; padding: 0; }
            .actions { display: none; }
            .cr80 { box-shadow: none; break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <div>
            <strong>Kartu Identitas CR80 (85.60 × 53.98 mm)</strong>
            <div style="font-size:12px;color:#475569;">Pencetakan fisik menjadi tanggung jawab masing-masing perusahaan.</div>
        </div>
        <div style="display:flex;gap:8px;">
            <button type="button" onclick="window.print()" class="btn">Cetak / Simpan PDF</button>
            <a href="{{ url()->previous() }}" class="btn" style="background:#334155;">Kembali</a>
        </div>
    </div>

    <div class="sheet">
        {{-- Front Side --}}
        <div class="cr80">
            <div class="cr80-header">
                <span style="font-size:8.5pt;font-weight:800;letter-spacing:.4px;">{{ $member->tenant?->name ?? 'AEROHR' }}</span>
                <span style="font-size:6.5pt;opacity:.85;">EMPLOYEE ID</span>
            </div>
            <div class="cr80-body">
                <div class="photo">
                    @if ($member->official_photo_path)
                        <img src="{{ route('app.employees.photo.serve', ['member' => $member->id, 'variant' => 'thumb']) }}" alt="{{ $member->name }}" style="width:100%;height:100%;object-fit:cover;">
                    @else
                        {{ strtoupper(substr($member->name, 0, 2)) }}
                    @endif
                </div>
                <div class="meta">
                    <p class="name">{{ $member->name }}</p>
                    <p class="role">{{ $member->position_title ?? 'Karyawan' }}</p>
                    <p class="sub">ID Karyawan: <strong>{{ $member->employee_code ?? '-' }}</strong></p>
                    <p class="sub">Divisi: {{ $member->department?->name ?? '-' }}</p>
                    <p class="sub">Kartu: {{ $card?->card_number ?? 'Belum Diterbitkan' }}</p>
                </div>
                <div class="qr-box">{!! $qrSvg !!}</div>
            </div>
            <div class="cr80-footer">
                <span>Terbit: {{ $card?->issued_at?->format('d/m/Y') ?? '-' }}</span>
                <span>Berlaku: {{ $card?->expires_at?->format('d/m/Y') ?? 'Selama Aktif' }}</span>
            </div>
        </div>

        {{-- Back Side --}}
        <div class="cr80">
            <div class="cr80-header" style="background:{{ $branding['secondary_color'] }};">
                <span style="font-size:8pt;font-weight:700;">VERIFIKASI IDENTITAS DIGITAL</span>
                <span style="font-size:6.5pt;">CR80</span>
            </div>
            <div class="cr80-body" style="flex-direction:column;justify-content:center;text-align:center;gap:2mm;">
                <p style="font-size:7.5pt;color:#334155;margin:0;line-height:1.4;">
                    Kartu ini adalah properti <strong>{{ $member->tenant?->name }}</strong>.
                    Pindai QR untuk memverifikasi status keaktifan kartu. QR tidak menyimpan data sensitif dan tidak dapat digunakan tanpa otorisasi perangkat absensi.
                </p>
                <p style="font-size:6.5pt;color:#64748b;margin:0;">No. Kartu: {{ $card?->card_number ?? '-' }}</p>
            </div>
            <div class="cr80-footer">
                <span>{{ $branding['footer_text'] ?? 'AEROHR Digital ID' }}</span>
                <span>{{ ($branding['layout'] ?? 'landscape') === 'portrait' ? '53.98 × 85.60 mm' : '85.60 × 53.98 mm' }}</span>
            </div>
        </div>
    </div>
</body>
</html>
