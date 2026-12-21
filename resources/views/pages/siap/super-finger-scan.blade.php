@extends('layouts.app', ['activePage' => 'siap.index'])

@section('title', 'Pemindai Super Finger — SIAP 1Langkah')
@section('header_title', 'Pemindai Super Finger')

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $englishFingerNames = [
        'thumb_right' => 'Right Thumb',
        'index_right' => 'Right Index',
        'middle_right' => 'Right Middle',
        'ring_right' => 'Right Ring',
        'pinky_right' => 'Right Pinky',
        'thumb_left' => 'Left Thumb',
        'index_left' => 'Left Index',
        'middle_left' => 'Left Middle',
        'ring_left' => 'Left Ring',
        'pinky_left' => 'Left Pinky',
    ];

    $fingersConfig = [];
    foreach ($fingerLabels as $fKey => $fLabel) {
        $fingersConfig[] = [
            'key' => $fKey,
            'label' => $isEn ? ($englishFingerNames[$fKey] ?? $fLabel) : $fLabel,
        ];
    }

    $sfI18n = [
        'stopCommand' => $isEn ? 'STOP' : 'BERHENTI',
        'startBtn' => $isEn ? 'Start 10-Finger Capture' : 'Mulai Pengambilan 10 Sidik Jari',
        'captureBtn' => $isEn ? 'Scan Now' : 'Ambil Foto Jari',
        'nativeCameraBtn' => $isEn ? 'Phone Camera App' : 'Kamera Bawaan HP',
        'retakeBtn' => $isEn ? 'Retake' : 'Ulangi',
        'acceptNextBtn' => $isEn ? 'Use & Next' : 'Pakai & Lanjut',
        'acceptReviewBtn' => $isEn ? 'Use & Return to Review' : 'Pakai & Kembali ke Review',
        'reviewBtn' => $isEn ? 'View Detail Review' : 'Lihat Detail Review',
        'smokeWarningDefault' => $isEn
            ? 'Tip: Keep your finger bright, steady, and in sharp focus so the ridges trace as clearly as possible. You can still take the photo anytime.'
            : 'Peringatan: Pastikan jari terang, tenang, dan fokus sejelas mungkin agar garis sidik jari tertangkap optimal. Kamu tetap bisa mengambil foto kapan saja.',
        'smokeWarningDim' => $isEn
            ? 'Lighting looks dim — try turning on the flash or moving closer to a light source, or use the Phone Camera App for sharper macro focus.'
            : 'Pencahayaan terlihat agak redup — coba nyalakan lampu kilat, cari cahaya lebih terang, atau gunakan Kamera Bawaan HP untuk fokus makro lebih tajam.',
        'smokeWarningSoft' => $isEn
            ? 'Focus looks a bit soft — hold slightly further back or use your Phone Camera App. You can still capture now; ridges will be enhanced automatically.'
            : 'Fokus terlihat agak lembut — atur jarak sedikit atau gunakan Kamera Bawaan HP. Kamu tetap bisa memotret sekarang; garis alur akan diperjelas otomatis.',
        'smokeWarningGood' => $isEn
            ? 'Lighting & focus look clear — tap Scan Now when your finger is framed.'
            : 'Cahaya & fokus terlihat cukup jelas — tekan Ambil Foto Jari saat posisi jari sudah pas.',
        'enhancedNote' => $isEn
            ? 'Macro focus looked soft — subtle ridge enhancement applied automatically.'
            : 'Fokus makro agak lembut — garis sidik jari diperjelas secara otomatis.',
        'detailReviewTitle' => $isEn ? 'Detail Review' : 'Detail Review',
        'previewSectionTitle' => $isEn ? 'Fingerprint Preview' : 'Preview Sidik Jari',
        'backBtn' => $isEn ? 'Back' : 'Kembali',
        'resetAllBtn' => $isEn ? 'Retake All' : 'Ulangi Semua',
        'generateReportBtn' => $isEn ? 'Generate Report' : 'Generate Report',
        'scanStep1' => $isEn ? 'Aligning all 10 grayscale fingerprint maps...' : 'Menyelaraskan 10 peta sidik jari grayscale...',
        'scanStep2' => $isEn ? 'Tracing ridge contours & nodal intersections...' : 'Memetakan kontur garis & titik nodal sidik jari...',
        'scanStep3' => $isEn ? 'Compiling your initial potential profile...' : 'Menyusun indikasi awal profil potensimu...',
        'missingFingers' => $isEn ? 'Please capture all 10 fingers before generating the report.' : 'Silakan lengkapi foto ke-10 jari sebelum membuat laporan.',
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
        'fingers' => $fingersConfig,
        'i18n' => $sfI18n,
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
        <span class="font-semibold text-stone-800">Pemindaian 10 Sidik Jari</span>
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
                    Pemindai Super Finger membutuhkan kamera belakang smartphone untuk mengambil foto ke-10 sidik jari secara manual dengan hasil paling jelas.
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
                        <span>Setelah selesai memindai ke-10 jari di HP, muat ulang halaman ini untuk melihat hasilnya.</span>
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
                            Sedang menguji di laptop? Lewati pembatasan khusus HP untuk mencoba alur pengambilan 10 sidik jari &amp; halaman Detail Review.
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

    <!-- 2. Mobile 10-Finger Scanner Shell -->
    <div id="sf-mobile-shell" class="hidden space-y-6">
        <!-- 2A. Intro & Conditional Birth Date Input -->
        <section id="sf-mobile-start" class="rounded-3xl border border-stone-200 bg-white p-6 shadow-sm md:p-8">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-[#B91C1C]">
                LANGKAH 1 · SIAPKAN 10 JARI
            </span>
            <h2 class="mt-3 font-display text-xl font-semibold text-[#292C33]">
                Ambil Foto Ke-10 Sidik Jarimu
            </h2>
            <p class="mt-1.5 text-sm leading-6 text-slate-600">
                Kamu akan memotret seluruh 10 jari (kanan &amp; kiri) secara manual, meninjau versi hitam-putih bergaris di layar <strong>Detail Review</strong>, lalu membuat laporan. Seluruh foto diproses 100% di HP kamu dan tidak pernah diunggah ke server.
            </p>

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

            <div class="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-5">
                @foreach($fingersConfig as $idx => $item)
                    <div class="rounded-xl border border-stone-200/80 bg-stone-50 px-3 py-2 text-center text-[11px] font-semibold text-stone-700">
                        <span class="mr-1 text-stone-400">{{ $idx + 1 }}.</span>{{ $item['label'] }}
                    </div>
                @endforeach
            </div>

            <div class="mt-5 rounded-2xl bg-[#EAF1F8] p-4 text-xs leading-6 text-slate-700">
                <strong class="text-[#292C33]">Tips hasil paling tajam:</strong> Gunakan ruangan terang atau aktifkan lampu kilat. Jika fokus kamera web kurang tajam, kamu juga bisa memilih tombol <strong>Kamera Bawaan HP</strong> agar lensa makro bawaan HP aktif otomatis.
            </div>

            <button type="button" id="sf-start-download-btn"
                class="mt-6 flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#E50000] px-6 py-3 text-sm font-semibold text-white transition hover:bg-red-700">
                <span>{{ $sfI18n['startBtn'] }}</span>
                <x-icon name="arrowRight" class="h-4 w-4" />
            </button>

            @if(! empty($canUseTestBypass))
                <button type="button" id="sf-local-simulate-all-start-btn"
                    class="mt-3 flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-xl border border-amber-400 bg-amber-50 px-5 py-2.5 text-xs font-bold text-amber-900 transition hover:bg-amber-100">
                    Simulasi Langsung 10 Jari &rarr; Detail Review (Dev)
                </button>
            @endif
        </section>

        <!-- 2B. Manual 10-Finger Camera & Single Preview Stage -->
        <section id="sf-camera-panel" class="hidden rounded-3xl border border-stone-800 bg-[#111317] p-4 text-white shadow-xl md:p-6">
            <!-- Top Finger Progress Header -->
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span id="sf-selected-finger-badge" class="rounded-full bg-white/10 px-3 py-1 text-xs font-bold text-white">
                        Jempol Kanan
                    </span>
                    <span id="sf-finger-progress-count" class="rounded-full bg-emerald-500/20 px-2.5 py-1 text-[11px] font-bold tabular-nums text-emerald-300">
                        0 / 10
                    </span>
                </div>
                <button type="button" id="sf-torch-btn"
                    class="hidden cursor-pointer rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold text-white transition">
                    Lampu Kilat
                </button>
            </div>

            <!-- Compact 10-Finger Stepper Strip -->
            <div id="sf-finger-stepper" class="mb-3 grid grid-cols-10 gap-1"></div>

            <!-- Non-Blocking Smoke Clarity Warning (ALWAYS warns, NEVER stops capture) -->
            <div id="sf-smoke-warning" class="mb-3 flex items-start gap-2 rounded-2xl border border-amber-400/35 bg-amber-500/15 px-3.5 py-2.5 text-xs leading-5 text-amber-100 backdrop-blur-sm">
                <span class="mt-0.5 text-sm leading-none" aria-hidden="true">⚠</span>
                <span id="sf-smoke-warning-text">{{ $sfI18n['smokeWarningDefault'] }}</span>
            </div>

            <!-- Live Camera Viewport -->
            <div id="sf-camera-viewport" class="relative mx-auto aspect-square w-full max-w-sm overflow-hidden rounded-2xl bg-black">
                <video id="sf-video" playsinline autoplay muted class="h-full w-full object-cover"></video>

                <!-- Anatomical Finger Trace Frame Guide (5 unique silhouettes, mirrored for left hand) -->
                <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <svg id="sf-finger-trace-svg" viewBox="0 0 240 240" data-finger-type="thumb" data-finger-side="right" class="h-full w-full">
                        <g id="sf-finger-trace-group">
                            <path id="sf-finger-trace-shadow"
                                d="M 58 244 C 54 198, 56 154, 65 112 C 74 72, 92 48, 124 46 C 156 44, 178 68, 184 108 C 190 144, 186 184, 174 244"
                                fill="none" stroke="rgba(0,0,0,0.45)" stroke-width="6" stroke-linecap="round" stroke-linejoin="round" />
                            <path id="sf-finger-trace-outline"
                                d="M 58 244 C 54 198, 56 154, 65 112 C 74 72, 92 48, 124 46 C 156 44, 178 68, 184 108 C 190 144, 186 184, 174 244"
                                fill="rgba(255,255,255,0.04)" stroke="rgba(255,255,255,0.88)" stroke-width="2.5" stroke-dasharray="7 5" stroke-linecap="round" stroke-linejoin="round" />
                            <path id="sf-finger-trace-crease"
                                d="M 70 166 Q 123 180 178 160"
                                fill="none" stroke="rgba(255,255,255,0.45)" stroke-width="1.6" stroke-dasharray="4 4" stroke-linecap="round" />
                            <g id="sf-finger-trace-ridges" fill="none" stroke="rgba(255,255,255,0.34)" stroke-width="1.35" stroke-linecap="round">
                                <path d="M 94 128 C 94 86, 152 84, 154 126" />
                                <path d="M 106 126 C 106 98, 140 97, 142 124" />
                                <path d="M 118 122 C 118 110, 129 110, 130 120" />
                            </g>
                        </g>
                    </svg>
                </div>

                <!-- Shutter Flash -->
                <div id="sf-shutter-flash" class="pointer-events-none absolute inset-0 bg-white opacity-0"></div>
            </div>

            <!-- Instant Captured Grayscale Sketch Preview (shown right after taking photo) -->
            <div id="sf-single-preview" class="hidden space-y-3">
                <div class="mx-auto aspect-square w-full max-w-sm overflow-hidden rounded-2xl border border-white/20 bg-stone-200">
                    <img id="sf-single-preview-img" src="" alt="Preview Sidik Jari" class="h-full w-full object-cover">
                </div>
                <p id="sf-single-enhanced-note" class="hidden text-center text-[11px] font-medium text-amber-200">
                    {{ $sfI18n['enhancedNote'] }}
                </p>
                <div class="flex flex-wrap gap-2.5">
                    <button type="button" id="sf-single-retake-btn"
                        class="min-h-12 flex-1 cursor-pointer rounded-xl bg-stone-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-stone-500">
                        {{ $sfI18n['retakeBtn'] }}
                    </button>
                    <button type="button" id="sf-single-accept-btn"
                        class="min-h-12 flex-1 cursor-pointer rounded-xl bg-white px-4 py-3 text-sm font-bold text-[#1D4ED8] transition hover:bg-stone-100">
                        {{ $sfI18n['acceptNextBtn'] }}
                    </button>
                </div>
            </div>

            <!-- Fallback info if live stream unavailable (e.g. HTTP) -->
            <div id="sf-camera-fallback-banner" class="mt-3 hidden rounded-2xl border border-amber-400/40 bg-amber-950/60 p-3.5 text-xs leading-5 text-amber-100">
                <p id="sf-camera-fallback-msg"></p>
            </div>

            <!-- Manual Capture Controls (NEVER disabled by clarity warnings) -->
            <div id="sf-capture-controls" class="mt-4 space-y-2.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <button type="button" id="sf-manual-capture-btn"
                        class="min-h-12 flex-1 cursor-pointer rounded-xl bg-[#E50000] px-5 py-3 text-sm font-bold text-white transition hover:bg-red-700">
                        {{ $sfI18n['captureBtn'] }}
                    </button>
                    <label id="sf-file-fallback-label" for="sf-file-fallback"
                        class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border border-white/25 bg-white/10 px-4 py-3 text-xs font-semibold text-white transition hover:bg-white/20">
                        {{ $sfI18n['nativeCameraBtn'] }}
                    </label>
                    <input id="sf-file-fallback" type="file" accept="image/*" capture="environment" class="hidden">
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="sf-go-review-btn"
                        class="hidden min-h-11 flex-1 cursor-pointer rounded-xl border border-emerald-400/50 bg-emerald-500/20 px-4 py-2 text-xs font-bold text-emerald-200 hover:bg-emerald-500/30">
                        {{ $sfI18n['reviewBtn'] }}
                    </button>
                    @if(! empty($canUseTestBypass))
                        <button type="button" id="sf-local-simulate-finger-btn"
                            class="min-h-10 cursor-pointer rounded-xl border border-amber-400/50 bg-amber-500/20 px-3.5 py-2 text-xs font-semibold text-amber-200 hover:bg-amber-500/30">
                            Simulasi Foto Jari (Local)
                        </button>
                        <button type="button" id="sf-local-simulate-all-btn"
                            class="min-h-10 cursor-pointer rounded-xl border border-amber-400/50 bg-amber-500/20 px-3.5 py-2 text-xs font-semibold text-amber-200 hover:bg-amber-500/30">
                            Simulasi 10 Jari (Dev)
                        </button>
                    @endif
                </div>
            </div>
        </section>

        <!-- 2C. Detail Review Screen (Matches Client Screenshot!) -->
        <section id="sf-review-panel" class="hidden rounded-3xl bg-[#0B0D11] p-5 text-white shadow-2xl sm:p-6">
            <div class="mb-4 flex items-center justify-between">
                <button type="button" id="sf-review-top-back-btn" aria-label="Back"
                    class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20">
                    &larr;
                </button>
                <h2 class="font-display text-lg font-semibold tracking-tight text-white">
                    {{ $sfI18n['detailReviewTitle'] }}
                </h2>
                <span class="w-9"></span>
            </div>

            <div class="rounded-3xl bg-[#1F2125] p-4 sm:p-5">
                <h3 class="mb-4 text-base font-bold text-white">{{ $sfI18n['previewSectionTitle'] }}</h3>

                <!-- 3-Column Rounded Grayscale Thumbnail Grid with Ulangi Button Under Each -->
                <div id="sf-review-grid" class="grid grid-cols-3 gap-x-3 gap-y-4 sm:gap-x-4 sm:gap-y-5"></div>
            </div>

            <div class="mt-5 space-y-3">
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" id="sf-review-back-btn"
                        class="min-h-12 cursor-pointer rounded-full bg-[#A8AEB8] px-5 py-3 text-sm font-bold text-[#1D4ED8] transition hover:bg-stone-300">
                        {{ $sfI18n['backBtn'] }}
                    </button>
                    <button type="button" id="sf-review-reset-btn"
                        class="min-h-12 cursor-pointer rounded-full bg-[#EF4444] px-5 py-3 text-sm font-bold text-white transition hover:bg-red-600">
                        {{ $sfI18n['resetAllBtn'] }}
                    </button>
                </div>

                <button type="button" id="sf-generate-report-btn"
                    class="min-h-13 w-full cursor-pointer rounded-full bg-white px-6 py-3.5 text-sm font-bold text-[#1D4ED8] shadow-md transition hover:bg-stone-100">
                    {{ $sfI18n['generateReportBtn'] }}
                </button>
                <p id="sf-review-error" class="hidden text-center text-xs font-semibold text-red-400"></p>
            </div>
        </section>

        <!-- 2D. Report Generation Scanning Animation Stage -->
        <section id="sf-scan-stage" class="hidden rounded-3xl border border-stone-800 bg-[#0B1120] p-5 text-white shadow-xl md:p-7">
            <div class="mb-4 flex items-center justify-between">
                <span class="text-xs font-bold tracking-widest text-cyan-300">MEMPROSES 10 SIDIK JARI</span>
                <span id="sf-scan-percent-label" class="font-display text-lg font-bold tabular-nums text-cyan-300">0%</span>
            </div>

            <div class="relative mx-auto aspect-square w-full max-w-[280px] overflow-hidden rounded-2xl border border-cyan-500/40 bg-stone-200">
                <img id="sf-scan-cycle-img" src="" alt="Scanning Fingerprint" class="h-full w-full object-cover grayscale contrast-125">

                <!-- Live Scanning Laser Sweep -->
                <div id="sf-live-laser-bar" class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-cyan-300 shadow-[0_0_18px_4px_rgba(56,239,245,0.9)]"></div>
                <div id="sf-hold-overlay" class="hidden"></div>
            </div>

            <div class="mx-auto mt-5 max-w-md space-y-2.5">
                <p id="sf-scan-step-label" class="text-center text-sm font-medium text-cyan-100">
                    {{ $sfI18n['scanStep1'] }}
                </p>
                <div class="h-2.5 w-full overflow-hidden rounded-full bg-white/10">
                    <div id="sf-scan-progress-bar" class="h-full w-0 rounded-full bg-gradient-to-r from-cyan-400 to-[#E50000]"></div>
                </div>
            </div>
        </section>
    </div>

    <!-- 3. Analysis Result Panel (Hidden Birth-Date Formula, Factual Test CTAs) -->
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
                    Pindai Ulang 10 Jari
                </button>
            </div>

            <p id="sf-res-summary" class="mt-5 text-sm leading-7 text-slate-700"></p>

            <!-- Visual Metrics -->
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
                <h3 class="font-display text-base font-semibold text-[#292C33]">Indikasi 3 Kekuatan Utama Awal</h3>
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
                        <h3 class="font-semibold text-[#292C33]">Gaya Komunikasi</h3>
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
                Pemindaian sidik jari lewat kamera HP hanyalah gambaran awal. Uji kecocokannya dan dapatkan pemetaan kekuatan personal, gaya komunikasi, serta arah akademik-karier yang lebih faktual melalui asesmen online SIAP.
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
