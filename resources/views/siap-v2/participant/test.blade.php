<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>{{ $assessment->title }} — Portal Tes SIAP</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/siap-v2.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="min-h-[100dvh] overflow-x-clip bg-[var(--canvas)] text-[var(--ink)]">
@php
    $isDone = session('siap_test_completed') || $assignment->status === 'completed';
    $totalQuestions = $questions->count();
@endphp

@if($isDone)
    <div class="grid min-h-screen place-items-center p-5">
        <div class="card max-w-lg p-8 text-center">
            <div class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-emerald-50 text-2xl font-bold text-emerald-600">✓</div>
            <h1 class="mt-5 text-2xl font-bold text-[var(--ink)]">Asesmen Berhasil Diselesaikan</h1>
            <p class="mt-3 text-sm leading-6 text-slate-500">
                Jawaban Anda telah diterima. Hasil akan diproses dan ditinjau oleh mitra profesional.
            </p>
            <div class="my-6 rounded-xl bg-slate-50 p-4 text-left text-sm">
                <div class="flex justify-between">
                    <span>Asesmen</span>
                    <b>{{ $assessment->title }}</b>
                </div>
                <div class="mt-3 flex justify-between">
                    <span>Kode Sesi</span>
                    <b>{{ $session->session_code }}</b>
                </div>
            </div>
            <p class="text-xs text-slate-400">Hasil profesional tidak ditampilkan otomatis sebelum dibagikan oleh mitra.</p>
            <a href="{{ route('siap.participant.portal') }}" class="btn-primary mt-6">Kembali ke Portal Saya</a>
        </div>
    </div>
