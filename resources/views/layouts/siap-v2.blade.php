<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SIAP 1LANGKAH')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/siap-v2.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
    @stack('styles')
</head>
@php
    $mode = $mode ?? 'partner'; // partner | pusat
    $authUser = auth()->user();
    $partner = $partner ?? $authUser?->siapPartner;
    $activeRoute = Route::currentRouteName() ?? '';
@endphp
<body class="min-h-[100dvh] overflow-x-clip bg-[var(--canvas)] text-[var(--ink)]" x-data="{ sidebarOpen: false, profileOpen: false }" :class="{ 'overflow-hidden': sidebarOpen }">

    <div x-show="sidebarOpen" @click="sidebarOpen = false" style="display: none;"
         class="fixed inset-0 z-40 bg-slate-950/40 lg:hidden"></div>

    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
           class="app-sidebar fixed inset-y-0 left-0 z-50 flex h-[100dvh] w-[260px] flex-col bg-[var(--dark)] text-white transition-transform lg:translate-x-0">
        <div class="flex h-[74px] items-center justify-between border-b border-white/10 px-6">
            <a href="{{ $mode === 'pusat' ? route('admin.siap.pusat.dashboard') : route('siap.partner.dashboard') }}">
                @include('siap-v2.partials.logo', ['light' => true])
            </a>
            <button type="button" @click="sidebarOpen = false" class="text-slate-400 hover:text-white lg:hidden">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="p-4 pb-2">
            <div class="rounded-xl border border-white/[.08] bg-white/[.035] p-3.5">
                <div class="flex items-center gap-2.5">
                    <div class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-white/[.07] text-slate-300">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-[11px] font-semibold text-slate-200">
                            {{ $mode === 'pusat' ? '1Langkah Indonesia' : ($partner?->organization_name ?? 'Mitra SIAP') }}
                        </p>
                        <div class="mt-1 flex items-center gap-1 text-[9px] text-slate-500">
                            <span class="h-1.5 w-1.5 rounded-full bg-[var(--brand-light)]"></span>
                            @if($mode === 'pusat')
                                Pusat · Super Admin
                            @elseif($partner?->isDistributor())
                                Distributor · {{ $partner->code }}
                            @else
                                Teacher / Mitra · {{ $partner?->code }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <nav class="flex-1 space-y-1.5 overflow-y-auto p-4 pt-3">
            <p class="px-3 pb-2 pt-2 text-[9px] font-semibold tracking-[.2em] text-slate-500">MENU UTAMA</p>

            @if($mode === 'pusat')
                @php
                    $navItemsBeforeB2c = [
                        ['route' => 'admin.siap.pusat.dashboard', 'label' => 'Dashboard Pusat', 'match' => 'admin.siap.pusat.dashboard'],
                        ['route' => 'admin.siap.respondents.index', 'label' => 'Peserta Asesmen', 'match' => 'admin.siap.respondents.*'],
                        ['route' => 'admin.siap.pusat.network', 'label' => 'Jaringan & Mitra', 'match' => 'admin.siap.pusat.network*'],
                        ['route' => 'admin.siap.pusat.packages', 'label' => 'Paket & Token', 'match' => 'admin.siap.pusat.packages*'],
                        ['route' => 'admin.siap.pusat.transactions', 'label' => 'Transaksi & Hasil', 'match' => 'admin.siap.pusat.transactions*'],
                        ['route' => 'admin.siap.vouchers.index', 'label' => 'Kode Voucher', 'match' => 'admin.siap.vouchers.*'],
                        ['route' => 'admin.siap.bulk.index', 'label' => 'Batch Sekolah', 'match' => 'admin.siap.bulk.*'],
                    ];
                    $b2cRoutes = ['admin.siap.index', 'admin.siap.questions*', 'admin.siap.simulate', 'admin.siap.simulate-super-finger'];
                    $isB2cSection = request()->routeIs(...$b2cRoutes);
                    $b2cTab = request('tab', (
                        request()->anyFilled(['search', 'assessment_filter', 'payment_status']) ? 'results'
                        : (request()->filled('order_search') || request()->filled('orders_page') ? 'orders' : 'config')
                    ));
                    $b2cTab = in_array($b2cTab, ['config', 'results', 'orders', 'promos'], true) ? $b2cTab : 'config';
                    $b2cSubItems = [
                        [
                            'url' => route('admin.siap.index', ['tab' => 'config']),
                            'label' => 'Konfigurasi & Harga',
                            'active' => (request()->routeIs('admin.siap.index') && $b2cTab === 'config') || request()->routeIs('admin.siap.questions*'),
                        ],
                        [
                            'url' => route('admin.siap.index', ['tab' => 'results']),
                            'label' => 'Hasil Peserta',
                            'active' => request()->routeIs('admin.siap.index') && $b2cTab === 'results',
                        ],
                        [
                            'url' => route('admin.siap.index', ['tab' => 'orders']),
                            'label' => 'Redeem & Pesanan',
                            'active' => request()->routeIs('admin.siap.index') && $b2cTab === 'orders',
                        ],
                        [
                            'url' => route('admin.siap.index', ['tab' => 'promos']),
                            'label' => 'Kode Diskon',
                            'active' => request()->routeIs('admin.siap.index') && $b2cTab === 'promos',
                        ],
                        [
                            'url' => route('admin.siap.simulate'),
                            'label' => __('app.siap_simulate_menu'),
                            'active' => request()->routeIs('admin.siap.simulate'),
                        ],
                        [
                            'url' => route('admin.siap.simulate-super-finger'),
                            'label' => 'Simulasi Super Finger',
                            'active' => request()->routeIs('admin.siap.simulate-super-finger'),
                        ],
                    ];
                    $navItemsAfterB2c = [
                        ['route' => 'admin.siap.simulation-accounts.index', 'label' => __('app.siap_sim_accounts_menu'), 'match' => 'admin.siap.simulation-accounts.*'],
                    ];
                @endphp

                @foreach($navItemsBeforeB2c as $item)
                    @php $isActive = request()->routeIs(...(array) $item['match']); @endphp
                    <a href="{{ route($item['route']) }}" class="nav-item {{ $isActive ? 'active' : '' }}">
                        <span class="h-2 w-2 shrink-0 rounded-full {{ $isActive ? 'bg-white' : 'bg-slate-600' }}"></span>
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endforeach

                <div x-data="{ open: {{ $isB2cSection ? 'true' : 'false' }} }">
                    <button type="button"
                            @click="open = !open"
                            :aria-expanded="open.toString()"
                            class="nav-item justify-between {{ $isB2cSection ? 'active' : '' }}">
                        <span class="flex min-w-0 items-center gap-3">
                            <span class="h-2 w-2 shrink-0 rounded-full {{ $isB2cSection ? 'bg-white' : 'bg-slate-600' }}"></span>
                            <span class="truncate">B2C &amp; Super Finger</span>
                        </span>
                        <svg class="h-3.5 w-3.5 shrink-0 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path d="m6 9 6 6 6-6"/>
                        </svg>
                    </button>

                    <div x-show="open" x-cloak x-transition class="mt-1 ml-4 space-y-0.5 border-l border-white/10 pl-3">
                        @foreach($b2cSubItems as $sub)
                            <a href="{{ $sub['url'] }}"
                               class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-[11.5px] transition {{ $sub['active'] ? 'bg-white/10 font-semibold text-white' : 'text-slate-400 hover:bg-white/[.05] hover:text-white' }}">
                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $sub['active'] ? 'bg-[var(--brand-light)]' : 'bg-slate-600' }}"></span>
                                <span class="truncate">{{ $sub['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                @foreach($navItemsAfterB2c as $item)
                    @php $isActive = request()->routeIs(...(array) $item['match']); @endphp
                    <a href="{{ route($item['route']) }}" class="nav-item {{ $isActive ? 'active' : '' }}">
                        <span class="h-2 w-2 shrink-0 rounded-full {{ $isActive ? 'bg-white' : 'bg-slate-600' }}"></span>
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endforeach
            @else
                @php
                    $navItems = [
                        ['route' => 'siap.partner.dashboard', 'label' => 'Dashboard', 'match' => 'siap.partner.dashboard'],
                        ['route' => 'siap.partner.participants', 'label' => 'Data Peserta', 'match' => 'siap.partner.participants*'],
                    ];
                    if ($partner?->isDistributor()) {
                        $navItems[] = ['route' => 'siap.partner.network', 'label' => 'Jaringan Saya', 'match' => 'siap.partner.network*'];
                    }
                    $navItems = array_merge($navItems, [
                        ['route' => 'siap.partner.catalog', 'label' => 'Katalog Asesmen', 'match' => 'siap.partner.catalog*'],
                        ['route' => 'siap.partner.sessions', 'label' => 'Sesi Asesmen', 'match' => 'siap.partner.sessions*'],
                        ['route' => 'siap.partner.reports', 'label' => 'Hasil & Laporan', 'match' => 'siap.partner.reports*'],
                        ['route' => 'siap.partner.wallet', 'label' => 'Dompet Token', 'match' => 'siap.partner.wallet*'],
                        ['route' => 'siap.partner.settings', 'label' => 'Pengaturan Akun', 'match' => 'siap.partner.settings*'],
                    ]);
                @endphp

                @foreach($navItems as $item)
                    @php $isActive = request()->routeIs(...(array) $item['match']); @endphp
                    <a href="{{ route($item['route']) }}" class="nav-item {{ $isActive ? 'active' : '' }}">
                        <span class="h-2 w-2 shrink-0 rounded-full {{ $isActive ? 'bg-white' : 'bg-slate-600' }}"></span>
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endforeach
            @endif
        </nav>

        <div class="border-t border-white/10 p-4">
            @if($mode === 'pusat' && Route::has('admin.dashboard'))
                <a href="{{ route('admin.dashboard') }}" class="nav-item">
                    <span class="h-2 w-2 rounded-full bg-slate-600"></span>
                    <span>Dashboard Admin 1Langkah</span>
                </a>
            @endif
            <a href="{{ route('siap.index') }}" class="nav-item">
                <span class="h-2 w-2 rounded-full bg-slate-600"></span>
                <span>Portal Individu (B2C)</span>
            </a>
            <form action="{{ route('siap.portal.logout') }}" method="POST">
                @csrf
                <button type="submit" class="nav-item text-slate-400">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                    <span>Keluar</span>
                </button>
            </form>
            <p class="mt-4 px-3 text-[8px] tracking-wide text-slate-600">SIAP 1LANGKAH · Versi 2.1</p>
        </div>
    </aside>

    <div class="min-w-0 w-full lg:pl-[260px]">
        <header class="sticky top-0 z-30 flex h-[74px] items-center gap-4 border-b border-slate-200/70 bg-white/95 px-4 backdrop-blur sm:px-6 lg:px-8">
            <button type="button" @click="sidebarOpen = true" class="mr-2 rounded-lg p-2 hover:bg-slate-100 lg:hidden">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="hidden shrink-0 items-center gap-2 text-[11px] lg:flex">
                <span class="text-slate-400">Ruang Kerja</span>
                <span class="text-slate-300">›</span>
                <span class="font-semibold text-slate-700">
                    @if($mode === 'pusat')
                        Pusat Administrator
                    @elseif($partner?->isDistributor())
                        Distributor
                    @else
                        Mitra / Teacher
                    @endif
                </span>
            </div>

            <div class="ml-auto flex items-center gap-3">
                @if($mode === 'partner' && $partner)
                    <a href="{{ route('siap.partner.wallet') }}" class="hidden items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-[var(--ink)] hover:border-[var(--brand-border)] sm:inline-flex">
                        <span class="h-2 w-2 rounded-full bg-[var(--brand)]"></span>
                        {{ number_format($partner->wallet?->available_tokens ?? 0, 0, ',', '.') }} Token
                    </a>
                @endif

                <div class="relative">
                    <button type="button" @click="profileOpen = !profileOpen"
                            class="flex items-center gap-2 rounded-xl border border-slate-200 py-1.5 pl-1.5 pr-3 hover:bg-slate-50">
                        <div class="grid h-8 w-8 place-items-center rounded-lg bg-[var(--brand-soft)] text-xs font-bold text-[var(--brand)]">
                            {{ strtoupper(substr($authUser?->name ?? 'SA', 0, 2)) }}
                        </div>
                        <div class="hidden text-left md:block">
                            <p class="text-xs font-bold">{{ $authUser?->name ?? 'Pengguna' }}</p>
                            <p class="text-[10px] text-slate-500">{{ $authUser?->getRoleLabel() }}</p>
                        </div>
                    </button>
                    <div x-show="profileOpen" @click.outside="profileOpen = false" style="display: none;"
                         class="absolute right-0 top-12 w-56 rounded-xl border border-slate-200 bg-white p-2 shadow-xl">
                        <p class="px-3 py-2 text-xs font-bold text-[var(--ink)]">{{ $authUser?->email }}</p>
                        @if($mode === 'partner')
                            <a href="{{ route('siap.partner.settings') }}" class="block rounded-lg px-3 py-2 text-xs text-slate-600 hover:bg-slate-50">Pengaturan Akun</a>
                        @endif
                        <form action="{{ route('siap.portal.logout') }}" method="POST">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-xs font-semibold text-red-600 hover:bg-red-50">
                                Keluar
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full min-w-0 max-w-[1500px] p-4 sm:p-6 lg:p-8">
            @if ($errors->any())
                <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-800">
                    <ul class="list-disc space-y-1 pl-4">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    @if(session('siap_toast'))
        <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 3500)" x-show="show" class="toast">
            <svg class="h-4 w-4 text-emerald-400" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>
            <span>{{ session('siap_toast') }}</span>
        </div>
    @endif

    @stack('scripts')
</body>
</html>
