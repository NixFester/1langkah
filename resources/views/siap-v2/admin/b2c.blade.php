@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'B2C & Super Finger — Admin SIAP')

@php
    $initialTab = request('tab', (
        request()->anyFilled(['search', 'assessment_filter', 'payment_status']) ? 'results'
        : (request()->filled('order_search') || request()->filled('orders_page') ? 'orders' : 'config')
    ));
@endphp

@section('content')
    <div x-data="siapAdminDashboard(@js($initialTab), {{ (int) ($pricing['super_finger_normal'] ?? 350000) }}, {{ (int) ($pricing['super_finger_promo'] ?? 99000) }})">

        <!-- Header -->
        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-[var(--brand)]">B2C &amp; Super Finger</p>
                <h1 class="text-[28px] font-bold text-[var(--ink)]">Manage SIAP</h1>
                <p class="mt-1 max-w-2xl text-sm text-slate-500">
                    Pusat kendali asesmen Psycho Geometric, Multiple Intelligence, Super Finger, Paket Lengkap SIAP,
                    validasi kode redeem mitra, dan fulfillment.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.siap.simulation-accounts.index') }}" class="btn-secondary">
                    {{ __('app.siap_sim_accounts_menu') }}
                </a>
                <a href="{{ route('admin.siap.simulate-super-finger') }}" class="btn-secondary">
                    Simulasi Super Finger
                </a>
                <a href="{{ route('admin.siap.simulate') }}" class="btn-secondary">
                    {{ __('app.siap_simulate_menu') }}
                </a>
                <a href="{{ route('siap.index') }}" target="_blank" class="btn-secondary">Preview Halaman Siswa</a>
                <a href="{{ route('admin.siap.results.export-csv') }}" class="btn-secondary">Export CSV</a>
                <a href="{{ route('admin.siap.results.export-pdf') }}" target="_blank" class="btn-secondary">Export PDF</a>
            </div>
        </div>

        <!-- KPI -->
        <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="card min-w-0 p-4 sm:p-5">
                <p class="text-xs text-slate-500">Peserta Asesmen Selesai</p>
                <b class="mt-1 block text-2xl text-[var(--ink)]">{{ number_format($stats['total_attempts'], 0, ',', '.') }}</b>
                <p class="mt-2 text-[10px] text-slate-400">{{ $stats['unlocked_attempts'] }} full akses terbuka</p>
            </div>
            <div class="card min-w-0 p-4 sm:p-5">
                <p class="text-xs text-slate-500">Total Pendapatan SIAP</p>
                <b class="mt-1 block break-words text-lg text-[var(--ink)] sm:text-2xl">Rp{{ number_format($stats['total_revenue'], 0, ',', '.') }}</b>
                <p class="mt-2 text-[10px] text-slate-400">Dari order terverifikasi</p>
            </div>
            <div class="card min-w-0 p-4 sm:p-5">
                <p class="text-xs text-slate-500">Kode Redeem Aktif</p>
                <b class="mt-1 block text-2xl text-[var(--brand)]">{{ number_format($stats['unused_redeems'], 0, ',', '.') }}</b>
                <p class="mt-2 text-[10px] text-slate-400">{{ $stats['used_redeems'] }} sudah digunakan</p>
            </div>
            <div class="card min-w-0 p-4 sm:p-5">
                <p class="text-xs text-slate-500">Bundle Perlu Fulfillment</p>
                <b class="mt-1 block text-2xl text-[var(--ink)]">{{ number_format($stats['pending_bundles'], 0, ',', '.') }}</b>
                <p class="mt-2 text-[10px] {{ $stats['pending_bundles'] > 0 ? 'text-amber-600' : 'text-slate-400' }}">
                    {{ $stats['pending_bundles'] > 0 ? 'Menunggu tindak lanjut admin' : 'Semua bundle selesai' }}
                </p>
            </div>
        </div>

        <!-- Tab navigasi -->
        <div class="mb-6 flex flex-wrap gap-1.5 rounded-xl border border-slate-200 bg-white p-1.5">
            <button type="button" @click="activeTab = 'config'"
                :class="activeTab === 'config' ? 'bg-[var(--ink)] text-white' : 'text-slate-600 hover:bg-slate-50'"
                class="flex-1 min-w-[150px] rounded-lg px-4 py-2 text-xs font-bold transition sm:text-sm">
                Konfigurasi &amp; Harga
            </button>
            <button type="button" @click="activeTab = 'results'"
                :class="activeTab === 'results' ? 'bg-[var(--ink)] text-white' : 'text-slate-600 hover:bg-slate-50'"
                class="flex-1 min-w-[150px] rounded-lg px-4 py-2 text-xs font-bold transition sm:text-sm">
                Hasil Peserta
                <span class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold text-emerald-800"
                    :class="activeTab === 'results' ? '!bg-white/20 !text-white' : ''">{{ $attempts->total() }}</span>
            </button>
            <button type="button" @click="activeTab = 'orders'"
                :class="activeTab === 'orders' ? 'bg-[var(--ink)] text-white' : 'text-slate-600 hover:bg-slate-50'"
                class="flex-1 min-w-[150px] rounded-lg px-4 py-2 text-xs font-bold transition sm:text-sm">
                Redeem &amp; Pesanan
                <span class="ml-1 rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-extrabold text-blue-800"
                    :class="activeTab === 'orders' ? '!bg-white/20 !text-white' : ''">{{ $orders->total() }}</span>
            </button>
            <button type="button" @click="activeTab = 'promos'"
                :class="activeTab === 'promos' ? 'bg-[var(--ink)] text-white' : 'text-slate-600 hover:bg-slate-50'"
                class="flex-1 min-w-[150px] rounded-lg px-4 py-2 text-xs font-bold transition sm:text-sm">
                Kode Diskon
                <span class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-extrabold text-red-700"
                    :class="activeTab === 'promos' ? '!bg-white/20 !text-white' : ''">{{ $promoCodes->count() }}</span>
            </button>
        </div>

        @if (session('success'))
            <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                <ul class="list-disc space-y-0.5 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- ============ TAB: KONFIGURASI & HARGA ============ -->
        <div x-show="activeTab === 'config'" x-cloak class="space-y-6">
            <!-- Daftar asesmen -->
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                @foreach($assessments as $item)
                    @php
                        $isSelected = $currentAssessment?->id === $item->id;
                        $isPsycho = $item->slug === 'psycho-geometric';
                    @endphp
                    <div class="card flex flex-col justify-between gap-4 p-5 {{ $isSelected ? '!border-[var(--brand)]' : '' }}">
                        <div class="flex items-start justify-between gap-3">
                            <a href="{{ route('admin.siap.index', ['assessment_id' => $item->id]) }}" class="min-w-0 flex-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h3 class="truncate font-bold text-[var(--ink)]">{{ $item->title }}</h3>
                                    @if($isSelected)
                                        <span class="rounded-full bg-[var(--brand-soft)] px-2 py-0.5 text-[10px] font-extrabold text-[var(--brand)] uppercase">Sedang Diedit</span>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $item->questions_count }} Soal · Normal Rp{{ number_format($item->normal_price, 0, ',', '.') }}
                                </p>
                            </a>
                            <span class="badge {{ $item->is_active ? 'badge-green' : 'badge-slate' }}">
                                {{ $item->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                            <div class="flex items-center gap-2">
                                <a href="{{ route('admin.siap.questions', $item) }}" class="btn-secondary">
                                    Kelola {{ $item->questions_count }} Soal
                                </a>
                                <a href="{{ route('siap.intro', $item) }}" target="_blank" class="btn-secondary">Preview</a>
                            </div>
                            @if(!$isSelected)
                                <a href="{{ route('admin.siap.index', ['assessment_id' => $item->id]) }}"
                                    class="text-xs font-bold text-[var(--brand)] hover:underline">
                                    Pilih untuk Edit
                                </a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <!-- Form konfigurasi asesmen -->
                <div class="card p-5 lg:col-span-7">
                    <div class="mb-5 flex items-center justify-between gap-3 border-b border-slate-100 pb-4">
                        <div>
                            <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Pengaturan Asesmen Terpilih</p>
                            <h2 class="section-title mt-1">{{ $currentAssessment?->title ?? 'Asesmen' }}</h2>
                        </div>
                        @if($currentAssessment)
                            <span class="badge badge-slate">
                                {{ $currentAssessment->isForcedChoice() ? 'Pilihan 1–5' : 'Skala Likert 1–4' }}
                            </span>
                        @endif
                    </div>

                    @if($currentAssessment)
                        <form action="{{ route('admin.siap.config.update') }}" method="POST" class="space-y-4">
                            @csrf
                            <input type="hidden" name="assessment_id" value="{{ $currentAssessment->id }}">

                            <div>
                                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Judul Asesmen</label>
                                <input type="text" name="title" value="{{ old('title', $currentAssessment->title) }}" required
                                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold">
                            </div>

                            <div>
                                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Subjudul Singkat</label>
                                <input type="text" name="subtitle" value="{{ old('subtitle', $currentAssessment->subtitle) }}"
                                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                            </div>

                            <div>
                                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Deskripsi Lengkap</label>
                                <textarea name="description" rows="3"
                                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">{{ old('description', $currentAssessment->description) }}</textarea>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Harga Normal (Rp)</label>
                                    <input type="number" name="normal_price" min="0" value="{{ old('normal_price', $currentAssessment->normal_price) }}" required
                                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold">
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Harga Unlock (Rp)</label>
                                    <input type="number" name="unlock_price" min="0" value="{{ old('unlock_price', $currentAssessment->unlock_price) }}" required
                                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold text-[var(--brand)]">
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-4">
                                <label class="inline-flex items-center gap-3 select-none">
                                    <input type="checkbox" name="is_active" value="1" {{ $currentAssessment->is_active ? 'checked' : '' }}
                                        class="h-4 w-4 rounded border-slate-300 text-[var(--brand)]">
                                    <span class="text-sm font-semibold text-[var(--ink)]">Tampilkan &amp; aktifkan untuk siswa</span>
                                </label>

                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('admin.siap.questions', $currentAssessment) }}" class="btn-secondary">
                                        Kelola Soal ({{ $currentAssessment->questions_count }})
                                    </a>
                                    <button type="submit" class="btn-primary">Simpan Konfigurasi</button>
                                </div>
                            </div>
                        </form>
                    @endif
                </div>

                <!-- Harga produk & pintasan -->
                <div class="space-y-6 lg:col-span-5">
                    <div class="card p-5">
                        <div class="mb-5 flex items-start justify-between gap-3">
                            <div>
                                <h2 class="section-title">Harga Super Finger &amp; Paket Lengkap</h2>
                                <p class="mt-1 text-xs text-slate-500">Mengatur harga yang tampil di Hub &amp; Checkout SIAP.</p>
                            </div>
                            <span x-show="sfDiscountPct > 0" class="badge badge-amber"
                                x-text="`Hemat ${sfDiscountPct}%`"></span>
                        </div>

                        <form action="{{ route('admin.siap.pricing.update') }}" method="POST" class="space-y-4">
                            @csrf
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Super Finger — Harga Normal (Rp)</label>
                                <input type="number" name="siap_super_finger_normal_price" x-model.number="sfNormal" min="0" required
                                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold">
                            </div>

                            <div>
                                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Super Finger — Harga Promo (Rp)</label>
                                <input type="number" name="siap_super_finger_price" x-model.number="sfPromo" min="0" required
                                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold text-[var(--brand)]">
                            </div>

                            <div>
                                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Paket Lengkap SIAP / Bundle (Rp)</label>
                                <input type="number" name="siap_bundle_price" value="{{ $pricing['bundle_price'] }}" min="0" required
                                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold text-[var(--brand)]">
                            </div>

                            <button type="submit" class="btn-primary w-full justify-center">Simpan Harga Produk</button>
                        </form>
                    </div>

                    <div class="card p-5">
                        <h3 class="section-title">Pintasan Halaman Siswa</h3>
                        <div class="mt-3 space-y-2">
                            <a href="{{ route('siap.index') }}" target="_blank" class="btn-secondary w-full justify-between">
                                <span>Hub Asesmen SIAP</span><span>&rarr;</span>
                            </a>
                            <a href="{{ route('siap.super-finger') }}" target="_blank" class="btn-secondary w-full justify-between">
                                <span>Halaman Produk Super Finger</span><span>&rarr;</span>
                            </a>
                            <a href="{{ route('siap.checkout', 'bundle_siap') }}" target="_blank" class="btn-secondary w-full justify-between">
                                <span>Checkout Paket Lengkap SIAP</span><span>&rarr;</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- @@TABS@@ -->
    </div>
@endsection

@push('scripts')
<script>
function siapAdminDashboard(initialTab, sfNormal, sfPromo) {
    return {
        activeTab: initialTab || 'config',
        sfNormal: sfNormal || 0,
        sfPromo: sfPromo || 0,
        get sfDiscountPct() {
            if (!this.sfNormal || this.sfNormal <= this.sfPromo) return 0;
            return Math.round(((this.sfNormal - this.sfPromo) / this.sfNormal) * 100);
        }
    };
}
</script>
@endpush
