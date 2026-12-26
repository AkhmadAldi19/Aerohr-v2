@props(['plans' => [], 'settings' => [], 'leadCollectionEnabled' => true])

@php
    $planNames = collect($plans)->pluck('name')->filter()->values();
    if ($planNames->isEmpty()) {
        $planNames = collect(['Basic', 'Professional', 'Enterprise']);
    }
    $hasDemoFlash = session('demo_success') || session('demo_duplicate') || $errors->hasAny(['contact_name', 'company_name', 'business_email', 'phone', 'industry', 'employee_count', 'package_interest', 'message', 'privacy_acknowledged', 'demo']);
@endphp

<dialog id="pubDemoDialog" class="pub-dialog" aria-labelledby="pubDemoTitle">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:8px">
        <h2 id="pubDemoTitle" style="font-size:22px;font-weight:700;margin:0">Request Demo AEROHR</h2>
        <button type="button" id="pubCloseDemo" aria-label="Tutup dialog"
                style="border:0;background:#eef3fa;border-radius:50%;width:34px;height:34px;font-size:20px;color:#536782">×</button>
    </div>
    <p style="font-size:13px;color:var(--muted);margin:0 0 14px">
        Isi informasi kontak bisnis Anda. Permintaan demo akan disimpan aman untuk ditindaklanjuti oleh tim AEROHR.
    </p>

    @if (session('demo_success'))
        <div role="status" style="background:#e8f7ee;color:#13613e;padding:14px;border-radius:12px;font-size:13px;margin-bottom:14px">
            <strong>Permintaan Demo Tersimpan</strong><br>
            {{ session('demo_success') }}
        </div>
    @endif

    @if (session('demo_duplicate'))
        <div role="status" style="background:#fff4e0;color:#92570f;padding:14px;border-radius:12px;font-size:13px;margin-bottom:14px">
            <strong>Permintaan Serupa Sudah Tercatat</strong><br>
            {{ session('demo_duplicate') }}
        </div>
    @endif

    @if ($errors->any())
        <div role="alert" style="background:#fef2f2;color:#b91c1c;padding:12px 14px;border-radius:12px;font-size:13px;margin-bottom:14px">
            <ul style="margin:0;padding-left:18px">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (! $leadCollectionEnabled)
        <div role="status" style="background:#fff4e0;color:#92570f;padding:16px;border-radius:14px;font-size:13px;line-height:1.6">
            <strong>Formulir Permintaan Demo Publik Sedang Dinonaktifkan / Mode Demonstrasi</strong><br>
            Pengumpulan data lead publik belum diaktifkan pada lingkungan ini. Tidak ada data yang dikirim atau disimpan.
        </div>
    @else
    <form id="pubDemoForm" method="POST" action="{{ route('public.demo.submit') }}" style="display:grid;gap:11px">
        @csrf
        {{-- Honeypot anti-spam trap --}}
        <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true">
            <label for="website_hp">Jangan isi kolom ini</label>
            <input type="text" name="website_hp" id="website_hp" tabindex="-1" autocomplete="off" value="">
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div>
                <label for="demo_contact_name" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Nama Kontak *</label>
                <input id="demo_contact_name" name="contact_name" type="text" required maxlength="120" value="{{ old('contact_name') }}" placeholder="Contoh: Budi Santoso" class="pub-field">
            </div>
            <div>
                <label for="demo_company_name" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Nama Perusahaan *</label>
                <input id="demo_company_name" name="company_name" type="text" required maxlength="160" value="{{ old('company_name') }}" placeholder="PT Contoh Nusantara" class="pub-field">
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div>
                <label for="demo_business_email" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Email Bisnis *</label>
                <input id="demo_business_email" name="business_email" type="email" required maxlength="160" value="{{ old('business_email') }}" placeholder="nama@perusahaan.co.id" class="pub-field">
            </div>
            <div>
                <label for="demo_phone" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Nomor Telepon (Opsional)</label>
                <input id="demo_phone" name="phone" type="tel" maxlength="40" value="{{ old('phone') }}" placeholder="+62 812-xxxx-xxxx" class="pub-field">
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div>
                <label for="demo_industry" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Industri *</label>
                <select id="demo_industry" name="industry" required class="pub-field">
                    @foreach (['Perkantoran', 'Manufaktur', 'Ritel & Distribusi', 'Jasa & Konsultan', 'Lainnya'] as $ind)
                        <option value="{{ $ind }}" @selected(old('industry', 'Perkantoran') === $ind)>{{ $ind }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="demo_employee_count" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Jumlah Karyawan *</label>
                <input id="demo_employee_count" name="employee_count" type="number" min="1" max="100000" required value="{{ old('employee_count', 50) }}" class="pub-field">
            </div>
        </div>

        <div>
            <label for="demo_package_interest" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Paket yang Diminati *</label>
            <select id="demo_package_interest" name="package_interest" required class="pub-field">
                <option value="Belum menentukan">Belum menentukan</option>
                @foreach ($planNames as $pName)
                    <option value="{{ $pName }}" @selected(old('package_interest') === $pName)>{{ $pName }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="demo_message" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Kebutuhan / Catatan (Opsional)</label>
            <textarea id="demo_message" name="message" rows="2" maxlength="1500" placeholder="Ceritakan singkat kebutuhan HRIS atau jadwal demo yang diinginkan..." class="pub-field">{{ old('message') }}</textarea>
        </div>

        <label style="display:flex;align-items:flex-start;gap:9px;font-size:12px;color:var(--muted);cursor:pointer">
            <input type="checkbox" name="privacy_acknowledged" value="1" required @checked(old('privacy_acknowledged')) style="margin-top:3px;width:16px;height:16px">
            <span>Saya menyetujui informasi kontak bisnis ini disimpan oleh AEROHR semata-mata untuk menindaklanjuti permintaan demo.</span>
        </label>

        <button type="submit" class="pub-btn pub-btn-primary" style="width:100%;margin-top:4px">Kirim Permintaan Demo</button>
    </form>
    @endif
</dialog>

@push('scripts')
<script>
(function () {
    const dialog = document.getElementById('pubDemoDialog');
    const closeBtn = document.getElementById('pubCloseDemo');
    const planSelect = document.getElementById('demo_package_interest');
    const empInput = document.getElementById('demo_employee_count');
    if (!dialog) return;

    let lastOpener = null;
    document.querySelectorAll('.js-open-demo').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            lastOpener = btn;
            const chosenPlan = btn.getAttribute('data-plan');
            if (chosenPlan && planSelect) {
                planSelect.value = chosenPlan;
            }
            const calcSlider = document.getElementById('pubEmployeeCount');
            if (calcSlider && empInput) {
                empInput.value = calcSlider.value;
            }
            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', 'open');
            }
        });
    });

    dialog.addEventListener('close', function () {
        if (lastOpener && typeof lastOpener.focus === 'function') {
            lastOpener.focus();
        }
    });

    if (closeBtn) {
        closeBtn.addEventListener('click', function () {
            dialog.close();
        });
    }

    dialog.addEventListener('click', function (e) {
        if (e.target === dialog) {
            const rect = dialog.getBoundingClientRect();
            if (e.clientX < rect.left || e.clientX > rect.right || e.clientY < rect.top || e.clientY > rect.bottom) {
                dialog.close();
            }
        }
    });

    @if ($hasDemoFlash)
    if (typeof dialog.showModal === 'function') {
        dialog.showModal();
    }
    @endif
})();
</script>
@endpush
