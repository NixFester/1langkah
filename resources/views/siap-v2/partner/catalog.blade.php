@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Katalog Asesmen — SIAP 1LANGKAH')

@section('content')
<div x-data="{ grid: true }">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Katalog Asesmen</h1>
            <p class="mt-1 text-sm text-slate-500">Temukan instrumen asesmen tervalidasi dari Assessment Library 1Langkah.</p>
        </div>
        <div class="flex rounded-lg border border-slate-200 bg-white p-1">
            <button type="button" @click="grid = true" :class="grid ? 'bg-slate-100 font-bold' : ''" class="rounded-md px-3 py-1.5 text-xs">Grid</button>
            <button type="button" @click="grid = false" :class="!grid ? 'bg-slate-100 font-bold' : ''" class="rounded-md px-3 py-1.5 text-xs">Daftar</button>
        </div>
    </div>

    <form method="GET" action="{{ route('siap.partner.catalog') }}" class="card mb-6 p-4">
        <div class="flex flex-col gap-3 lg:flex-row">
            <input name="q" value="{{ $query }}" class="input flex-1" placeholder="Cari nama asesmen atau kebutuhan...">
            <select name="category" class="input lg:w-64">
                <option value="Semua Kategori">Semua Kategori</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat }}" @selected($category === $cat)>{{ $cat }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-secondary">Filter</button>
        </div>
    </form>

    <p class="mb-4 text-sm text-slate-500"><b class="text-slate-800">{{ $assessments->count() }} instrumen</b> ditemukan</p>

    <div :class="grid ? 'grid gap-5 md:grid-cols-2 xl:grid-cols-3' : 'grid gap-4'">
        @foreach($assessments as $assessment)
            <article class="card assessment-card group overflow-hidden p-5 transition hover:-translate-y-1 hover:border-[var(--brand-border)] hover:shadow-md">
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--brand)]">
                            {{ $assessment->category_name }}
                        </p>
                        <span class="badge {{ $assessment->license_status === 'validated' ? 'badge-green' : 'badge-amber' }}">
                            {{ $assessment->license_status === 'validated' ? 'Tervalidasi' : ($assessment->license_status === 'in_development' ? 'Dalam Pengembangan' : 'Memerlukan Lisensi') }}
                        </span>
                    </div>
                    <h3 class="mt-2 text-[17px] font-bold tracking-[-.025em] text-[var(--ink)]">{{ $assessment->title }}</h3>
                    <p class="mt-2 line-clamp-2 text-xs leading-5 text-slate-500">{{ $assessment->subtitle ?: $assessment->description }}</p>
                </div>

                <div class="mt-4 flex flex-wrap gap-x-4 gap-y-2 border-y border-slate-100 py-3 text-[11px] text-slate-500">
                    <span>{{ $assessment->time_limit_minutes }} menit</span>
                    <span>{{ $assessment->question_count }} soal</span>
                    <span class="font-bold text-[var(--ink)]">{{ $assessment->token_cost }} token</span>
                </div>

                <div class="mt-4 flex items-center justify-between">
                    <span class="text-[10px] text-slate-400">{{ $assessment->target_audience ?: 'Siswa & Profesional' }}</span>
                    <a href="{{ route('siap.partner.catalog.detail', $assessment) }}"
                       class="flex items-center gap-1.5 rounded-full bg-[var(--brand-soft)] px-3 py-2 text-[11px] font-bold text-[var(--brand)] transition hover:bg-[var(--brand)] hover:text-white">
                        Lihat Detail →
                    </a>
                </div>
            </article>
        @endforeach
    </div>
</div>
@endsection
