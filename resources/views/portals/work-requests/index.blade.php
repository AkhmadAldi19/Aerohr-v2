@extends('layouts.app')

@section('title', 'Work Request Lintas Divisi — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Cross-Division Work Request</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Permintaan Pekerjaan Lintas Divisi</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kirim permintaan terstruktur antar divisi (mis. HR → IT / Design, Finance → HR) tanpa membuka akses data internal divisi peminta.</p>
        </div>
        <div class="flex items-center gap-1.5 p-1 rounded-xl bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-800 text-xs font-semibold self-start">
            <a href="{{ route('work-requests.index', ['box' => 'all']) }}" class="px-3 py-1.5 rounded-lg {{ $box === 'all' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Semua</a>
            <a href="{{ route('work-requests.index', ['box' => 'incoming']) }}" class="px-3 py-1.5 rounded-lg {{ $box === 'incoming' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Masuk ke Divisi Saya</a>
            <a href="{{ route('work-requests.index', ['box' => 'outgoing']) }}" class="px-3 py-1.5 rounded-lg {{ $box === 'outgoing' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Dikirim Divisi Saya</a>
        </div>
    </div>

    {{-- Create Work Request Form --}}
    <div class="aero-card p-5">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">+ Ajukan Work Request Lintas Divisi</h2>
        <form method="POST" action="{{ route('work-requests.store') }}" enctype="multipart/form-data" class="mt-3.5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
            @csrf
            <input type="text" name="title" required placeholder="Judul (mis. Poster Lowongan Frontend)" class="aero-input px-3 py-2.5 lg:col-span-2">
            <select name="category" class="aero-input px-3 py-2.5">
                @foreach ($categories as $cat)
                    <option value="{{ $cat }}">Kategori: {{ $cat }}</option>
                @endforeach
            </select>
            <input type="text" name="purpose" required placeholder="Tujuan permintaan..." class="aero-input px-3 py-2.5">

            <input type="text" name="expected_output" required placeholder="Format/Output (mis. PNG 1080x1350 + PDF)" class="aero-input px-3 py-2.5 lg:col-span-2">
            <select name="target_department_id" required class="aero-input px-3 py-2.5">
                <option value="">-- Divisi Tujuan --</option>
                @foreach ($departments as $dept)
                    <option value="{{ $dept->id }}">Tujuan: {{ $dept->name }}</option>
                @endforeach
            </select>
            <select name="pic_id" class="aero-input px-3 py-2.5">
                <option value="">PIC Pelaksana (Opsional)</option>
                @foreach ($employees as $emp)
                    <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->department?->name }})</option>
                @endforeach
            </select>

            <select name="priority" class="aero-input px-3 py-2.5">
                <option value="Rendah">Prioritas: Rendah</option>
                <option value="Normal" selected>Prioritas: Normal</option>
                <option value="Tinggi">Prioritas: Tinggi</option>
                <option value="Urgent">Prioritas: Urgent</option>
            </select>
            <input type="date" name="due_date" value="{{ now()->addDays(3)->toDateString() }}" class="aero-input px-3 py-2.5">
            <select name="visibility" class="aero-input px-3 py-2.5">
                <option value="involved" selected>Visibilitas: Pihak Terlibat</option>
                <option value="division">Visibilitas: Divisi Peminta &amp; Tujuan</option>
                <option value="private">Visibilitas: Pribadi (Hanya PIC/Owner/Reviewer)</option>
            </select>
            <input type="file" name="attachment" class="aero-input px-2.5 py-2 text-[11px]">

            <textarea name="brief" required rows="2" placeholder="Brief detail permintaan, referensi konten, dan catatan khusus..." class="aero-input px-3 py-2 lg:col-span-3"></textarea>
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer self-end">
                Kirim Work Request
            </button>
        </form>
    </div>

    {{-- Work Request Tickets --}}
    <div class="space-y-4">
        @forelse ($workRequests as $wr)
            @php
                $badgeColor = match ($wr->status) {
                    'Completed' => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
                    'Rejected', 'Cancelled' => 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
                    'Revision', 'Need Information' => 'bg-amber-500/15 text-amber-600 dark:text-amber-400',
                    'In Review' => 'bg-purple-500/15 text-purple-600 dark:text-purple-300',
                    default => 'bg-[#0066FF]/10 text-[#0066FF]',
                };
            @endphp
            <div class="aero-card p-5 space-y-3 text-xs">
                <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-3">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-bold text-[#0066FF]">{{ $wr->ticket_code }}</span>
                            <h3 class="text-sm font-extrabold text-[#0B132B] dark:text-white">{{ $wr->title }}</h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $badgeColor }}">{{ $wr->status }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-500/10 text-indigo-700 dark:text-indigo-300">{{ $wr->category ?? 'Operasional Umum' }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-500">{{ $wr->priority }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-500">👁 {{ $wr->visibility }}</span>
                            @if ($wr->linkedTask)
                                <a href="{{ route('tasks.index', ['view' => 'team']) }}" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/10 text-emerald-700 dark:text-emerald-400">🔗 Task #{{ $wr->linkedTask->id }} ({{ $wr->linkedTask->status }})</a>
                            @endif
                        </div>
                        <p class="text-[#475569] dark:text-slate-400">
                            <strong>{{ $wr->requesterDepartment?->name }}</strong> &rarr; <strong>{{ $wr->targetDepartment?->name }}</strong>
                            &bull; Pembuat: <strong>{{ $wr->creator?->name }}</strong>
                            &bull; Owner: <strong>{{ $wr->owner?->name ?? '-' }}</strong>
                            &bull; PIC: <strong class="text-[#0066FF]">{{ $wr->pic?->name ?? 'Belum ditunjuk' }}</strong>
                            @if ($wr->due_date) &bull; Deadline: <strong>{{ $wr->due_date->format('d M Y') }}</strong> @endif
                        </p>
                        <p class="text-[#334155] dark:text-slate-300"><strong>Tujuan:</strong> {{ $wr->purpose }} &bull; <strong>Output:</strong> {{ $wr->expected_output }}</p>
                        <p class="text-[#334155] dark:text-slate-300 bg-[#F0F5FF] dark:bg-[#111C3A] p-3 rounded-xl">{{ $wr->brief }}</p>
                        @if ($wr->status_reason)
                            <p class="text-amber-600 dark:text-amber-400 font-semibold">Catatan / Alasan Status: {{ $wr->status_reason }}</p>
                        @endif
                        @if ($wr->attachment_path)
                            <a href="{{ route('work-requests.attachment', $wr) }}" class="inline-flex items-center gap-1 text-[#0066FF] font-semibold hover:underline">📎 Lampiran Tiket: {{ $wr->attachment_name }}</a>
                        @endif
                        @if ($wr->deliverable_note || $wr->deliverable_path)
                            <div class="p-2.5 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-800 dark:text-emerald-300 space-y-1">
                                <p class="font-bold">Hasil Pekerjaan (Deliverable):</p>
                                @if ($wr->deliverable_note)
                                    <p>{{ $wr->deliverable_note }}</p>
                                @endif
                                @if ($wr->deliverable_path)
                                    <a href="{{ route('work-requests.deliverable.download', $wr) }}" class="inline-flex items-center gap-1 font-bold underline">⬇ Unduh Hasil: {{ $wr->deliverable_name }}</a>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Unggah Hasil Pekerjaan (Deliverable -> In Review) --}}
                @if (in_array($wr->status, ['Accepted', 'In Progress', 'Revision'], true))
                    <form method="POST" action="{{ route('work-requests.deliverable.upload', $wr) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 p-3 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800">
                        @csrf
                        <input type="text" name="deliverable_note" required placeholder="Catatan hasil pekerjaan untuk Completion Review..." class="aero-input px-2.5 py-1.5 text-xs flex-1 min-w-[200px]">
                        <input type="file" name="deliverable" class="text-[11px] text-[#475569] dark:text-slate-300">
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer">Unggah Hasil &rarr; Review</button>
                    </form>
                @endif

                {{-- Status Workflow & Reassign Controls --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <form method="POST" action="{{ route('work-requests.status', $wr) }}" class="flex flex-wrap items-center gap-2">
                        @csrf @method('PATCH')
                        <select name="status" class="aero-input px-2.5 py-1.5 text-xs font-semibold">
                            @foreach ($statuses as $st)
                                <option value="{{ $st }}" @selected($wr->status === $st)>{{ $st }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="status_reason" placeholder="Alasan (wajib utk Rejected/Cancelled/Revision/Need Info)" class="aero-input px-2.5 py-1.5 text-xs flex-1 min-w-[180px]">
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#0066FF] text-white font-semibold cursor-pointer">Ubah Status</button>
                    </form>

                    <form method="POST" action="{{ route('work-requests.reassign', $wr) }}" class="flex flex-wrap items-center gap-2">
                        @csrf @method('PATCH')
                        <select name="pic_id" class="aero-input px-2.5 py-1.5 text-xs">
                            <option value="">-- PIC --</option>
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->id }}" @selected($wr->pic_id === $emp->id)>PIC: {{ $emp->name }}</option>
                            @endforeach
                        </select>
                        <select name="visibility" class="aero-input px-2.5 py-1.5 text-xs">
                            <option value="involved" @selected($wr->visibility === 'involved')>Terlibat</option>
                            <option value="division" @selected($wr->visibility === 'division')>Divisi</option>
                            <option value="private" @selected($wr->visibility === 'private')>Pribadi</option>
                        </select>
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-800 dark:bg-slate-700 text-white font-semibold cursor-pointer">Simpan PIC &amp; Visibilitas</button>
                    </form>
                </div>

                {{-- Comments & Audit Activity Log --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <div class="space-y-2">
                        <p class="text-[11px] font-bold text-[#475569] dark:text-slate-400">Diskusi Tiket ({{ $wr->comments->count() }})</p>
                        @foreach ($wr->comments as $c)
                            <div class="p-2.5 rounded-lg bg-[#F0F5FF] dark:bg-[#111C3A]">
                                <span class="font-bold text-[#0B132B] dark:text-white">{{ $c->author?->name }}:</span>
                                <span class="text-[#334155] dark:text-slate-300">{{ $c->body }}</span>
                            </div>
                        @endforeach
                        <form method="POST" action="{{ route('work-requests.comments.store', $wr) }}" class="flex gap-2">
                            @csrf
                            <input type="text" name="body" required placeholder="Tulis komentar / klarifikasi tiket..." class="aero-input px-3 py-1.5 text-xs flex-1">
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 dark:bg-[#0066FF] text-white font-semibold cursor-pointer">Kirim</button>
                        </form>
                    </div>
                    <div class="space-y-1.5">
                        <p class="text-[11px] font-bold text-[#475569] dark:text-slate-400">Activity &amp; Audit Log ({{ $wr->activities->count() }})</p>
                        @foreach ($wr->activities->take(5) as $act)
                            <p class="text-[11px] text-[#475569] dark:text-slate-400">
                                <strong class="text-[#0B132B] dark:text-slate-200">{{ $act->actor?->name ?? 'Sistem' }}</strong>: {{ $act->details }}
                                <span class="text-slate-400">({{ $act->created_at->diffForHumans() }})</span>
                            </p>
                        @endforeach
                    </div>
                </div>
            </div>
        @empty
            <div class="aero-card p-8 text-center text-xs text-slate-400">Belum ada Work Request lintas divisi yang dapat Anda akses.</div>
        @endforelse
    </div>
</div>
@endsection
