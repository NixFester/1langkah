@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', $session->title . ' — SIAP 1LANGKAH')

@section('content')
    <a href="{{ route('siap.partner.sessions') }}" class="mb-4 inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-[var(--brand)]">
        ← Kembali ke Sesi
    </a>

    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">{{ $session->title }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $session->assessment?->title }} • Kode Sesi: <b>{{ $session->session_code }}</b></p>
        </div>
        <span class="badge badge-green">{{ ucfirst($session->status) }}</span>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-slate-100 p-5">
            <h2 class="section-title">Progres Peserta</h2>
        </div>
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Peserta</th>
                        <th>Kode Aktivasi</th>
                        <th>Sumber Akses</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($session->sessionParticipants as $sp)
                        <tr>
                            <td>
                                <b>{{ $sp->participant?->full_name }}</b>
                                <p class="text-[10px] text-slate-400">{{ $sp->participant?->email }}</p>
                            </td>
                            <td><b class="tracking-wider text-[var(--brand)]">{{ $sp->participant?->activation_code }}</b></td>
                            <td><span class="badge badge-slate">{{ $sp->entitlement_source }}</span></td>
                            <td>
                                <span class="badge {{ $sp->status === 'completed' ? 'badge-green' : 'badge-amber' }}">
                                    {{ $sp->status === 'completed' ? 'Selesai' : ($sp->status === 'in_progress' ? 'Diproses' : 'Belum Mulai') }}
                                </span>
                            </td>
                            <td>
                                @if($sp->attempt)
                                    <a href="{{ route('siap.partner.reports.show', $sp->attempt) }}" class="text-xs font-bold text-[var(--brand)] hover:underline">
                                        Lihat Hasil
                                    </a>
                                @else
                                    <form method="POST" action="{{ route('siap.partner.participants.resend', $sp->participant) }}">
                                        @csrf
                                        <button type="submit" class="text-xs font-bold text-slate-600 hover:text-[var(--brand)]">Kirim Ulang Kode</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
