@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'B2C & Super Finger — Admin SIAP')

@php
    $resolvedTab = request('tab', (
        request()->anyFilled(['search', 'assessment_filter', 'payment_status']) ? 'results'
        : (request()->filled('order_search') || request()->filled('orders_page') ? 'orders' : 'config')
    ));
    $activeTab = in_array($resolvedTab, ['config', 'results', 'orders', 'promos'], true) ? $resolvedTab : 'config';
    $openRedeemOnLoad = $errors->has('redeem_code');
    $openPromoOnLoad = $activeTab === 'promos' && $errors->any();
@endphp

@section('content')
    <div x-data="siapAdminDashboard({{ (int) ($pricing['super_finger_normal'] ?? 350000) }}, {{ (int) ($pricing['super_finger_promo'] ?? 99000) }}, {{ $openRedeemOnLoad ? 'true' : 'false' }}, {{ $openPromoOnLoad ? 'true' : 'false' }})">

        <!-- Header -->
        <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="text-xs font-semibold text-[var(--brand)]">B2C &amp; Super Finger</p>
                <h1 class="mt-0.5 text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Manage SIAP</h1>
                <p class="mt-1 max-w-2xl text-sm text-slate-500">
                    Pusat kendali asesmen Psycho Geometric, Multiple Intelligence, Super Finger, Paket Lengkap SIAP,
                    validasi kode redeem, dan fulfillment.
                </p>
            </div>

            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <!-- Dropdown Aksi & Pintasan -->
                <div class="relative" @keydown.escape.window="actionsOpen = false">
                    <button type="button"
                            @click="actionsOpen = !actionsOpen"
                            :aria-expanded="actionsOpen.toString()"
                            aria-haspopup="menu"
                            class="btn-secondary">
                        <span>Aksi &amp; Pintasan</span>
                        <svg class="h-3.5 w-3.5 text-slate-500 transition-transform duration-150" :class="actionsOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path d="m6 9 6 6 6-6"/>
                        </svg>
                    </button>

                    <div x-show="actionsOpen"
                         x-cloak
                         x-transition
                         @click.outside="actionsOpen = false"
                         role="menu"
                         class="absolute right-0 top-12 z-40 w-60 rounded-xl border border-slate-200 bg-white p-2 shadow-xl">
                        <p class="px-3 py-1.5 text-[10px] font-semibold uppercase tracking-[.15em] text-slate-400">Export Data</p>
                        <a href="{{ route('admin.siap.results.export-csv') }}" role="menuitem" class="flex items-center justify-between rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-[var(--ink)]">
                            <span>Export Hasil (CSV)</span>
                            <span class="text-[10px] text-slate-400">CSV</span>
                        </a>
                        <a href="{{ route('admin.siap.results.export-pdf') }}" target="_blank" role="menuitem" class="flex items-center justify-between rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-[var(--ink)]">
                            <span>Export Hasil (PDF)</span>
                            <span class="text-[10px] text-slate-400">&nearr;</span>
                        </a>

                        <div class="my-1.5 border-t border-slate-100"></div>

                        <p class="px-3 py-1.5 text-[10px] font-semibold uppercase tracking-[.15em] text-slate-400">Halaman Siswa (Preview)</p>
                        <a href="{{ route('siap.index') }}" target="_blank" role="menuitem" class="flex items-center justify-between rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-[var(--ink)]">
                            <span>Hub Asesmen SIAP</span>
                            <span class="text-[10px] text-slate-400">&nearr;</span>
                        </a>
                        <a href="{{ route('siap.super-finger') }}" target="_blank" role="menuitem" class="flex items-center justify-between rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-[var(--ink)]">
                            <span>Halaman Super Finger</span>
                            <span class="text-[10px] text-slate-400">&nearr;</span>
                        </a>
                        <a href="{{ route('siap.checkout', 'bundle_siap') }}" target="_blank" role="menuitem" class="flex items-center justify-between rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-[var(--ink)]">
                            <span>Checkout Paket Lengkap</span>
                            <span class="text-[10px] text-slate-400">&nearr;</span>
                        </a>

                        <div class="my-1.5 border-t border-slate-100"></div>

                        <p class="px-3 py-1.5 text-[10px] font-semibold uppercase tracking-[.15em] text-slate-400">Simulasi &amp; QA</p>
                        <a href="{{ route('admin.siap.simulate') }}" role="menuitem" class="block rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-[var(--ink)]">
                            {{ __('app.siap_simulate_menu') }}
                        </a>
                        <a href="{{ route('admin.siap.simulate-super-finger') }}" role="menuitem" class="block rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-[var(--ink)]">
                            Simulasi Super Finger
                        </a>
                        <a href="{{ route('admin.siap.simulation-accounts.index') }}" role="menuitem" class="block rounded-lg px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-[var(--ink)]">
                            {{ __('app.siap_sim_accounts_menu') }}
                        </a>
                    </div>
                </div>

                <!-- Contextual Primary CTA -->
                @if($activeTab === 'orders')
                    <button type="button" @click="showRedeemModal = true" class="btn-primary">Validasi Kode SF</button>
                @elseif($activeTab === 'promos')
                    <button type="button" @click="showPromoModal = true" class="btn-primary">+ Tambah Kode Diskon</button>
                @elseif($activeTab === 'results')
                    <a href="{{ route('admin.siap.results.export-csv') }}" class="btn-primary">Export CSV</a>
                @else
                    <a href="{{ route('siap.index') }}" target="_blank" class="btn-primary">Preview Portal B2C &nearr;</a>
                @endif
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

        <!-- Subtle Underline Section Nav -->
        <nav aria-label="Bagian B2C & Super Finger" class="mb-6 flex items-center gap-1 overflow-x-auto border-b border-slate-200">
            @foreach([
                ['tab' => 'config', 'label' => 'Konfigurasi & Harga', 'count' => null],
                ['tab' => 'results', 'label' => 'Hasil Peserta', 'count' => $attempts->total()],
                ['tab' => 'orders', 'label' => 'Redeem & Pesanan', 'count' => $orders->total()],
                ['tab' => 'promos', 'label' => 'Kode Diskon', 'count' => $promoCodes->count()],
            ] as $nav)
                @php $isCurrent = $activeTab === $nav['tab']; @endphp
                <a href="{{ route('admin.siap.index', ['tab' => $nav['tab']]) }}"
                   @if($isCurrent) aria-current="page" @endif
                   class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-2.5 text-xs transition {{ $isCurrent ? 'border-[var(--brand)] font-bold text-[var(--ink)]' : 'border-transparent font-semibold text-slate-500 hover:border-slate-300 hover:text-[var(--ink)]' }}">
                    <span>{{ $nav['label'] }}</span>
                    @if($nav['count'] !== null)
                        <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ $isCurrent ? 'bg-[var(--brand-soft)] text-[var(--brand)]' : 'bg-slate-100 text-slate-500' }}">
                            {{ $nav['count'] }}
                        </span>
                    @endif
                </a>
            @endforeach
        </nav>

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
        @if($activeTab === 'config')
            <div class="space-y-6">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    @foreach($assessments as $item)
                        @php $isSelected = $currentAssessment?->id === $item->id; @endphp
                        <div class="card flex flex-col justify-between gap-4 p-5 {{ $isSelected ? '!border-[var(--brand)] bg-[var(--brand-wash)]' : '' }}">
                            <div class="flex items-start justify-between gap-3">
                                <a href="{{ route('admin.siap.index', ['tab' => 'config', 'assessment_id' => $item->id]) }}" class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="truncate text-base font-bold text-[var(--ink)]">{{ $item->title }}</h3>
                                        @if($isSelected)
                                            <span class="rounded-full bg-[var(--brand-soft)] px-2 py-0.5 text-[10px] font-bold uppercase text-[var(--brand)]">Sedang Diedit</span>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ $item->questions_count }} soal · Normal Rp{{ number_format($item->normal_price, 0, ',', '.') }}
                                    </p>
                                </a>
                                <span class="badge {{ $item->is_active ? 'badge-green' : 'badge-slate' }}">
                                    {{ $item->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('admin.siap.questions', $item) }}" class="btn-secondary !min-h-[36px] !px-3.5 !text-xs">
                                        Kelola {{ $item->questions_count }} Soal
                                    </a>
                                    <a href="{{ route('siap.intro', $item) }}" target="_blank" class="btn-secondary !min-h-[36px] !px-3.5 !text-xs">
                                        Preview &nearr;
                                    </a>
                                </div>
                                @if(!$isSelected)
                                    <a href="{{ route('admin.siap.index', ['tab' => 'config', 'assessment_id' => $item->id]) }}"
                                       class="text-xs font-bold text-[var(--brand)] hover:underline">
                                        Pilih untuk Edit
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                    <!-- Form konfigurasi asesmen -->
                    <div class="card p-5 sm:p-6 lg:col-span-7">
                        <div class="mb-5 flex items-center justify-between gap-3 border-b border-slate-100 pb-4">
                            <div>
                                <p class="text-[10px] font-semibold uppercase tracking-[.15em] text-slate-400">Pengaturan Asesmen Terpilih</p>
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

                                <label class="block">
                                    <span class="label">Judul Asesmen</span>
                                    <input type="text" name="title" value="{{ old('title', $currentAssessment->title) }}" required class="input font-semibold">
                                </label>

                                <label class="block">
                                    <span class="label">Subjudul Singkat</span>
                                    <input type="text" name="subtitle" value="{{ old('subtitle', $currentAssessment->subtitle) }}" class="input">
                                </label>

                                <label class="block">
                                    <span class="label">Deskripsi Lengkap</span>
                                    <textarea name="description" rows="3"
                                        class="w-full rounded-[11px] border border-[#e4e4e7] bg-white px-3 py-2.5 text-xs text-[#3f3f46] outline-none transition focus:border-[var(--brand)] focus:shadow-[0_0_0_3px_rgb(209_0_0_/_0.07)]">{{ old('description', $currentAssessment->description) }}</textarea>
                                </label>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <label class="block">
                                        <span class="label">Harga Normal (Rp)</span>
                                        <input type="number" name="normal_price" min="0" value="{{ old('normal_price', $currentAssessment->normal_price) }}" required class="input font-bold">
                                    </label>
                                    <label class="block">
                                        <span class="label">Harga Unlock (Rp)</span>
                                        <input type="number" name="unlock_price" min="0" value="{{ old('unlock_price', $currentAssessment->unlock_price) }}" required class="input font-bold text-[var(--brand)]">
                                    </label>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-4">
                                    <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-600 select-none">
                                        <input type="checkbox" name="is_active" value="1" @checked($currentAssessment->is_active) class="accent-[var(--brand)]">
                                        <span>Tampilkan &amp; aktifkan untuk siswa</span>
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

                    <!-- Harga Super Finger & Paket Lengkap -->
                    <div class="card p-5 sm:p-6 lg:col-span-5">
                        <div class="mb-5 flex items-start justify-between gap-3 border-b border-slate-100 pb-4">
                            <div>
                                <h2 class="section-title">Harga Super Finger &amp; Paket Lengkap</h2>
                                <p class="mt-1 text-xs text-slate-500">Mengatur harga yang tampil di Hub &amp; Checkout SIAP.</p>
                            </div>
                            <span x-show="sfDiscountPct > 0" x-cloak class="badge badge-amber" x-text="`Hemat ${sfDiscountPct}%`"></span>
                        </div>

                        <form action="{{ route('admin.siap.pricing.update') }}" method="POST" class="space-y-4">
                            @csrf
                            <label class="block">
                                <span class="label">Super Finger — Harga Normal (Rp)</span>
                                <input type="number" name="siap_super_finger_normal_price" x-model.number="sfNormal" min="0" required class="input font-bold">
                            </label>

                            <label class="block">
                                <span class="label">Super Finger — Harga Promo (Rp)</span>
                                <input type="number" name="siap_super_finger_price" x-model.number="sfPromo" min="0" required class="input font-bold text-[var(--brand)]">
                            </label>

                            <label class="block">
                                <span class="label">Paket Lengkap SIAP / Bundle (Rp)</span>
                                <input type="number" name="siap_bundle_price" value="{{ $pricing['bundle_price'] }}" min="0" required class="input font-bold text-[var(--brand)]">
                            </label>

                            <div class="pt-1">
                                <button type="submit" class="btn-primary w-full justify-center">Simpan Harga Produk</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        <!-- ============ TAB: HASIL PESERTA ============ -->
        @if($activeTab === 'results')
            <div class="space-y-4">
                <form method="GET" action="{{ route('admin.siap.index') }}" class="card flex flex-col items-stretch gap-3 p-4 md:flex-row md:items-center">
                    <input type="hidden" name="tab" value="results">
                    <div class="relative flex-1">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama peserta, email Google, nomor WA, atau ID..." class="input !pl-10">
                    </div>
                    <select name="assessment_filter" class="input md:w-56">
                        <option value="">Semua Asesmen</option>
                        @foreach($assessments as $item)
                            <option value="{{ $item->id }}" @selected(request('assessment_filter') == $item->id)>{{ $item->title }}</option>
                        @endforeach
                    </select>
                    <select name="payment_status" class="input md:w-48">
                        <option value="">Semua Status</option>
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

                <div class="card min-w-0 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-[920px]" data-mobile-name-col="1">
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
                                    @endphp
                                    <tr>
                                        <td class="font-mono text-[11px] font-bold text-slate-500">SIAP-{{ $attempt->id }}</td>
                                        <td class="whitespace-normal">
                                            <b class="block text-[var(--ink)]">{{ $attempt->display_participant_name }}</b>
                                            <span class="text-[11px] text-slate-400">{{ $attempt->display_email }} · {{ $attempt->display_phone }}</span>
                                        </td>
                                        <td>
                                            <span class="badge badge-slate">{{ $attempt->assessment?->title }}</span>
                                        </td>
                                        <td>
                                            <b class="block text-[var(--ink)]">{{ $attempt->dominant_label }}</b>
                                            <div class="mt-1 flex items-center gap-2">
                                                <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100">
                                                    <div class="h-full rounded-full bg-[var(--brand)]" style="width: {{ min(100, $topPct) }}%"></div>
                                                </div>
                                                <span class="text-[11px] font-semibold text-slate-500">{{ $topPct }}%</span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge {{ $attempt->is_full_unlocked ? 'badge-green' : 'badge-amber' }}">
                                                {{ $attempt->is_full_unlocked ? 'FULL AKSES' : 'PREVIEW' }}
                                            </span>
                                        </td>
                                        <td class="text-xs text-slate-500">{{ $attempt->completed_at?->format('d M Y, H:i') }}</td>
                                        <td class="text-right">
                                            <div class="inline-flex items-center gap-3">
                                                <a href="{{ route('admin.siap.respondents.show', $attempt) }}" class="text-xs font-bold text-[var(--ink)] hover:text-[var(--brand)] hover:underline">
                                                    Detail
                                                </a>
                                                <a href="{{ route('siap.results', $attempt) }}" target="_blank" class="text-xs font-bold text-[var(--brand)] hover:underline">
                                                    Buka Laporan &nearr;
                                                </a>
                                            </div>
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

                    @if($attempts->hasPages())
                        <div class="border-t border-slate-100 px-5 py-3">
                            {{ $attempts->links() }}
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <!-- ============ TAB: REDEEM & PESANAN ============ -->
        @if($activeTab === 'orders')
            <div class="space-y-4">
                <div class="card flex flex-col justify-between gap-3 p-4 lg:flex-row lg:items-center">
                    <form method="GET" action="{{ route('admin.siap.index') }}" class="flex flex-1 flex-wrap items-center gap-2">
                        <input type="hidden" name="tab" value="orders">
                        <div class="relative min-w-[220px] flex-1">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                            <input type="text" name="order_search" value="{{ request('order_search') }}" placeholder="Cari kode redeem SF-..., nama peserta, atau email..." class="input !pl-10">
                        </div>
                        <button type="submit" class="btn-primary">Cari</button>
                        @if(request()->filled('order_search'))
                            <a href="{{ route('admin.siap.index', ['tab' => 'orders']) }}" class="btn-secondary">Reset</a>
                        @endif
                    </form>

                    <div class="flex shrink-0 flex-wrap items-center gap-2 border-t border-slate-100 pt-3 lg:border-t-0 lg:pt-0">
                        <span class="badge badge-green">{{ $stats['unused_redeems'] }} Belum Dipakai</span>
                        <span class="badge badge-slate">{{ $stats['used_redeems'] }} Sudah Dipakai</span>
                    </div>
                </div>

                <div class="card min-w-0 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-[960px]" data-mobile-name-col="1">
                            <thead>
                                <tr>
                                    <th>Pesanan</th>
                                    <th>Peserta</th>
                                    <th>Nominal</th>
                                    <th>Kode Redeem</th>
                                    <th>Status</th>
                                    <th class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($orders as $order)
                                    @php
                                        $notes = $order->fulfillment_notes ?? [];
                                        $doneCount = collect(['merchandise', 'mentoring', 'career_mapping', 'voucher'])
                                            ->filter(fn ($k) => ($notes[$k] ?? 'pending') === 'done')
                                            ->count();
                                    @endphp
                                    <tr>
                                        <td class="whitespace-normal">
                                            <b class="block text-[var(--ink)]">{{ $order->product_name }}</b>
                                            <span class="text-[11px] text-slate-400">
                                                <span class="font-mono font-semibold">#{{ $order->id }}</span> · {{ $order->created_at->format('d M Y, H:i') }}
                                            </span>
                                        </td>
                                        <td class="whitespace-normal">
                                            <b class="block text-[var(--ink)]">{{ $order->participant_name }}</b>
                                            <span class="text-[11px] text-slate-400">{{ $order->email }} · {{ $order->parent_whatsapp }}</span>
                                        </td>
                                        <td>
                                            <b class="block text-[var(--ink)]">Rp{{ number_format($order->final_price, 0, ',', '.') }}</b>
                                            <span class="text-[10px] text-slate-400">{{ $order->payment_method }}</span>
                                        </td>
                                        <td>
                                            @if($order->redeem_code)
                                                <div class="flex items-center gap-1.5">
                                                    <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-bold text-[var(--ink)]">{{ $order->redeem_code }}</span>
                                                    <span class="badge {{ $order->redeem_status === 'used' ? 'badge-slate' : 'badge-green' }}">
                                                        {{ $order->redeem_status === 'used' ? 'USED' : 'UNUSED' }}
                                                    </span>
                                                </div>
                                            @else
                                                <span class="text-xs text-slate-400">-</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $order->isPaid() ? 'badge-green' : 'badge-amber' }}">
                                                {{ $order->isPaid() ? 'VERIFIED (PAID)' : strtoupper($order->status) }}
                                            </span>
                                        </td>
                                        <td class="text-right">
                                            <div class="inline-flex items-center gap-2">
                                                @if(! $order->isPaid())
                                                    <form action="{{ route('admin.siap.orders.verify', $order) }}" method="POST"
                                                        onsubmit="return confirm('Verifikasi pembayaran pesanan #{{ $order->id }} ({{ $order->participant_name }}) secara manual? Hasil lengkap / kode redeem akan langsung diaktifkan.');">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="text-xs font-bold text-emerald-700 hover:underline">
                                                            Verifikasi Pembayaran
                                                        </button>
                                                    </form>
                                                @endif

                                                @if($order->isBundle() && $order->isPaid())
                                                    <button type="button"
                                                            @click="openFulfillmentId = (openFulfillmentId === {{ $order->id }} ? null : {{ $order->id }})"
                                                            class="btn-secondary !min-h-[32px] !px-3 !text-xs">
                                                        <span>Fulfillment {{ $doneCount }}/4</span>
                                                        <svg class="h-3.5 w-3.5 transition-transform" :class="openFulfillmentId === {{ $order->id }} ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>
                                                    </button>
                                                @endif

                                                @if($order->isPaid() && ! $order->isBundle())
                                                    <span class="text-xs text-slate-400">-</span>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>

                                    @if($order->isBundle() && $order->isPaid())
                                        <tr x-show="openFulfillmentId === {{ $order->id }}" x-cloak class="bg-slate-50/70">
                                            <td colspan="6" class="whitespace-normal !p-5">
                                                <form action="{{ route('admin.siap.orders.fulfillment', $order) }}" method="POST" class="space-y-4">
                                                    @csrf
                                                    @method('PATCH')
                                                    <div class="flex items-center justify-between gap-2">
                                                        <p class="text-[10px] font-semibold uppercase tracking-[.15em] text-slate-500">
                                                            Checklist Fulfillment Manual — #{{ $order->id }} {{ $order->participant_name }}
                                                        </p>
                                                        <button type="button" @click="openFulfillmentId = null" class="text-xs text-slate-400 hover:text-[var(--ink)]">Tutup</button>
                                                    </div>
                                                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                                        @foreach([
                                                            'merchandise' => 'Sertifikat & Merchandise',
                                                            'mentoring' => 'Mentoring 2 Jam',
                                                            'career_mapping' => 'Mapping Karier',
                                                            'voucher' => 'Voucher Kursus',
                                                        ] as $key => $label)
                                                            <label class="block">
                                                                <span class="label">{{ $label }}</span>
                                                                <select name="{{ $key }}" class="input !h-10">
                                                                    <option value="pending" @selected(($notes[$key] ?? 'pending') === 'pending')>Pending</option>
                                                                    <option value="done" @selected(($notes[$key] ?? '') === 'done')>Selesai</option>
                                                                </select>
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <input type="text" name="notes" value="{{ $notes['notes'] ?? '' }}" placeholder="Catatan pengiriman / jadwal mentoring / kode voucher..." class="input !h-10 min-w-[220px] flex-1">
                                                        <button type="submit" class="btn-primary !min-h-[40px]">Simpan Checklist</button>
                                                    </div>
                                                </form>
                                            </td>
                                        </tr>
                                    @endif
                                @empty
                                    <tr>
                                        <td colspan="6" class="py-10 text-center text-xs text-slate-400">
                                            Belum ada transaksi SIAP.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if($orders->hasPages())
                        <div class="border-t border-slate-100 px-5 py-3">
                            {{ $orders->links() }}
                        </div>
                    @endif
                </div>
            </div>

            <!-- Modal: Validasi Kode Super Finger -->
            <div x-show="showRedeemModal" x-cloak @keydown.escape.window="showRedeemModal = false" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
                <form action="{{ route('admin.siap.redeem') }}" method="POST" @click.outside="showRedeemModal = false" class="my-6 w-full max-w-md rounded-2xl bg-white shadow-2xl">
                    @csrf
                    <div class="flex items-start justify-between border-b border-slate-100 p-5">
                        <div>
                            <h2 class="text-lg font-bold text-[var(--ink)]">Validasi Kode Super Finger</h2>
                            <p class="mt-1 text-xs text-slate-500">1 kode hanya berlaku 1 kali pemakaian.</p>
                        </div>
                        <button type="button" @click="showRedeemModal = false" class="icon-btn" aria-label="Tutup">✕</button>
                    </div>
                    <div class="space-y-4 p-5">
                        <label class="block">
                            <span class="label">Kode Redeem</span>
                            <input type="text" name="redeem_code" required placeholder="SF-XXXX-XXXX"
                                class="input !h-12 text-center font-mono text-base font-extrabold uppercase tracking-widest">
                        </label>
                        <div class="grid grid-cols-2 gap-3 text-center">
                            <div class="rounded-xl bg-emerald-50 p-3">
                                <b class="block text-lg text-emerald-700">{{ $stats['unused_redeems'] }}</b>
                                <span class="text-[11px] font-semibold text-emerald-800">Belum Dipakai</span>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-3">
                                <b class="block text-lg text-slate-700">{{ $stats['used_redeems'] }}</b>
                                <span class="text-[11px] font-semibold text-slate-500">Sudah Dipakai</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 border-t border-slate-100 p-5">
                        <button type="button" @click="showRedeemModal = false" class="btn-secondary">Batal</button>
                        <button type="submit" class="btn-primary">Validasi &amp; Gunakan Kode</button>
                    </div>
                </form>
            </div>
        @endif

        <!-- ============ TAB: KODE DISKON ============ -->
        @if($activeTab === 'promos')
            <div class="card min-w-0 overflow-hidden">
                <div class="overflow-x-auto">
                    <table data-mobile-name-col="1">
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
                                        <span class="rounded-lg bg-[var(--brand-soft)] px-2.5 py-1 font-mono text-xs font-bold text-[var(--brand)]">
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
                                        <div class="inline-flex items-center gap-3">
                                            <form action="{{ route('admin.siap.promos.toggle', $promo) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="text-xs font-bold text-[var(--brand)] hover:underline">
                                                    {{ $promo->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                </button>
                                            </form>
                                            <form action="{{ route('admin.siap.promos.destroy', $promo) }}" method="POST" onsubmit="return confirm('Hapus kode promo ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-xs font-semibold text-slate-400 hover:text-red-600">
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

            <!-- Modal: Tambah Kode Diskon -->
            <div x-show="showPromoModal" x-cloak @keydown.escape.window="showPromoModal = false" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
                <form action="{{ route('admin.siap.promos.store') }}" method="POST" @click.outside="showPromoModal = false" class="my-6 w-full max-w-lg rounded-2xl bg-white shadow-2xl">
                    @csrf
                    <div class="flex items-start justify-between border-b border-slate-100 p-5">
                        <div>
                            <h2 class="text-lg font-bold text-[var(--ink)]">Tambah Kode Diskon</h2>
                            <p class="mt-1 text-xs text-slate-500">Berlaku di halaman checkout SIAP.</p>
                        </div>
                        <button type="button" @click="showPromoModal = false" class="icon-btn" aria-label="Tutup">✕</button>
                    </div>
                    <div class="grid gap-4 p-5 sm:grid-cols-2">
                        <label class="sm:col-span-2">
                            <span class="label">Kode Promo</span>
                            <input type="text" name="code" required placeholder="EDUCREATIVEFEST2026" class="input font-mono font-bold uppercase tracking-wider">
                        </label>
                        <label class="sm:col-span-2">
                            <span class="label">Nama Promo</span>
                            <input type="text" name="name" required placeholder="Diskon Spesial SIAP" class="input">
                        </label>
                        <label>
                            <span class="label">Tipe</span>
                            <select name="type" class="input">
                                <option value="percentage">Persentase (%)</option>
                                <option value="fixed_amount">Nominal (Rp)</option>
                            </select>
                        </label>
                        <label>
                            <span class="label">Nilai</span>
                            <input type="number" name="value" min="1" required class="input font-bold">
                        </label>
                        <label class="sm:col-span-2">
                            <span class="label">Maks. Pemakaian (opsional)</span>
                            <input type="number" name="max_uses" min="1" placeholder="Tanpa batas" class="input">
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 border-t border-slate-100 p-5">
                        <button type="button" @click="showPromoModal = false" class="btn-secondary">Batal</button>
                        <button type="submit" class="btn-primary">+ Simpan Kode Diskon</button>
                    </div>
                </form>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
function siapAdminDashboard(sfNormal, sfPromo, openRedeem, openPromo) {
    return {
        actionsOpen: false,
        showRedeemModal: Boolean(openRedeem),
        showPromoModal: Boolean(openPromo),
        openFulfillmentId: null,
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
