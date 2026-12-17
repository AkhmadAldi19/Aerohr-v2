{{-- Global Quick Search Modal (Ctrl + K) --}}
<div id="cmdPaletteBackdrop" class="fixed inset-0 z-[70] hidden bg-slate-950/60 backdrop-blur-xs items-start justify-center pt-[12vh] px-4" onclick="if(event.target === this) closeCmdPalette()">
    <div class="w-full max-w-lg rounded-2xl bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden">
        <div class="flex items-center gap-3 px-4 py-3.5 border-b border-slate-100 dark:border-slate-800">
            <svg class="w-4 h-4 text-[#0066FF] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z"/></svg>
            <input id="cmdPaletteInput" type="text" placeholder="Ketik nama menu, karyawan, tugas, atau pengumuman..."
                class="w-full bg-transparent text-sm text-[#0B132B] dark:text-white placeholder:text-slate-400 focus:outline-none">
            <button type="button" onclick="closeCmdPalette()" class="text-[11px] font-bold px-2 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500 cursor-pointer">ESC</button>
        </div>
        <div id="cmdPaletteResults" class="max-h-80 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800/80 p-2">
            <p class="p-4 text-xs text-slate-400 text-center">Memuat pintasan cepat...</p>
        </div>
    </div>
</div>

<script>
    (function () {
        let timer = null;
        const backdrop = document.getElementById('cmdPaletteBackdrop');
        const input = document.getElementById('cmdPaletteInput');
        const list = document.getElementById('cmdPaletteResults');

        async function loadResults(q) {
            try {
                const res = await fetch(`{{ route('search.quick') }}?q=${encodeURIComponent(q)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();
                const items = data.items || [];
                if (!items.length) {
                    list.innerHTML = '<p class="p-5 text-xs text-slate-400 text-center">Tidak ada hasil yang cocok.</p>';
                    return;
                }
                list.innerHTML = items.map(it => `
                    <a href="${it.url}" class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl hover:bg-[#F0F5FF] dark:hover:bg-white/5 transition">
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-[#0B132B] dark:text-white truncate">${it.title}</p>
                            <p class="text-[11px] text-[#475569] dark:text-slate-400 truncate">${it.sub || ''}</p>
                        </div>
                        <span class="shrink-0 text-[10px] font-bold uppercase px-2 py-0.5 rounded-md bg-[#0066FF]/10 text-[#0066FF]">${it.type}</span>
                    </a>
                `).join('');
            } catch (e) {
                list.innerHTML = '<p class="p-5 text-xs text-rose-500 text-center">Gagal memuat pencarian.</p>';
            }
        }

        window.openCmdPalette = function () {
            backdrop.classList.remove('hidden');
            backdrop.classList.add('flex');
            input.value = '';
            input.focus();
            loadResults('');
        };

        window.closeCmdPalette = function () {
            backdrop.classList.add('hidden');
            backdrop.classList.remove('flex');
        };

        input?.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(() => loadResults(input.value), 160);
        });

        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                if (backdrop.classList.contains('hidden')) openCmdPalette();
                else closeCmdPalette();
            } else if (e.key === 'Escape' && !backdrop.classList.contains('hidden')) {
                closeCmdPalette();
            }
        });
    })();
</script>
