@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Kode Voucher — Admin SIAP')

@section('content')
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Kode Voucher</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-500">
                Kode voucher SIAP berlaku untuk satu produk. Peserta mengetik kodenya di halaman checkout,
                lalu harga berubah menjadi harga final yang Anda tentukan.
            </p>
        </div>
        <a href="{{ route('admin.siap.index') }}" class="rounded-lg bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-600">
            ← B2C &amp; Super Finger
        </a>
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    <!-- Statistik -->
    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="card p-5">
            <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Total Kode</p>
            <p class="mt-1 text-2xl font-bold text-[var(--ink)]">{{ $stats['total'] }}</p>
        </div>
        <div class="card p-5">
            <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Aktif</p>
            <p class="mt-1 text-2xl font-bold text-emerald-600">{{ $stats['active'] }}</p>
        </div>
        <div class="card p-5">
            <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Total Dipakai</p>
            <p class="mt-1 text-2xl font-bold text-[var(--ink)]">{{ $stats['used'] }}</p>
        </div>
        <div class="card p-5">
            <p class="text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Produk Tertutup</p>
            <p class="mt-1 text-2xl font-bold text-[var(--ink)]">{{ $stats['products'] }}</p>
        </div>
    </div>

    <!-- Form create -->
    <div class="mb-6 card p-5">
        <h2 class="section-title">Buat Kode Voucher</h2>
        <p class="mt-1 text-xs text-slate-500">Berlaku di halaman checkout SIAP untuk satu produk.</p>

        @if ($errors->any())
            <div class="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">
                <ul class="list-disc space-y-0.5 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('admin.siap.vouchers.store') }}" method="POST" class="mt-4 grid gap-4 lg:grid-cols-2">
            @csrf
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Kode Voucher *</label>
                <input type="text" name="code" required value="{{ old('code') }}" placeholder="SIAPHEMAT35"
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 font-mono text-sm font-bold uppercase tracking-wider">
            </div>
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Nama Voucher *</label>
                <input type="text" name="name" required value="{{ old('name') }}" placeholder="Voucher Hemat Asesmen"
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Produk *</label>
                <select name="product_type" required
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                    <option value="">— Pilih produk —</option>
                    <option value="assessment_full" @selected(old('product_type') === 'assessment_full')>Asesmen Lengkap (Assessment Full Result)</option>
                    <option value="super_finger" @selected(old('product_type') === 'super_finger')>Super Finger</option>
                    <option value="bundle_siap" @selected(old('product_type') === 'bundle_siap')>Paket Lengkap SIAP</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Harga Final (Rp) *</label>
                <input type="number" name="final_price" min="1" required value="{{ old('final_price') }}" placeholder="35000"
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm font-bold">
                <p class="mt-1 text-[11px] text-slate-500">Harga akhir yang dibayar peserta. Tidak boleh lebih mahal dari harga normal produk.</p>
            </div>
            <div>
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Maks. Pemakaian</label>
                <input type="number" name="max_uses" min="1" value="{{ old('max_uses') }}" placeholder="Tanpa batas"
                    class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Berlaku Mulai</label>
                    <input type="date" name="starts_at" value="{{ old('starts_at') }}"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Berlaku Sampai</label>
                    <input type="date" name="expires_at" value="{{ old('expires_at') }}"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                </div>
            </div>
            <div class="lg:col-span-2">
                <label class="mb-1 block text-[10px] font-semibold tracking-[.15em] text-slate-500 uppercase">Catatan (opsional)</label>
                <textarea name="description" rows="2" placeholder="Contoh: diberikan oleh tim event">{{ old('description') }}</textarea>
            </div>
            <div class="lg:col-span-2">
                <button type="submit" class="rounded-lg bg-[var(--ink)] px-5 py-2.5 text-sm font-semibold text-white">
                    + Simpan Kode Voucher
                </button>
            </div>
        </form>
    </div>

    <!-- Tabel kode voucher -->
    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table data-mobile-name-col="1">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Voucher</th>
                        <th>Produk</th>
                        <th>Harga Final</th>
                        <th>Terpakai</th>
                        <th>Status</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($vouchers as $voucher)
                        <tr>
                            <td>
                                <span class="rounded-lg bg-red-50 px-2 py-1 font-mono text-xs font-bold text-[#cc0000]">{{ $voucher->code }}</span>
                            </td>
                            <td>
                                <b>{{ $voucher->name }}</b>
                                @if ($voucher->description)
                                    <span class="block text-xs text-slate-500">{{ $voucher->description }}</span>
                                @endif
                            </td>
                            <td class="text-xs font-semibold text-slate-600">
                                {{ \App\Models\PromoCode::PRODUCT_ASSESSMENT_FULL === $voucher->product_type ? 'Asesmen Lengkap' : (\App\Models\PromoCode::PRODUCT_SUPER_FINGER === $voucher->product_type ? 'Super Finger' : 'Paket Lengkap SIAP') }}
                            </td>
                            <td class="font-bold">Rp{{ number_format($voucher->value, 0, ',', '.') }}</td>
                            <td class="text-xs font-semibold text-slate-500">
                                {{ $voucher->used_count }}{{ $voucher->max_uses ? ' / '.$voucher->max_uses : ' / ∞' }}
                            </td>
                            <td>
                                <span class="badge {{ $voucher->is_active ? 'badge-green' : 'badge-slate' }}">
                                    {{ $voucher->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                                @if ($voucher->expires_at)
                                    <span class="mt-1 block text-[11px] text-slate-500">Berlaku s/d {{ $voucher->expires_at->format('d M Y') }}</span>
                                @endif
                            </td>
                            <td class="text-right">
                                <div class="inline-flex items-center gap-2">
                                    <form action="{{ route('admin.siap.vouchers.toggle', $voucher) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="table-btn">
                                            {{ $voucher->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <form action="{{ route('admin.siap.vouchers.destroy', $voucher) }}" method="POST" onsubmit="return confirm('Hapus kode voucher ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="table-btn text-red-600">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-xs text-slate-400">Belum ada kode voucher SIAP.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
