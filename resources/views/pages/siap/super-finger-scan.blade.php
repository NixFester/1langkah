@extends('layouts.siap', ['activePage' => 'siap.super-finger'])

@section('title', 'Pemindai Super Finger — SIAP 1Langkah')
@section('header_title', 'Pemindai Super Finger')

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $sfI18n = [
        'stopCommand' => $isEn ? 'STOP' : 'BERHENTI',
        'holdStill' => $isEn ? 'Hold still — scanning finger surface...' : 'Tahan jarimu — memindai permukaan jari...',
        'capturing' => $isEn ? 'Capturing...' : 'Mengambil citra...',
        'promptAim' => $isEn ? 'Point your finger at the camera, then hold still' : 'Arahkan jari ke kamera lalu tahan sebentar',
        'fingerLost' => $isEn ? 'Finger moved away — place your finger back to scan' : 'Jari terlepas — arahkan kembali jarimu untuk memindai',
        'scanningLabel' => $isEn ? 'Scanning...' : 'Memindai...',
        'captureBtn' => $isEn ? 'Scan Now' : 'Pindai Sekarang',
        'pillFinger' => $isEn ? 'Finger Detected' : 'Jari Terdeteksi',
        'pillReady' => $isEn ? 'Hold Still' : 'Tahan Posisi',
        'scanStep1' => $isEn ? 'Mapping finger surface contours...' : 'Memetakan kontur & lekukan permukaan jari...',
        'scanStep2' => $isEn ? 'Extracting nodal points & ridge density...' : 'Mengekstrak titik nodal & kerapatan alur...',
        'scanStep3' => $isEn ? 'Compiling initial profile indication...' : 'Menyusun indikasi awal profil potensimu...',
    ];

    $scannerConfig = [
        'mobileScanUrl' => $mobileScanUrl,
        'saveScanUrl' => $saveScanUrl,
        'csrfToken' => csrf_token(),
        'existingResult' => $existingResult,
        'isLocalDev' => ! empty($isLocalDev),
        'allowTestBypass' => ! empty($canUseTestBypass),
        'needsBirthDate' => ! empty($needsBirthDate),
        'locale' => app()->getLocale(),
        'i18n' => $sfI18n,
        'vendorPaths' => [
            'handModel' => asset('vendor/mediapipe/hand_landmarker.task'),
            'mediapipeWasmDir' => asset('vendor/mediapipe/wasm'),
            'mediapipeWasmBinary' => asset('vendor/mediapipe/wasm/vision_wasm_internal.wasm'),
        ],
    ];
@endphp

