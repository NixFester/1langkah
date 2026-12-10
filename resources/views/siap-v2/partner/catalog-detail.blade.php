@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', $assessment->title . ' — SIAP 1LANGKAH')

@section('content')
    <a href="{{ route('siap.partner.catalog') }}" class="mb-5 inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-[var(--brand)]">
        ← Kembali ke Katalog
    </a>

    <div class="card mb-6 overflow-hidden">
        <div class="bg-[var(--ink)] p-6 text-white sm:p-8">
            <div class="flex flex-col gap-5 md:flex-row md:items-start">
                <div class="flex-1">
                    <div class="mb-3 flex flex-wrap gap-2">
                        <span class="badge bg-white/10 text-white">{{ $assessment->category_name }}</span>
                        <span class="badge badge-green">Tervalidasi</span>
                    </div>
                    <h1 class="text-2xl font-bold sm:text-3xl">{{ $assessment->title }}</h1>
                    <p class="mt-3 max-w-3xl text-sm leading-6 text-slate-300">{{ $assessment->description ?: $assessment->subtitle }}</p>
                    <div class="mt-5 flex flex-wrap gap-5 text-xs text-slate-300">
                        <span>{{ $assessment->time_limit_minutes }} menit</span>
                        <span>{{ $assessment->question_count }} pertanyaan</span>
                        <span>{{ $assessment->target_audience ?: 'Siswa, mahasiswa & profesional' }}</span>
                    </div>
                </div>
                <div class="rounded-xl bg-white/10 p-4 text-center">
                    <p class="text-xs text-slate-300">Biaya lisensi</p>
                    <p class="my-1 text-2xl font-bold">{{ $assessment->token_cost }} Token</p>
                    <p class="text-[10px] text-slate-400">atau 0 dengan Paket 1 Tahun</p>
                    <a href="{{ route('siap.partner.sessions.create', ['assessment' => $assessment->id]) }}"
                       class="mt-4 inline-block rounded-lg bg-[var(--brand)] px-5 py-2.5 text-sm font-bold text-white hover:bg-[var(--brand-hover)]">
                        Gunakan Asesmen
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-[1fr_320px]">
        <div class="space-y-6">
            <section class="card p-6">
                <h2 class="section-title">Dimensi &amp; Kategori Pengukuran</h2>
                <div class="mt-4 space-y-3">
                    @forelse($assessment->categories as $cat)
                        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-4">
                            <div class="flex items-center justify-between">
                                <b class="text-sm text-[var(--ink)]">{{ $cat->name }}</b>
                                @if($cat->label)
                                    <span class="badge badge-slate">{{ $cat->label }}</span>
                                @endif
                            </div>
                            @if($cat->description)
                                <p class="mt-1.5 text-xs leading-5 text-slate-500">{{ $cat->description }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">Instrumen biometrik / komprehensif berbasis profil 1Langkah.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <aside class="space-y-5">
            <section class="card p-5">
                <h3 class="font-bold">Informasi Teknis</h3>
                @foreach([
                    ['Metode skoring', $assessment->isForcedChoice() ? 'Forced Choice' : 'Skala Likert'],
                    ['Format laporan', 'PDF & dashboard'],
                    ['Bahasa', 'Indonesia'],
                    ['Versi instrumen', '2.1 (2026)'],
                ] as [$k, $v])
                    <div class="flex justify-between border-b border-slate-100 py-3 text-xs last:border-0">
                        <span class="text-slate-500">{{ $k }}</span>
                        <b>{{ $v }}</b>
                    </div>
                @endforeach
            </section>
        </aside>
    </div>
@endsection
