@extends('layouts.app')

@section('title', 'Inventaris & Aset Perusahaan — AEROHR v2')

@section('content')
<div class="space-y-5">
    <div>
        <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Asset &amp; Inventory Tracking</span>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Inventaris &amp; Aset Perusahaan</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Catat laptop, HP kerja, ID card, hingga seragam/APD pabrik yang diserahkan ke karyawan dan pantau pengembaliannya.</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Total Aset Terdaftar</p>
            <p class="text-2xl font-extrabold text-[#0B132B] dark:text-white mt-1 tabular-nums">{{ $assets->count() }}</p>
        </div>
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Sedang Dipinjam Karyawan</p>
            <p class="text-2xl font-extrabold text-[#0066FF] mt-1 tabular-nums">{{ $assets->where('status', 'Dipinjam')->count() }}</p>
        </div>
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Tersedia di Gudang / HR</p>
            <p class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 tabular-nums">{{ $assets->whereIn('status', ['Tersedia', 'Dikembalikan'])->count() }}</p>
        </div>
    </div>

    {{-- Register New Asset --}}
    <div class="aero-card p-5">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Tambah / Serahkan Aset Baru</h2>
        <form method="POST" action="{{ route('app.assets.store') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
            @csrf
            <input type="text" name="asset_code" required placeholder="Kode Aset (AST-003)" class="aero-input px-3 py-2.5 text-xs">
            <input type="text" name="name" required placeholder="Nama Aset (MacBook Pro 14)" class="aero-input px-3 py-2.5 text-xs">
            <select name="category" required class="aero-input px-3 py-2.5 text-xs">
                <option value="Laptop">Laptop</option>
                <option value="HP Kerja">HP Kerja</option>
                <option value="ID Card">ID Card</option>
                <option value="Seragam/APD">Seragam/APD</option>
                <option value="Kendaraan">Kendaraan</option>
                <option value="Lainnya">Lainnya</option>
            </select>
            <input type="text" name="serial_number" placeholder="Serial Number (opsional)" class="aero-input px-3 py-2.5 text-xs">
            <select name="assigned_to" class="aero-input px-3 py-2.5 text-xs">
                <option value="">-- Simpan di Gudang (Tersedia) --</option>
                @foreach ($employees as $emp)
                    <option value="{{ $emp->id }}">Serahkan ke: {{ $emp->name }}</option>
                @endforeach
            </select>
            <select name="condition" required class="aero-input px-3 py-2.5 text-xs">
                <option value="Baik">Kondisi: Baik</option>
                <option value="Perlu Servis">Kondisi: Perlu Servis</option>
                <option value="Rusak">Kondisi: Rusak</option>
            </select>
            <input type="text" name="notes" placeholder="Catatan serah terima..." class="aero-input px-3 py-2.5 text-xs">
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">
                + Simpan Aset
            </button>
        </form>
    </div>

    {{-- Asset List --}}
    <div class="aero-card overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Daftar Inventaris ({{ $assets->count() }})</h2>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($assets as $asset)
                <form method="POST" action="{{ route('app.assets.update', $asset) }}" class="p-4 sm:px-5 grid grid-cols-1 lg:grid-cols-12 gap-3 items-center text-xs">
                    @csrf @method('PATCH')
                    <div class="lg:col-span-4">
                        <p class="font-bold text-[#0B132B] dark:text-white">{{ $asset->name }} <span class="text-[#0066FF]">({{ $asset->asset_code }})</span></p>
                        <p class="text-[11px] text-[#475569] dark:text-slate-400">
                            {{ $asset->category }}
                            @if ($asset->serial_number) &bull; SN: {{ $asset->serial_number }} @endif
                            @if ($asset->assigned_at) &bull; Sejak {{ $asset->assigned_at->format('d M Y') }} @endif
                        </p>
                    </div>
                    <div class="lg:col-span-3">
                        <select name="assigned_to" class="aero-input w-full px-2.5 py-2 text-xs">
                            <option value="">-- Tidak Dipinjam --</option>
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->id }}" @selected($asset->assigned_to === $emp->id)>{{ $emp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="lg:col-span-2">
                        <select name="status" class="aero-input w-full px-2.5 py-2 text-xs font-semibold">
                            <option value="Tersedia" @selected($asset->status === 'Tersedia')>Tersedia</option>
                            <option value="Dipinjam" @selected($asset->status === 'Dipinjam')>Dipinjam</option>
                            <option value="Dikembalikan" @selected($asset->status === 'Dikembalikan')>Dikembalikan</option>
                        </select>
                    </div>
                    <div class="lg:col-span-2">
                        <select name="condition" class="aero-input w-full px-2.5 py-2 text-xs">
                            <option value="Baik" @selected($asset->condition === 'Baik')>Baik</option>
                            <option value="Perlu Servis" @selected($asset->condition === 'Perlu Servis')>Perlu Servis</option>
                            <option value="Rusak" @selected($asset->condition === 'Rusak')>Rusak</option>
                        </select>
                    </div>
                    <div class="lg:col-span-1 text-right">
                        <button type="submit" class="px-3 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Update</button>
                    </div>
                </form>
            @empty
                <div class="p-8 text-center text-xs text-slate-400">Belum ada aset perusahaan yang terdaftar.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
