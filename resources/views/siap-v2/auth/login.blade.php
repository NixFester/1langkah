<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk — SIAP 1LANGKAH</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/siap-v2.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="bg-[var(--canvas)] text-[var(--ink)]">
<div class="relative grid min-h-[100dvh] w-full overflow-x-clip bg-[var(--canvas)] lg:grid-cols-[1.05fr_.95fr]"
     x-data="{ tab: '{{ $activeTab ?? 'mitra' }}', showPass: false }">

    <section class="login-story relative hidden overflow-hidden bg-[var(--dark)] p-12 text-white lg:flex lg:flex-col xl:p-16">
        @include('siap-v2.partials.logo', ['light' => true])

        <div class="relative z-10 my-auto max-w-xl py-12">
            <span class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/[.04] px-3 py-1.5 text-[10px] font-semibold text-slate-300">
                <span class="h-1.5 w-1.5 rounded-full bg-[var(--brand)]"></span>
                Satu platform. Beragam potensi.
            </span>
            <h1 class="mt-6 text-[44px] font-black leading-[1.06] tracking-[-.06em] xl:text-[62px]">
                Kenali potensi.<br>
                Buka <span class="text-[var(--brand-light)]">kemungkinan.</span>
            </h1>
            <p class="mt-5 max-w-md text-sm leading-7 text-slate-400">
                Asesmen yang bermakna, pemahaman yang mendalam, dan pengembangan yang tepat. Semuanya dimulai dari satu langkah.
            </p>

            <div class="login-preview mt-10 rounded-2xl border border-white/10 p-5" aria-hidden="true">
                <div class="mb-5 flex items-center gap-3">
                    <div class="grid h-10 w-10 place-items-center rounded-xl border border-white/10 bg-white/5 text-[var(--brand-light)]">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-white">Gambaran potensi, lebih utuh.</p>
                        <p class="mt-1 text-[10px] text-slate-500">Asesmen • Pemahaman • Pengembangan</p>
                    </div>
                </div>
                <div class="space-y-3">
                    @foreach([['Psycho-Geometric', '86%'], ['Multiple Intelligence', '78%'], ['Super Finger', '91%']] as [$lbl, $pct])
                        <div class="flex items-center gap-3">
                            <span class="w-28 text-[10px] text-slate-400">{{ $lbl }}</span>
                            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-white/5">
                                <div class="h-full rounded-full bg-gradient-to-r from-[#860000] to-[#F05252]" style="width: {{ $pct }}"></div>
                            </div>
                            <span class="w-7 text-right text-[10px] text-slate-500">{{ $pct }}</span>
                        </div>
                    @endforeach
                </div>
                <p class="mt-4 text-[8px] uppercase tracking-widest text-slate-500">SIAP 1LANGKAH · siap.1langkah.com</p>
            </div>
        </div>

        <div class="relative flex items-center justify-between gap-4 text-[10px] text-slate-500">
            <span>© {{ date('Y') }} 1Langkah Indonesia</span>
            <span>Data aman &amp; terlindungi</span>
        </div>
    </section>

    <section class="flex items-center justify-center p-5 sm:p-10">
        <div class="w-full max-w-md min-w-0">
            <div class="mb-9 lg:hidden">
                @include('siap-v2.partials.logo', ['light' => false])
            </div>
            <p class="text-[10px] font-bold uppercase tracking-[.18em] text-[var(--brand)]">Selamat datang kembali</p>
            <h2 class="mt-3 text-[26px] font-extrabold leading-tight tracking-[-.05em] text-[var(--ink)] sm:text-[32px]">
                Langkah Anda<br>dimulai di sini.
            </h2>
            <p class="mt-2 text-sm leading-6 text-slate-500">
                Pilih jenis akses Anda untuk masuk ke ruang kerja yang sesuai.
            </p>

            <div class="mt-7 grid grid-cols-3 rounded-full border border-slate-200 bg-slate-100 p-1">
                <button type="button" @click="tab = 'mitra'"
                        :class="tab === 'mitra' ? 'bg-white text-[var(--ink)] shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                        class="rounded-full px-2 py-2.5 text-[11px] font-bold transition sm:text-xs">
                    Mitra / Dist
                </button>
                <button type="button" @click="tab = 'peserta'"
                        :class="tab === 'peserta' ? 'bg-white text-[var(--ink)] shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                        class="rounded-full px-2 py-2.5 text-[11px] font-bold transition sm:text-xs">
                    Pengguna
                </button>
                <button type="button" @click="tab = 'admin'"
                        :class="tab === 'admin' ? 'bg-white text-[var(--ink)] shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                        class="rounded-full px-2 py-2.5 text-[11px] font-bold transition sm:text-xs">
                    Pusat Admin
                </button>
            </div>

            @if($errors->any())
                <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            {{-- Pengguna (Customer) Activation Code Login --}}
            <form x-show="tab === 'peserta'" style="display: none;" method="POST" action="{{ route('siap.portal.participant.login') }}" class="login-form card mt-6 p-5 sm:p-7">
                @csrf
                <div class="mb-5 flex items-center gap-3">
                    <div class="stat-icon brand">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-[var(--ink)]">Akses Asesmen Pengguna</h3>
                        <p class="text-[10px] text-slate-400">Gunakan kode aktivasi yang diberikan oleh mitra / sekolah</p>
                    </div>
                </div>

                <label class="label">Kode Aktivasi</label>
                <input name="activation_code" type="text" required
                       value="{{ old('activation_code') }}"
                       class="input font-semibold uppercase tracking-wider"
                       placeholder="Contoh: SIAP-USER-2026">

                <button type="submit" class="btn-primary mt-6 w-full justify-center">
                    Aktifkan &amp; Masuk
                </button>
            </form>

            {{-- Mitra / Distributor & Pusat Super Admin Login --}}
            <form x-show="tab !== 'peserta'" method="POST" action="{{ route('siap.portal.login.submit') }}" class="login-form card mt-6 p-5 sm:p-7">
                @csrf
                <input type="hidden" name="login_role" :value="tab">
                <div class="mb-5 flex items-center gap-3">
                    <div class="stat-icon brand">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/></svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-[var(--ink)]" x-text="tab === 'admin' ? 'Portal Pusat (Super Admin)' : 'Portal Mitra & Distributor'"></h3>
                        <p class="text-[10px] text-slate-400">Gunakan kredensial akun terdaftar</p>
                    </div>
                </div>

                <label class="label">Alamat Email</label>
                <input name="email" type="email" required value="{{ old('email') }}"
                       class="input" placeholder="nama@organisasi.com">

                <label class="label mt-4">Kata Sandi</label>
                <div class="relative">
                    <input name="password" :type="showPass ? 'text' : 'password'" required
                           class="input pr-20" placeholder="••••••••">
                    <button type="button" @click="showPass = !showPass"
                            class="absolute right-3 top-3.5 text-[10px] font-bold text-[var(--brand)]"
                            x-text="showPass ? 'SEMBUNYIKAN' : 'LIHAT'"></button>
                </div>

                <label class="mt-4 flex items-center gap-2 text-xs text-slate-500">
                    <input type="checkbox" name="remember" class="accent-[var(--brand)]"> Ingat saya
                </label>

                <button type="submit" class="btn-primary mt-6 w-full justify-center">
                    Masuk ke Dashboard
                </button>
            </form>

            <div class="mt-5 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                <span>Ingin tes langsung (Individu)?</span>
                <a href="{{ route('siap.index') }}" class="font-bold text-[var(--brand)] hover:underline">Buka Portal B2C →</a>
            </div>
        </div>
    </section>
</div>
</body>
</html>
