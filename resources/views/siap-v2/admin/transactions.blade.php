@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Transaksi & Hasil Global — Pusat SIAP')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Transaksi Token &amp; Hasil Global</h1>
        <p class="mt-1 text-sm text-slate-500">Audit seluruh mutasi token dan pengerjaan asesmen dari semua mitra.</p>
    </div>

    <div class="mb-6 card overflow-hidden">
        <div class="border-b border-slate-100 p-5">
            <h2 class="section-title">Ledger Token Global</h2>
        </div>
        <div class="overflow-x-auto">
            <table data-mobile-name-col="1">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Mitra / Distributor</th>
                        <th>Tipe</th>
                        <th>Jumlah</th>
                        <th>Saldo Akhir</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $tx)
                        <tr>
                            <td>{{ $tx->created_at?->format('d M Y H:i') }}</td>
                            <td><b>{{ $tx->partner?->organization_name }}</b></td>
                            <td><span class="badge badge-slate">{{ strtoupper($tx->type) }}</span></td>
                            <td class="font-bold {{ $tx->amount > 0 ? 'text-emerald-600' : 'text-red-600' }}">{{ $tx->amount > 0 ? '+' . $tx->amount : $tx->amount }}</td>
                            <td>{{ $tx->balance_after }}</td>
                            <td>{{ $tx->notes ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-xs text-slate-400">Belum ada transaksi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5">
            <h2 class="section-title">Hasil Asesmen B2B2C Terbaru</h2>
            <a href="{{ route('admin.siap.respondents.index') }}" class="text-xs font-bold text-[var(--brand)] hover:underline">
                Lihat Semua Peserta &rarr;
            </a>
        </div>
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Peserta</th>
                        <th>Mitra Penyelenggara</th>
                        <th>Instrumen</th>
                        <th>Profil Dominan</th>
                        <th>Waktu Selesai</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($attempts as $attempt)
                        <tr>
                            <td><b>{{ $attempt->display_participant_name }}</b></td>
                            <td>{{ $attempt->partner?->organization_name ?? '-' }}</td>
                            <td>{{ $attempt->assessment?->title ?? '-' }}</td>
                            <td><b>{{ $attempt->dominant_label }}</b></td>
                            <td>{{ $attempt->completed_at?->format('d M Y H:i') }}</td>
                            <td class="text-right">
                                <a href="{{ route('admin.siap.respondents.show', $attempt) }}" class="text-xs font-bold text-[var(--brand)] hover:underline">
                                    Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-xs text-slate-400">Belum ada hasil asesmen B2B2C.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
