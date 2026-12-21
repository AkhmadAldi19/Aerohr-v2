@extends('layouts.app')

@section('title', 'Konfirmasi Absensi Two-Step — AEROHR v3')

@section('content')
<div class="max-w-lg mx-auto space-y-5">
    <div class="aero-card p-6 space-y-4">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Two-Step Smart Attendance</span>
            <h1 class="text-xl font-bold text-[#0B132B] dark:text-white mt-1">Konfirmasi Selfie &amp; GPS</h1>
            <p class="text-xs text-[#475569] dark:text-slate-400 mt-1">
                Scan kartu Anda tercatat pada <strong>{{ $verification->scanned_at->format('H:i:s') }}</strong>
                @if ($verification->device) di <strong>{{ $verification->device->name }}</strong>@endif.
                Batas waktu verifikasi: <strong>{{ $verification->expires_at->format('H:i:s') }}</strong>.
            </p>
        </div>

        <form method="POST" action="{{ route('ess.attendance-verify.complete', $verification) }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold mb-1.5">Foto Selfie Langsung (Kamera)</label>
                <input type="file" name="selfie" accept="image/jpeg,image/png,image/webp" capture="user" required class="aero-input w-full px-3 py-2 text-xs">
            </div>

            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block text-[11px] font-semibold mb-1">Latitude</label>
                    <input type="text" name="lat" id="latInput" required readonly class="aero-input w-full px-2.5 py-2 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold mb-1">Longitude</label>
                    <input type="text" name="lng" id="lngInput" required readonly class="aero-input w-full px-2.5 py-2 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold mb-1">Akurasi (m)</label>
                    <input type="number" name="gps_accuracy_m" id="accInput" required readonly class="aero-input w-full px-2.5 py-2 text-xs">
                </div>
            </div>

            <button type="button" onclick="grabGps()" class="w-full py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold cursor-pointer">
                Ambil Lokasi GPS Sekarang
            </button>

            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-sm font-bold cursor-pointer">
                Selesaikan Verifikasi Absensi
            </button>
        </form>
    </div>
</div>

<script>
function grabGps() {
    if (!navigator.geolocation) { alert('Browser tidak mendukung GPS.'); return; }
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            document.getElementById('latInput').value = pos.coords.latitude.toFixed(7);
            document.getElementById('lngInput').value = pos.coords.longitude.toFixed(7);
            document.getElementById('accInput').value = Math.max(1, Math.round(pos.coords.accuracy));
        },
        () => alert('Izin lokasi ditolak atau GPS tidak tersedia.'),
        { enableHighAccuracy: true, timeout: 10000 }
    );
}
</script>
@endsection
