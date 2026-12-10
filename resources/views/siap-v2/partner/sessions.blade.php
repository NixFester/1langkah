@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Sesi Asesmen — SIAP 1LANGKAH')

@section('content')
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Sesi Asesmen</h1>
            <p class="mt-1 text-sm text-slate-500">Kelola seluruh sesi dan pantau progres peserta secara langsung.</p>
        </div>
        <a href="{{ route('siap.partner.sessions.create') }}" class="btn-primary">+ Buat Sesi</a>
    </div>

    <div class="card min-w-0 overflow-hidden">
        <form method="GET" action="{{ route('siap.partner.sessions') }}" class="flex flex-wrap gap-3 border-b border-slate-100 p-4">
            <input name="q" value="{{ $query }}" class="input h-10 min-w-0 w-full sm:max-w-md sm:flex-1" placeholder="Cari nama sesi...">
            <button type="submit" class="btn-secondary">Cari</button>
        </form>
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Nama Sesi</th>
                        <th>Kode</th>
                        <th>Peserta</th>
                        <th>Progres</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sessions as $session)
                        @php
                            $total = max(1, $session->session_participants_count);
                            $pct = $session->session_participants_count > 0
                                ? (int) round(($session->completed_count / $total) * 100)
                                : 0;
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('siap.partner.sessions.show', $session) }}" class="text-left">
                                    <b class="block text-[var(--ink)]">{{ $session->title }}</b>
                                    <span class="text-[10px] text-slate-400">{{ $session->assessment?->title }}</span>
                                </a>
                            </td>
                            <td><b class="tracking-wider text-slate-700">{{ $session->session_code }}</b></td>
                            <td><b>{{ $session->session_participants_count }}</b> orang</td>
                            <td>
                                <div class="min-w-36">
                                    <div class="mb-1 flex justify-between text-[10px]">
                                        <span>{{ $session->completed_count }} selesai</span>
                                        <b>{{ $pct }}%</b>
                                    </div>
                                    <div class="h-1.5 rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-[var(--brand)]" style="width: {{ $pct }}%"></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge {{ $session->status === 'active' ? 'badge-green' : 'badge-amber' }}">
                                    {{ ucfirst($session->status) }}
                                </span>
                            </td>
                            <td>
                                <a href="{{ route('siap.partner.sessions.show', $session) }}" class="text-xs font-bold text-[var(--brand)] hover:underline">
                                    Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 text-center text-xs text-slate-400">Belum ada sesi asesmen.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
