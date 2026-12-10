@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Dashboard Mitra — SIAP 1LANGKAH')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-[11px] text-slate-500">
            <span>{{ $partner->isDistributor() ? 'Dashboard Distributor' : 'Dashboard Mitra / Teacher' }}</span>
        </div>
        <span class="text-[10px] text-slate-400">{{ now()->translatedFormat('l, d F Y') }}</span>
    </div>

    <div class="dashboard-welcome relative mb-6 overflow-hidden rounded-[22px] bg-[var(--dark)] p-6 sm:p-8">
        <div class="relative z-10 max-w-xl">
            <p class="mb-3 flex items-center gap-2 text-[10px] font-semibold uppercase tracking-[.16em] text-slate-400">
                <span class="h-1.5 w-1.5 rounded-full bg-[var(--brand)]"></span>
                Ruang untuk tumbuh, langkah untuk maju
            </p>
            <h1 class="text-[25px] font-extrabold leading-tight tracking-[-.045em] text-white sm:text-[32px]">
                Selamat datang,<br>
                <span class="text-white">{{ $partner->pic_name }}.</span>
            </h1>
            <p class="mt-3 max-w-md text-xs leading-6 text-slate-400">
                {{ $partner->organization_name }} · Setiap asesmen adalah langkah untuk memahami potensi secara terukur.
            </p>
            <div class="mt-5 flex flex-wrap items-center gap-4">
                <a href="{{ route('siap.partner.sessions.create') }}" class="btn-primary">
                    + Buat Asesmen Baru
                </a>
                @if($partner->isDistributor())
                    <a href="{{ route('siap.partner.network') }}" class="flex items-center gap-2 text-[11px] font-semibold text-slate-300 hover:text-white">
                        Kelola Jaringan ({{ $stats['total_teachers'] }} Teacher) →
                    </a>
                @else
                    <a href="{{ route('siap.partner.catalog') }}" class="flex items-center gap-2 text-[11px] font-semibold text-slate-300 hover:text-white">
                        Jelajahi Katalog →
                    </a>
                @endif
            </div>
        </div>
        <div class="welcome-visual absolute right-12 top-1/2 hidden h-48 w-48 -translate-y-1/2 xl:block" aria-hidden="true">
            <div class="welcome-orbit"></div>
            <div class="welcome-orbit inner"></div>
            <div class="absolute inset-10 grid place-items-center rounded-[26px] border border-white/10 bg-white/[.04] backdrop-blur">
                <span class="text-xl font-black text-[var(--brand-light)]">SIAP</span>
            </div>
            <span class="absolute -right-5 top-7 flex items-center gap-2 rounded-full border border-white/10 bg-[#1D1A1B] px-3 py-2 text-[9px] font-semibold text-slate-300">
                {{ $activeSubscription ? 'Paket 1 Tahun Aktif' : 'Terukur & Terpercaya' }}
            </span>
            <span class="absolute -left-8 bottom-5 flex items-center gap-2 rounded-full border border-white/10 bg-[#1D1A1B] px-3 py-2 text-[9px] font-semibold text-slate-300">
                Potensi Tanpa Batas
            </span>
        </div>
    </div>

    @if($activeSubscription)
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 sm:px-6">
            <div>
                <span class="badge badge-green">Paket Unlimited 1 Tahun Aktif</span>
                <p class="mt-1.5 text-sm font-bold text-emerald-950">
                    {{ $activeSubscription['subscription']->package?->name ?? 'Paket Tahunan' }}
                </p>
                <p class="text-xs text-emerald-800">
                    {{ $activeSubscription['source'] === 'parent_subscription' ? 'Diwariskan dari Distributor induk' : 'Langganan aktif organisasi Anda' }}
                    · Berlaku hingga {{ $activeSubscription['subscription']->expires_at->format('d M Y') }} (0 token per asesmen).
                </p>
            </div>
            <a href="{{ route('siap.partner.wallet') }}" class="btn-secondary">Lihat Detail Paket</a>
        </div>
    @endif

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div class="card metric-card min-w-0 p-4 sm:p-5">
            <div class="stat-icon brand"><span class="text-xs font-extrabold">TK</span></div>
            <p class="mt-4 text-xs font-medium text-slate-500">Saldo Token</p>
            <p class="mt-1 text-2xl font-extrabold tracking-[-.05em] text-[var(--ink)] sm:text-[30px]">{{ number_format($wallet?->available_tokens ?? 0, 0, ',', '.') }}</p>
            <p class="mt-3 truncate border-t border-slate-100 pt-3 text-[10px] text-slate-400">
                {{ $activeSubscription ? 'Paket Unlimited aktif' : 'Siap digunakan' }}
            </p>
        </div>

        <div class="card metric-card min-w-0 p-4 sm:p-5">
            <div class="stat-icon navy"><span class="text-xs font-extrabold">PS</span></div>
            <p class="mt-4 text-xs font-medium text-slate-500">Total Peserta</p>
            <p class="mt-1 text-2xl font-extrabold tracking-[-.05em] text-[var(--ink)] sm:text-[30px]">{{ number_format($stats['total_participants'], 0, ',', '.') }}</p>
            <p class="mt-3 truncate border-t border-slate-100 pt-3 text-[10px] text-slate-400">
                {{ $partner->isDistributor() ? 'Termasuk jaringan' : 'Peserta terdaftar' }}
            </p>
        </div>

        <div class="card metric-card min-w-0 p-4 sm:p-5">
            <div class="stat-icon purple"><span class="text-xs font-extrabold">SS</span></div>
            <p class="mt-4 text-xs font-medium text-slate-500">Sesi Aktif</p>
            <p class="mt-1 text-2xl font-extrabold tracking-[-.05em] text-[var(--ink)] sm:text-[30px]">{{ $activeSessionCount }}</p>
            <p class="mt-3 truncate border-t border-slate-100 pt-3 text-[10px] text-slate-400">Sesi berjalan</p>
        </div>

        <div class="card metric-card min-w-0 p-4 sm:p-5">
            <div class="stat-icon blue"><span class="text-xs font-extrabold">OK</span></div>
            <p class="mt-4 text-xs font-medium text-slate-500">Asesmen Selesai</p>
            <p class="mt-1 text-2xl font-extrabold tracking-[-.05em] text-[var(--ink)] sm:text-[30px]">{{ $stats['completed_attempts'] }}</p>
            <p class="mt-3 truncate border-t border-slate-100 pt-3 text-[10px] text-slate-400">Terekam sistem</p>
        </div>

        <div class="card metric-card min-w-0 p-4 sm:p-5">
            <div class="stat-icon amber"><span class="text-xs font-extrabold">LP</span></div>
            <p class="mt-4 text-xs font-medium text-slate-500">Laporan Tersedia</p>
            <p class="mt-1 text-2xl font-extrabold tracking-[-.05em] text-[var(--ink)] sm:text-[30px]">{{ $totalReports }}</p>
            <p class="mt-3 truncate border-t border-slate-100 pt-3 text-[10px] text-slate-400">Siap ditinjau &amp; dibagikan</p>
        </div>
    </div>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <a href="{{ route('siap.partner.sessions.create') }}" class="card quick-action group flex items-center gap-3 p-4 text-left hover:border-[var(--brand-border)]">
            <div class="stat-icon brand">+</div>
            <div>
                <p class="text-xs font-bold group-hover:text-[var(--brand)]">Buat Asesmen</p>
                <p class="hidden text-[11px] text-slate-500 sm:block">Pilih instrumen &amp; peserta</p>
            </div>
        </a>
        <a href="{{ route('siap.partner.participants') }}" class="card quick-action group flex items-center gap-3 p-4 text-left hover:border-[var(--brand-border)]">
            <div class="stat-icon brand">P</div>
            <div>
                <p class="text-xs font-bold group-hover:text-[var(--brand)]">Tambah Peserta</p>
                <p class="hidden text-[11px] text-slate-500 sm:block">Kirim kode aktivasi</p>
            </div>
        </a>
        <a href="{{ $partner->isDistributor() ? route('siap.partner.network') : route('siap.partner.catalog') }}"
           class="card quick-action group flex items-center gap-3 p-4 text-left hover:border-[var(--brand-border)]">
            <div class="stat-icon brand">{{ $partner->isDistributor() ? 'J' : 'K' }}</div>
            <div>
                <p class="text-xs font-bold group-hover:text-[var(--brand)]">{{ $partner->isDistributor() ? 'Jaringan Saya' : 'Katalog Asesmen' }}</p>
                <p class="hidden text-[11px] text-slate-500 sm:block">{{ $partner->isDistributor() ? 'Teacher & transfer token' : 'Pilih instrumen' }}</p>
            </div>
        </a>
        <a href="{{ route('siap.partner.reports') }}" class="card quick-action group flex items-center gap-3 p-4 text-left hover:border-[var(--brand-border)]">
            <div class="stat-icon brand">L</div>
            <div>
                <p class="text-xs font-bold group-hover:text-[var(--brand)]">Lihat Laporan</p>
                <p class="hidden text-[11px] text-slate-500 sm:block">Tinjau hasil asesmen</p>
            </div>
        </a>
    </div>

    <div class="grid gap-6 xl:grid-cols-[1.4fr_1fr]">
        <section class="card min-w-0 overflow-hidden">
            <div class="flex items-center justify-between p-5 pb-2">
                <div>
                    <h3 class="text-sm font-bold text-[var(--ink)]">Aktivitas Asesmen Terbaru</h3>
                    <p class="mt-0.5 text-[11px] text-slate-400">Peserta yang baru ditambahkan atau menyelesaikan tes</p>
                </div>
                <a href="{{ route('siap.partner.sessions') }}" class="text-xs font-semibold text-[var(--brand)]">Lihat semua</a>
            </div>
            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>Peserta</th>
                            <th>Asesmen</th>
                            <th>Sumber Akses</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentSessions as $item)
                            <tr>
                                <td><b>{{ $item->participant?->full_name ?? '-' }}</b></td>
                                <td>{{ $item->session?->assessment?->title ?? '-' }}</td>
                                <td>
                                    <span class="badge badge-slate">
                                        {{ $item->entitlement_source === 'token' ? '1 Token' : 'Paket Unlimited' }}
                                    </span>
                                </td>
                                <td>
                                    <span class="badge {{ $item->status === 'completed' ? 'badge-green' : 'badge-amber' }}">
                                        {{ $item->status === 'completed' ? 'Selesai' : ($item->status === 'in_progress' ? 'Diproses' : 'Belum Mulai') }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-xs text-slate-400">Belum ada aktivitas asesmen.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card p-5">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-[var(--ink)]">Transaksi Token Terakhir</h3>
                    <p class="mt-0.5 text-[11px] text-slate-400">Ledger mutasi saldo terbaru</p>
                </div>
                <a href="{{ route('siap.partner.wallet') }}" class="text-xs font-semibold text-[var(--brand)]">Lihat riwayat</a>
            </div>
            @forelse($recentTransactions as $tx)
                <div class="flex items-center gap-3 border-b border-slate-100 py-3 last:border-0">
                    <div class="grid h-9 w-9 place-items-center rounded-lg {{ $tx->amount > 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-50 text-slate-500' }}">
                        {{ $tx->amount > 0 ? '+' : '−' }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-semibold">{{ $tx->notes ?: $tx->type }}</p>
                        <p class="text-[10px] text-slate-400">{{ $tx->created_at?->format('d M Y H:i') }}</p>
                    </div>
                    <b class="text-xs {{ $tx->amount > 0 ? 'text-emerald-600' : 'text-slate-700' }}">
                        {{ $tx->amount > 0 ? '+' . $tx->amount : $tx->amount }}
                    </b>
                </div>
            @empty
                <p class="py-6 text-center text-xs text-slate-400">Belum ada mutasi token.</p>
            @endforelse
        </section>
    </div>
@endsection
