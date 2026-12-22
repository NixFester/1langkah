@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Peserta Asesmen — Admin SIAP')

@php
    $exportQuery = request()->query();
    $hasActiveFilters = ($filters['search'] ?? '') !== ''
        || ! empty($filters['assessment_id'])
        || ($filters['source'] ?? 'all') !== 'all'
        || ! empty($filters['partner_id'])
        || ($filters['access'] ?? 'all') !== 'all'
        || ($filters['status'] ?? 'completed') !== \App\Models\SiapAttempt::STATUS_COMPLETED;
@endphp

@section('content')
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="text-xs font-semibold text-[var(--brand)]">Panel Pusat · Rekap Gabungan</p>
            <h1 class="mt-0.5 text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Peserta Asesmen</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-500">
                Daftar lengkap seluruh peserta yang telah menjawab atau sedang mengerjakan asesmen SIAP dari jalur
                B2C (individu / bulk sekolah) maupun jaringan mitra (B2B2C).
            </p>
        </div>

        <div class="flex shrink-0 flex-wrap items-center gap-2">
            <a href="{{ route('admin.siap.results.export-pdf', $exportQuery) }}" target="_blank" class="btn-secondary">
                Export PDF &nearr;
            </a>
            <a href="{{ route('admin.siap.results.export-csv', $exportQuery) }}" class="btn-primary">
                Export CSV
            </a>
        </div>
    </div>

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card min-w-0 p-4 sm:p-5">
            <p class="text-xs text-slate-500">Total Selesai Asesmen</p>
            <b class="mt-1 block text-2xl text-[var(--ink)]">{{ number_format($stats['completed_total'], 0, ',', '.') }}</b>
            <p class="mt-2 text-[10px] text-slate-400">{{ number_format($stats['in_progress_total'], 0, ',', '.') }} sedang mengerjakan</p>
        </div>
        <div class="card min-w-0 p-4 sm:p-5">
            <p class="text-xs text-slate-500">Peserta B2C / Individu</p>
            <b class="mt-1 block text-2xl text-[var(--ink)]">{{ number_format($stats['completed_b2c'], 0, ',', '.') }}</b>
            <p class="mt-2 text-[10px] text-slate-400">Termasuk kode bulk sekolah</p>
        </div>
        <div class="card min-w-0 p-4 sm:p-5">
            <p class="text-xs text-slate-500">Peserta Mitra (B2B2C)</p>
            <b class="mt-1 block text-2xl text-[var(--brand)]">{{ number_format($stats['completed_b2b'], 0, ',', '.') }}</b>
            <p class="mt-2 text-[10px] text-slate-400">Dari sesi distributor &amp; mitra</p>
        </div>
        <div class="card min-w-0 p-4 sm:p-5">
            <p class="text-xs text-slate-500">Full Akses Terbuka</p>
            <b class="mt-1 block text-2xl text-emerald-700">{{ number_format($stats['unlocked_total'], 0, ',', '.') }}</b>
            <p class="mt-2 text-[10px] text-slate-400">{{ number_format($stats['preview_total'], 0, ',', '.') }} mode preview</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.siap.respondents.index') }}" class="card mb-5 p-4">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-12">
            <div class="relative lg:col-span-4">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Cari nama, email, WA, kode peserta, atau SIAP-ID..."
                       class="input !pl-10">
            </div>

            <select name="assessment_id" class="input lg:col-span-2">
                <option value="">Semua Asesmen</option>
                @foreach($assessments as $item)
                    <option value="{{ $item->id }}" @selected((string) $filters['assessment_id'] === (string) $item->id)>
                        {{ $item->title }}
                    </option>
                @endforeach
            </select>

            <select name="source" class="input lg:col-span-2">
                <option value="all" @selected($filters['source'] === 'all')>Semua Jalur</option>
                <option value="b2c" @selected($filters['source'] === 'b2c')>B2C / Individu</option>
                <option value="b2b" @selected($filters['source'] === 'b2b')>Mitra (B2B2C)</option>
            </select>

            <select name="partner_id" class="input lg:col-span-2">
                <option value="">Semua Mitra</option>
                @foreach($partners as $partnerOption)
                    <option value="{{ $partnerOption->id }}" @selected((string) $filters['partner_id'] === (string) $partnerOption->id)>
                        {{ $partnerOption->organization_name }} ({{ $partnerOption->code }})
                    </option>
                @endforeach
            </select>

            <select name="access" class="input lg:col-span-2">
                <option value="all" @selected($filters['access'] === 'all')>Semua Akses</option>
                <option value="paid" @selected($filters['access'] === 'paid')>Full Akses</option>
                <option value="preview" @selected($filters['access'] === 'preview')>Preview</option>
            </select>
        </div>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold text-slate-500">Status Pengerjaan:</span>
                <select name="status" class="input !h-10 !w-auto min-w-[180px]">
                    <option value="completed" @selected($filters['status'] === 'completed')>Selesai</option>
                    <option value="in_progress" @selected($filters['status'] === 'in_progress')>Sedang Mengerjakan</option>
                    <option value="all" @selected($filters['status'] === 'all')>Semua Status</option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                @if($hasActiveFilters)
                    <a href="{{ route('admin.siap.respondents.index') }}" class="btn-secondary !min-h-[40px]">Reset</a>
                @endif
                <button type="submit" class="btn-primary !min-h-[40px]">Filter</button>
            </div>
        </div>
    </form>

    <div class="card min-w-0 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3.5">
            <p class="text-xs text-slate-500">
                Menampilkan <b class="text-[var(--ink)]">{{ $attempts->count() }}</b> dari
                <b class="text-[var(--ink)]">{{ $attempts->total() }}</b> data peserta
            </p>
            @if($filters['status'] === 'completed')
                <span class="badge badge-green">Selesai</span>
            @elseif($filters['status'] === 'in_progress')
                <span class="badge badge-amber">Sedang Mengerjakan</span>
            @else
                <span class="badge badge-slate">Semua Status</span>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-[1040px]" data-mobile-name-col="1">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peserta &amp; Kontak</th>
                        <th>Jalur / Mitra</th>
                        <th>Asesmen</th>
                        <th>Hasil / Progres</th>
                        <th>Status</th>
                        <th>Waktu</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($attempts as $attempt)
                        @php
                            $topPct = (int) ($attempt->scores[0]['percentage'] ?? 0);
                            $rawAnswers = is_array($attempt->answers) ? $attempt->answers : [];
                            $answeredTotal = collect($rawAnswers)->filter(fn ($v) => $v !== null && trim((string) $v) !== '')->count();
                            $questionTarget = max(1, (int) ($attempt->assessment?->question_count ?? 1));
                            $progressPct = min(100, (int) round(($answeredTotal / $questionTarget) * 100));
                        @endphp
                        <tr>
                            <td class="font-mono text-[11px] font-bold text-slate-500">SIAP-{{ $attempt->id }}</td>
                            <td class="whitespace-normal">
                                <b class="block text-[var(--ink)]">{{ $attempt->display_participant_name }}</b>
                                <span class="block text-[11px] text-slate-400">
                                    {{ $attempt->display_email }} · {{ $attempt->display_phone }}
                                </span>
                                @if($attempt->participant?->code)
                                    <span class="mt-0.5 inline-block rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-slate-600">
                                        {{ $attempt->participant->code }}
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-normal">
                                @if($attempt->partner)
                                    <span class="badge badge-amber">B2B2C</span>
                                    <p class="mt-1 text-xs font-semibold text-[var(--ink)]">{{ $attempt->partner->organization_name }}</p>
                                    @if($attempt->session)
                                        <p class="text-[10px] text-slate-400">{{ $attempt->session->title }}</p>
                                    @endif
                                @else
                                    <span class="badge badge-slate">B2C Individu</span>
                                @endif
                            </td>
                            <td class="whitespace-normal">
                                <span class="badge badge-slate">{{ $attempt->assessment?->title ?? '-' }}</span>
                            </td>
                            <td class="whitespace-normal">
                                @if($attempt->isCompleted())
                                    <b class="block text-[var(--ink)]">{{ $attempt->dominant_label }}</b>
                                    <div class="mt-1 flex items-center gap-2">
                                        <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full bg-[var(--brand)]" style="width: {{ min(100, $topPct) }}%"></div>
                                        </div>
                                        <span class="text-[11px] font-semibold text-slate-500">{{ $topPct }}%</span>
                                    </div>
                                @else
                                    <span class="block text-xs font-semibold text-amber-700">
                                        {{ $answeredTotal }} / {{ $attempt->assessment?->question_count ?? 0 }} soal terjawab
                                    </span>
                                    <div class="mt-1 flex items-center gap-2">
                                        <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full bg-amber-500" style="width: {{ $progressPct }}%"></div>
                                        </div>
                                        <span class="text-[11px] font-semibold text-slate-500">{{ $progressPct }}%</span>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="flex flex-col items-start gap-1">
                                    @if($attempt->isCompleted())
                                        <span class="badge {{ $attempt->is_full_unlocked ? 'badge-green' : 'badge-amber' }}">
                                            {{ $attempt->is_full_unlocked ? 'FULL AKSES' : 'PREVIEW' }}
                                        </span>
                                        @if($attempt->partner)
                                            <span class="text-[10px] font-semibold {{ $attempt->is_shared_with_participant ? 'text-emerald-700' : 'text-slate-400' }}">
                                                {{ $attempt->is_shared_with_participant ? 'Dibagikan ke peserta' : 'Belum dibagikan' }}
                                            </span>
                                        @endif
                                    @else
                                        <span class="badge badge-amber">DALAM PROSES</span>
                                    @endif
                                </div>
                            </td>
                            <td class="text-xs text-slate-500">
                                {{ ($attempt->completed_at ?? $attempt->updated_at)?->format('d M Y, H:i') ?? '-' }}
                            </td>
                            <td class="text-right">
                                <a href="{{ route('admin.siap.respondents.show', $attempt) }}" class="text-xs font-bold text-[var(--brand)] hover:underline">
                                    Lihat Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 text-center text-xs text-slate-400">
                                Tidak ada data peserta asesmen yang sesuai dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($attempts->hasPages())
            <div class="border-t border-slate-100 px-5 py-3">
                {{ $attempts->links() }}
            </div>
        @endif
    </div>
@endsection
