<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice {{ $invoice->invoice_number }} — AEROHR v2</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
    <style>
        @media print { .no-print { display: none !important; } body { background: #fff !important; } }
    </style>
</head>
<body class="bg-[#F0F5FF] text-[#0B132B] p-6 sm:p-10 antialiased">
    <div class="max-w-2xl mx-auto bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden">
        <div class="bg-[#0B132B] text-white px-7 py-6 flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-[#FFA000]">INVOICE LANGGANAN SAAS</p>
                <h1 class="text-xl font-extrabold mt-1">AEROHR v2 Platform</h1>
                <p class="text-xs text-slate-300 mt-0.5">Nomor: {{ $invoice->invoice_number }}</p>
            </div>
            <button type="button" onclick="window.print()" class="no-print px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-bold cursor-pointer">
                Cetak / Simpan PDF
            </button>
        </div>

        <div class="p-7 space-y-6 text-xs">
            <div class="grid grid-cols-2 gap-4 pb-5 border-b border-slate-200">
                <div>
                    <p class="text-slate-400">Ditagihkan Kepada</p>
                    <p class="font-bold text-sm mt-0.5">{{ $invoice->tenant->name }}</p>
                    <p class="text-slate-500">{{ $invoice->tenant->email }}</p>
                </div>
                <div class="text-right">
                    <p class="text-slate-400">Status &amp; Jatuh Tempo</p>
                    <p class="font-bold text-sm mt-0.5 {{ $invoice->status === 'Lunas' ? 'text-emerald-600' : 'text-[#FFA000]' }}">
                        {{ $invoice->status }}
                    </p>
                    <p class="text-slate-500">Jatuh Tempo: {{ $invoice->due_date->format('d M Y') }}</p>
                </div>
            </div>

            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-400 uppercase text-[10px]">
                        <th class="py-2">Deskripsi Layanan</th>
                        <th class="py-2">Periode</th>
                        <th class="py-2 text-right">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr>
                        <td class="py-3.5 font-semibold">Langganan AEROHR v2 — Paket {{ strtoupper($invoice->plan_slug) }}</td>
                        <td class="py-3.5 text-slate-600">{{ $invoice->billing_period }}</td>
                        <td class="py-3.5 text-right font-bold tabular-nums">Rp {{ number_format($invoice->amount, 0, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="p-4 rounded-xl bg-[#F0F5FF] border border-[#0066FF]/20 flex items-center justify-between">
                <span class="text-sm font-bold text-[#0B132B]">Total Tagihan</span>
                <span class="text-xl font-extrabold text-[#0066FF] tabular-nums">Rp {{ number_format($invoice->amount, 0, ',', '.') }}</span>
            </div>

            @if ($invoice->payment_note)
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-[11px] text-slate-600">
                    <strong>Catatan Pembayaran:</strong> {{ $invoice->payment_note }}
                    @if ($invoice->paid_at)
                        &bull; Diverifikasi pada {{ $invoice->paid_at->format('d M Y H:i') }}
                    @endif
                </div>
            @endif

            <p class="text-[11px] text-slate-400 text-center">Invoice resmi PT AEROHR Teknologi Nusantara. Sah secara elektronik tanpa tanda tangan basah.</p>
        </div>
    </div>
</body>
</html>
