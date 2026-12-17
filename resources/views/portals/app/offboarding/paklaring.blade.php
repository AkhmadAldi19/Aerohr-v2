<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Keterangan Kerja (Paklaring) — {{ $case->user->name }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff !important; } }</style>
</head>
<body class="bg-[#F0F5FF] text-[#0B132B] p-6 sm:p-10 antialiased">
    <div class="max-w-2xl mx-auto bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden">
        <div class="bg-[#0B132B] text-white px-8 py-6 flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-[#FFA000]">SURAT KETERANGAN KERJA (PAKLARING)</p>
                <h1 class="text-xl font-extrabold mt-1">{{ $tenant->name }}</h1>
            </div>
            <button type="button" onclick="window.print()" class="no-print px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-bold cursor-pointer">
                Cetak / Simpan PDF
            </button>
        </div>

        <div class="p-8 space-y-5 text-sm leading-relaxed">
            <p class="text-xs text-slate-500">No. Referensi: PKL/{{ $case->id }}/{{ now()->format('m/Y') }}</p>

            <p>Dengan ini manajemen <strong>{{ $tenant->name }}</strong> menerangkan bahwa:</p>

            <div class="p-4 rounded-xl bg-[#F8FAFC] border border-slate-200 space-y-1.5 text-xs">
                <div class="grid grid-cols-3"><span class="text-slate-500">Nama Lengkap</span><strong class="col-span-2">: {{ $case->user->name }}</strong></div>
                <div class="grid grid-cols-3"><span class="text-slate-500">Nomor Induk (NIP)</span><strong class="col-span-2">: {{ $case->user->employee_code ?? '-' }}</strong></div>
                <div class="grid grid-cols-3"><span class="text-slate-500">Jabatan Terakhir</span><strong class="col-span-2">: {{ $case->user->position_title ?? '-' }}</strong></div>
                <div class="grid grid-cols-3"><span class="text-slate-500">Divisi</span><strong class="col-span-2">: {{ $case->user->department?->name ?? '-' }}</strong></div>
                <div class="grid grid-cols-3"><span class="text-slate-500">Tanggal Berakhir</span><strong class="col-span-2">: {{ $case->last_working_day->translatedFormat('d F Y') }} ({{ $case->exit_type }})</strong></div>
            </div>

            <p>Benar telah bekerja sebagai karyawan di <strong>{{ $tenant->name }}</strong> dan telah menyelesaikan seluruh kewajiban serah terima sesuai ketentuan perusahaan. Kami mengucapkan terima kasih atas dedikasi dan kontribusi selama bergabung bersama kami.</p>

            <p>Demikian surat keterangan ini dibuat dengan sebenarnya untuk dapat dipergunakan sebagaimana mestinya.</p>

            <div class="pt-8 flex justify-end">
                <div class="text-center text-xs">
                    <p>{{ now()->translatedFormat('d F Y') }}</p>
                    <p class="font-bold mt-1">{{ $tenant->name }}</p>
                    <div class="h-14"></div>
                    <p class="font-bold underline">Departemen Human Resources (HR)</p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
