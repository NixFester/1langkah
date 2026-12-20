@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Batch Sekolah — Admin SIAP')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Batch Sekolah</h1>
        <p class="mt-1 text-sm text-slate-500">Batch pembelian asesmen untuk sekolah: satu batch = satu sekolah, bisa gabungan beberapa asesmen.</p>
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    <!-- Statistik -->
    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="card p-5">
            <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Total Batch</p>
            <p class="mt-1 text-2xl font-bold text-[var(--ink)]">{{ $stats['total_batches'] }}</p>
        </div>
        <div class="card p-5">
            <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Menunggu Pembayaran</p>
            <p class="mt-1 text-2xl font-bold text-amber-600">{{ $stats['pending_payment'] }}</p>
        </div>
        <div class="card p-5">
            <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Total Kursi</p>
            <p class="mt-1 text-2xl font-bold text-[var(--ink)]">{{ $stats['total_seats'] }}</p>
        </div>
        <div class="card p-5">
            <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Nilai Lunas</p>
            <p class="mt-1 text-2xl font-bold text-emerald-600">Rp{{ number_format($stats['total_revenue'], 0, ',', '.') }}</p>
        </div>
    </div>

    <!-- Filter -->
    <div class="mb-6 card p-4">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Status</label>
                <select name="status" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
                    <option value="">Semua status</option>
                    <option value="{{ \App\Models\SiapBulkBatch::STATUS_PENDING_PAYMENT }}" @selected(request('status') === \App\Models\SiapBulkBatch::STATUS_PENDING_PAYMENT)>Menunggu pembayaran</option>
                    <option value="{{ \App\Models\SiapBulkBatch::STATUS_PAID }}" @selected(request('status') === \App\Models\SiapBulkBatch::STATUS_PAID)>Lunas</option>
                    <option value="{{ \App\Models\SiapBulkBatch::STATUS_DELIVERED }}" @selected(request('status') === \App\Models\SiapBulkBatch::STATUS_DELIVERED)>Diserahkan</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Nama Sekolah</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari sekolah…" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
            </div>
            <button type="submit" class="rounded-lg bg-[var(--ink)] px-4 py-2 text-sm font-semibold text-white">Filter</button>
            <a href="{{ route('admin.siap.bulk.index') }}" class="rounded-lg bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-600">Reset</a>
        </form>
    </div>

    <!-- Form batch baru -->
    <div class="mb-6 card p-5">
        <h2 class="section-title">Buat Batch Sekolah</h2>
        <p class="mt-1 text-xs text-slate-500">
            Tempel roster peserta apa adanya dari WhatsApp. Sistem memberi nomor otomatis pada setiap nama
            dan mengabaikan penomoran manual seperti <code class="rounded bg-slate-100 px-1">1.</code> atau <code class="rounded bg-slate-100 px-1">2)</code>.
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

        <form action="{{ route('admin.siap.bulk.store') }}" method="POST" class="mt-4 grid gap-4 lg:grid-cols-2">
            @csrf
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Nama Sekolah *</label>
                <input type="text" name="school_name" required value="{{ old('school_name') }}" placeholder="SMP Nusantara Bandung"
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Harga per Kursi (Rp) *</label>
                <input type="number" name="price_per_seat_idr" required min="0" value="{{ old('price_per_seat_idr', 150000) }}"
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Nama Kontak</label>
                <input type="text" name="contact_name" value="{{ old('contact_name') }}" placeholder="Budi Santoso"
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">No. WhatsApp Kontak</label>
                <input type="text" name="contact_phone" value="{{ old('contact_phone') }}" placeholder="081234567890"
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
            </div>
            <div class="lg:col-span-2">
                <x-siap.roster-input
                    :assessments="$assessments"
                    :value="old('roster')"
                    :selected-assessment-id="old('assessment_id', $assessments->first()?->id)"
                    :rows="8"
                />
            </div>
            <div class="lg:col-span-2">
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Catatan (opsional)</label>
                <textarea name="notes" rows="2" placeholder="Misal: invoice transfer BCA 1 Juni"
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-xs">{{ old('notes') }}</textarea>
            </div>
            <div class="lg:col-span-2">
                <button type="submit" class="rounded-lg bg-[var(--ink)] px-5 py-2.5 text-sm font-semibold text-white">Simpan Batch</button>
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

    <!-- Tabel batch -->
    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Sekolah</th>
                        <th>Harga/Kursi</th>
                        <th>Peserta</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Dibuat</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($batches as $batch)
                        <tr>
                            <td>
                                <b>{{ $batch->school_name }}</b>
                                <span class="block text-xs text-slate-500">{{ $batch->contact_name ?: '-' }}{{ $batch->contact_phone ? ' · '.$batch->contact_phone : '' }}</span>
                            </td>
                            <td>Rp{{ number_format($batch->price_per_seat_idr, 0, ',', '.') }}</td>
                            <td>{{ $batch->items_count }}</td>
                            <td>Rp{{ number_format($batch->total_amount, 0, ',', '.') }}</td>
                            <td>
                                <span class="badge {{ $batch->status === \App\Models\SiapBulkBatch::STATUS_PENDING_PAYMENT ? 'badge-amber' : 'badge-emerald' }}">
                                    {{ $batch->status === \App\Models\SiapBulkBatch::STATUS_PENDING_PAYMENT ? 'Menunggu bayar' : ($batch->status === \App\Models\SiapBulkBatch::STATUS_PAID ? 'Lunas' : 'Diserahkan') }}
                                </span>
                            </td>
                            <td class="text-xs text-slate-500">{{ $batch->created_at?->format('d M Y') }}</td>
                            <td class="text-right text-xs font-semibold">
                                <a href="{{ route('admin.siap.bulk.show', $batch) }}" class="text-indigo-600 hover:underline">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-xs text-slate-400">Belum ada batch.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($batches->hasPages())
            <div class="border-t border-slate-100 px-5 py-3">
                {{ $batches->links() }}
            </div>
        @endif
    </div>
@endsection