<div class="mx-auto max-w-[1100px] space-y-6 px-1 pb-14 sm:px-2">
    <x-flash-messages />

    <!-- Breadcrumb -->
    <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
        <a href="{{ route('siap.index') }}" class="inline-flex items-center gap-1.5 hover:text-[#E50000]">
            <x-icon name="grid" class="h-3.5 w-3.5" />
            <span>SIAP</span>
        </a>
        <span class="px-1 text-stone-400">/</span>
        <a href="{{ route('siap.super-finger') }}" class="hover:text-[#E50000]">Super Finger</a>
        <span class="px-1 text-stone-400">/</span>
        <span class="font-semibold text-stone-800">Pemindaian Kamera</span>
    </div>

    <!-- Header Strip -->
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-stone-200/80 bg-white p-5 shadow-sm md:p-6">
        <div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-bold tracking-wide text-emerald-700">
                <x-icon name="check" class="h-3.5 w-3.5" />
                AKSES TERBUKA · {{ strtoupper($order->product_name) }}
            </span>
            <h1 class="mt-2 font-display text-2xl font-semibold text-[#292C33]">Pemindai Super Finger</h1>
            <p class="mt-1 text-sm text-slate-600">
                Peserta: <strong class="text-[#292C33]">{{ $order->participant_name }}</strong>
                @if($order->redeem_code)
                    · Kode Mitra: <strong class="font-mono text-blue-800">{{ $order->redeem_code }}</strong>
                @endif
            </p>
        </div>
        <a href="{{ route('siap.super-finger') }}"
            class="inline-flex min-h-10 items-center rounded-xl border border-stone-200 bg-white px-4 text-xs font-semibold text-stone-700 hover:bg-stone-50">
            &larr; Kembali ke Super Finger
        </a>
    </section>

    <!-- 1. Desktop / Laptop Gate (QR Hand-off to Smartphone) -->
    <section id="sf-desktop-gate" class="hidden rounded-3xl border border-stone-200 bg-white p-7 shadow-sm md:p-10">
        <div class="grid items-center gap-8 md:grid-cols-2">
            <div>
                <span class="inline-flex items-center gap-2 rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">
                    <x-icon name="sparkles" class="h-3.5 w-3.5" />
                    KHUSUS KAMERA SMARTPHONE
                </span>
                <h2 class="mt-4 font-display text-2xl font-semibold leading-snug text-[#292C33]">
                    Lanjutkan Pemindaian di HP Kamu
                </h2>
                <p class="mt-3 text-sm leading-7 text-slate-600">
                    Pemindai Super Finger membutuhkan kamera belakang smartphone dengan jarak dekat untuk membaca kontur dan lekukan permukaan jari secara presisi. Pemindaian dari laptop/komputer dinonaktifkan agar hasilnya lebih akurat.
                </p>

                <ol class="mt-5 space-y-2.5 text-sm text-slate-700">
                    <li class="flex items-start gap-2.5">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#E50000] text-xs font-bold text-white">1</span>
                        <span>Buka kamera HP atau pemindai QR, lalu arahkan ke QR code di samping.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#E50000] text-xs font-bold text-white">2</span>
                        <span>Atau salin tautan khusus di bawah dan kirim ke WhatsApp / browser HP kamu.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#E50000] text-xs font-bold text-white">3</span>
                        <span>Setelah selesai memindai di HP, muat ulang halaman ini untuk melihat hasilnya.</span>
                    </li>
                </ol>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <button type="button" id="sf-copy-mobile-link"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#E50000] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-red-700">
                        Salin Link untuk HP
                    </button>
                    <button type="button" onclick="window.location.reload()"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl border border-stone-200 bg-white px-4 py-2.5 text-sm font-semibold text-stone-700 hover:bg-stone-50">
                        Muat Ulang Status
                    </button>
                </div>
                <p id="sf-copy-feedback" class="mt-2.5 hidden text-xs font-medium text-emerald-700"></p>

                @if(! empty($canUseTestBypass))
                    <div class="mt-5 rounded-2xl border border-dashed border-amber-400 bg-amber-50 p-4">
                        <span class="inline-flex rounded-full bg-amber-200 px-2.5 py-0.5 text-[10px] font-bold tracking-wider text-amber-900">
                            {{ ! empty($isSimulation) ? 'MODE SIMULASI ADMIN' : 'LOCAL DEV (APP_ENV=local)' }}
                        </span>
                        <p class="mt-1.5 text-xs leading-5 text-amber-950">
                            Sedang menguji di laptop? Lewati pembatasan khusus HP untuk mencoba unduhan modul, kamera laptop, atau simulasi foto jari.
                        </p>
                        <button type="button" id="sf-local-bypass-phone-btn"
                            class="mt-3 inline-flex min-h-10 cursor-pointer items-center justify-center rounded-xl bg-amber-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-amber-700">
                            Bypass Khusus HP · Uji di Laptop
                        </button>
                    </div>
                @endif
            </div>

            <div class="flex flex-col items-center justify-center rounded-3xl border border-dashed border-stone-300 bg-stone-50 p-8 text-center">
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                    <canvas id="sf-desktop-qr-canvas" width="220" height="220" class="block"></canvas>
                </div>
                <p class="mt-4 text-xs font-semibold text-stone-700">Pindai QR dengan Smartphone</p>
                <p class="mt-1 text-xs text-slate-500">Tautan aman terenkripsi · Berlaku 24 jam</p>
            </div>
        </div>
    </section>

    <!-- 2. Mobile Scanner Shell -->
    <div id="sf-mobile-shell" class="hidden space-y-6">
        <!-- 2A. Finger Selection & Download Trigger -->
        <section id="sf-mobile-start" class="rounded-3xl border border-stone-200 bg-white p-6 shadow-sm md:p-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-[#B91C1C]">
                        LANGKAH 1 · PILIH JARI
                    </span>
                    <h2 class="mt-3 font-display text-xl font-semibold text-[#292C33]">
                        Siap Memindai Kontur Sidik Jarimu
                    </h2>
                    <p class="mt-1.5 text-sm leading-6 text-slate-600">
                        Pilih jari yang akan dipindai, lalu sistem akan mengunduh modul visi komputer secara langsung di HP kamu. Foto jari diproses 100% di perangkatmu dan tidak pernah disimpan di server.
                    </p>
                </div>
            </div>

            <div class="mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                @foreach($fingerLabels as $key => $label)
                    <button type="button" data-finger-choice="{{ $key }}"
                        class="min-h-11 cursor-pointer rounded-xl border px-3 py-2.5 text-left text-xs font-semibold transition {{ $key === 'index_right' ? 'border-[#E50000] bg-red-50 text-[#B91C1C]' : 'border-stone-200 bg-white text-slate-700 hover:bg-stone-50' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            @if(! empty($needsBirthDate))
                <div class="mt-5 rounded-2xl border border-stone-200 bg-stone-50/80 p-4">
                    <label for="sf-birth-date-input" class="block text-xs font-bold tracking-wide text-[#292C33]">
                        Lengkapi Tanggal Lahir
                    </label>
                    <p class="mt-1 text-xs text-slate-600">
                        Diperlukan sekali untuk melengkapi data kalibrasi peserta sebelum memindai.
                    </p>
                    <input type="date" id="sf-birth-date-input" max="{{ now()->format('Y-m-d') }}" required
                        class="mt-2.5 block w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-[#292C33] focus:border-[#E50000] focus:outline-none focus:ring-2 focus:ring-red-100">
                    <p id="sf-birth-date-error" class="mt-2 hidden text-xs font-semibold text-[#E50000]"></p>
                </div>
            @endif

            <div class="mt-5 rounded-2xl bg-[#EAF1F8] p-4 text-xs leading-6 text-slate-700">
                <strong class="text-[#292C33]">Tips pemindaian:</strong> Pastikan ruangan cukup terang, arahkan jarimu ke depan kamera belakang, lalu tekan <strong>Pindai Sekarang</strong> atau tunggu sebentar hingga pemindai terkunci otomatis.
            </div>

            <button type="button" id="sf-start-download-btn"
                class="mt-6 flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#E50000] px-6 py-3 text-sm font-semibold text-white transition hover:bg-red-700">
                <span>Mulai Unduh &amp; Aktifkan Pemindai</span>
                <x-icon name="arrowRight" class="h-4 w-4" />
            </button>
        </section>

        <!-- 2B. Real Byte-Level Download Progress Panel -->
        <section id="sf-loading-panel" class="hidden rounded-3xl border border-stone-200 bg-[#111827] p-6 text-white shadow-sm md:p-8">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <span class="text-[11px] font-bold tracking-widest text-cyan-300">MENYIAPKAN MODUL VISI KOMPUTER</span>
                    <h2 id="sf-loading-stage" class="mt-1 font-display text-lg font-semibold text-white">
                        Menghubungkan ke server aset...
                    </h2>
                </div>
                <span id="sf-loading-percent" class="font-display text-2xl font-bold tabular-nums text-cyan-300">0%</span>
            </div>

            <div class="mt-4 h-3 w-full overflow-hidden rounded-full bg-white/10">
                <div id="sf-loading-bar" class="h-full w-0 rounded-full bg-gradient-to-r from-cyan-400 via-sky-400 to-[#E50000] transition-all duration-150"></div>
            </div>

            <div class="mt-3 flex items-center justify-between text-xs text-slate-300">
                <span id="sf-loading-bytes" class="tabular-nums">0.0 MB / 22.5 MB</span>
                <span>Diunduh sekali &amp; tersimpan di cache browser</span>
            </div>

            <div id="sf-loading-error" class="mt-5 hidden rounded-2xl border border-red-400/40 bg-red-950/60 p-4 text-xs text-red-100">
                <p id="sf-loading-error-text"></p>
                <button type="button" id="sf-retry-load-btn"
                    class="mt-3 inline-flex cursor-pointer items-center rounded-lg bg-white px-4 py-2 text-xs font-semibold text-stone-900">
                    Coba Unduh Ulang
                </button>
            </div>
        </section>

        <!-- 2C. Live Mobile Camera Viewport -->
        <section id="sf-camera-panel" class="hidden rounded-3xl border border-stone-800 bg-[#0B1120] p-4 text-white shadow-xl md:p-6">
            <div class="mb-3 flex items-center justify-between gap-2">
                <span id="sf-selected-finger-badge" class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-cyan-200">
                    Telunjuk Kanan
                </span>
                <button type="button" id="sf-torch-btn"
                    class="hidden cursor-pointer rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold text-white transition">
                    Lampu Kilat
                </button>
            </div>

            <div id="sf-camera-viewport" class="relative mx-auto aspect-[3/4] w-full max-w-sm overflow-hidden rounded-2xl bg-black">
                <video id="sf-video" playsinline autoplay muted class="h-full w-full object-cover"></video>
                <canvas id="sf-hud-canvas" class="pointer-events-none absolute inset-0 h-full w-full"></canvas>

                <!-- Live Pre-Capture Scanning Laser -->
                <div id="sf-live-laser-bar" class="pointer-events-none absolute inset-x-4 top-6 hidden h-1 rounded-full bg-cyan-300 shadow-[0_0_20px_5px_rgba(56,239,245,0.9)]"></div>

                <!-- Biometric Oval Overlay -->
                <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <svg viewBox="0 0 260 320" class="h-[78%] w-[78%]">
                        <ellipse id="sf-oval-guide" cx="130" cy="155" rx="90" ry="118" fill="none" stroke="rgba(255,255,255,0.42)" stroke-width="2" stroke-dasharray="6 6" />
                        <circle id="sf-lock-ring-progress" cx="130" cy="155" r="108" fill="none" stroke="#38EFF5" stroke-width="4" stroke-linecap="round" transform="rotate(-90 130 155)" />
                    </svg>
                </div>

                <!-- Live Status Pills -->
                <div class="pointer-events-none absolute inset-x-3 top-3 flex flex-wrap justify-center gap-1.5">
                    <span id="sf-pill-finger" class="rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[11px] font-semibold text-stone-300 transition">
                        {{ $sfI18n['pillFinger'] }}
                    </span>
                    <span id="sf-pill-ready" class="rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[11px] font-semibold text-stone-300 transition">
                        {{ $sfI18n['pillReady'] }}
                    </span>
                </div>

                <!-- Pre-Capture STOP / BERHENTI Command & Countdown -->
                <div id="sf-hold-overlay" class="pointer-events-none absolute inset-x-4 top-14 hidden flex-col items-center text-center">
                    <div class="inline-flex items-center gap-2.5 rounded-2xl border border-cyan-400/60 bg-black/75 px-4 py-2 shadow-lg backdrop-blur-sm">
                        <span class="h-2.5 w-2.5 animate-ping rounded-full bg-emerald-400"></span>
                        <span id="sf-hold-command" class="font-display text-lg font-extrabold tracking-widest text-emerald-300">{{ $sfI18n['stopCommand'] }}</span>
                        <span id="sf-hold-countdown" class="flex h-7 w-7 items-center justify-center rounded-full bg-cyan-400/20 font-display text-base font-bold tabular-nums text-cyan-200">3</span>
                    </div>
                    <p id="sf-hold-subtext" class="mt-1.5 rounded-lg bg-black/65 px-2.5 py-1 text-[11px] font-medium text-cyan-100 backdrop-blur-sm">
                        {{ $sfI18n['holdStill'] }}
                    </p>
                </div>

                <!-- Shutter Flash Feedback -->
                <div id="sf-shutter-flash" class="pointer-events-none absolute inset-0 bg-white opacity-0"></div>

                <div class="pointer-events-none absolute inset-x-4 bottom-4 rounded-xl bg-black/65 px-3 py-2 text-center text-xs text-slate-200 backdrop-blur-sm">
                    <span id="sf-camera-hint">{{ $sfI18n['promptAim'] }}</span>
                </div>
            </div>

            <div id="sf-camera-fallback-banner" class="mt-4 hidden rounded-2xl border border-amber-400/40 bg-amber-950/60 p-4 text-xs leading-6 text-amber-100">
                <p id="sf-camera-fallback-msg"></p>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-center gap-3">
                <button type="button" id="sf-manual-capture-btn" disabled
                    class="min-h-12 flex-1 cursor-pointer rounded-xl bg-[#E50000] px-5 py-3 text-sm font-semibold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-45">
                    {{ $sfI18n['captureBtn'] }}
                </button>
                <label id="sf-file-fallback-label" for="sf-file-fallback"
                    class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border border-white/20 bg-white/10 px-4 py-3 text-xs font-semibold text-white hover:bg-white/20">
                    Ambil Foto Manual
                </label>
                <input id="sf-file-fallback" type="file" accept="image/*" capture="environment" class="hidden">
                @if(! empty($canUseTestBypass))
                    <button type="button" id="sf-local-simulate-finger-btn"
                        class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border border-amber-400/50 bg-amber-500/20 px-4 py-3 text-xs font-semibold text-amber-200 hover:bg-amber-500/30">
                        Simulasi Foto Jari (Local)
                    </button>
                @endif
            </div>
        </section>

        <!-- 2D. Crevice Extraction & GSAP Scanning Stage -->
        <section id="sf-scan-stage" class="hidden rounded-3xl border border-stone-800 bg-[#0B1120] p-5 text-white shadow-xl md:p-7">
            <div class="mb-4 flex items-center justify-between">
                <span class="text-xs font-bold tracking-widest text-cyan-300">PEMINDAIAN ALUR PERMUKAAN JARI</span>
                <span id="sf-scan-percent-label" class="font-display text-lg font-bold tabular-nums text-cyan-300">0%</span>
            </div>

            <div class="relative mx-auto aspect-[4/5] w-full max-w-[320px] overflow-hidden rounded-2xl border border-cyan-500/30 bg-black">
                <canvas id="sf-captured-canvas" class="h-full w-full object-cover brightness-75 contrast-125"></canvas>

                <div id="sf-crevice-overlay-wrap" class="pointer-events-none absolute inset-0">
                    <canvas id="sf-crevice-canvas" class="h-full w-full object-cover"></canvas>
                </div>

                <svg id="sf-nodes-svg" viewBox="0 0 320 400" class="pointer-events-none absolute inset-0 h-full w-full"></svg>

                <!-- Laser Sweep Line -->
                <div id="sf-laser-bar" class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-cyan-300 shadow-[0_0_18px_4px_rgba(56,239,245,0.9)]"></div>
            </div>

            <div class="mx-auto mt-5 max-w-md space-y-2.5">
                <p id="sf-scan-step-label" class="text-center text-sm font-medium text-cyan-100">
                    Menyiapkan pemetaan kontur...
                </p>
                <div class="h-2.5 w-full overflow-hidden rounded-full bg-white/10">
                    <div id="sf-scan-progress-bar" class="h-full w-0 rounded-full bg-gradient-to-r from-cyan-400 to-[#E50000]"></div>
                </div>
                <div class="pt-2 text-center">
                    <button type="button" id="sf-scan-retake-btn"
                        class="cursor-pointer text-xs font-medium text-slate-400 underline hover:text-white">
                        Ulangi Foto Jari
                    </button>
                </div>
            </div>
        </section>
    </div>

    <!-- 3. Analysis Result Panel (Visible on mobile & desktop if saved result exists) -->
    <section id="sf-result-panel" class="hidden space-y-6">
        <div class="rounded-3xl border border-stone-200 bg-white p-6 shadow-sm md:p-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span id="sf-res-badge" class="inline-flex rounded-full border border-red-200 bg-red-50 px-3 py-1 text-xs font-bold tracking-wider text-[#B91C1C]">
                        PROFIL TERDETEKSI
                    </span>
                    <h2 id="sf-res-pattern" class="mt-3 font-display text-2xl font-semibold text-[#292C33] md:text-3xl">
                        Profil Potensi Dasar
                    </h2>
                    <p id="sf-res-title" class="mt-1 text-sm font-semibold text-slate-700"></p>
                    <p id="sf-res-finger" class="mt-1 text-xs text-slate-500"></p>
                </div>
                <button type="button" id="sf-rescan-btn"
                    class="hidden min-h-10 cursor-pointer rounded-xl border border-stone-200 bg-white px-4 text-xs font-semibold text-stone-700 hover:bg-stone-50">
                    Pindai Jari Lain
                </button>
            </div>

            <p id="sf-res-summary" class="mt-5 text-sm leading-7 text-slate-700"></p>

            <!-- Extracted Visual Metrics -->
            <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="sf-res-stagger rounded-2xl bg-stone-50 p-3.5 text-center">
                    <div class="text-[11px] font-medium text-slate-500">Kerapatan Alur</div>
                    <div id="sf-metric-density" class="mt-1 font-display text-lg font-bold text-[#292C33]">-</div>
                </div>
                <div class="sf-res-stagger rounded-2xl bg-stone-50 p-3.5 text-center">
                    <div class="text-[11px] font-medium text-slate-500">Kurvatura Pola</div>
                    <div id="sf-metric-curvature" class="mt-1 font-display text-lg font-bold text-[#292C33]">-</div>
                </div>
                <div class="sf-res-stagger rounded-2xl bg-stone-50 p-3.5 text-center">
                    <div class="text-[11px] font-medium text-slate-500">Simetri Alur</div>
                    <div id="sf-metric-symmetry" class="mt-1 font-display text-lg font-bold text-[#292C33]">-</div>
                </div>
                <div class="sf-res-stagger rounded-2xl bg-stone-50 p-3.5 text-center">
                    <div class="text-[11px] font-medium text-slate-500">Ketajaman Citra</div>
                    <div id="sf-metric-sharpness" class="mt-1 font-display text-lg font-bold text-[#292C33]">-</div>
                </div>
            </div>

            <!-- Dominant Potentials -->
            <div class="mt-7">
                <h3 class="font-display text-base font-semibold text-[#292C33]">Indikasi 3 Kecerdasan Dominan Awal</h3>
                <div id="sf-res-potentials" class="mt-3 grid gap-3 md:grid-cols-3"></div>
            </div>

            <!-- Traits, Learning, Growth -->
            <div class="mt-7 grid gap-5 md:grid-cols-2">
                <div class="sf-res-stagger rounded-2xl border border-stone-200/80 p-5">
                    <h3 class="font-semibold text-[#292C33]">Karakteristik Utama</h3>
                    <ul id="sf-res-traits" class="mt-3 space-y-2"></ul>
                </div>
                <div class="sf-res-stagger space-y-4 rounded-2xl border border-stone-200/80 p-5">
                    <div>
                        <h3 class="font-semibold text-[#292C33]">Kecenderungan Cara Belajar</h3>
                        <p id="sf-res-learning" class="mt-1.5 text-sm leading-6 text-slate-600"></p>
                    </div>
                    <div class="border-t border-stone-100 pt-3">
                        <h3 class="font-semibold text-[#292C33]">Saran Pengembangan</h3>
                        <p id="sf-res-growth" class="mt-1.5 text-sm leading-6 text-slate-600"></p>
                    </div>
                </div>
            </div>

            <!-- Exploratory Disclaimer -->
            <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs leading-6 text-amber-900">
                <strong>Catatan Eksploratif:</strong> <span id="sf-res-disclaimer"></span>
            </div>
        </div>

        <!-- Validation & In-Depth Test CTA Box -->
        <div class="rounded-3xl border border-red-200 bg-gradient-to-br from-[#FFF5F5] to-white p-6 shadow-sm md:p-8">
            <span class="text-xs font-bold tracking-wider text-[#E50000]">VALIDASI &amp; ANALISIS MENDALAM</span>
            <h3 class="mt-2 font-display text-xl font-semibold text-[#292C33] md:text-2xl">
                Apakah Indikasi Awal Ini Benar-Benar Menggambarkan Dirimu?
            </h3>
            <p class="mt-2 text-sm leading-7 text-slate-600">
                Pemindaian 1 jari lewat kamera HP hanyalah gambaran awal. Uji kecocokannya dan dapatkan pemetaan kekuatan personal, gaya komunikasi, serta arah akademik-karier yang jauh lebih akurat melalui asesmen online SIAP.
            </p>

            <div class="mt-5 flex flex-wrap gap-3">
                @if($psychoAssessment)
                    <a href="{{ $psychoAttempt ? route('siap.results', $psychoAttempt) : route('siap.intro', $psychoAssessment) }}"
                        class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-[#E50000] px-5 py-3 text-sm font-semibold text-white transition hover:bg-red-700">
                        <span>{{ $psychoAttempt ? 'Bandingkan dengan Hasil Psycho Geometric' : 'Uji Faktual lewat Psycho Geometric Test' }}</span>
                        <x-icon name="arrowRight" class="h-4 w-4" />
                    </a>
                @endif

                @if($miAssessment)
                    <a href="{{ $miAttempt ? route('siap.results', $miAttempt) : route('siap.intro', $miAssessment) }}"
                        class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-stone-300 bg-white px-5 py-3 text-sm font-semibold text-[#292C33] transition hover:bg-stone-50">
                        <span>{{ $miAttempt ? 'Lihat Hasil Multiple Intelligence' : 'Lanjut ke Multiple Intelligence Test' }}</span>
                    </a>
                @endif
            </div>

            @if($order->redeem_code)
                <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-blue-200 bg-blue-50/70 px-4 py-3 text-xs text-blue-900">
                    <span>
                        Untuk pemindaian <strong>10 jari penuh</strong> dengan sensor optik di mitra resmi 1Langkah, tunjukkan kode redeem:
                        <strong class="font-mono text-sm">{{ $order->redeem_code }}</strong>
                    </span>
                    <a href="{{ route('siap.order.success', $order) }}" class="font-semibold underline hover:text-blue-700">
                        Detail Pesanan &rarr;
                    </a>
                </div>
            @endif
        </div>
    </section>
</div>

<script id="super-finger-config" type="application/json">@json($scannerConfig)</script>
@endsection

@push('scripts')
    @vite(['resources/js/super-finger.js'])
@endpush
