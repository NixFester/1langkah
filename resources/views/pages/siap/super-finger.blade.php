@extends('layouts.siap', ['activePage' => 'siap.super-finger'])

@section('title', 'Super Finger — SIAP 1Langkah')
@section('header_title', 'Super Finger')

@section('content')
<div class="mx-auto max-w-[1400px] px-1 pb-12 sm:px-2">
    <x-flash-messages />

    <!-- Breadcrumb -->
    <div class="mb-6 flex items-center gap-2 text-xs text-slate-600">
        <a href="{{ route('siap.index') }}" class="inline-flex items-center gap-1.5 hover:text-[#E50000]">
            <x-icon name="grid" class="h-3.5 w-3.5" />
            <span>SIAP</span>
        </a>
        <span class="px-1 text-stone-400">/</span>
        <span class="font-semibold text-stone-800">Super Finger</span>
    </div>

    <!-- Hero -->
    <section class="grid items-center gap-6 rounded-3xl bg-[#EAF1F8] p-7 md:grid-cols-2 md:p-10">
        <div>
            <h1 class="my-4 font-display text-3xl font-semibold leading-tight text-[#292C33]">
                Setiap Sidik Jari Punya Cerita.<br>Kenali Potensi Hebatmu!
            </h1>
            <p class="text-sm leading-7 text-slate-600">
                Super Finger adalah bagian dari SIAP 1Langkah. Eksplorasi kecenderungan potensi dasar melalui analisis sidik jari, sebagai salah satu referensi untuk mengenali diri.
            </p>
        </div>
        <div class="py-6 md:scale-110">
            <x-siap.finger-art />
        </div>
    </section>

    <!-- Dua pendekatan -->
    <h2 class="mb-4 mt-8 font-display text-xl font-semibold text-[#292C33]">Dua pendekatan, saling melengkapi</h2>
    <div class="grid gap-4 md:grid-cols-2">
        <div class="rounded-2xl border border-stone-200/80 bg-white p-6">
            <h3 class="font-semibold text-[#292C33]">Super Finger (Analisis Sidik Jari)</h3>
            <p class="mt-2 text-sm leading-6 text-slate-600">
                Eksplorasi kecenderungan potensi dasar melalui asesmen sidik jari di lokasi mitra resmi 1Langkah.
            </p>
        </div>
        <div class="rounded-2xl border border-stone-200/80 bg-white p-6">
            <h3 class="font-semibold text-[#292C33]">Asesmen Online SIAP</h3>
            <p class="mt-2 text-sm leading-6 text-slate-600">
                Kenali kecerdasan dan pola perilaku yang berkembang melalui pengalaman, lingkungan, pola asuh, dan pergaulan lewat Multiple Intelligence Test &amp; Psycho Geometric Test.
            </p>
        </div>
    </div>

    <!-- Local Dev Testing Shortcut (only rendered when APP_ENV=local) -->
    @if(! empty($isLocalDev))
        <div class="mt-7 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-dashed border-amber-400 bg-amber-50/90 p-5">
            <div class="max-w-2xl">
                <span class="inline-flex items-center rounded-full bg-amber-200/80 px-2.5 py-0.5 text-[11px] font-bold tracking-wider text-amber-900">
                    LOCAL DEV (APP_ENV=local)
                </span>
                <p class="mt-1.5 text-sm font-medium text-amber-950">
                    Uji fitur pemindai kamera Super Finger langsung di lingkungan lokal tanpa proses checkout.
                </p>
            </div>
            <a href="{{ route('siap.super-finger.local-demo') }}"
                class="inline-flex min-h-11 items-center justify-center rounded-xl bg-amber-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-amber-700">
                Uji Scanner Tanpa Checkout
            </a>
        </div>
    @endif

    <!-- Interactive Smartphone Scanner (Paid Gate) -->
    @if($paidSuperFingerOrder)
        <div class="mt-7 flex flex-wrap items-center justify-between gap-5 rounded-3xl border border-emerald-200 bg-emerald-50/70 p-6 shadow-sm">
            <div class="max-w-2xl">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">
                    <x-icon name="check" class="h-3.5 w-3.5" />
                    PEMINDAI KAMERA HP TERBUKA
                </span>
                <h3 class="mt-2.5 font-display text-xl font-semibold text-[#292C33]">
                    Pindai Jari Langsung dari Kamera HP Kamu
                </h3>
                <p class="mt-1.5 text-sm leading-6 text-slate-700">
                    @if($paidSuperFingerOrder->hasSuperFingerResult())
                        Hasil terakhir terdeteksi: <strong>{{ $paidSuperFingerOrder->super_finger_result['pattern_name'] ?? 'Profil Potensi Dasar' }}</strong>. Kamu bisa melihat ulang hasilnya atau memindai jari lain lewat smartphone.
                    @else
                        Akses pemindaian interaktif sudah aktif untuk pesananmu. Buka pemindai lewat smartphone untuk mendeteksi alur permukaan jari dan melihat indikasi awal potensi dasar kecerdasanmu.
                    @endif
                </p>
            </div>
            <a href="{{ route('siap.super-finger.scan', $paidSuperFingerOrder) }}"
                class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-6 py-3 text-sm font-semibold text-white transition hover:bg-emerald-800">
                <span>{{ $paidSuperFingerOrder->hasSuperFingerResult() ? 'Lihat Hasil & Pindai Lagi' : 'Buka Pemindai Super Finger' }}</span>
                <x-icon name="arrowRight" class="h-4 w-4" />
            </a>
        </div>
    @else
        <div class="mt-7 flex flex-wrap items-center justify-between gap-5 rounded-3xl border border-stone-200 bg-stone-50 p-6">
            <div class="max-w-2xl">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-stone-200 px-3 py-1 text-xs font-bold text-stone-700">
                    FITUR KAMERA HP · TERKUNCI SEBELUM CHECKOUT
                </span>
                <h3 class="mt-2.5 font-display text-xl font-semibold text-[#292C33]">
                    Pemindai Alur Jari Interaktif di Smartphone
                </h3>
                <p class="mt-1.5 text-sm leading-6 text-slate-600">
                    Setelah membeli Super Finger atau Paket Lengkap SIAP, kamu langsung mendapatkan akses pemindaian kamera HP untuk melihat indikasi awal potensi dasar kecerdasanmu sebelum datang ke mitra resmi 1Langkah.
                </p>
            </div>
            <a href="{{ route('siap.checkout', 'super_finger') }}"
                class="inline-flex min-h-11 items-center justify-center rounded-xl border border-stone-300 bg-white px-5 py-2.5 text-sm font-semibold text-[#292C33] transition hover:bg-stone-100">
                Buka Akses lewat Checkout
            </a>
        </div>
    @endif

    <!-- Pricing CTA Card -->
    <div class="mt-7 flex flex-wrap items-center justify-between gap-6 rounded-2xl border border-red-200 bg-white p-7 shadow-sm">
        <div>
            <span class="text-xs font-bold text-red-600">PROMO SPESIAL</span>
            <h3 class="my-2 text-3xl font-bold text-red-600">
                Rp{{ number_format($pricing['super_finger_promo'], 0, ',', '.') }}
                <span class="text-sm font-normal text-slate-500 line-through">Rp{{ number_format($pricing['super_finger_normal'], 0, ',', '.') }}</span>
            </h3>
            <p class="text-sm text-slate-600">
                Kode redeem diterbitkan otomatis setelah pembayaran · Tes di lokasi mitra resmi 1Langkah
            </p>
        </div>
        <a href="{{ route('siap.checkout', 'super_finger') }}"
            class="inline-flex min-h-12 items-center justify-center rounded-xl bg-[#E50000] px-6 py-3 text-sm font-semibold text-white transition hover:-translate-y-0.5 hover:bg-red-700">
            Beli Sekarang – Rp{{ number_format($pricing['super_finger_promo'], 0, ',', '.') }}
        </a>
    </div>

    <!-- Paket Lengkap SIAP Bundle -->
    <x-siap.bundle-card :bundle-price="$pricing['bundle_price']" />
</div>
@endsection
