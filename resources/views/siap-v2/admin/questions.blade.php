@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Kelola Soal ' . $assessment->title . ' — Admin SIAP')

@php
    $categoriesBySlug = $assessment->categories->keyBy('slug');
@endphp

@section('content')
    <div x-data="{ showCreate: false, editingId: null, searchQuery: '', categoryFilter: '' }" class="space-y-6">
        <!-- Header -->
        <div class="card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center sm:p-6">
            <div class="min-w-0">
                <a href="{{ route('admin.siap.index', ['assessment_id' => $assessment->id]) }}"
                   class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 transition hover:text-[var(--brand)]">
                    <span>&larr; Kembali ke B2C &amp; Super Finger</span>
                </a>
                <div class="mt-2 flex flex-wrap items-center gap-2.5">
                    <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)]">{{ $assessment->title }}</h1>
                    <span class="rounded-full bg-[var(--brand-soft)] px-2.5 py-1 text-xs font-bold text-[var(--brand)]">
                        {{ $assessment->questions->count() }} Soal
                    </span>
                    <span class="badge badge-slate">
                        {{ $assessment->isForcedChoice() ? 'Pilihan 1–5 (5 Bentuk)' : 'Skala Likert 1–4 (8 Kecerdasan)' }}
                    </span>
                </div>
            </div>

            <button type="button" @click="showCreate = !showCreate" class="btn-primary shrink-0">
                <span x-text="showCreate ? 'Tutup Form' : '+ Tambah Pertanyaan'"></span>
            </button>
        </div>

        @if (session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</div>
        @endif

        <!-- Collapsible Add Question Form -->
        <div x-show="showCreate" x-cloak class="card border-2 border-[var(--brand-border)] p-5 sm:p-6">
            <h2 class="section-title mb-4">Tambah Pertanyaan Baru</h2>
            <form action="{{ route('admin.siap.questions.store', $assessment) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="label">Teks Pertanyaan</label>
                    <textarea name="question_text" rows="2" required placeholder="Tulis pernyataan atau situasi..."
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-800 outline-none transition focus:border-[var(--brand)] focus:ring-2 focus:ring-[var(--brand-soft)]"></textarea>
                </div>

                @if($assessment->isForcedChoice())
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach([
                            'option_a' => '■ A (Square / Kotak)',
                            'option_b' => '▲ B (Triangle / Segitiga)',
                            'option_c' => '▭ C (Rectangle / Persegi Panjang)',
                            'option_d' => '● D (Circle / Lingkaran)',
                            'option_e' => '〰 E (Squiggle / Garis Bergelombang)',
                        ] as $field => $label)
                            <div>
                                <label class="label">{{ $label }}</label>
                                <input type="text" name="{{ $field }}" required class="input">
                            </div>
                        @endforeach
                    </div>
                @else
                    <div>
                        <label class="label">Kategori Kecerdasan</label>
                        <select name="siap_category_id" required class="input">
                            @foreach($assessment->categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }} ({{ $cat->label }})</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="flex justify-end gap-2.5 pt-2">
                    <button type="button" @click="showCreate = false" class="btn-secondary">Batal</button>
                    <button type="submit" class="btn-primary">Simpan Pertanyaan</button>
                </div>
            </form>
        </div>

        <!-- Search & Filter Bar -->
        <div class="card flex flex-col gap-3 p-3.5 sm:flex-row">
            <div class="relative flex-1">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input type="text" x-model="searchQuery" placeholder="Cari pertanyaan..." class="input !pl-10">
            </div>
            @if(!$assessment->isForcedChoice())
                <select x-model="categoryFilter" class="input sm:w-64">
                    <option value="">Semua 8 Kecerdasan</option>
                    @foreach($assessment->categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        <!-- Question Cards -->
        <div class="space-y-3">
            @foreach($assessment->questions as $idx => $question)
                @php
                    $qTextLower = strtolower($question->question_text);
                    $catIdStr = (string) ($question->siap_category_id ?? '');
                @endphp
                <div x-show="(!searchQuery || @js($qTextLower).includes(searchQuery.toLowerCase())) && (!categoryFilter || categoryFilter === '{{ $catIdStr }}')"
                     class="card p-5 transition hover:border-slate-300">
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex min-w-0 flex-1 items-start gap-3.5">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-[var(--brand-soft)] text-xs font-extrabold text-[var(--brand)]">
                                {{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold leading-snug text-[var(--ink)]">{{ $question->question_text }}</h3>

                                @if($assessment->isForcedChoice())
                                    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                        @foreach($question->options ?? [] as $opt)
                                            @php $cat = $categoriesBySlug->get($opt['category_slug'] ?? ''); @endphp
                                            <div class="flex items-start gap-2 rounded-xl border border-slate-100 bg-slate-50 px-3 py-2 text-xs text-slate-700">
                                                <span class="shrink-0 font-extrabold" style="color: {{ $cat?->color ?? '#4783C8' }}">
                                                    {{ $cat?->symbol ?? '' }} {{ $opt['key'] }}
                                                </span>
                                                <span class="leading-snug">{{ $opt['text'] }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                @elseif($question->category)
                                    <span class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold"
                                          style="background-color: {{ $question->category->color }}18; color: {{ $question->category->color }}">
                                        {{ $question->category->name }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            <button type="button"
                                @click="editingId = (editingId === {{ $question->id }} ? null : {{ $question->id }})"
                                class="btn-secondary !min-h-[34px] !px-3 !text-xs">
                                <span x-text="editingId === {{ $question->id }} ? 'Tutup' : 'Edit'"></span>
                            </button>
                            <form action="{{ route('admin.siap.questions.delete', [$assessment, $question]) }}" method="POST" onsubmit="return confirm('Hapus pertanyaan ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="inline-flex min-h-[34px] items-center justify-center rounded-xl border border-red-200 bg-red-50 px-3 text-xs font-bold text-red-700 transition hover:bg-red-100">
                                    Hapus
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Inline Edit Form -->
                    <div x-show="editingId === {{ $question->id }}" x-cloak class="mt-4 border-t border-slate-100 pt-4">
                        @if($assessment->isForcedChoice())
                            <form action="{{ route('admin.siap.questions.update', [$assessment, $question]) }}" method="POST" class="space-y-3">
                                @csrf
                                @method('PUT')
                                <input type="text" name="question_text" value="{{ $question->question_text }}" required class="input font-semibold">
                                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                    @php $opts = collect($question->options ?? [])->keyBy('key'); @endphp
                                    @foreach(['A' => 'option_a', 'B' => 'option_b', 'C' => 'option_c', 'D' => 'option_d', 'E' => 'option_e'] as $k => $fname)
                                        <div class="flex items-center gap-2">
                                            <span class="w-6 text-center text-xs font-extrabold text-slate-500">{{ $k }}</span>
                                            <input type="text" name="{{ $fname }}" value="{{ $opts->get($k)['text'] ?? '' }}" required class="input !h-10 flex-1">
                                        </div>
                                    @endforeach
                                </div>
                                <div class="flex justify-end gap-2">
                                    <button type="button" @click="editingId = null" class="btn-secondary !min-h-[36px]">Batal</button>
                                    <button type="submit" class="btn-primary !min-h-[36px]">Simpan Perubahan</button>
                                </div>
                            </form>
                        @else
                            <form action="{{ route('admin.siap.questions.update', [$assessment, $question]) }}" method="POST" class="flex flex-wrap items-center gap-3">
                                @csrf
                                @method('PUT')
                                <input type="text" name="question_text" value="{{ $question->question_text }}" required class="input min-w-[240px] flex-1">
                                <select name="siap_category_id" required class="input sm:w-56">
                                    @foreach($assessment->categories as $cat)
                                        <option value="{{ $cat->id }}" @selected($question->siap_category_id === $cat->id)>{{ $cat->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn-primary !min-h-[40px]">Simpan</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endsection
