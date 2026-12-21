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
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if (session('info'))
            <div class="mb-4 rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800">{{ session('info') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</div>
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

        <!-- ============ TAB: HASIL PESERTA ============ -->
        <div x-show="activeTab === 'results'" x-cloak class="space-y-4">
            <form method="GET" action="{{ route('admin.siap.index') }}" class="card flex flex-col items-stretch gap-3 p-4 md:flex-row md:items-center">
                <input type="hidden" name="tab" value="results">
                <div class="relative flex-1">
                    <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama peserta, email Google, nomor WA, atau ID..."
                        class="input !pl-10">
                </div>
                <select name="assessment_filter" class="input md:w-56">
                    <option value="">Semua Asesmen</option>
                    @foreach($assessments as $item)
                        <option value="{{ $item->id }}" @selected(request('assessment_filter') == $item->id)>{{ $item->title }}</option>
                    @endforeach
                </select>
                <select name="payment_status" class="input md:w-52">
                    <option value="">Semua Status Akses</option>
                    <option value="paid" @selected(request('payment_status') === 'paid')>Full Akses (Lunas)</option>
                    <option value="preview" @selected(request('payment_status') === 'preview')>Mode Preview</option>
                </select>
                <div class="flex items-center gap-2">
                    <button type="submit" class="btn-primary">Filter</button>
                    @if(request()->anyFilled(['search', 'assessment_filter', 'payment_status']))
                        <a href="{{ route('admin.siap.index', ['tab' => 'results']) }}" class="btn-secondary">Reset</a>
                    @endif
                </div>
            </form>

            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-[920px]">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Peserta &amp; Kontak</th>
                                <th>Asesmen</th>
                                <th>Profil Dominan</th>
                                <th>Status Akses</th>
                                <th>Selesai</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($attempts as $attempt)
                                @php
                                    $topPct = $attempt->scores[0]['percentage'] ?? 0;
                                    $pName = $attempt->participant_name ?? $attempt->user?->name ?? 'Peserta';
                                @endphp
                                <tr>
                                    <td class="font-mono text-xs font-bold text-slate-600">SIAP-{{ $attempt->id }}</td>
                                    <td class="whitespace-normal">
                                        <div class="flex items-center gap-3">
                                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-[var(--brand-soft)] text-xs font-bold text-[var(--brand)]">
                                                {{ strtoupper(substr($pName, 0, 2)) }}
                                            </span>
                                            <div class="min-w-0">
                                                <div class="font-bold text-[var(--ink)]">{{ $pName }}</div>
                                                <div class="text-xs text-slate-500">{{ $attempt->google_email ?? $attempt->user?->email }} · {{ $attempt->whatsapp }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-slate">{{ $attempt->assessment?->title }}</span>
                                    </td>
                                    <td>
                                        <div class="font-bold text-[var(--ink)]">{{ $attempt->dominant_profile['label'] ?? '-' }}</div>
                                        <div class="mt-1 flex items-center gap-2">
                                            <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100">
                                                <div class="h-full rounded-full bg-[var(--brand)]" style="width: {{ min(100, $topPct) }}%"></div>
                                            </div>
                                            <span class="text-xs font-semibold text-slate-500">{{ $topPct }}%</span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $attempt->is_full_unlocked ? 'badge-green' : 'badge-amber' }}">
                                            {{ $attempt->is_full_unlocked ? 'FULL AKSES' : 'PREVIEW' }}
                                        </span>
                                    </td>
                                    <td class="text-xs text-slate-500">
                                        {{ $attempt->completed_at?->format('d M Y, H:i') }}
                                    </td>
                                    <td class="text-right">
                                        <a href="{{ route('siap.results', $attempt) }}" target="_blank" class="btn-secondary !min-h-[34px] !px-3 !text-xs">
                                            Buka Laporan &nearr;
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-10 text-center text-xs text-slate-400">
                                        Belum ada peserta yang menyelesaikan asesmen SIAP.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $attempts->links() }}
        </div>

        <!-- ============ TAB: REDEEM & PESANAN ============ -->
        <div x-show="activeTab === 'orders'" x-cloak class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
            <!-- Left: Single-use redeem validator -->
            <div class="space-y-4 lg:col-span-4">
                <div class="card p-5">
                    <div class="flex items-center gap-3">
                        <span class="stat-icon brand shrink-0">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <rect x="3" y="3" width="7" height="7" rx="1"/>
                                <rect x="14" y="3" width="7" height="7" rx="1"/>
                                <rect x="3" y="14" width="7" height="7" rx="1"/>
                                <path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 17h4v4h-4z"/>
                            </svg>
                        </span>
                        <div>
                            <h2 class="section-title">Validasi Kode Super Finger</h2>
                            <p class="text-xs text-slate-500">1 kode hanya berlaku 1 kali pemakaian.</p>
                        </div>
                    </div>

                    <form action="{{ route('admin.siap.redeem') }}" method="POST" class="mt-4 space-y-3">
                        @csrf
                        <input type="text" name="redeem_code" required placeholder="SF-XXXX-XXXX"
                            class="input !h-12 text-center font-mono text-base font-extrabold uppercase tracking-widest">
                        <button type="submit" class="btn-primary w-full justify-center">
                            Validasi &amp; Gunakan Kode
                        </button>
                    </form>

                    <div class="mt-5 grid grid-cols-2 gap-2.5 border-t border-slate-100 pt-4 text-center">
                        <div class="rounded-xl bg-emerald-50 p-3">
                            <div class="text-lg font-extrabold text-emerald-700">{{ $stats['unused_redeems'] }}</div>
                            <div class="text-[11px] font-semibold text-emerald-800">Belum Dipakai</div>
                        </div>
                        <div class="rounded-xl bg-slate-50 p-3">
                            <div class="text-lg font-extrabold text-slate-700">{{ $stats['used_redeems'] }}</div>
                            <div class="text-[11px] font-semibold text-slate-500">Sudah Dipakai</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Orders & bundle fulfillment -->
            <div class="space-y-4 lg:col-span-8">
                <form method="GET" action="{{ route('admin.siap.index') }}" class="card flex flex-wrap items-center gap-2.5 p-3.5">
                    <input type="hidden" name="tab" value="orders">
                    <div class="relative min-w-[200px] flex-1">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="text" name="order_search" value="{{ request('order_search') }}" placeholder="Cari kode redeem SF-..., nama peserta, atau email..."
                            class="input !pl-10">
                    </div>
                    <button type="submit" class="btn-primary">Cari</button>
                    @if(request()->filled('order_search'))
                        <a href="{{ route('admin.siap.index', ['tab' => 'orders']) }}" class="btn-secondary">Reset</a>
                    @endif
                </form>

                <div class="space-y-3">
                    @forelse($orders as $order)
                        @php
                            $notes = $order->fulfillment_notes ?? [];
                            $doneCount = collect(['merchandise', 'mentoring', 'career_mapping', 'voucher'])
                                ->filter(fn ($k) => ($notes[$k] ?? 'pending') === 'done')
                                ->count();
                        @endphp
                        <div x-data="{ open: false }" class="card p-5">
                            <div class="flex flex-wrap items-center justify-between gap-4">
                                <div class="min-w-0 space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-xs font-bold text-slate-400">#{{ $order->id }}</span>
                                        <span class="font-bold text-[var(--ink)]">{{ $order->product_name }}</span>
                                        <span class="badge {{ $order->isPaid() ? 'badge-green' : 'badge-amber' }}">
                                            {{ $order->isPaid() ? 'VERIFIED (PAID)' : strtoupper($order->status) }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-slate-500">
                                        <strong class="text-slate-700">{{ $order->participant_name }}</strong> · {{ $order->email }} · WA: {{ $order->parent_whatsapp }}
                                    </div>
                                    <div class="text-xs font-semibold text-slate-600">
                                        Rp{{ number_format($order->final_price, 0, ',', '.') }} · {{ $order->payment_method }} · {{ $order->created_at->format('d M Y, H:i') }}
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if(! $order->isPaid())
                                        <form action="{{ route('admin.siap.orders.verify', $order) }}" method="POST"
                                            onsubmit="return confirm('Verifikasi pembayaran pesanan #{{ $order->id }} ({{ $order->participant_name }}) secara manual? Hasil lengkap / kode redeem akan langsung diaktifkan.');">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                class="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 text-xs font-bold text-white transition hover:bg-emerald-700">
                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>
                                                <span>Verifikasi Pembayaran</span>
                                            </button>
                                        </form>
                                    @endif

                                    @if($order->redeem_code)
                                        <div class="flex items-center gap-2 rounded-xl border border-blue-200 bg-blue-50 px-3 py-1.5">
                                            <span class="font-mono text-xs font-extrabold text-blue-900">{{ $order->redeem_code }}</span>
                                            <span class="badge {{ $order->redeem_status === 'used' ? 'badge-slate' : 'badge-green' }}">
                                                {{ $order->redeem_status === 'used' ? 'USED' : 'UNUSED' }}
                                            </span>
                                        </div>
                                    @endif

                                    @if($order->isBundle() && $order->isPaid())
                                        <button type="button" @click="open = !open"
                                            class="inline-flex min-h-[36px] items-center gap-2 rounded-xl border px-3.5 text-xs font-bold transition {{ $doneCount === 4 ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100' }}">
                                            <span>Fulfillment {{ $doneCount }}/4</span>
                                            <svg class="h-3.5 w-3.5 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="m19 9-7 7-7-7"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            @if($order->isBundle() && $order->isPaid())
                                <form x-show="open" x-cloak action="{{ route('admin.siap.orders.fulfillment', $order) }}" method="POST"
                                      class="mt-4 space-y-3 border-t border-slate-100 pt-4">
                                    @csrf
                                    @method('PATCH')
                                    <div class="text-[10px] font-semibold uppercase tracking-[.15em] text-slate-500">Checklist Fulfillment Manual</div>
                                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                        @foreach([
                                            'merchandise' => 'Sertifikat & Merchandise',
                                            'mentoring' => 'Mentoring 2 Jam',
                                            'career_mapping' => 'Mapping Karier',
                                            'voucher' => 'Voucher Kursus',
                                        ] as $key => $label)
                                            <div>
                                                <label class="label">{{ $label }}</label>
                                                <select name="{{ $key }}" class="input !h-10">
                                                    <option value="pending" @selected(($notes[$key] ?? 'pending') === 'pending')>Pending</option>
                                                    <option value="done" @selected(($notes[$key] ?? '') === 'done')>Selesai</option>
                                                </select>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <input type="text" name="notes" value="{{ $notes['notes'] ?? '' }}" placeholder="Catatan pengiriman / jadwal mentoring / kode voucher..."
                                            class="input !h-10 min-w-[200px] flex-1">
                                        <button type="submit" class="btn-primary !min-h-[40px]">Simpan Checklist</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="card p-10 text-center text-xs text-slate-400">
                            Belum ada transaksi SIAP.
                        </div>
                    @endforelse
                </div>

                {{ $orders->links() }}
            </div>
        </div>

        <!-- ============ TAB: KODE DISKON ============ -->
        <div x-show="activeTab === 'promos'" x-cloak class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
            <div class="card p-5 lg:col-span-4">
                <h2 class="section-title">Tambah Kode Diskon</h2>
                <p class="mb-5 mt-1 text-xs text-slate-500">Berlaku di halaman checkout SIAP.</p>

                <form action="{{ route('admin.siap.promos.store') }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label class="label">Kode Promo</label>
                        <input type="text" name="code" required placeholder="EDUCREATIVEFEST2026"
                            class="input font-mono font-bold uppercase tracking-wider">
                    </div>
                    <div>
                        <label class="label">Nama Promo</label>
                        <input type="text" name="name" required placeholder="Diskon Spesial SIAP" class="input">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label">Tipe</label>
                            <select name="type" class="input">
                                <option value="percentage">Persentase (%)</option>
                                <option value="fixed_amount">Nominal (Rp)</option>
                            </select>
                        </div>
                        <div>
                            <label class="label">Nilai</label>
                            <input type="number" name="value" min="1" required class="input font-bold">
                        </div>
                    </div>
                    <div>
                        <label class="label">Maks. Pemakaian (opsional)</label>
                        <input type="number" name="max_uses" min="1" placeholder="Tanpa batas" class="input">
                    </div>
                    <button type="submit" class="btn-primary w-full justify-center">
                        + Simpan Kode Diskon
                    </button>
                </form>
            </div>

            <div class="card overflow-hidden lg:col-span-8">
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Nama Promo</th>
                                <th>Diskon</th>
                                <th>Terpakai</th>
                                <th>Status</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($promoCodes as $promo)
                                <tr>
                                    <td>
                                        <span class="rounded-lg bg-red-50 px-2.5 py-1 font-mono text-xs font-extrabold text-[var(--brand)]">
                                            {{ $promo->code }}
                                        </span>
                                    </td>
                                    <td class="whitespace-normal font-medium text-[var(--ink)]">{{ $promo->name }}</td>
                                    <td class="font-bold text-[var(--ink)]">{{ $promo->type_label }}</td>
                                    <td class="text-xs font-semibold text-slate-500">
                                        {{ $promo->used_count }}{{ $promo->max_uses ? ' / ' . $promo->max_uses : ' / ∞' }}
                                    </td>
                                    <td>
                                        <span class="badge {{ $promo->is_active ? 'badge-green' : 'badge-slate' }}">
                                            {{ $promo->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                    <td class="text-right">
                                        <div class="inline-flex items-center gap-2">
                                            <form action="{{ route('admin.siap.promos.toggle', $promo) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="btn-secondary !min-h-[32px] !px-3 !text-xs">
                                                    {{ $promo->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                </button>
                                            </form>
                                            <form action="{{ route('admin.siap.promos.destroy', $promo) }}" method="POST" onsubmit="return confirm('Hapus kode promo ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex min-h-[32px] items-center justify-center rounded-xl border border-red-200 bg-red-50 px-3 text-xs font-bold text-red-700 transition hover:bg-red-100">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-10 text-center text-xs text-slate-400">
                                        Belum ada kode diskon.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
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
