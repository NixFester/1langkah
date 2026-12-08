@extends($layout ?? 'layouts.siap', ['activePage' => $activePage ?? 'admin.siap.simulation-accounts.index'])

@section('title', __('app.siap_sim_accounts_menu') . ' - Admin')
@section('header_title', __('app.siap_sim_accounts_menu'))

@push('styles')
<style>
    [x-cloak] { display: none !important; }
</style>
@endpush

@section('content')
<div x-data="siapSimAccountManager(@js($prefill))"
     class="w-full max-w-6xl mx-auto px-1 sm:px-2 pb-12 space-y-6">

    <x-flash-messages />

    <!-- HERO HEADER -->
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#cc0000] via-[#b91c1c] to-[#7f1d1d] p-6 md:p-8 text-white shadow-xl">
        <div class="pointer-events-none absolute -right-16 -top-16 h-64 w-64 rounded-full bg-white/10 blur-3xl"></div>
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-5">
            <div class="space-y-2 max-w-2xl">
                <div class="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider backdrop-blur-sm">
                    <x-icon name="qr" class="w-3.5 h-3.5" />
                    <span>QR Login Simulasi · Bypass Pembayaran</span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-extrabold tracking-tight">{{ __('app.siap_sim_accounts_menu') }}</h1>
                <p class="text-xs sm:text-sm text-red-100 leading-relaxed">
                    Buat akun simulasi siswa dengan data awal yang dapat diedit atau diganti namanya sebelum disimpan. Pindai QR code untuk langsung login otomatis ke 1Langkah atau SIAP tanpa pembayaran (Kursus, Bootcamp, Event, Mentoring, Quiz, &amp; SIAP), dan hapus kapan saja setelah selesai digunakan.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ $backUrl }}"
                   class="inline-flex items-center gap-2 rounded-xl bg-white/15 hover:bg-white/25 border border-white/25 px-4 py-2.5 text-xs sm:text-sm font-bold text-white backdrop-blur-sm transition">
                    <x-icon name="arrowLeft" class="w-4 h-4" />
                    <span>{{ $backLabel }}</span>
                </a>
            </div>
        </div>
    </div>

    <!-- CREATION FORM (PREFILLED & EDITABLE) -->
    <section class="rounded-3xl border border-stone-200 bg-white p-6 md:p-8 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-5 border-b border-stone-100">
            <div>
                <h2 class="font-display text-lg sm:text-xl font-bold text-gray-900">Buat Akun &amp; QR Simulasi Baru</h2>
                <p class="mt-1 text-xs sm:text-sm text-gray-500">
                    Seluruh kolom sudah terisi otomatis. Ubah label, nama, email, atau biodata sesuai kebutuhan sebelum menekan buat.
                </p>
            </div>
            <button type="button" @click="regeneratePrefill()"
                    class="inline-flex items-center gap-2 rounded-xl border border-stone-300 bg-stone-50 hover:bg-stone-100 px-3.5 py-2 text-xs font-semibold text-stone-700 cursor-pointer transition shrink-0">
                <x-icon name="sparkles" class="w-4 h-4 text-[#cc0000]" />
                <span>Acak Ulang Data</span>
            </button>
        </div>

        @if($errors->any())
            <div class="mt-5 rounded-2xl border border-red-200 bg-red-50 p-4 text-xs sm:text-sm text-red-700">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route($storeRoute) }}" method="POST" class="mt-6 space-y-5">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="sim-label" class="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1.5">
                        Label / Nama Kartu QR <span class="text-red-500">*</span>
                    </label>
                    <input id="sim-label" type="text" name="label" required
                           value="{{ old('label', $prefill['label']) }}"
                           x-model="form.label"
                           class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#cc0000] focus:outline-none focus:ring-2 focus:ring-red-100">
                </div>

                <div>
                    <label for="sim-redirect-target" class="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1.5">
                        Tujuan Setelah Scan QR <span class="text-red-500">*</span>
                    </label>
                    <select id="sim-redirect-target" name="redirect_target" required
                            x-model="form.redirect_target"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#cc0000] focus:outline-none focus:ring-2 focus:ring-red-100">
                        <option value="dashboard" {{ old('redirect_target', $prefill['redirect_target']) === 'dashboard' ? 'selected' : '' }}>
                            Dashboard 1Langkah (1langkah.com)
                        </option>
                        <option value="siap" {{ old('redirect_target', $prefill['redirect_target']) === 'siap' ? 'selected' : '' }}>
                            Portal SIAP (siap.1langkah.com)
                        </option>
                    </select>
                </div>

                <div>
                    <label for="sim-name" class="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1.5">
                        Nama Lengkap Peserta <span class="text-red-500">*</span>
                    </label>
                    <input id="sim-name" type="text" name="name" required
                           value="{{ old('name', $prefill['name']) }}"
                           x-model="form.name"
                           class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#cc0000] focus:outline-none focus:ring-2 focus:ring-red-100">
                </div>

                <div>
                    <label for="sim-email" class="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1.5">
                        Email Google (@gmail.com) <span class="text-red-500">*</span>
                    </label>
                    <input id="sim-email" type="email" name="email" required
                           value="{{ old('email', $prefill['email']) }}"
                           x-model="form.email"
                           class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#cc0000] focus:outline-none focus:ring-2 focus:ring-red-100">
                </div>

                <div>
                    <label for="sim-phone" class="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1.5">
                        Nomor WhatsApp <span class="text-red-500">*</span>
                    </label>
                    <input id="sim-phone" type="text" name="phone" required
                           value="{{ old('phone', $prefill['phone']) }}"
                           x-model="form.phone"
                           class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#cc0000] focus:outline-none focus:ring-2 focus:ring-red-100">
                </div>

                <div>
                    <label for="sim-birth-place" class="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1.5">
                        Tempat Lahir <span class="text-red-500">*</span>
                    </label>
                    <input id="sim-birth-place" type="text" name="birth_place" required
                           value="{{ old('birth_place', $prefill['birth_place']) }}"
                           x-model="form.birth_place"
                           class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#cc0000] focus:outline-none focus:ring-2 focus:ring-red-100">
                </div>

                <div>
                    <label for="sim-birth-date" class="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1.5">
                        Tanggal Lahir <span class="text-red-500">*</span>
                    </label>
                    <input id="sim-birth-date" type="date" name="birth_date" required max="{{ now()->format('Y-m-d') }}"
                           value="{{ old('birth_date', $prefill['birth_date']) }}"
                           x-model="form.birth_date"
                           class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#cc0000] focus:outline-none focus:ring-2 focus:ring-red-100">
                </div>

                <div class="md:col-span-2">
                    <label for="sim-address" class="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1.5">
                        Alamat <span class="text-red-500">*</span>
                    </label>
                    <input id="sim-address" type="text" name="address" required
                           value="{{ old('address', $prefill['address']) }}"
                           x-model="form.address"
                           class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#cc0000] focus:outline-none focus:ring-2 focus:ring-red-100">
                </div>

                <div class="md:col-span-2">
                    <label for="sim-purpose" class="block text-xs font-bold uppercase tracking-wider text-gray-600 mb-1.5">
                        Tujuan / Catatan
                    </label>
                    <input id="sim-purpose" type="text" name="purpose"
                           value="{{ old('purpose', $prefill['purpose']) }}"
                           x-model="form.purpose"
                           class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#cc0000] focus:outline-none focus:ring-2 focus:ring-red-100">
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2">
                <p class="text-xs text-emerald-700 font-medium inline-flex items-center gap-1.5">
                    <x-icon name="shieldCheck" class="w-4 h-4 shrink-0" />
                    <span>Akun otomatis mendapat bypass semua pembayaran (Kursus, Bootcamp, Event, Mentoring, Quiz, &amp; SIAP).</span>
                </p>
                <button type="submit"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#cc0000] hover:bg-red-700 px-5 py-3 text-sm font-bold text-white shadow-sm cursor-pointer transition">
                    <x-icon name="userPlus" class="w-4 h-4" />
                    <span>Buat Akun &amp; QR Simulasi</span>
                </button>
            </div>
        </form>
    </section>

    <!-- ACCOUNTS LIST WITH QR CODES -->
    <section class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="font-display text-lg sm:text-xl font-bold text-gray-900">
                    Daftar Akun Simulasi QR ({{ $accounts->count() }})
                </h2>
                <p class="text-xs sm:text-sm text-gray-500">
                    Pindai QR dengan kamera HP untuk langsung login ke akun simulasi tanpa memasukkan password atau melakukan pembayaran.
                </p>
            </div>
        </div>

        @if($accounts->isEmpty())
            <div class="rounded-3xl border border-dashed border-stone-300 bg-white p-10 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-red-50 text-[#cc0000]">
                    <x-icon name="qr" class="w-6 h-6" />
                </div>
                <h3 class="mt-3 font-display text-base font-bold text-gray-900">Belum Ada Akun Simulasi QR</h3>
                <p class="mt-1 text-xs sm:text-sm text-gray-500">
                    Gunakan formulir di atas untuk membuat akun simulasi beserta QR login instan.
                </p>
            </div>
        @else
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                @foreach($accounts as $account)
                    @php
                        $isNewlyCreated = (int) session('created_account_id') === (int) $account->id;
                        $qrUrl = $account->qrLoginUrl();
                        $canvasId = 'qr-account-' . $account->id;
                        $downloadName = \Illuminate\Support\Str::slug($account->label ?: 'siap-simulasi') . '-qr.png';
                    @endphp
                    <article class="rounded-3xl border {{ $isNewlyCreated ? 'border-emerald-300 ring-2 ring-emerald-100' : 'border-stone-200' }} bg-white p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row gap-5">
                        <!-- QR Column -->
                        <div class="flex flex-col items-center justify-center rounded-2xl border border-stone-200 bg-stone-50 p-4 shrink-0">
                            <div class="rounded-xl bg-white p-2.5 shadow-sm border border-stone-100">
                                <canvas id="{{ $canvasId }}"
                                        data-siap-qr-url="{{ $qrUrl }}"
                                        data-siap-qr-size="168"
                                        width="168"
                                        height="168"
                                        class="block"></canvas>
                            </div>
                            <button type="button"
                                    @click="openQrModal(@js($account->label), @js($account->user?->name ?? ''), @js($qrUrl))"
                                    class="mt-3 text-xs font-bold text-[#cc0000] hover:underline cursor-pointer">
                                Perbesar QR
                            </button>
                        </div>

                        <!-- Info & Actions Column -->
                        <div class="flex-1 min-w-0 flex flex-col justify-between gap-4">
                            <div class="space-y-2.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                                        <x-icon name="shieldCheck" class="w-3 h-3" />
                                        <span>Bypass Semua Pembayaran</span>
                                    </span>
                                    <span class="inline-flex rounded-full bg-stone-100 px-2.5 py-0.5 text-[11px] font-semibold text-stone-700">
                                        {{ $account->redirect_target === \App\Models\SiapSimulationAccount::TARGET_DASHBOARD ? 'Tujuan: Dashboard 1Langkah' : 'Tujuan: Portal SIAP' }}
                                    </span>
                                    @if($isNewlyCreated)
                                        <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">
                                            Baru Dibuat
                                        </span>
                                    @endif
                                </div>

                                <div>
                                    <h3 class="font-display text-lg font-bold text-gray-900 truncate">{{ $account->label }}</h3>
                                    <p class="text-sm font-semibold text-gray-700">{{ $account->user?->name ?? '-' }}</p>
                                </div>

                                <dl class="space-y-1 text-xs text-gray-600">
                                    <div class="flex items-center justify-between gap-2">
                                        <dt class="text-gray-400">Email</dt>
                                        <dd class="font-medium text-gray-800 truncate">{{ $account->user?->email ?? '-' }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-2">
                                        <dt class="text-gray-400">WhatsApp</dt>
                                        <dd class="font-medium text-gray-800">{{ $account->user?->phone ?? '-' }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-2">
                                        <dt class="text-gray-400">Tgl Lahir</dt>
                                        <dd class="font-medium text-gray-800">{{ $account->user?->birth_date?->format('d M Y') ?? '-' }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-2">
                                        <dt class="text-gray-400">Scan QR</dt>
                                        <dd class="font-medium text-gray-800">
                                            {{ $account->scan_count }}x
                                            @if($account->last_scanned_at)
                                                · terakhir {{ $account->last_scanned_at->diffForHumans() }}
                                            @endif
                                        </dd>
                                    </div>
                                </dl>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-stone-100">
                                <button type="button"
                                        onclick="window.downloadSiapQrCanvas('{{ $canvasId }}', '{{ $downloadName }}')"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-stone-200 bg-white hover:bg-stone-50 px-3 py-2 text-xs font-semibold text-gray-700 cursor-pointer transition">
                                    <x-icon name="download" class="w-3.5 h-3.5" />
                                    <span>Unduh PNG</span>
                                </button>

                                <button type="button"
                                        @click="copyUrl({{ $account->id }}, @js($qrUrl))"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-stone-200 bg-white hover:bg-stone-50 px-3 py-2 text-xs font-semibold text-gray-700 cursor-pointer transition">
                                    <x-icon name="copy" class="w-3.5 h-3.5" />
                                    <span x-text="copiedId === {{ $account->id }} ? 'Tersalin!' : 'Salin Link'"></span>
                                </button>

                                <form action="{{ route($destroyRoute, $account) }}"
                                      method="POST"
                                      onsubmit="return confirm('Hapus akun simulasi ini beserta seluruh riwayat tes, order, dan QR login-nya?')"
                                      class="ml-auto m-0">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="inline-flex items-center gap-1.5 rounded-xl border border-red-200 bg-red-50 hover:bg-red-100 px-3 py-2 text-xs font-bold text-red-700 cursor-pointer transition">
                                        <x-icon name="trash" class="w-3.5 h-3.5" />
                                        <span>Hapus</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    <!-- ENLARGED QR MODAL -->
    <div x-show="modalOpen"
         x-cloak
         x-transition.opacity
         @keydown.escape.window="modalOpen = false"
         class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
        <div @click.outside="modalOpen = false"
             class="w-full max-w-sm rounded-3xl bg-white p-6 text-center shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-3 text-left">
                <div>
                    <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                        Scan untuk Auto-Login SIAP
                    </span>
                    <h3 class="mt-1 font-display text-lg font-bold text-gray-900" x-text="modalLabel"></h3>
                    <p class="text-xs text-gray-500" x-text="modalName"></p>
                </div>
                <button type="button" @click="modalOpen = false" class="rounded-lg p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700 cursor-pointer">
                    <x-icon name="x" class="w-4 h-4" />
                </button>
            </div>

            <div class="flex justify-center rounded-2xl border border-stone-200 bg-stone-50 p-4">
                <canvas id="siap-qr-modal-canvas" width="280" height="280" class="block bg-white p-2 rounded-xl"></canvas>
            </div>

            <p class="text-xs text-gray-500 break-all" x-text="modalUrl"></p>

            <div class="flex items-center justify-center gap-2 pt-1">
                <button type="button"
                        onclick="window.downloadSiapQrCanvas('siap-qr-modal-canvas', 'siap-simulasi-qr-besar.png')"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#cc0000] hover:bg-red-700 px-4 py-2 text-xs font-bold text-white cursor-pointer transition">
                    <x-icon name="download" class="w-3.5 h-3.5" />
                    <span>Unduh PNG</span>
                </button>
                <button type="button" @click="modalOpen = false"
                        class="inline-flex items-center rounded-xl border border-stone-200 px-4 py-2 text-xs font-semibold text-gray-700 hover:bg-stone-50 cursor-pointer">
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
