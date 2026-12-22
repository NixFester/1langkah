@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Detail Peserta SIAP-' . $attempt->id . ' — Admin SIAP')

@php
    $timeSpent = (int) ($attempt->time_spent_seconds ?? 0);
    $durationText = $timeSpent > 0
        ? sprintf('%d menit %d detik', intdiv($timeSpent, 60), $timeSpent % 60)
        : '-';
@endphp

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.siap.respondents.index') }}" class="text-sm font-semibold text-slate-500 hover:text-[var(--brand)]">
            &larr; Kembali ke Peserta Asesmen
        </a>

        <div class="flex flex-wrap items-center gap-2">
            @if($attempt->isCompleted())
                <a href="{{ route('siap.results', $attempt) }}" target="_blank" class="btn-secondary">
                    Buka Laporan Publik &nearr;
                </a>
                <a href="{{ route('siap.results.pdf', $attempt) }}" target="_blank" class="btn-secondary">
                    Unduh PDF
                </a>
            @endif
            <button type="button" onclick="window.print()" class="btn-primary">Cetak</button>
        </div>
    </div>

    <!-- Ringkasan Peserta & Biodata -->
    <section class="card mb-6 p-5 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-5">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-bold text-slate-600">
                        SIAP-{{ $attempt->id }}
                    </span>
                    @if($attempt->partner)
                        <span class="badge badge-amber">B2B2C · {{ $attempt->partner->organization_name }}</span>
                    @else
                        <span class="badge badge-slate">B2C Individu</span>
                    @endif
                    @if($attempt->isCompleted())
                        <span class="badge {{ $attempt->is_full_unlocked ? 'badge-green' : 'badge-amber' }}">
                            {{ $attempt->is_full_unlocked ? 'FULL AKSES' : 'PREVIEW' }}
                        </span>
                    @else
                        <span class="badge badge-amber">DALAM PROSES</span>
                    @endif
                </div>
                <h1 class="mt-2 text-2xl font-bold tracking-tight text-[var(--ink)]">
                    {{ $attempt->display_participant_name }}
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $attempt->assessment?->title ?? 'Asesmen SIAP' }}
                    @if($attempt->participant?->code)
                        · Kode Peserta <span class="font-mono font-semibold text-slate-700">{{ $attempt->participant->code }}</span>
                    @endif
                </p>
            </div>

            <div class="text-left sm:text-right">
                <p class="text-[10px] font-semibold uppercase tracking-[.15em] text-slate-400">Progres Jawaban</p>
                <b class="mt-1 block text-2xl text-[var(--ink)]">{{ $answeredCount }} / {{ $totalQuestions }}</b>
                <p class="mt-0.5 text-[11px] text-slate-400">pertanyaan terjawab</p>
            </div>
        </div>

        <dl class="mt-5 grid grid-cols-1 gap-4 text-xs sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-xl bg-slate-50 p-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">Email</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)] break-all">{{ $attempt->display_email }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">No. WhatsApp</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)]">{{ $attempt->display_phone }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">TTL</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)]">{{ $attempt->formatted_ttl }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5 sm:col-span-2 lg:col-span-3">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">Alamat</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)]">{{ $attempt->address ?: '-' }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">Jalur / Mitra</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)]">
                    {{ $attempt->partner?->organization_name ?? 'B2C Individu' }}
                    @if($attempt->partner?->code)
                        <span class="font-mono text-[10px] text-slate-400">({{ $attempt->partner->code }})</span>
                    @endif
                </dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">Sesi Asesmen</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)]">{{ $attempt->session?->title ?? '-' }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">Durasi Pengerjaan</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)]">{{ $durationText }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">Mulai</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)]">{{ $attempt->started_at?->format('d M Y, H:i') ?? '-' }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">Selesai</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)]">{{ $attempt->completed_at?->format('d M Y, H:i') ?? 'Belum selesai' }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5">
                <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-slate-400">Visibilitas Peserta</dt>
                <dd class="mt-1 font-semibold text-[var(--ink)]">
                    @if($attempt->partner)
                        {{ $attempt->is_shared_with_participant ? 'Dibagikan ke portal peserta' : 'Belum dibagikan' }}
                    @else
                        {{ $attempt->is_full_unlocked ? 'Hasil lengkap terbuka' : 'Preview (paywall aktif di sisi peserta)' }}
                    @endif
                </dd>
            </div>
        </dl>
    </section>

    <!-- Profil Dominan & Skor Dimensi (Full / Unblurred untuk Admin) -->
    <section class="card mb-6 p-5 sm:p-6">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
            <div>
                <h2 class="section-title">Profil Dominan &amp; Skor Dimensi</h2>
                <p class="mt-1 text-xs text-slate-500">Tampilan penuh khusus admin (tanpa paywall).</p>
            </div>
            @if(! empty($scores))
                <span class="badge badge-green">{{ count($scores) }} dimensi</span>
            @endif
        </div>

        @if($attempt->dominant_label !== '-')
            <div class="mb-6 rounded-xl border border-[var(--brand-border)] bg-[var(--brand-wash)] p-5">
                <p class="report-label">PROFIL DOMINAN</p>
                <b class="text-xl text-[var(--brand)]">{{ $attempt->dominant_label }}</b>
                @if(! empty($attempt->dominant_profile['summary']))
                    <p class="mt-2 text-xs leading-6 text-slate-600">{{ $attempt->dominant_profile['summary'] }}</p>
                @endif
            </div>
        @endif

        @if(! empty($scores))
            <div class="space-y-4">
                @foreach($scores as $idx => $score)
                    @php
                        $pct = min(100, max(0, (int) ($score['percentage'] ?? 0)));
                    @endphp
                    <div>
                        <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-bold text-[var(--ink)]">
                                #{{ $idx + 1 }} · {{ $score['name'] ?? $score['label'] ?? '-' }}
                            </span>
                            <span class="font-semibold text-slate-600">
                                Skor {{ $score['raw_score'] ?? 0 }} / {{ $score['max_score'] ?? 0 }}
                                <b class="ml-2 text-[var(--brand)]">{{ $pct }}%</b>
                            </span>
                        </div>
                        <div class="h-2.5 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full bg-[var(--brand)]" style="width: {{ $pct }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-xs text-slate-400">Belum ada skor yang dapat dihitung untuk attempt ini.</p>
        @endif
    </section>

    <!-- Rekomendasi Pengembangan -->
    @if(! empty($recommendations))
        <section class="card mb-6 overflow-hidden">
            <div class="border-b border-slate-100 p-5">
                <h2 class="section-title">Ringkasan Rekomendasi Pengembangan</h2>
            </div>
            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th class="w-56">Fokus Pengembangan</th>
                            <th>Rekomendasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recommendations as $rec)
                            <tr>
                                <td class="whitespace-normal align-top font-bold text-[var(--ink)]">{{ $rec['focus'] ?? '-' }}</td>
                                <td class="whitespace-normal align-top leading-6 text-slate-600">{{ $rec['recommendation'] ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <!-- Jawaban per Pertanyaan -->
    <section class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 p-5">
            <div>
                <h2 class="section-title">Jawaban Peserta per Pertanyaan</h2>
                <p class="mt-1 text-xs text-slate-500">
                    Menampilkan pilihan jawaban yang dikirim oleh peserta untuk setiap butir soal.
                </p>
            </div>
            <span class="badge badge-slate">{{ $answeredCount }} / {{ $totalQuestions }} terjawab</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-[780px]" data-mobile-name-col="1">
                <thead>
                    <tr>
                        <th class="w-12">#</th>
                        <th>Pertanyaan</th>
                        <th class="w-52">Kategori</th>
                        <th class="w-80">Jawaban Peserta</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($answeredQuestions as $item)
                        <tr>
                            <td class="align-top font-mono text-[11px] font-bold text-slate-400">{{ $item['number'] }}</td>
                            <td class="whitespace-normal align-top font-medium text-[var(--ink)]">
                                {{ $item['question_text'] }}
                            </td>
                            <td class="whitespace-normal align-top">
                                <span class="badge badge-slate">{{ $item['category_name'] }}</span>
                            </td>
                            <td class="whitespace-normal align-top">
                                @if($item['has_answer'])
                                    @if($item['scoring_type'] === 'forced_choice')
                                        <span class="mr-1.5 inline-flex items-center rounded bg-[var(--brand-soft)] px-1.5 py-0.5 font-mono text-[11px] font-bold text-[var(--brand)]">
                                            {{ $item['answer_key'] }}
                                        </span>
                                        <span class="text-xs text-slate-700">{{ $item['answer_text'] }}</span>
                                    @else
                                        <span class="mr-1.5 inline-flex items-center rounded bg-[var(--brand-soft)] px-2 py-0.5 text-[11px] font-bold text-[var(--brand)]">
                                            Skor {{ $item['answer_key'] }}
                                        </span>
                                        <span class="text-xs font-medium text-slate-700">{{ $item['answer_text'] }}</span>
                                    @endif
                                @else
                                    <span class="badge badge-slate">Belum dijawab</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-10 text-center text-xs text-slate-400">
                                Tidak ada pertanyaan aktif untuk asesmen ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
