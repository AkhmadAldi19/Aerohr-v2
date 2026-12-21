<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AEROHR Attendance Kiosk Mode</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #0B132B; color: #f8fafc; margin: 0; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px; }
        .panel { background: #1e293b; border: 1px solid #334155; border-radius: 20px; padding: 28px; max-width: 560px; width: 100%; }
        .clock { font-size: 40px; font-weight: 800; letter-spacing: 1px; text-align: center; margin: 8px 0 4px; font-variant-numeric: tabular-nums; }
        .input { width: 100%; box-sizing: border-box; padding: 12px 14px; border-radius: 12px; border: 1px solid #475569; background: #0f172a; color: #fff; font-size: 14px; margin-bottom: 10px; }
        .btn { width: 100%; padding: 13px; border-radius: 12px; border: 0; background: #0066FF; color: #fff; font-weight: 700; font-size: 15px; cursor: pointer; }
        .status { margin-top: 16px; padding: 14px; border-radius: 12px; font-size: 14px; display: none; }
        .ok { background: rgba(16,185,129,.18); border: 1px solid #10b981; color: #6ee7b7; }
        .err { background: rgba(239,68,68,.18); border: 1px solid #ef4444; color: #fca5a5; }
    </style>
</head>
<body>
    <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;color:#94a3b8;">
            <span>AEROHR ATTENDANCE KIOSK</span>
            <span id="netStatus">Online</span>
        </div>
        <div class="clock" id="serverClock">--:--:--</div>
        <p style="text-align:center;font-size:12px;color:#94a3b8;margin:0 0 20px;">
            Pindai Kartu QR Karyawan (USB Scanner / Kamera). Layar akan otomatis reset agar tidak terjadi antrean shift.
        </p>

        <form id="kioskForm">
            <input type="text" id="deviceCode" class="input" placeholder="Kode Perangkat (contoh: DEV-1-XXXXXX)" required>
            <input type="password" id="deviceSecret" class="input" placeholder="Secret Perangkat Kiosk" required>
            <select id="scanMethod" class="input">
                <option value="two_step_qr_selfie_gps">Two-Step (QR Kiosk + Selfie &amp; GPS HP)</option>
                <option value="two_step_qr_selfie">Two-Step (QR Kiosk + Selfie HP)</option>
                <option value="qr_kiosk_selfie">QR + Selfie Kiosk (Kamera Perangkat Ini)</option>
                <option value="qr_card_only">QR Kartu Saja (Immediate)</option>
            </select>
            <input type="text" id="qrToken" class="input" placeholder="Tempelkan / Pindai QR Token di sini..." autofocus required>
            <button type="submit" class="btn">Pindai Sekarang</button>
        </form>

        {{-- Kiosk Selfie Capture Panel (Method 4: qr_kiosk_selfie — auto-clears employee state after confirm/cancel) --}}
        <div id="kioskSelfieBox" style="display:none;margin-top:16px;padding:16px;border-radius:14px;background:#0f172a;border:1px solid #334155;">
            <p id="kioskSelfieTitle" style="font-size:13px;font-weight:700;margin:0 0 8px;"></p>
            <input type="file" id="kioskSelfieFile" accept="image/jpeg,image/png,image/webp" capture="user" class="input">
            <div style="display:flex;gap:8px;">
                <button type="button" id="kioskSelfieConfirm" class="btn" style="flex:1;">Konfirmasi Selfie</button>
                <button type="button" id="kioskSelfieCancel" class="btn" style="flex:1;background:#475569;">Batal / Reset</button>
            </div>
        </div>

        <div id="scanResult" class="status"></div>
    </div>

    <script>
        let activeChallenge = null;
        function tick() {
            document.getElementById('serverClock').textContent = new Date().toLocaleTimeString('id-ID', { hour12: false });
            document.getElementById('netStatus').textContent = navigator.onLine ? 'Online' : 'Offline';
        }
        tick(); setInterval(tick, 1000);

        function resetKioskState() {
            activeChallenge = null;
            document.getElementById('kioskSelfieBox').style.display = 'none';
            document.getElementById('kioskSelfieTitle').textContent = '';
            document.getElementById('kioskSelfieFile').value = '';
            const qrInput = document.getElementById('qrToken');
            qrInput.value = '';
            qrInput.focus();
        }

        document.getElementById('kioskSelfieCancel').addEventListener('click', () => {
            resetKioskState();
        });

        document.getElementById('kioskSelfieConfirm').addEventListener('click', async () => {
            if (!activeChallenge) return;
            const file = document.getElementById('kioskSelfieFile').files[0];
            const box = document.getElementById('scanResult');
            if (!file) { box.className = 'status err'; box.textContent = 'Ambil foto selfie terlebih dahulu.'; box.style.display = 'block'; return; }
            const fd = new FormData();
            fd.append('verification_id', activeChallenge.verification_id);
            fd.append('kiosk_challenge_token', activeChallenge.kiosk_challenge_token);
            fd.append('selfie', file);
            const resp = await fetch('{{ route('kiosk.selfie-complete') }}', {
                method: 'POST',
                headers: {
                    'X-Aero-Device-Code': document.getElementById('deviceCode').value.trim(),
                    'X-Aero-Device-Secret': document.getElementById('deviceSecret').value.trim(),
                },
                body: fd,
            });
            const data = await resp.json();
            box.className = 'status ' + (data.ok ? 'ok' : 'err');
            box.textContent = data.message || 'Selesai';
            box.style.display = 'block';
            resetKioskState();
            setTimeout(() => { box.style.display = 'none'; }, 3500);
        });

        document.getElementById('kioskForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const box = document.getElementById('scanResult');
            const qrInput = document.getElementById('qrToken');
            box.style.display = 'none';
            try {
                const resp = await fetch('{{ route('kiosk.scan') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Aero-Device-Code': document.getElementById('deviceCode').value.trim(),
                        'X-Aero-Device-Secret': document.getElementById('deviceSecret').value.trim(),
                    },
                    body: JSON.stringify({
                        qr_token: qrInput.value.trim(),
                        method: document.getElementById('scanMethod').value,
                    }),
                });
                const data = await resp.json();
                if (data.ok && data.mode === 'kiosk_selfie') {
                    activeChallenge = { verification_id: data.verification_id, kiosk_challenge_token: data.kiosk_challenge_token };
                    document.getElementById('kioskSelfieTitle').textContent = (data.employee_name || 'Karyawan') + ' — Ambil Selfie Kiosk';
                    document.getElementById('kioskSelfieBox').style.display = 'block';
                    qrInput.value = '';
                    return;
                }
                box.className = 'status ' + (data.ok ? 'ok' : 'err');
                box.textContent = (data.employee_name ? data.employee_name + ' — ' : '') + (data.message || 'Selesai');
                box.style.display = 'block';
                resetKioskState();
                setTimeout(() => { box.style.display = 'none'; }, 3500);
            } catch {
                box.className = 'status err';
                box.textContent = 'Koneksi ke server terputus.';
                box.style.display = 'block';
            }
        });
    </script>
</body>
</html>
