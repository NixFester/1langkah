<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Portal Pengguna — SIAP 1LANGKAH</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/siap-v2.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="min-h-[100dvh] overflow-x-clip bg-[var(--canvas)] text-[var(--ink)]" x-data="{ tab: 'asesmen' }">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex h-[72px] max-w-6xl items-center justify-between gap-2 px-4 sm:px-6">
            @include('siap-v2.partials.logo', ['light' => false])

            <nav class="ml-auto mr-4 hidden gap-2 sm:flex">
                <button type="button" @click="tab = 'asesmen'"
                        :class="tab === 'asesmen' ? 'bg-[var(--brand-soft)] text-[var(--brand)]' : 'text-slate-500'"
                        class="rounded-lg px-4 py-2 text-xs font-bold">Asesmen Saya</button>
                <button type="button" @click="tab = 'hasil'"
                        :class="tab === 'hasil' ? 'bg-[var(--brand-soft)] text-[var(--brand)]' : 'text-slate-500'"
                        class="rounded-lg px-4 py-2 text-xs font-bold">Hasil Saya</button>
            </nav>

            <div class="flex items-center gap-2 border-l border-slate-200 pl-3 sm:pl-4">
                <div class="grid h-8 w-8 place-items-center rounded-lg bg-[var(--brand-soft)] text-xs font-bold text-[var(--brand)]">
                    {{ strtoupper(substr($participant->full_name, 0, 2)) }}
                </div>
                <div class="hidden sm:block">
                    <p class="text-xs font-bold">{{ $participant->full_name }}</p>
                    <p class="text-[10px] text-slate-400">Pengguna Asesmen</p>
                </div>
                <form method="POST" action="{{ route('siap.portal.logout') }}">
                    @csrf
                    <button type="submit" class="icon-btn ml-1" title="Keluar">⎋</button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl p-4 py-7 sm:p-6 sm:py-9">
        @if (session('success'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
        @endif
        @if (session('info'))
            <div class="mb-4 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">{{ session('info') }}</div>
        @endif

        <div class="mb-7 rounded-2xl bg-[var(--ink)] p-6 text-white sm:p-8">
            <p class="text-sm font-semibold text-[var(--brand-light)]">Halo, {{ $participant->full_name }}</p>
            <div class="mt-2 flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
                <div>
                    <h1 class="text-2xl font-bold sm:text-3xl" x-text="tab === 'asesmen' ? 'Asesmen Saya' : 'Hasil Asesmen Saya'"></h1>
                    <p class="mt-2 max-w-xl text-sm leading-6 text-slate-300">
                        Penyelenggara: {{ $participant->partner?->organization_name ?? '1Langkah Indonesia' }}
                    </p>
                </div>
                <div class="rounded-xl bg-white/[.08] px-4 py-3">
                    <p class="text-[10px] text-slate-400">KODE AKTIVASI</p>
                    <b class="break-all text-sm tracking-widest">{{ $participant->activation_code }}</b>
                </div>
            </div>
        </div>

        <div class="card mb-6 p-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-sm font-bold text-[var(--ink)]">Punya Kode dari Sekolah?</h2>
                    <p class="mt-1 text-xs text-slate-500">Masukkan kode sekali pakai dari sekolah untuk membuka hasil lengkap dan sertifikat digital.</p>
                </div>
                <form action="{{ route('siap.bulk.redeem') }}" method="POST" class="flex w-full gap-2 sm:w-auto">
                    @csrf
                    <input type="text" name="code" value="{{ old('code') }}" required placeholder="BLK-XXXX-XXXX"
                        class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 font-mono text-xs font-semibold uppercase tracking-wider outline-none focus:border-[var(--brand)] focus:bg-white sm:w-48">
                    <button type="submit" class="btn-primary shrink-0">Tukar Kode</button>
                </form>
            </div>
            @error('code')
                <p class="mt-2 text-xs text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="mb-5 grid grid-cols-2 gap-3 sm:hidden">
            <button type="button" @click="tab = 'asesmen'" :class="tab === 'asesmen' ? 'btn-primary' : 'btn-secondary'">Asesmen Saya</button>
            <button type="button" @click="tab = 'hasil'" :class="tab === 'hasil' ? 'btn-primary' : 'btn-secondary'">Hasil Saya</button>
        </div>

        <div x-show="tab === 'asesmen'">
            <div class="mb-5 flex items-center justify-between">
                <div>
                    <h2 class="section-title">Daftar Asesmen</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ $assignments->count() }} asesmen tersedia untuk kode aktivasi Anda</p>
                </div>
            </div>

            <div class="grid gap-5 md:grid-cols-2">
                @forelse($assignments as $sp)
                    @php $assessment = $sp->session?->assessment; @endphp
                    <article class="card min-w-0 overflow-hidden">
                        <div class="border-b border-slate-100 bg-[var(--brand-wash)] p-5">
                            <div class="flex items-start justify-between">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-[var(--brand)]">{{ $assessment?->category_name }}</span>
                                <span class="badge {{ $sp->status === 'completed' ? 'badge-green' : 'badge-amber' }}">
                                    {{ $sp->status === 'completed' ? 'Selesai' : ($sp->status === 'in_progress' ? 'Sedang Dikerjakan' : 'Belum Dimulai') }}
                                </span>
                            </div>
                            <h3 class="mt-2 text-lg font-bold text-[var(--ink)]">{{ $assessment?->title }}</h3>
                        </div>
                        <div class="p-5">
                            <p class="text-xs leading-5 text-slate-500">{{ $assessment?->subtitle ?: $assessment?->description }}</p>
                            <div class="mt-4 grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-3 text-center">
                                <div>
                                    <p class="text-[9px] text-slate-400">DURASI</p>
                                    <b class="text-xs">{{ $sp->session?->time_limit_minutes ?? $assessment?->time_limit_minutes }} menit</b>
                                </div>
                                <div class="border-l border-slate-200">
                                    <p class="text-[9px] text-slate-400">SOAL</p>
                                    <b class="text-xs">{{ $assessment?->question_count }} soal</b>
                                </div>
                            </div>

                            @if($sp->status === 'completed')
                                @if($sp->attempt && $sp->attempt->is_shared_with_participant)
                                    <a href="{{ route('siap.participant.report', $sp->attempt) }}" class="btn-secondary mt-5 w-full">Lihat Hasil Dibagikan</a>
                                @else
                                    <div class="mt-5 rounded-xl bg-slate-50 p-3 text-center text-xs text-slate-500">
                                        Jawaban telah dikirim. Menunggu peninjauan mitra profesional.
                                    </div>
                                @endif
                            @else
                                <a href="{{ route('siap.participant.test', $sp) }}" class="btn-primary mt-5 w-full">
                                    {{ $sp->status === 'in_progress' ? 'Lanjutkan Asesmen →' : 'Mulai Asesmen →' }}
                                </a>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="card p-8 text-center text-sm text-slate-500 md:col-span-2">
                        Belum ada asesmen yang ditugaskan untuk kode aktivasi ini.
                    </div>
                @endforelse
            </div>
        </div>

        <div x-show="tab === 'hasil'" style="display: none;">
            <div class="mb-5">
                <h2 class="section-title">Hasil yang Dibagikan</h2>
                <p class="mt-1 text-xs text-slate-500">Hanya hasil yang telah ditinjau dan dibagikan oleh mitra profesional yang tampil di sini.</p>
            </div>

            @forelse($sharedAttempts as $attempt)
                <div class="card mb-4 overflow-hidden">
                    <div class="flex flex-col gap-5 p-5 sm:flex-row sm:items-center">
                        <div class="flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="font-bold text-[var(--ink)]">{{ $attempt->assessment?->title }}</h3>
                                <span class="badge badge-green">Tersedia</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                Dibagikan oleh {{ $attempt->partner?->organization_name }} • {{ $attempt->shared_at?->format('d F Y') }}
                            </p>
                        </div>
                        <div class="sm:text-right">
                            <p class="text-[10px] text-slate-400">PROFIL DOMINAN</p>
                            <b class="text-sm text-[var(--brand)]">{{ $attempt->dominant_profile['primary_label'] ?? '-' }}</b>
                        </div>
                        <a href="{{ route('siap.participant.report', $attempt) }}" class="btn-primary">Lihat Hasil</a>
                    </div>
                </div>
            @empty
                <div class="card p-8 text-center text-sm text-slate-500">
                    Belum ada hasil asesmen yang dibagikan kepada Anda.
                </div>
            @endforelse
        </div>
    </main>
</body>
</html>
