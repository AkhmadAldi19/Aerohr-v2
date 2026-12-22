<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $assessment->title }} — Asesmen Online AEROHR</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 min-h-screen">
<div class="max-w-3xl mx-auto px-4 py-6 space-y-5">
    <header class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4 flex flex-wrap items-center justify-between gap-3 sticky top-3 z-10 shadow-sm">
        <div>
            <p class="text-[11px] font-bold uppercase text-[#0066FF]">Asesmen Online Kandidat</p>
            <h1 class="text-lg font-bold">{{ $assessment->title }}</h1>
        </div>
        <div class="text-right">
            <p class="text-[11px] text-slate-500">Sisa Waktu (Server-Authoritative)</p>
            <p id="timer-display" class="text-lg font-extrabold font-mono text-rose-600" data-remaining="{{ $remainingSeconds }}">--:--</p>
            <p id="save-status" class="text-[11px] text-emerald-600">Tersimpan otomatis</p>
        </div>
    </header>

    <div class="space-y-4">
        @foreach ($questions as $idx => $q)
            @php
                $saved = $savedResponses->get($q['id'])?->answer_payload['value'] ?? '';
                $savedMulti = $savedResponses->get($q['id'])?->answer_payload['values'] ?? [];
            @endphp
            <section class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 space-y-3">
                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span class="font-bold text-[#0066FF]">Soal {{ $idx + 1 }} / {{ count($questions) }} &bull; {{ $q['section'] }}</span>
                    <span>Maks {{ $q['max_score'] }} poin</span>
                </div>
                <p class="text-sm font-medium leading-relaxed">{{ $q['question_text'] }}</p>

                @if (in_array($q['question_type'], ['single_choice', 'true_false'], true))
                    <div class="space-y-2">
                        @foreach ($q['options'] as $opt)
                            <label class="flex items-center gap-2.5 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 cursor-pointer text-sm">
                                <input type="radio" name="q_{{ $q['id'] }}" value="{{ $opt }}" @checked((string) $saved === (string) $opt)
                                       onchange="autosave({{ $q['id'] }}, { value: this.value })">
                                <span>{{ $opt }}</span>
                            </label>
                        @endforeach
                    </div>
                @elseif ($q['question_type'] === 'multiple_select')
                    <div class="space-y-2">
                        @foreach ($q['options'] as $opt)
                            <label class="flex items-center gap-2.5 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 cursor-pointer text-sm">
                                <input type="checkbox" name="qm_{{ $q['id'] }}[]" value="{{ $opt }}" @checked(in_array($opt, (array) $savedMulti, true))
                                       onchange="autosaveMulti({{ $q['id'] }})">
                                <span>{{ $opt }}</span>
                            </label>
                        @endforeach
                    </div>
                @else
                    <textarea rows="4" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-transparent p-3 text-sm"
                              placeholder="Tuliskan jawaban Anda di sini..."
                              oninput="debouncedSave({{ $q['id'] }}, this.value)">{{ is_string($saved) ? $saved : '' }}</textarea>
                @endif
            </section>
        @endforeach
    </div>

    <form method="POST" action="{{ route('applicant.assessments.submit', $attempt) }}" class="pt-2">
        @csrf
        <button type="submit" class="w-full py-3 rounded-2xl bg-[#0066FF] text-white font-bold text-sm cursor-pointer">
            Kirim Jawaban Final (Submit Assessment)
        </button>
    </form>
</div>

<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const autosaveUrl = @json(route('applicant.assessments.autosave', $attempt));
let remaining = parseInt(document.getElementById('timer-display').dataset.remaining || '0', 10);
let seq = 1;
const timers = {};

function renderTimer() {
    const m = String(Math.floor(remaining / 60)).padStart(2, '0');
    const s = String(remaining % 60).padStart(2, '0');
    document.getElementById('timer-display').textContent = m + ':' + s;
    if (remaining > 0) remaining--;
}
renderTimer();
setInterval(renderTimer, 1000);

async function autosave(questionId, answer) {
    const statusEl = document.getElementById('save-status');
    statusEl.textContent = 'Menyimpan...';
    try {
        const res = await fetch(autosaveUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            body: JSON.stringify({ question_id: questionId, answer, seq: seq++ })
        });
        const data = await res.json();
        if (data.ok) {
            if (typeof data.remaining_seconds === 'number') remaining = data.remaining_seconds;
            statusEl.textContent = 'Tersimpan otomatis';
        } else {
            statusEl.textContent = data.message || 'Gagal menyimpan';
        }
    } catch (e) {
        statusEl.textContent = 'Koneksi terputus — coba simpan ulang';
    }
}

function autosaveMulti(questionId) {
    const vals = Array.from(document.querySelectorAll('input[name="qm_' + questionId + '[]"]:checked')).map(el => el.value);
    autosave(questionId, { values: vals });
}

function debouncedSave(questionId, value) {
    clearTimeout(timers[questionId]);
    timers[questionId] = setTimeout(() => autosave(questionId, { value }), 450);
}
</script>
</body>
</html>
