@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Dompet Token & Paket — SIAP 1LANGKAH')

@section('content')
<div x-data="{ showBuyModal: false, qty: {{ $minQuantity }}, unitPrice: {{ $unitPrice }} }">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Dompet Token &amp; Paket</h1>
            <p class="mt-1 text-sm text-slate-500">Kelola saldo token, paket unlimited 1 tahun, dan pantau ledger transaksi permanen.</p>
        </div>
        <button type="button" @click="showBuyModal = true" class="btn-primary">+ Beli Token</button>
    </div>

    <div class="mb-6 grid gap-4 md:grid-cols-4">
        <div class="rounded-2xl bg-[var(--ink)] p-6 text-white md:col-span-2">
            <p class="text-xs text-slate-300">SALDO TERSEDIA</p>
            <p class="mt-2 text-4xl font-bold">
                {{ number_format($wallet?->available_tokens ?? 0, 0, ',', '.') }}
                <span class="text-base font-medium text-slate-300">token</span>
            </p>
            <p class="mt-3 text-xs text-slate-400">
                Estimasi nilai Rp{{ number_format(($wallet?->available_tokens ?? 0) * $unitPrice, 0, ',', '.') }}
            </p>
        </div>
        <div class="card p-5">
            <p class="text-xs text-slate-500">Total Dibeli</p>
            <b class="mt-2 block text-3xl text-[var(--ink)]">{{ number_format($wallet?->lifetime_purchased_tokens ?? 0, 0, ',', '.') }}</b>
            <p class="mt-3 text-[10px] text-slate-400">Sepanjang waktu</p>
        </div>
        <div class="card p-5">
            <p class="text-xs text-slate-500">Total Dikonsumsi</p>
            <b class="mt-2 block text-3xl text-[var(--ink)]">{{ number_format($wallet?->lifetime_consumed_tokens ?? 0, 0, ',', '.') }}</b>
            <p class="mt-3 text-[10px] text-slate-400">Sepanjang waktu</p>
        </div>
    </div>

    {{-- Paket Unlimited 1 Tahun --}}
    <div class="mb-6">
        <h2 class="section-title mb-3">Paket Unlimited 1 Tahun</h2>
        @if($activeSubscription)
            <div class="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <span class="badge badge-green">Paket Aktif</span>
                        <h3 class="mt-2 text-base font-bold text-emerald-950">{{ $activeSubscription['subscription']->package?->name }}</h3>
                        <p class="text-xs text-emerald-800">
                            Cakupan: {{ $activeSubscription['subscription']->scope === 'include_children' ? 'Distributor + Seluruh Teacher Downline' : 'Organisasi Sendiri' }}
                            · Aktif hingga {{ $activeSubscription['subscription']->expires_at->format('d M Y') }}
                        </p>
                    </div>
                </div>
            </div>
        @endif

        <div class="grid gap-4 md:grid-cols-2">
            @foreach($annualPackages as $pkg)
                <div class="card flex flex-col justify-between p-5">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="badge {{ $pkg->scope === 'include_children' ? 'badge-amber' : 'badge-green' }}">
                                {{ $pkg->scope === 'include_children' ? 'Termasuk Downline' : 'Self Only' }}
                            </span>
                            <span class="text-xs font-bold text-slate-400">{{ $pkg->duration_days }} Hari</span>
                        </div>
                        <h3 class="mt-3 text-lg font-bold text-[var(--ink)]">{{ $pkg->name }}</h3>
                        <p class="mt-1 text-xs leading-5 text-slate-500">{{ $pkg->description }}</p>
                    </div>
                    <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                        <b class="text-xl text-[var(--brand)]">Rp{{ number_format($pkg->price_idr, 0, ',', '.') }}</b>
                        <form method="POST" action="{{ route('siap.partner.wallet.buy-package') }}">
                            @csrf
                            <input type="hidden" name="siap_package_id" value="{{ $pkg->id }}">
                            <button type="submit" class="btn-primary">Aktifkan Paket</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card min-w-0 overflow-hidden">
        <div class="p-5">
            <h3 class="text-sm font-bold text-[var(--ink)]">Riwayat Transaksi Token</h3>
            <p class="mt-0.5 text-[11px] text-slate-400">Ledger transaksi bersifat permanen dan tidak dapat diubah mitra.</p>
        </div>
        <div class="overflow-x-auto">
            <table data-mobile-name-col="2">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Tipe</th>
                        <th>Deskripsi</th>
                        <th>Token</th>
                        <th>Saldo Akhir</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $tx)
                        <tr>
                            <td>{{ $tx->created_at?->format('d M Y H:i') }}</td>
                            <td><span class="badge badge-slate">{{ strtoupper($tx->type) }}</span></td>
                            <td>{{ $tx->notes ?: '-' }}</td>
                            <td class="font-bold {{ $tx->amount > 0 ? 'text-emerald-600' : 'text-red-600' }}">
                                {{ $tx->amount > 0 ? '+' . $tx->amount : $tx->amount }}
                            </td>
                            <td><b>{{ number_format($tx->balance_after, 0, ',', '.') }}</b></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-xs text-slate-400">Belum ada riwayat transaksi.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal: Beli Token --}}
    <div x-show="showBuyModal" style="display: none;" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
        <form method="POST" action="{{ route('siap.partner.wallet.buy-tokens') }}" class="card my-6 w-full max-w-lg p-6 shadow-2xl">
            @csrf
            <div class="mb-5 flex items-center justify-between">
                <div>
                    <h2 class="section-title">Pembelian Token</h2>
                    <p class="text-xs text-slate-500">Minimal pembelian {{ $minQuantity }} token (Rp{{ number_format($unitPrice, 0, ',', '.') }}/token).</p>
                </div>
                <button type="button" @click="showBuyModal = false" class="icon-btn">✕</button>
            </div>

            <label class="label">Jumlah Token</label>
            <input type="number" name="token_quantity" min="{{ $minQuantity }}" x-model.number="qty" class="input h-12 text-lg font-bold" required>

            <div class="mt-5 rounded-xl bg-[var(--brand-wash)] p-5">
                <p class="text-[10px] font-bold text-slate-400">TOTAL HARGA</p>
                <b class="mt-1 block text-2xl text-[var(--ink)]"
                   x-text="'Rp' + ((qty || 0) * unitPrice).toLocaleString('id-ID')"></b>
            </div>

            <div class="mt-6 flex justify-end gap-2">
                <button type="button" @click="showBuyModal = false" class="btn-secondary">Batal</button>
                <button type="submit" :disabled="qty < {{ $minQuantity }}" class="btn-primary">Lanjutkan Pembayaran →</button>
            </div>
        </form>
    </div>
</div>
@endsection
