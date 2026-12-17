<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Slip Gaji {{ $item->run->period }} — {{ $item->user->name }}</title>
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
                <p class="text-[11px] font-bold uppercase tracking-widest text-[#FFA000]">SLIP GAJI RESMI</p>
                <h1 class="text-xl font-extrabold mt-1">{{ $tenant->name }}</h1>
                <p class="text-xs text-slate-300 mt-0.5">Periode Penggajian: {{ $item->run->period }}</p>
            </div>
            <button type="button" onclick="window.print()" class="no-print px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-bold cursor-pointer">
                Cetak / Simpan PDF
            </button>
        </div>

        <div class="p-7 space-y-6 text-xs">
            <div class="grid grid-cols-2 gap-4 pb-5 border-b border-slate-200">
                <div>
                    <p class="text-slate-400">Nama Karyawan</p>
                    <p class="font-bold text-sm mt-0.5">{{ $item->user->name }}</p>
                    <p class="text-slate-500">{{ $item->user->employee_code }} &bull; {{ $item->user->position_title }}</p>
                </div>
                <div class="text-right">
                    <p class="text-slate-400">Divisi &amp; Status</p>
                    <p class="font-bold text-sm mt-0.5">{{ $item->user->department?->name ?? '-' }}</p>
                    <p class="text-emerald-600 font-bold">{{ $item->payment_status }}</p>
                    @if ($item->user->bank_name || $item->user->bank_account)
                        <p class="text-slate-500 mt-0.5">{{ $item->user->bank_name }} &bull; {{ $item->user->bank_account }}</p>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                <div class="space-y-2.5">
                    <p class="font-bold uppercase tracking-wider text-[#0066FF]">Penerimaan</p>
                    <div class="flex justify-between"><span>Gaji Pokok</span><strong class="tabular-nums">Rp {{ number_format($item->base_salary, 0, ',', '.') }}</strong></div>
                    <div class="flex justify-between"><span>Tunjangan Tetap</span><strong class="tabular-nums">Rp {{ number_format($item->allowance, 0, ',', '.') }}</strong></div>
                    <div class="flex justify-between"><span>Lembur ({{ $item->overtime_hours }} jam)</span><strong class="tabular-nums">Rp {{ number_format($item->overtime_pay, 0, ',', '.') }}</strong></div>
                    <div class="flex justify-between"><span>Klaim / Reimbursement</span><strong class="tabular-nums">Rp {{ number_format($item->reimbursement_pay, 0, ',', '.') }}</strong></div>
                    @if (($item->bonus_pay ?? 0) > 0)
                        <div class="flex justify-between text-emerald-700"><span>Bonus / Insentif</span><strong class="tabular-nums">Rp {{ number_format($item->bonus_pay, 0, ',', '.') }}</strong></div>
                    @endif
                </div>

                <div class="space-y-2.5">
                    <p class="font-bold uppercase tracking-wider text-rose-600">Potongan</p>
                    <div class="flex justify-between"><span>BPJS Karyawan (3%)</span><strong class="tabular-nums text-rose-600">- Rp {{ number_format($item->bpjs_deduction, 0, ',', '.') }}</strong></div>
                    <div class="flex justify-between"><span>Estimasi PPh 21</span><strong class="tabular-nums text-rose-600">- Rp {{ number_format($item->tax_deduction, 0, ',', '.') }}</strong></div>
                    @if (($item->other_deduction ?? 0) > 0)
                        <div class="flex justify-between"><span>Potongan Lainnya</span><strong class="tabular-nums text-rose-600">- Rp {{ number_format($item->other_deduction, 0, ',', '.') }}</strong></div>
                    @endif
                </div>
            </div>

            <div class="p-4 rounded-xl bg-[#F0F5FF] border border-[#0066FF]/20 flex items-center justify-between">
                <span class="text-sm font-bold text-[#0B132B]">Total Diterima (Take-Home Pay)</span>
                <span class="text-xl font-extrabold text-[#0066FF] tabular-nums">Rp {{ number_format($item->net_salary, 0, ',', '.') }}</span>
            </div>

            <p class="text-[11px] text-slate-400 text-center">Dokumen ini diterbitkan secara elektronik oleh sistem AEROHR v2 dan sah tanpa tanda tangan basah.</p>
        </div>
    </div>
</body>
</html>
