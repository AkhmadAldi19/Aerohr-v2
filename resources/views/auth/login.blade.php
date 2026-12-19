@extends('layouts.guest')

@section('title', 'Masuk — AEROHR HRIS')

@section('content')
<div class="min-h-screen flex items-center justify-center p-4 sm:p-6">
    <div class="w-full max-w-5xl rounded-3xl overflow-hidden bg-white dark:bg-[#0B132B] border border-slate-200/80 dark:border-slate-800 shadow-2xl grid grid-cols-1 lg:grid-cols-12">

        {{-- Left Brand Panel --}}
        <div class="lg:col-span-5 bg-gradient-to-br from-[#0066FF] via-[#0052CC] to-[#0B132B] text-white p-8 lg:p-10 flex flex-col justify-between">
            <div>
                <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-white/15 backdrop-blur-md flex items-center justify-center">
                        <img src="{{ asset('images/logos/Untitled-1-03.png') }}" alt="AEROHR" class="h-6 w-6 object-contain brightness-0 invert">
                    </span>
                    <span class="text-lg tracking-[0.14em]"><span class="font-medium">AERO</span><span class="font-extrabold">HR</span></span>
                </a>

                <h1 class="text-2xl sm:text-3xl font-extrabold tracking-[-0.02em] leading-snug mt-8">
                    Satu pintu masuk, <span class="text-[#FFA000]">tampilan adaptif</span> per role.
                </h1>
                <p class="text-sm text-blue-100 mt-3 leading-relaxed">
                    Masuk sebagai Owner, HR Manager, Finance, Manager/Mandor, Karyawan, Pelamar, atau Superadmin — sistem langsung membuka ruang kerja yang sesuai.
                </p>
            </div>

            @if (app()->environment(['local', 'testing']))
            <div class="mt-8 pt-6 border-t border-white/15">
                <p class="text-[11px] font-bold tracking-wider text-[#FFA000] mb-2.5"><span class="uppercase">Klik Cepat Akun Demo</span> (password: <code class="font-mono text-white">password</code>)</p>
                <div class="flex flex-wrap gap-1.5 text-[11px]">
                    @foreach ([
                        ['Superadmin', 'superadmin@aerohr.id'],
                        ['Owner', 'owner@nusantara.id'],
                        ['HR Manager', 'hr@nusantara.id'],
                        ['HR Staff', 'hrstaff@nusantara.id'],
                        ['Finance', 'finance@nusantara.id'],
                        ['Manager Kantor', 'manager@nusantara.id'],
                        ['Mandor Pabrik', 'mandor@nusantara.id'],
                        ['Karyawan Kantor', 'staff@nusantara.id'],
                        ['Operator Pabrik', 'operator@nusantara.id'],
                        ['Pelamar', 'pelamar@email.com'],
                    ] as [$label, $email])
                        <button type="button" onclick="fillDemoLogin('{{ $email }}')"
                            class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 border border-white/15 font-medium transition cursor-pointer">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- Right Auth Form --}}
        <div class="lg:col-span-7 p-8 lg:p-12 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <a href="{{ route('home') }}" class="text-xs font-semibold text-[#475569] dark:text-slate-400 hover:text-[#0066FF]">&larr; Beranda</a>
                <button type="button" onclick="toggleAeroV2Theme()"
                    class="px-3 py-1.5 rounded-full bg-[#F0F5FF] dark:bg-[#111C3A] border border-slate-200 dark:border-slate-700 text-xs font-semibold text-[#0B132B] dark:text-slate-200 cursor-pointer">
                    <span class="dark:hidden">🌙 Mode Malam</span>
                    <span class="hidden dark:inline">☀️ Mode Siang</span>
                </button>
            </div>

            @php $showLocalDemo = app()->environment(['local', 'testing']); @endphp
            <div class="my-8">
                <h2 class="text-2xl font-bold text-[#0B132B] dark:text-white tracking-tight">Masuk ke AEROHR HRIS</h2>
                <p class="text-sm text-[#475569] dark:text-slate-400 mt-1">
                    {{ $showLocalDemo ? 'Gunakan email perusahaan atau klik salah satu akun demo di panel kiri.' : 'Masuk menggunakan email dan kata sandi perusahaan Anda.' }}
                </p>

                @if ($errors->any())
                    <div class="mt-4 px-4 py-3 rounded-xl bg-rose-500/10 border border-rose-500/25 text-rose-600 dark:text-rose-300 text-xs font-semibold">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login.attempt') }}" class="mt-6 space-y-4">
                    @csrf
                    <div>
                        <label for="loginEmail" class="block text-xs font-semibold text-[#475569] dark:text-slate-300 mb-1.5">Email</label>
                        <input type="email" id="loginEmail" name="email" value="{{ old('email', $showLocalDemo ? 'owner@nusantara.id' : '') }}" required autofocus
                            class="aero-input w-full px-4 py-3 text-sm">
                    </div>

                    <div>
                        <label for="loginPassword" class="block text-xs font-semibold text-[#475569] dark:text-slate-300 mb-1.5">Kata Sandi</label>
                        <input type="password" id="loginPassword" name="password" value="{{ $showLocalDemo ? 'password' : '' }}" required
                            class="aero-input w-full px-4 py-3 text-sm">
                    </div>

                    <label class="flex items-center gap-2 text-xs text-[#475569] dark:text-slate-400 cursor-pointer">
                        <input type="checkbox" name="remember" checked class="rounded border-slate-300 text-[#0066FF] focus:ring-[#0066FF]">
                        <span>Ingat sesi saya</span>
                    </label>

                    <button type="submit"
                        class="w-full py-3.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-sm font-semibold shadow-lg shadow-[#0066FF]/25 transition cursor-pointer">
                        Masuk ke Portal &rarr;
                    </button>
                </form>
            </div>

            <p class="text-xs text-center text-[#475569] dark:text-slate-400">
                Belum punya akun perusahaan? <a href="{{ route('register') }}" class="text-[#0066FF] font-bold hover:underline">Daftar Gratis</a>
            </p>
        </div>
    </div>
</div>

<script>
    function fillDemoLogin(email) {
        document.getElementById('loginEmail').value = email;
        document.getElementById('loginPassword').value = 'password';
    }
</script>
@endsection
