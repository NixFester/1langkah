@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', __('app.siap_sim_accounts_menu') . ' — Admin SIAP')

@section('content')
    <div x-data="siapSimAccountManager(@js($prefill))">
        <!-- Header -->
        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-[var(--brand)]">QR Login Simulasi · Bypass Pembayaran</p>
                <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">{{ __('app.siap_sim_accounts_menu') }}</h1>
                <p class="mt-1 max-w-2xl text-sm text-slate-500">
                    Buat akun simulasi siswa dengan data awal yang dapat diedit sebelum disimpan. Pindai QR code untuk langsung login otomatis ke 1Langkah atau SIAP tanpa pembayaran, dan hapus kapan saja setelah selesai digunakan.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.siap.pusat.dashboard') }}" class="btn-secondary">
                    ← Dashboard Pusat
                </a>
                <a href="{{ route('admin.siap.index') }}" class="btn-secondary">
                    B2C &amp; Super Finger
                </a>
            </div>
        </div>

        @if (session('success'))
            <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</div>
        @endif

        <!-- KPI Summary -->
        <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="card min-w-0 p-4 sm:p-5">
                <p class="text-xs text-slate-500">Total Akun Simulasi</p>
                <b class="mt-1 block text-2xl text-[var(--ink)]">{{ number_format($stats['total'], 0, ',', '.') }}</b>
                <p class="mt-2 text-[10px] text-slate-400">Aktif dengan bypass bayar</p>
            </div>
            <div class="card min-w-0 p-4 sm:p-5">
                <p class="text-xs text-slate-500">Tujuan Portal SIAP</p>
                <b class="mt-1 block text-2xl text-[var(--brand)]">{{ number_format($stats['siap_target'], 0, ',', '.') }}</b>
                <p class="mt-2 text-[10px] text-slate-400">Redirect ke Portal SIAP</p>
            </div>
            <div class="card min-w-0 p-4 sm:p-5">
                <p class="text-xs text-slate-500">Tujuan Dashboard 1Langkah</p>
                <b class="mt-1 block text-2xl text-[var(--ink)]">{{ number_format($stats['dashboard_target'], 0, ',', '.') }}</b>
                <p class="mt-2 text-[10px] text-slate-400">Redirect ke 1Langkah</p>
            </div>
            <div class="card min-w-0 p-4 sm:p-5">
                <p class="text-xs text-slate-500">Total Scan QR</p>
                <b class="mt-1 block text-2xl text-[var(--ink)]">{{ number_format($stats['total_scans'], 0, ',', '.') }}</b>
                <p class="mt-2 text-[10px] text-slate-400">Akumulasi auto-login</p>
            </div>
        </div>

        <!-- Creation Form -->
        <section class="card mb-6 p-5 sm:p-6">
            <div class="flex flex-col justify-between gap-3 border-b border-slate-100 pb-4 sm:flex-row sm:items-center">
                <div>
                    <h2 class="section-title">Buat Akun &amp; QR Simulasi Baru</h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Seluruh kolom sudah terisi otomatis. Ubah label, nama, email, atau biodata sesuai kebutuhan sebelum menekan buat.
                    </p>
                </div>
                <button type="button" @click="regeneratePrefill()" class="btn-secondary shrink-0">
                    Acak Ulang Data
                </button>
            </div>

            <form action="{{ route($storeRoute) }}" method="POST" class="mt-5 space-y-5">
                @csrf

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="sim-label" class="label">
                            Label / Nama Kartu QR <span class="text-red-500">*</span>
                        </label>
                        <input id="sim-label" type="text" name="label" required
                               value="{{ old('label', $prefill['label']) }}"
                               x-model="form.label"
                               class="input">
                    </div>

                    <div>
                        <label for="sim-redirect-target" class="label">
                            Tujuan Setelah Scan QR <span class="text-red-500">*</span>
                        </label>
                        <select id="sim-redirect-target" name="redirect_target" required
                                x-model="form.redirect_target"
                                class="input">
                            <option value="dashboard" {{ old('redirect_target', $prefill['redirect_target']) === 'dashboard' ? 'selected' : '' }}>
                                Dashboard 1Langkah (1langkah.com)
                            </option>
                            <option value="siap" {{ old('redirect_target', $prefill['redirect_target']) === 'siap' ? 'selected' : '' }}>
                                Portal SIAP (siap.1langkah.com)
                            </option>
                        </select>
                    </div>

                    <div>
                        <label for="sim-name" class="label">
                            Nama Lengkap Peserta <span class="text-red-500">*</span>
                        </label>
                        <input id="sim-name" type="text" name="name" required
                               value="{{ old('name', $prefill['name']) }}"
                               x-model="form.name"
                               class="input">
                    </div>

                    <div>
                        <label for="sim-email" class="label">
                            Email Google (@gmail.com) <span class="text-red-500">*</span>
                        </label>
                        <input id="sim-email" type="email" name="email" required
                               value="{{ old('email', $prefill['email']) }}"
                               x-model="form.email"
                               class="input">
                    </div>

                    <div>
                        <label for="sim-phone" class="label">
                            Nomor WhatsApp <span class="text-red-500">*</span>
                        </label>
                        <input id="sim-phone" type="text" name="phone" required
                               value="{{ old('phone', $prefill['phone']) }}"
                               x-model="form.phone"
                               class="input">
                    </div>

                    <div>
                        <label for="sim-birth-place" class="label">
                            Tempat Lahir <span class="text-red-500">*</span>
                        </label>
                        <input id="sim-birth-place" type="text" name="birth_place" required
                               value="{{ old('birth_place', $prefill['birth_place']) }}"
                               x-model="form.birth_place"
                               class="input">
                    </div>

                    <div>
                        <label for="sim-birth-date" class="label">
                            Tanggal Lahir <span class="text-red-500">*</span>
                        </label>
                        <input id="sim-birth-date" type="date" name="birth_date" required max="{{ now()->format('Y-m-d') }}"
                               value="{{ old('birth_date', $prefill['birth_date']) }}"
                               x-model="form.birth_date"
                               class="input">
                    </div>

                    <div class="md:col-span-2">
                        <label for="sim-address" class="label">
                            Alamat <span class="text-red-500">*</span>
                        </label>
                        <input id="sim-address" type="text" name="address" required
                               value="{{ old('address', $prefill['address']) }}"
                               x-model="form.address"
                               class="input">
                    </div>

                    <div class="md:col-span-2">
                        <label for="sim-purpose" class="label">
                            Tujuan / Catatan
                        </label>
                        <input id="sim-purpose" type="text" name="purpose"
                               value="{{ old('purpose', $prefill['purpose']) }}"
                               x-model="form.purpose"
                               class="input">
                    </div>
                </div>

                <div class="flex flex-col justify-between gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center">
                    <p class="text-xs font-medium text-emerald-700">
                        Akun otomatis mendapat bypass semua pembayaran (Kursus, Bootcamp, Event, Mentoring, Quiz, &amp; SIAP).
                    </p>
                    <button type="submit" class="btn-primary shrink-0">
                        + Buat Akun &amp; QR Simulasi
                    </button>
                </div>
            </form>
        </section>

        <!-- QR Accounts List -->
        <section class="space-y-4">
            <div>
                <h2 class="section-title">Daftar Akun Simulasi QR ({{ $accounts->count() }})</h2>
                <p class="mt-1 text-xs text-slate-500">
                    Pindai QR dengan kamera HP untuk langsung login ke akun simulasi tanpa memasukkan password atau melakukan pembayaran.
                </p>
            </div>

            @if($accounts->isEmpty())
                <div class="card p-10 text-center">
                    <div class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <rect x="3" y="3" width="7" height="7" rx="1"/>
                            <rect x="14" y="3" width="7" height="7" rx="1"/>
                            <rect x="3" y="14" width="7" height="7" rx="1"/>
                            <path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 17h4v4h-4z"/>
                        </svg>
                    </div>
                    <h3 class="mt-3 text-base font-bold text-[var(--ink)]">Belum Ada Akun Simulasi QR</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Gunakan formulir di atas untuk membuat akun simulasi beserta QR login instan.
                    </p>
                </div>
            @else
                <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
                    @foreach($accounts as $account)
                        @php
                            $isNewlyCreated = (int) session('created_account_id') === (int) $account->id;
                            $qrUrl = $account->qrLoginUrl();
                            $canvasId = 'qr-account-' . $account->id;
                            $downloadName = \Illuminate\Support\Str::slug($account->label ?: 'siap-simulasi') . '-qr.png';
                        @endphp
                        <article class="card flex flex-col gap-5 p-5 sm:flex-row {{ $isNewlyCreated ? '!border-emerald-300 ring-2 ring-emerald-100' : '' }}">
                            <!-- QR Column -->
                            <div class="flex shrink-0 flex-col items-center justify-center rounded-xl border border-slate-200 bg-slate-50 p-4">
                                <div class="rounded-lg border border-slate-100 bg-white p-2 shadow-sm">
                                    <canvas id="{{ $canvasId }}"
                                            data-siap-qr-url="{{ $qrUrl }}"
                                            data-siap-qr-size="168"
                                            width="168"
                                            height="168"
                                            class="block"></canvas>
                                </div>
                                <button type="button"
                                        @click="openQrModal(@js($account->label), @js($account->user?->name ?? ''), @js($qrUrl))"
                                        class="mt-3 text-xs font-bold text-[var(--brand)] hover:underline">
                                    Perbesar QR
                                </button>
                            </div>

                            <!-- Info & Actions Column -->
                            <div class="flex min-w-0 flex-1 flex-col justify-between gap-4">
                                <div class="space-y-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="badge badge-green">Bypass Semua Pembayaran</span>
                                        <span class="badge badge-slate">
                                            {{ $account->redirect_target === \App\Models\SiapSimulationAccount::TARGET_DASHBOARD ? 'Tujuan: Dashboard 1Langkah' : 'Tujuan: Portal SIAP' }}
                                        </span>
                                        @if($isNewlyCreated)
                                            <span class="badge badge-amber">Baru Dibuat</span>
                                        @endif
                                    </div>

                                    <div>
                                        <h3 class="truncate text-lg font-bold text-[var(--ink)]">{{ $account->label }}</h3>
                                        <p class="text-sm font-medium text-slate-600">{{ $account->user?->name ?? '-' }}</p>
                                    </div>

                                    <dl class="space-y-1.5 text-xs text-slate-600">
                                        <div class="flex items-center justify-between gap-2">
                                            <dt class="text-slate-400">Email</dt>
                                            <dd class="truncate font-medium text-[var(--ink)]">{{ $account->user?->email ?? '-' }}</dd>
                                        </div>
                                        <div class="flex items-center justify-between gap-2">
                                            <dt class="text-slate-400">WhatsApp</dt>
                                            <dd class="font-medium text-[var(--ink)]">{{ $account->user?->phone ?? '-' }}</dd>
                                        </div>
                                        <div class="flex items-center justify-between gap-2">
                                            <dt class="text-slate-400">Tgl Lahir</dt>
                                            <dd class="font-medium text-[var(--ink)]">{{ $account->user?->birth_date?->format('d M Y') ?? '-' }}</dd>
                                        </div>
                                        <div class="flex items-center justify-between gap-2">
                                            <dt class="text-slate-400">Scan QR</dt>
                                            <dd class="font-medium text-[var(--ink)]">
                                                {{ $account->scan_count }}x
                                                @if($account->last_scanned_at)
                                                    · terakhir {{ $account->last_scanned_at->diffForHumans() }}
                                                @endif
                                            </dd>
                                        </div>
                                    </dl>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                                    <button type="button"
                                            onclick="window.downloadSiapQrCanvas('{{ $canvasId }}', '{{ $downloadName }}')"
                                            class="btn-secondary !min-h-[36px] !px-3 !text-xs">
                                        Unduh PNG
                                    </button>

                                    <button type="button"
                                            @click="copyUrl({{ $account->id }}, @js($qrUrl))"
                                            class="btn-secondary !min-h-[36px] !px-3 !text-xs">
                                        <span x-text="copiedId === {{ $account->id }} ? 'Tersalin!' : 'Salin Link'"></span>
                                    </button>

                                    <form action="{{ route($destroyRoute, $account) }}"
                                          method="POST"
                                          onsubmit="return confirm('Hapus akun simulasi ini beserta seluruh riwayat tes, order, dan QR login-nya?')"
                                          class="ml-auto">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex min-h-[36px] items-center justify-center rounded-xl border border-red-200 bg-red-50 px-3 text-xs font-bold text-red-700 transition hover:bg-red-100">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <!-- Enlarged QR Modal -->
        <div x-show="modalOpen"
             style="display: none;"
             x-transition.opacity
             @keydown.escape.window="modalOpen = false"
             class="fixed inset-0 z-50 grid place-items-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div @click.outside="modalOpen = false"
                 class="w-full max-w-sm space-y-4 rounded-2xl bg-white p-6 text-center shadow-2xl">
                <div class="flex items-start justify-between gap-3 text-left">
                    <div>
                        <span class="badge badge-green">Scan untuk Auto-Login SIAP</span>
                        <h3 class="mt-2 text-lg font-bold text-[var(--ink)]" x-text="modalLabel"></h3>
                        <p class="text-xs text-slate-500" x-text="modalName"></p>
                    </div>
                    <button type="button" @click="modalOpen = false" class="icon-btn shrink-0" aria-label="Tutup modal QR">✕</button>
                </div>

                <div class="flex justify-center rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <canvas id="siap-qr-modal-canvas" width="280" height="280" class="block rounded-lg bg-white p-2"></canvas>
                </div>

                <p class="break-all text-xs text-slate-500" x-text="modalUrl"></p>

                <div class="flex items-center justify-center gap-2 pt-1">
                    <button type="button"
                            onclick="window.downloadSiapQrCanvas('siap-qr-modal-canvas', 'siap-simulasi-qr-besar.png')"
                            class="btn-primary">
                        Unduh PNG
                    </button>
                    <button type="button" @click="modalOpen = false" class="btn-secondary">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @vite(['resources/js/siap-qr.js'])
    <script>
        function siapSimAccountManager(initialPrefill) {
            return {
                form: {
                    label: @json(old('label', $prefill['label'])),
                    name: @json(old('name', $prefill['name'])),
                    email: @json(old('email', $prefill['email'])),
                    phone: @json(old('phone', $prefill['phone'])),
                    birth_place: @json(old('birth_place', $prefill['birth_place'])),
                    birth_date: @json(old('birth_date', $prefill['birth_date'])),
                    address: @json(old('address', $prefill['address'])),
                    purpose: @json(old('purpose', $prefill['purpose'])),
                    redirect_target: @json(old('redirect_target', $prefill['redirect_target'])),
                },
                copiedId: null,
                modalOpen: false,
                modalLabel: '',
                modalName: '',
                modalUrl: '',

                regeneratePrefill() {
                    const suffix = Math.random().toString(36).slice(2, 8);
                    const num = Math.floor(10 + Math.random() * 89);
                    this.form.label = `Akun Simulasi #${num}`;
                    this.form.name = `Siswa Simulasi ${num}`;
                    this.form.email = `simulasi.siap.${suffix}@gmail.com`;
                    this.form.phone = initialPrefill.phone;
                    this.form.birth_place = initialPrefill.birth_place;
                    this.form.birth_date = initialPrefill.birth_date;
                    this.form.address = initialPrefill.address;
                    this.form.purpose = initialPrefill.purpose;
                    this.form.redirect_target = initialPrefill.redirect_target;
                },

                openQrModal(label, name, url) {
                    this.modalLabel = label;
                    this.modalName = name;
                    this.modalUrl = url;
                    this.modalOpen = true;
                    this.$nextTick(() => {
                        const canvas = document.getElementById('siap-qr-modal-canvas');
                        if (window.renderSiapQrCanvas && canvas) {
                            window.renderSiapQrCanvas(canvas, url, 280);
                        }
                    });
                },

                async copyUrl(id, url) {
                    try {
                        await navigator.clipboard.writeText(url);
                        this.copiedId = id;
                        setTimeout(() => {
                            if (this.copiedId === id) {
                                this.copiedId = null;
                            }
                        }, 2000);
                    } catch (e) {
                        window.prompt('Salin tautan QR login ini:', url);
                    }
                }
            };
        }
    </script>
@endpush
