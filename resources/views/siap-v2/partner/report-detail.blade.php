@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Laporan Hasil Asesmen — SIAP 1LANGKAH')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('siap.partner.reports') }}" class="text-sm font-semibold text-slate-500 hover:text-[var(--brand)]">
            ← Kembali ke Hasil
        </a>
        <div class="flex gap-2">
            @if((int) $attempt->siap_partner_id === (int) $partner->id)
                <form method="POST" action="{{ route('siap.partner.reports.share', $attempt) }}">
                    @csrf
                    <button type="submit" class="btn-primary">
                        {{ $attempt->is_shared_with_participant ? 'Tarik Akses Peserta' : 'Bagikan ke Peserta' }}
                    </button>
                </form>
            @endif
            <button type="button" onclick="window.print()" class="btn-secondary">Cetak / Unduh PDF</button>
        </div>
    </div>

    @include('siap-v2.partials.report-body', ['attempt' => $attempt])
@endsection
