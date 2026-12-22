@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Pusat Administrator — SIAP 1LANGKAH')

@section('content')
    <div class="mb-7 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-medium text-[var(--brand)]">Panel Pusat (Super Admin 1Langkah)</p>
            <h1 class="text-[28px] font-bold text-[var(--ink)]">Ringkasan Platform</h1>
            <p class="text-sm text-slate-500">Pantau keseluruhan ekosistem Distributor, Teacher, Peserta, dan transaksi SIAP.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.siap.respondents.index') }}" class="btn-secondary">Daftar Peserta Asesmen</a>
            <a href="{{ route('admin.siap.simulation-accounts.index') }}" class="btn-secondary">{{ __('app.siap_sim_accounts_menu') }}</a>
            <a href="{{ route('admin.siap.pusat.network') }}" class="btn-primary">Buka Pohon Jaringan →</a>
        </div>
    </div>

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card min-w-0 p-4 sm:p-5">
            <p class="text-xs text-slate-500">Total Distributor</p>
            <b class="mt-1 block text-2xl text-[var(--ink)]">{{ $stats['total_distributors'] }}</b>
            <p class="mt-2 text-[10px] text-slate-400">Aktif dalam jaringan</p>
        </div>
        <div class="card min-w-0 p-4 sm:p-5">
            <p class="text-xs text-slate-500">Total Teacher / Mitra</p>
            <b class="mt-1 block text-2xl text-[var(--brand)]">{{ $stats['total_teachers'] }}</b>
            <p class="mt-2 text-[10px] text-slate-400">Sekolah &amp; praktisi</p>
        </div>
        <div class="card min-w-0 p-4 sm:p-5">
            <p class="text-xs text-slate-500">Total Customer / Peserta</p>
            <b class="mt-1 block text-2xl text-[var(--ink)]">{{ number_format($stats['total_participants'], 0, ',', '.') }}</b>
            <p class="mt-2 text-[10px] text-emerald-600">{{ $stats['completed_attempts'] }} asesmen selesai</p>
        </div>
        <div class="card min-w-0 p-4 sm:p-5">
            <p class="text-xs text-slate-500">Pendapatan Token (Tercatat)</p>
            <b class="mt-1 block break-words text-lg text-[var(--ink)] sm:text-2xl">Rp{{ number_format($revenueIdr, 0, ',', '.') }}</b>
            <p class="mt-2 text-[10px] text-slate-400">{{ number_format($stats['total_available_tokens'], 0, ',', '.') }} token beredar</p>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-[1.5fr_1fr]">
        <section class="card min-w-0 overflow-hidden">
            <div class="flex items-center justify-between p-5">
                <h3 class="text-sm font-bold text-[var(--ink)]">Overview Jaringan &amp; Mitra</h3>
                <a href="{{ route('admin.siap.pusat.network') }}" class="text-xs font-semibold text-[var(--brand)]">Lihat semua</a>
            </div>
            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>Organisasi</th>
                            <th>Tipe</th>
                            <th>Induk</th>
                            <th>Saldo Token</th>
                            <th>Customer</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($topPartners as $p)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.siap.pusat.network', ['partner' => $p->id]) }}">
                                        <b class="text-[var(--ink)]">{{ $p->organization_name }}</b>
                                        <p class="text-[10px] text-slate-400">{{ $p->code }}</p>
                                    </a>
                                </td>
                                <td>
                                    <span class="badge {{ $p->isDistributor() ? 'badge-amber' : 'badge-green' }}">
                                        {{ $p->isDistributor() ? 'Distributor' : 'Teacher' }}
                                    </span>
                                </td>
                                <td class="text-xs">{{ $p->parent?->organization_name ?? 'Pusat (Langsung)' }}</td>
                                <td><b>{{ number_format($p->wallet?->available_tokens ?? 0, 0, ',', '.') }}</b></td>
                                <td>{{ $p->participants_count }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-xs text-slate-400">Belum ada mitra terdaftar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card p-5">
            <h3 class="text-sm font-bold text-[var(--ink)]">Status Operasional</h3>
            <div class="mt-3 divide-y divide-slate-100 text-xs">
                <div class="flex justify-between py-3"><span class="text-slate-500">Total Mitra</span><b>{{ $stats['total_partners'] }}</b></div>
                <div class="flex justify-between py-3"><span class="text-slate-500">Sesi Aktif</span><b>{{ $stats['active_sessions'] }}</b></div>
                <div class="flex justify-between py-3"><span class="text-slate-500">Token Beredar</span><b>{{ number_format($stats['total_available_tokens'], 0, ',', '.') }}</b></div>
                <div class="flex justify-between py-3"><span class="text-slate-500">Token Dikonsumsi</span><b>{{ number_format($stats['total_consumed_tokens'], 0, ',', '.') }}</b></div>
            </div>
            <a href="{{ route('admin.siap.pusat.transactions') }}" class="btn-secondary mt-4 w-full justify-center">
                Buka Pusat Transaksi
            </a>
        </section>
    </div>
@endsection
