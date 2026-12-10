@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Assessment Library — Pusat SIAP')

@section('content')
<div x-data="{ showAdd: false }">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Assessment Library</h1>
            <p class="mt-1 text-sm text-slate-500">Kelola instrumen asesmen resmi milik 1Langkah beserta biaya token per asesmen.</p>
        </div>
        <button type="button" @click="showAdd = true" class="btn-primary">+ Tambah Asesmen</button>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        @foreach($assessments as $assessment)
            <form method="POST" action="{{ route('admin.siap.pusat.catalog.update', $assessment) }}" class="card p-5">
                @csrf
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-bold text-[var(--ink)]">{{ $assessment->title }}</h3>
                        <p class="text-xs text-slate-400">{{ $assessment->question_count }} soal · {{ $assessment->time_limit_minutes }} menit</p>
                    </div>
                    <span class="badge {{ $assessment->is_active ? 'badge-green' : 'badge-slate' }}">{{ $assessment->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <label>
                        <span class="label">Kategori</span>
                        <input name="category_name" class="input h-9" value="{{ $assessment->category_name }}">
                    </label>
                    <label>
                        <span class="label">Biaya Token</span>
                        <input name="token_cost" type="number" min="1" class="input h-9" value="{{ $assessment->token_cost }}">
                    </label>
                    <label>
                        <span class="label">Status Lisensi</span>
                        <select name="license_status" class="input h-9">
                            <option value="validated" @selected($assessment->license_status === 'validated')>Tervalidasi</option>
                            <option value="in_development" @selected($assessment->license_status === 'in_development')>Dalam Pengembangan</option>
                            <option value="licensed_only" @selected($assessment->license_status === 'licensed_only')>Lisensi Khusus</option>
                        </select>
                    </label>
                </div>

                <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3">
                    <label class="flex items-center gap-2 text-xs text-slate-600">
                        <input type="checkbox" name="is_active" value="1" @checked($assessment->is_active) class="accent-[var(--brand)]"> Tampilkan di katalog
                    </label>
                    <button type="submit" class="btn-secondary">Simpan</button>
                </div>
            </form>
        @endforeach
    </div>

    <div x-show="showAdd" style="display: none;" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
        <form method="POST" action="{{ route('admin.siap.pusat.catalog.store') }}" class="my-6 w-full max-w-lg rounded-2xl bg-white shadow-2xl">
            @csrf
            <div class="flex items-center justify-between border-b border-slate-100 p-5">
                <h2 class="text-lg font-bold text-[var(--ink)]">Tambah Asesmen ke Library</h2>
                <button type="button" @click="showAdd = false" class="icon-btn">✕</button>
            </div>
            <div class="grid gap-4 p-5 sm:grid-cols-2">
                <label class="sm:col-span-2">
                    <span class="label">Judul Instrumen</span>
                    <input name="title" class="input" required placeholder="Contoh: Cognitive Ability Assessment">
                </label>
                <label>
                    <span class="label">Kategori</span>
                    <input name="category_name" class="input" required value="Kecerdasan & Kognitif">
                </label>
                <label>
                    <span class="label">Metode Skoring</span>
                    <select name="scoring_type" class="input" required>
                        <option value="forced_choice">Forced Choice</option>
                        <option value="likert">Skala Likert</option>
                    </select>
                </label>
                <label>
                    <span class="label">Jumlah Soal</span>
                    <input name="question_count" type="number" min="1" class="input" value="40" required>
                </label>
                <label>
                    <span class="label">Durasi (Menit)</span>
                    <input name="time_limit_minutes" type="number" min="1" class="input" value="25" required>
                </label>
                <label>
                    <span class="label">Biaya Token</span>
                    <input name="token_cost" type="number" min="1" class="input" value="1" required>
                </label>
                <label>
                    <span class="label">Status Lisensi</span>
                    <select name="license_status" class="input" required>
                        <option value="validated">Tervalidasi</option>
                        <option value="in_development">Dalam Pengembangan</option>
                        <option value="licensed_only">Lisensi Khusus</option>
                    </select>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">Deskripsi</span>
                    <input name="description" class="input" placeholder="Ringkasan tujuan pengukuran">
                </label>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-100 p-5">
                <button type="button" @click="showAdd = false" class="btn-secondary">Batal</button>
                <button type="submit" class="btn-primary">Tambah Instrumen</button>
            </div>
        </form>
    </div>
</div>
@endsection
