@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Hasil & Laporan — SIAP 1LANGKAH')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Hasil &amp; Laporan</h1>
        <p class="mt-1 text-sm text-slate-500">Tinjau hasil asesmen peserta dan tentukan laporan mana yang dibagikan ke portal pengguna.</p>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Peserta</th>
                        <th>Asesmen</th>
                        <th>Tanggal Selesai</th>
                        <th>Profil Dominan</th>
                        <th>Visibilitas Peserta</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($attempts as $attempt)
                        <tr>
                            <td>
                                <b>{{ $attempt->participant?->full_name ?? $attempt->participant_name }}</b>
                                <p class="text-[10px] text-slate-400">{{ $attempt->participant?->code }}</p>
                            </td>
                            <td>{{ $attempt->assessment?->title }}</td>
                            <td>{{ $attempt->completed_at?->format('d M Y H:i') }}</td>
                            <td><b>{{ $attempt->dominant_profile['primary_label'] ?? '-' }}</b></td>
                            <td>
                                <span class="badge {{ $attempt->is_shared_with_participant ? 'badge-green' : 'badge-slate' }}">
                                    {{ $attempt->is_shared_with_participant ? 'Dibagikan' : 'Tersembunyi' }}
                                </span>
                            </td>
                            <td>
                                <a href="{{ route('siap.partner.reports.show', $attempt) }}" class="text-xs font-bold text-[var(--brand)] hover:underline">
                                    Lihat Laporan
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 text-center text-xs text-slate-400">Belum ada hasil asesmen yang selesai.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
