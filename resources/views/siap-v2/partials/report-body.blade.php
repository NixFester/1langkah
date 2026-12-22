@php
    $scores = collect($attempt->scores ?? []);
    $dominant = $attempt->dominant_profile ?? [];
@endphp

<article class="report mx-auto max-w-[900px] overflow-hidden rounded-2xl bg-white shadow-sm">
    <header class="flex flex-col justify-between gap-5 border-b-4 border-[var(--brand)] bg-[var(--ink)] p-7 text-white sm:flex-row">
        @include('siap-v2.partials.logo', ['light' => true])
        <div class="sm:text-right">
            <p class="text-xs text-slate-300">LAPORAN HASIL ASESMEN</p>
            <h1 class="mt-1 text-xl font-bold">{{ $attempt->assessment?->title }}</h1>
            <span class="mt-2 inline-block rounded bg-white/10 px-2 py-1 text-[10px]">RAHASIA &amp; TERBATAS</span>
        </div>
    </header>

    <div class="p-6 sm:p-9">
        <section class="grid gap-5 border-b border-slate-200 pb-7 sm:grid-cols-2">
            <div>
                <p class="report-label">NAMA PESERTA</p>
                <h2 class="text-xl font-bold text-[var(--ink)]">{{ $attempt->participant?->full_name ?? $attempt->participant_name }}</h2>
                <p class="mt-1 text-xs text-slate-500">ID Peserta: {{ $attempt->participant?->code ?? 'P-' . $attempt->id }}</p>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="report-label">TANGGAL ASESMEN</p>
                    <b class="text-sm">{{ $attempt->completed_at?->format('d F Y') ?? '-' }}</b>
                </div>
                <div>
                    <p class="report-label">MITRA PENYELENGGARA</p>
                    <b class="text-sm">{{ $attempt->partner?->organization_name ?? '1Langkah Indonesia' }}</b>
                </div>
            </div>
        </section>

        <section class="py-7">
            <h3 class="section-title">Ringkasan Profil Dominan</h3>
            <div class="mt-4 rounded-xl bg-[var(--brand-wash)] p-5">
                <p class="report-label">HASIL UTAMA</p>
                <b class="text-2xl text-[var(--brand)]">{{ $attempt->dominant_label !== '-' ? $attempt->dominant_label : 'Profil Terbentuk' }}</b>
                @if(!empty($dominant['summary']))
                    <p class="mt-2 text-xs leading-6 text-slate-600">{{ $dominant['summary'] }}</p>
                @endif
            </div>
        </section>

        <section class="border-t border-slate-100 py-7">
            <h3 class="section-title">Profil Dimensi</h3>
            <div class="mt-5 space-y-5">
                @foreach($scores as $dim)
                    <div>
                        <div class="mb-2 flex justify-between text-xs">
                            <b>{{ $dim['name'] ?? '-' }}</b>
                            <b class="text-[var(--brand)]">{{ $dim['percentage'] ?? 0 }}%</b>
                        </div>
                        <div class="h-3 rounded-full bg-slate-100">
                            <div class="h-full rounded-full bg-[var(--brand)]" style="width: {{ min(100, (int) ($dim['percentage'] ?? 0)) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="rounded-lg bg-slate-50 p-4 text-[10px] leading-4 text-slate-500">
            Catatan: Hasil asesmen ini merupakan informasi pemetaan potensi dan pengembangan, bukan diagnosis klinis. Interpretasi lanjutan dilakukan oleh profesional berwenang.
        </div>
    </div>
</article>