@else
    <div x-data="{
        stage: 'welcome',
        current: 0,
        total: {{ $totalQuestions }},
        answers: {},
        seconds: {{ max(60, ($session->time_limit_minutes ?: 15) * 60) }},
        startedAt: Date.now(),
        startTimer() {
            this.stage = 'test';
            this.startedAt = Date.now();
            setInterval(() => {
                if (this.seconds > 0) this.seconds--;
            }, 1000);
        },
        formatTime() {
            const m = String(Math.floor(this.seconds / 60)).padStart(2, '0');
            const s = String(this.seconds % 60).padStart(2, '0');
            return m + ':' + s;
        }
    }">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-2 p-4">
                @include('siap-v2.partials.logo', ['light' => false])
                <div x-show="stage === 'test'" style="display: none;" class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-bold text-[var(--ink)]" x-text="formatTime()"></div>
                <span x-show="stage !== 'test'" class="text-xs text-slate-400">Portal Peserta Aman</span>
            </div>
        </header>

        <main x-show="stage !== 'test'" class="mx-auto max-w-2xl p-5 py-10">
            <div class="card p-6 sm:p-8">
                <div x-show="stage === 'welcome'">
                    <span class="badge badge-green">Undangan Terverifikasi</span>
                    <h1 class="mt-4 text-2xl font-bold text-[var(--ink)]">{{ $assessment->title }}</h1>
                    <p class="mt-2 text-sm text-slate-500">Diselenggarakan oleh {{ $session->partner?->organization_name }}</p>
                    <div class="my-6 grid grid-cols-3 gap-2 text-center sm:gap-3">
                        <div class="min-w-0 rounded-xl bg-slate-50 p-3">
                            <p class="text-[10px] text-slate-400">Durasi</p>
                            <b class="text-sm">{{ $session->time_limit_minutes }} menit</b>
                        </div>
                        <div class="min-w-0 rounded-xl bg-slate-50 p-3">
                            <p class="text-[10px] text-slate-400">Pertanyaan</p>
                            <b class="text-sm">{{ $totalQuestions }} soal</b>
                        </div>
                        <div class="min-w-0 rounded-xl bg-slate-50 p-3">
                            <p class="text-[10px] text-slate-400">Kode</p>
                            <b class="break-all text-sm">{{ $participant->code }}</b>
                        </div>
                    </div>
                    <button type="button" @click="stage = 'instruction'" class="btn-primary w-full justify-center">
                        Mulai Asesmen →
                    </button>
                </div>

                <div x-show="stage === 'instruction'" style="display: none;">
                    <h1 class="text-2xl font-bold text-[var(--ink)]">Petunjuk Pengerjaan</h1>
                    <p class="mt-2 text-sm text-slate-500">Baca seluruh petunjuk sebelum memulai.</p>
                    <div class="my-6 space-y-3 text-sm text-slate-600">
                        <p>1. Pastikan koneksi internet stabil dan perangkat memiliki daya yang cukup.</p>
                        <p>2. Kerjakan secara mandiri tanpa bantuan pihak lain.</p>
                        <p>3. Pilih satu jawaban yang menurut Anda paling tepat.</p>
                    </div>
                    <button type="button" @click="startTimer()" class="btn-primary w-full justify-center">
                        Saya Mengerti, Mulai Tes
                    </button>
                </div>
            </div>
        </main>

        <form x-show="stage === 'test'" style="display: none;" method="POST" action="{{ route('siap.participant.test.submit', $assignment) }}"
              class="mx-auto grid min-w-0 max-w-6xl gap-5 p-4 py-6 sm:p-5 sm:py-8 lg:grid-cols-[1fr_260px]">
            @csrf
            <input type="hidden" name="time_spent_seconds" :value="Math.max(1, Math.round((Date.now() - startedAt) / 1000))">

            <section class="card min-w-0 p-5 sm:p-8">
                @foreach($questions as $index => $question)
                    @php
                        $options = $question->options;
                        if (empty($options) && $assessment->isLikert()) {
                            $options = [
                                ['key' => 1, 'text' => '1 — Sangat Tidak Sesuai'],
                                ['key' => 2, 'text' => '2 — Tidak Sesuai'],
                                ['key' => 3, 'text' => '3 — Netral'],
                                ['key' => 4, 'text' => '4 — Sesuai'],
                                ['key' => 5, 'text' => '5 — Sangat Sesuai'],
                            ];
                        }
                    @endphp
                    <div x-show="current === {{ $index }}">
                        <div class="mb-6 flex justify-between">
                            <span class="text-xs font-bold text-[var(--brand)]">PERTANYAAN {{ $index + 1 }} DARI {{ $totalQuestions }}</span>
                        </div>
                        <h2 class="text-lg font-bold leading-7 text-[var(--ink)]">{{ $question->question_text }}</h2>
                        <div class="mt-7 space-y-3">
                            @foreach($options as $opt)
                                @php
                                    $optKey = (string) ($opt['key'] ?? '');
                                    $optText = (string) ($opt['text'] ?? $optKey);
                                @endphp
                                <label @click="answers[{{ $question->id }}] = '{{ $optKey }}'"
                                       :class="answers[{{ $question->id }}] == '{{ $optKey }}' ? 'border-[var(--brand)] bg-[var(--brand-wash)] ring-1 ring-[var(--brand)]' : 'border-slate-200 hover:border-slate-300'"
                                       class="flex w-full cursor-pointer items-center gap-3 rounded-xl border p-4 text-left text-sm">
                                    <input type="radio" name="answers[{{ $question->id }}]" value="{{ $optKey }}" class="sr-only">
                                    <span :class="answers[{{ $question->id }}] == '{{ $optKey }}' ? 'border-[var(--brand)] bg-[var(--brand)] text-white' : 'border-slate-300'"
                                          class="grid h-7 w-7 shrink-0 place-items-center rounded-full border text-xs font-bold">{{ $optKey }}</span>
                                    <span>{{ $optText }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="mt-8 flex flex-wrap justify-between gap-3 border-t border-slate-100 pt-5">
                    <button type="button" :disabled="current === 0" @click="current--" class="btn-secondary disabled:opacity-40">← Sebelumnya</button>
                    <button type="button" x-show="current < total - 1" @click="current++" class="btn-primary">Berikutnya →</button>
                    <button type="submit" x-show="current >= total - 1" class="btn-primary">Kirim Jawaban</button>
                </div>
            </section>

            <aside class="card h-fit p-5">
                <h3 class="text-sm font-bold">Navigasi Pertanyaan</h3>
                <div class="mt-4 grid grid-cols-5 gap-2">
                    @foreach($questions as $index => $q)
                        <button type="button" @click="current = {{ $index }}"
                                :class="current === {{ $index }} ? 'bg-[var(--ink)] text-white' : (answers[{{ $q->id }}] ? 'bg-[var(--brand-soft)] text-[var(--brand)]' : 'bg-slate-100 text-slate-500')"
                                class="grid h-9 place-items-center rounded-lg text-xs font-bold">
                            {{ $index + 1 }}
                        </button>
                    @endforeach
                </div>
            </aside>
        </form>
    </div>
@endif
</body>
</html>
