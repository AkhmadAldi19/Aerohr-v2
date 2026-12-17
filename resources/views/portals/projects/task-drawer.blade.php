{{-- AEROHR v2 — Monu-Style Task Details Slide-over Drawer --}}
<div id="p2DrawerBackdrop" class="fixed inset-0 z-[70] hidden bg-slate-950/60 backdrop-blur-xs" onclick="closeP2TaskDrawer()"></div>

<aside id="p2TaskDrawer"
    class="fixed top-0 right-0 bottom-0 z-[75] w-full max-w-2xl bg-white dark:bg-[#0B132B] border-l border-slate-200 dark:border-slate-800 shadow-2xl transform translate-x-full transition-transform duration-300 ease-out flex flex-col">

    <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3 bg-[#F8FAFC] dark:bg-[#111C3A] shrink-0">
        <div class="min-w-0">
            <p id="p2DeptTag" class="text-[11px] font-bold uppercase tracking-wider text-[#0066FF] dark:text-[#FFA000] truncate">Detail Tugas</p>
            <p id="p2CreatorSub" class="text-xs text-[#475569] dark:text-slate-400 truncate">Memuat...</p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <button type="button" onclick="deleteP2Task()" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 cursor-pointer">Hapus</button>
            <button type="button" onclick="closeP2TaskDrawer()" class="w-8 h-8 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-500 hover:text-slate-900 dark:text-slate-300 flex items-center justify-center cursor-pointer">&times;</button>
        </div>
    </div>

    <div id="p2Loading" class="flex-1 flex items-center justify-center p-10 text-xs text-slate-400">Memuat detail tugas...</div>

    <div id="p2Body" class="hidden flex-1 overflow-y-auto px-6 py-5 space-y-6 text-xs">
        <div id="p2Toast" class="hidden px-3.5 py-2.5 rounded-xl font-semibold bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/20"></div>

        {{-- Metadata Form --}}
        <form onsubmit="saveP2Meta(event)" class="space-y-4">
            <div>
                <label class="text-[11px] font-bold uppercase tracking-wider text-[#475569] dark:text-slate-400">Judul Tugas</label>
                <input type="text" id="p2Title" required class="aero-input w-full px-3.5 py-2.5 mt-1 text-sm font-bold">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="text-[11px] font-bold uppercase tracking-wider text-[#475569] dark:text-slate-400">Status</label>
                    <select id="p2Status" class="aero-input w-full px-3 py-2 mt-1 font-semibold">
                        <option value="Belum Mulai">Belum Mulai</option>
                        <option value="Dikerjakan">Dikerjakan</option>
                        <option value="Review">Review</option>
                        <option value="Selesai">Selesai</option>
                    </select>
                </div>
                <div>
                    <label class="text-[11px] font-bold uppercase tracking-wider text-[#475569] dark:text-slate-400">Prioritas</label>
                    <select id="p2Priority" class="aero-input w-full px-3 py-2 mt-1 font-semibold">
                        <option value="Normal">Normal</option>
                        <option value="Tinggi">Tinggi</option>
                        <option value="Urgent">Urgent</option>
                    </select>
                </div>
                <div>
                    <label class="text-[11px] font-bold uppercase tracking-wider text-[#475569] dark:text-slate-400">Penanggung Jawab (PIC)</label>
                    <select id="p2Assignee" class="aero-input w-full px-3 py-2 mt-1 font-semibold"></select>
                </div>
                <div>
                    <label class="text-[11px] font-bold uppercase tracking-wider text-[#475569] dark:text-slate-400">Grup Proyek / Sprint</label>
                    <input type="text" id="p2Group" placeholder="cth. Sprint Q4" class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="text-[11px] font-bold uppercase tracking-wider text-[#475569] dark:text-slate-400">Tanggal Mulai</label>
                    <input type="date" id="p2Start" class="aero-input w-full px-3 py-2 mt-1 dark:[color-scheme:dark]">
                </div>
                <div>
                    <label class="text-[11px] font-bold uppercase tracking-wider text-[#475569] dark:text-slate-400">Deadline</label>
                    <input type="date" id="p2Due" class="aero-input w-full px-3 py-2 mt-1 dark:[color-scheme:dark]">
                </div>
            </div>

            <div>
                <label class="text-[11px] font-bold uppercase tracking-wider text-[#475569] dark:text-slate-400">Deskripsi</label>
                <textarea id="p2Desc" rows="3" placeholder="Detail pekerjaan, target hasil, atau tautan penting..." class="aero-input w-full px-3.5 py-2.5 mt-1 leading-relaxed"></textarea>
            </div>

            <div class="flex justify-end">
                <button type="submit" id="p2SaveBtn" class="px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Simpan Perubahan</button>
            </div>
        </form>

        {{-- Interactive Subtasks / Checklist --}}
        <section class="pt-5 border-t border-slate-100 dark:border-slate-800 space-y-3">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">Subtugas &amp; Checklist</h3>
                    <span id="p2SubBadge" class="px-2 py-0.5 rounded-full bg-[#F0F5FF] dark:bg-[#111C3A] text-[11px] font-bold text-[#0066FF] dark:text-[#FFA000] tabular-nums">0/0</span>
                </div>
                <span id="p2SubPct" class="font-bold text-[#0066FF] dark:text-[#FFA000] tabular-nums">0%</span>
            </div>
            <div class="w-full h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                <div id="p2SubBar" class="h-full bg-gradient-to-r from-[#0066FF] to-emerald-500 transition-all duration-300" style="width: 0%"></div>
            </div>
            <div id="p2SubList" class="space-y-2"></div>
            <form onsubmit="addP2Subtask(event)" class="flex gap-2">
                <input type="text" id="p2NewSub" placeholder="+ Tambah subtugas baru..." class="aero-input flex-1 px-3 py-2">
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-semibold cursor-pointer">Tambah</button>
            </form>
        </section>

        {{-- Attachments --}}
        <section class="pt-5 border-t border-slate-100 dark:border-slate-800 space-y-3">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">Lampiran File</h3>
                    <span id="p2AssetBadge" class="px-2 py-0.5 rounded-full bg-[#F0F5FF] dark:bg-[#111C3A] text-[11px] font-bold">0</span>
                </div>
                <label class="px-3 py-1.5 rounded-xl bg-[#0066FF]/10 hover:bg-[#0066FF]/20 text-[#0066FF] dark:text-sky-300 font-semibold cursor-pointer">
                    + Unggah File
                    <input type="file" class="hidden" onchange="uploadP2Asset(this)" accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt,.zip">
                </label>
            </div>
            <div id="p2AssetList" class="space-y-2"></div>
        </section>

        {{-- Comments --}}
        <section class="pt-5 border-t border-slate-100 dark:border-slate-800 space-y-3 pb-4">
            <div class="flex items-center gap-2">
                <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">Diskusi &amp; Komentar</h3>
                <span id="p2CommentBadge" class="px-2 py-0.5 rounded-full bg-[#F0F5FF] dark:bg-[#111C3A] text-[11px] font-bold">0</span>
            </div>
            <div id="p2CommentList" class="space-y-3"></div>
            <form onsubmit="postP2Comment(event)" class="flex items-start gap-2">
                <textarea id="p2NewComment" rows="2" placeholder="Tulis komentar atau update progres..." class="aero-input flex-1 px-3 py-2"></textarea>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Kirim</button>
            </form>
        </section>
    </div>
</aside>

<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let activeTask = null;
    let dirty = false;

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));

    function toast(msg, err = false) {
        const el = document.getElementById('p2Toast');
        el.textContent = msg;
        el.className = err
            ? 'px-3.5 py-2.5 rounded-xl font-semibold bg-rose-500/10 text-rose-600 dark:text-rose-300 border border-rose-500/20'
            : 'px-3.5 py-2.5 rounded-xl font-semibold bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/20';
        el.classList.remove('hidden');
        setTimeout(() => el.classList.add('hidden'), 2800);
    }

    function renderSubtasks(items) {
        const arr = Array.isArray(items) ? items : [];
        const done = arr.filter((i) => !!i.done).length;
        const pct = arr.length ? Math.round((done / arr.length) * 100) : 0;
        document.getElementById('p2SubBadge').textContent = `${done}/${arr.length}`;
        document.getElementById('p2SubPct').textContent = `${pct}%`;
        document.getElementById('p2SubBar').style.width = `${pct}%`;
        document.getElementById('p2SubList').innerHTML = arr.length
            ? arr.map((it, i) => `
                <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800">
                    <label class="flex items-center gap-2.5 flex-1 cursor-pointer">
                        <input type="checkbox" ${it.done ? 'checked' : ''} onchange="mutP2Sub('toggle', ${i})" class="rounded text-[#0066FF] cursor-pointer">
                        <span class="${it.done ? 'line-through text-slate-400' : 'font-medium text-[#0B132B] dark:text-slate-200'}">${esc(it.text)}</span>
                    </label>
                    <button type="button" onclick="mutP2Sub('remove', ${i})" class="text-slate-400 hover:text-rose-500 cursor-pointer px-1">&times;</button>
                </div>`).join('')
            : '<p class="text-slate-400 italic">Belum ada subtugas.</p>';
    }

    function renderAssets(items) {
        const arr = Array.isArray(items) ? items : [];
        document.getElementById('p2AssetBadge').textContent = String(arr.length);
        document.getElementById('p2AssetList').innerHTML = arr.length
            ? arr.map((a) => `
                <div class="flex items-center justify-between gap-3 p-2.5 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800">
                    <div class="flex items-center gap-2.5 min-w-0">
                        ${a.is_image ? `<img src="${esc(a.preview_url)}" class="w-9 h-9 rounded-lg object-cover shrink-0">` : `<span class="w-9 h-9 rounded-lg bg-[#0066FF]/10 text-[#0066FF] font-bold flex items-center justify-center shrink-0">${esc(a.category.slice(0,3).toUpperCase())}</span>`}
                        <div class="min-w-0">
                            <p class="font-bold text-[#0B132B] dark:text-white truncate">${esc(a.title)}</p>
                            <p class="text-[11px] text-slate-400 truncate">${esc(a.formatted_size)} &bull; ${esc(a.uploader)}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <a href="${esc(a.download_url)}" class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-slate-700 font-semibold hover:border-[#0066FF]">Unduh</a>
                        <button type="button" onclick="delP2Asset(${a.id}, '${esc(a.delete_url)}')" class="text-rose-500 font-semibold px-1.5 cursor-pointer">&times;</button>
                    </div>
                </div>`).join('')
            : '<p class="text-slate-400 italic">Belum ada lampiran file.</p>';
    }

    function renderComments(items) {
        const arr = Array.isArray(items) ? items : [];
        document.getElementById('p2CommentBadge').textContent = String(arr.length);
        document.getElementById('p2CommentList').innerHTML = arr.length
            ? arr.map((c) => `
                <div class="flex items-start gap-2.5">
                    <span class="w-7 h-7 rounded-full bg-[#0066FF] text-white text-[10px] font-bold flex items-center justify-center shrink-0">${esc(c.initials)}</span>
                    <div class="flex-1 p-3 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800">
                        <div class="flex justify-between gap-2"><strong class="text-[#0B132B] dark:text-white">${esc(c.author)}</strong><span class="text-[10px] text-slate-400">${esc(c.time_ago)}</span></div>
                        <p class="text-[#475569] dark:text-slate-300 mt-1 whitespace-pre-line">${esc(c.body)}</p>
                    </div>
                </div>`).join('')
            : '<p class="text-slate-400 italic">Belum ada komentar.</p>';
    }

    function hydrate(task, members) {
        activeTask = task;
        document.getElementById('p2DeptTag').textContent = `${task.department_name || 'Proyek'} • #${task.id}`;
        document.getElementById('p2CreatorSub').textContent = `Dibuat oleh ${task.creator_name || 'Tim'}`;
        document.getElementById('p2Title').value = task.title || '';
        document.getElementById('p2Status').value = task.status || 'Belum Mulai';
        document.getElementById('p2Priority').value = task.priority || 'Normal';
        document.getElementById('p2Group').value = task.project_group || '';
        document.getElementById('p2Start').value = task.start_date || '';
        document.getElementById('p2Due').value = task.due_date || '';
        document.getElementById('p2Desc').value = task.description || '';
        if (Array.isArray(members)) {
            document.getElementById('p2Assignee').innerHTML = '<option value="">Belum ditunjuk</option>' +
                members.map((m) => `<option value="${m.id}" ${Number(task.assigned_to) === Number(m.id) ? 'selected' : ''}>${esc(m.name)}</option>`).join('');
        }
        renderSubtasks(task.checklist);
        renderAssets(task.assets);
        renderComments(task.comments);
    }

    window.openP2TaskDrawer = async function (taskId) {
        dirty = false;
        document.getElementById('p2DrawerBackdrop').classList.remove('hidden');
        requestAnimationFrame(() => document.getElementById('p2TaskDrawer').classList.remove('translate-x-full'));
        document.getElementById('p2Loading').classList.remove('hidden');
        document.getElementById('p2Body').classList.add('hidden');
        const res = await fetch(`/projects/tasks/${taskId}`, { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if (res.ok && data.ok) {
            hydrate(data.task, data.members);
            document.getElementById('p2Loading').classList.add('hidden');
            document.getElementById('p2Body').classList.remove('hidden');
        }
    };

    window.closeP2TaskDrawer = function () {
        document.getElementById('p2TaskDrawer').classList.add('translate-x-full');
        setTimeout(() => document.getElementById('p2DrawerBackdrop').classList.add('hidden'), 260);
        if (dirty) window.location.reload();
    };

    window.saveP2Meta = async function (e) {
        e.preventDefault();
        if (!activeTask) return;
        const res = await fetch(`/projects/tasks/${activeTask.id}`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                title: document.getElementById('p2Title').value.trim(),
                status: document.getElementById('p2Status').value,
                priority: document.getElementById('p2Priority').value,
                assigned_to: document.getElementById('p2Assignee').value || null,
                project_group: document.getElementById('p2Group').value.trim() || null,
                start_date: document.getElementById('p2Start').value || null,
                due_date: document.getElementById('p2Due').value || null,
                description: document.getElementById('p2Desc').value.trim() || null,
            }),
        });
        const data = await res.json();
        if (res.ok && data.ok) { hydrate(data.task); dirty = true; toast('Detail tugas disimpan.'); }
    };

    window.mutP2Sub = async function (action, index) {
        if (!activeTask) return;
        const res = await fetch(`/projects/tasks/${activeTask.id}/checklist`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ action, index }),
        });
        const data = await res.json();
        if (res.ok && data.ok) { activeTask = data.task; renderSubtasks(data.task.checklist); dirty = true; }
    };

    window.addP2Subtask = async function (e) {
        e.preventDefault();
        const inp = document.getElementById('p2NewSub');
        const text = inp.value.trim();
        if (!activeTask || !text) return;
        const res = await fetch(`/projects/tasks/${activeTask.id}/checklist`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ action: 'add', text }),
        });
        const data = await res.json();
        if (res.ok && data.ok) { inp.value = ''; activeTask = data.task; renderSubtasks(data.task.checklist); dirty = true; }
    };

    window.uploadP2Asset = async function (input) {
        if (!activeTask || !input.files?.[0]) return;
        const fd = new FormData();
        fd.append('department_id', String(activeTask.department_id));
        fd.append('project_task_id', String(activeTask.id));
        fd.append('file', input.files[0]);
        const res = await fetch('/projects/assets', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: fd });
        const data = await res.json();
        if (res.ok && data.ok) {
            activeTask.assets = [data.asset, ...(activeTask.assets || [])];
            renderAssets(activeTask.assets);
            dirty = true;
            toast('File berhasil dilampirkan.');
        } else { toast('Gagal mengunggah (maks 10 MB).', true); }
        input.value = '';
    };

    window.delP2Asset = async function (id, url) {
        if (!confirm('Hapus lampiran ini?')) return;
        const res = await fetch(url, { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
        if (res.ok && activeTask) {
            activeTask.assets = (activeTask.assets || []).filter((a) => a.id !== id);
            renderAssets(activeTask.assets);
            dirty = true;
        }
    };

    window.postP2Comment = async function (e) {
        e.preventDefault();
        const inp = document.getElementById('p2NewComment');
        const body = inp.value.trim();
        if (!activeTask || !body) return;
        const res = await fetch(`/projects/tasks/${activeTask.id}/comments`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ body }),
        });
        const data = await res.json();
        if (res.ok && data.ok) {
            inp.value = '';
            activeTask.comments = [...(activeTask.comments || []), data.comment];
            renderComments(activeTask.comments);
            dirty = true;
        }
    };

    window.deleteP2Task = async function () {
        if (!activeTask || !confirm(`Hapus tugas "${activeTask.title}"?`)) return;
        const res = await fetch(`/projects/tasks/${activeTask.id}`, { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
        if (res.ok) { dirty = true; window.closeP2TaskDrawer(); }
    };
})();
</script>
