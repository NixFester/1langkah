@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Detail Batch Sekolah — Admin SIAP')

@section('content')
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">{{ $batch->school_name }}</h1>
            <p class="mt-1 text-sm text-slate-500">
                Batch #{{ $batch->id }} · {{ $batch->quantity }} peserta · Rp{{ number_format($batch->total_amount, 0, ',', '.') }}
                @if ($batch->contact_name) · {{ $batch->contact_name }} @endif
                @if ($batch->contact_phone) · {{ $batch->contact_phone }} @endif
            </p>
        </div>
        <a href="{{ route('admin.siap.bulk.index') }}" class="rounded-lg bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-600">← Semua Batch</a>
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    <!-- Ringkasan & aksi -->
    <div class="mb-6 card p-5">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="grid gap-4 sm:grid-cols-4">
                <div>
                    <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Harga/Kursi</p>
                    <p class="mt-1 text-lg font-bold text-[var(--ink)]">Rp{{ number_format($batch->price_per_seat_idr, 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Total</p>
                    <p class="mt-1 text-lg font-bold text-[var(--ink)]">Rp{{ number_format($batch->total_amount, 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Status</p>
                    <p class="mt-1">
                        <span class="badge {{ $batch->isPaid() ? 'badge-emerald' : 'badge-amber' }}">
                            {{ $batch->status === \App\Models\SiapBulkBatch::STATUS_PENDING_PAYMENT ? 'Menunggu bayar' : ($batch->status === \App\Models\SiapBulkBatch::STATUS_PAID ? 'Lunas' : 'Diserahkan') }}
                        </span>
                    </p>
                </div>
                <div>
                    <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Kode Dibuat</p>
                    <p class="mt-1 text-sm text-slate-600">{{ $batch->codes_generated_at?->format('d M Y H:i') ?: '—' }}</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($batch->isEditable())
                    <form action="{{ route('admin.siap.bulk.confirm-paid', $batch) }}" method="POST"
                        onsubmit="return confirm('Konfirmasi batch ini sudah lunas? Kode peserta akan dibuat.')">
                        @csrf
                        <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                            Konfirmasi Sudah Bayar
                        </button>
                    </form>
                @endif

                @if ($batch->isPaid())
                    <a href="{{ route('admin.siap.bulk.csv', $batch) }}" class="rounded-lg bg-[var(--ink)] px-4 py-2 text-sm font-semibold text-white">
                        Unduh CSV (Nama,Kode)
                    </a>
                @endif

                @if ($batch->isEditable())
                    <form action="{{ route('admin.siap.bulk.destroy', $batch) }}" method="POST"
                        onsubmit="return confirm('Hapus batch ini beserta rosternya?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg bg-red-50 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-100">Hapus</button>
                    </form>
                @endif
            </div>
        </div>

        @if ($batch->notes)
            <p class="mt-4 rounded-lg bg-slate-50 p-3 text-xs text-slate-600">{{ $batch->notes }}</p>
        @endif
    </div>

    @if ($batch->isEditable())
        @php
            $prefilledRoster = $batch->items
                ->map(fn ($item) => $item->participant_name)
                ->implode("\n");
            $rosterAssessmentIds = $batch->items->pluck('siap_assessment_id')->unique()->values();
            $commonAssessmentId = $rosterAssessmentIds->count() === 1 ? $rosterAssessmentIds->first() : null;
        @endphp
        <!-- Form ubah batch (selama belum dibayar) -->
        <div class="mb-6 card p-5">
            <h2 class="section-title">Ubah Batch &amp; Roster</h2>
            <p class="mt-1 text-xs text-slate-500">
                Harga per kursi dan roster masih dapat diubah selama batch berstatus menunggu pembayaran.
                Tempel roster apa adanya — pemisah baris baru atau koma, penomoran otomatis diabaikan.
            </p>

            @if ($errors->any())
                <div class="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">
                    <ul class="list-disc space-y-0.5 pl-4">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('admin.siap.bulk.update', $batch) }}" method="POST" class="mt-4 grid gap-4 lg:grid-cols-2">
                @csrf
                @method('PATCH')
                <div>
                    <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Nama Sekolah *</label>
                    <input type="text" name="school_name" required value="{{ old('school_name', $batch->school_name) }}"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Harga per Kursi (Rp) *</label>
                    <input type="number" name="price_per_seat_idr" required min="0" value="{{ old('price_per_seat_idr', $batch->price_per_seat_idr) }}"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Nama Kontak</label>
                    <input type="text" name="contact_name" value="{{ old('contact_name', $batch->contact_name) }}"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">No. WhatsApp Kontak</label>
                    <input type="text" name="contact_phone" value="{{ old('contact_phone', $batch->contact_phone) }}"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                </div>
                <div class="lg:col-span-2">
                    <x-siap.roster-input
                        :assessments="$assessments"
                        :value="old('roster', $prefilledRoster)"
                        :selected-assessment-id="old('assessment_id', $commonAssessmentId)"
                        :rows="8"
                    />
                    @if ($commonAssessmentId === null && $rosterAssessmentIds->isNotEmpty())
                        <p class="mt-2 text-[11px] text-amber-700">
                            Batch ini memakai beberapa asesmen. Peserta yang namanya sudah ada tetap memakai asesmennya masing-masing;
                            peserta baru ditulis dengan format <code class="rounded bg-slate-100 px-1">Nama | id_asesmen</code>.
                        </p>
                    @endif
                </div>
                <div class="lg:col-span-2">
                    <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Catatan (opsional)</label>
                    <textarea name="notes" rows="2"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-xs">{{ old('notes', $batch->notes) }}</textarea>
                </div>
                <div class="lg:col-span-2">
                    <button type="submit" class="rounded-lg bg-[var(--ink)] px-5 py-2.5 text-sm font-semibold text-white">Simpan Perubahan</button>
                </div>
            </form>

            <div class="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-3">
                <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Contoh Format Roster</p>
                <ul class="mt-2 space-y-1 text-xs text-slate-600">
                    <li><span class="font-semibold text-[var(--ink)]">Satu nama per baris:</span> <code class="rounded bg-white px-1">Budi Santoso</code></li>
                    <li><span class="font-semibold text-[var(--ink)]">Dipisah koma:</span> <code class="rounded bg-white px-1">Budi Santoso, Sari Dewi</code></li>
                    <li><span class="font-semibold text-[var(--ink)]">Dari WhatsApp:</span> <code class="rounded bg-white px-1">1. Budi Santoso 2. Sari Dewi</code></li>
                    <li><span class="font-semibold text-[var(--ink)]">Batch gabungan (asesmen per nama):</span> <code class="rounded bg-white px-1">Budi Santoso | 1</code></li>
                </ul>
            </div>
        </div>
    @endif

    <!-- Roster -->
    <div class="card overflow-hidden">
        <div class="border-b border-slate-100 p-5">
            <h2 class="section-title">Roster Peserta</h2>
        </div>
        <div class="overflow-x-auto">
            <table data-mobile-name-col="1">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Nama Peserta</th>
                        <th>Asesmen</th>
                        <th>Kode</th>
                        <th>Status</th>
                        <th>Dipakai Pada</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($batch->items as $item)
                        <tr>
                            <td class="text-xs text-slate-400">{{ $item->sort_order }}</td>
                            <td><b>{{ $item->participant_name }}</b></td>
                            <td class="text-xs text-slate-600">{{ $item->assessment?->title ?: '—' }}</td>
                            <td>
                                @if ($item->code)
                                    <span class="badge badge-slate font-mono">{{ $item->code }}</span>
                                @else
                                    <span class="text-xs text-slate-400">belum dibuat</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $item->status === \App\Models\SiapBulkBatchItem::STATUS_USED ? 'badge-slate' : ($item->status === \App\Models\SiapBulkBatchItem::STATUS_ISSUED ? 'badge-emerald' : 'badge-amber') }}">
                                    {{ $item->status === \App\Models\SiapBulkBatchItem::STATUS_USED ? 'Terpakai' : ($item->status === \App\Models\SiapBulkBatchItem::STATUS_ISSUED ? 'Terbit' : 'Menunggu') }}
                                </span>
                            </td>
                            <td class="text-xs text-slate-500">{{ $item->used_at?->format('d M Y H:i') ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-xs text-slate-400">Belum ada peserta.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
