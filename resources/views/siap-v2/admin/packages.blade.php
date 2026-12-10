@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Paket & Harga Token — Pusat SIAP')

@section('content')
<div x-data="{ showAdd: false }">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Paket &amp; Harga Token</h1>
            <p class="mt-1 text-sm text-slate-500">Atur harga token grosir dan paket unlimited 1 tahun secara dinamis.</p>
        </div>
        <button type="button" @click="showAdd = true" class="btn-primary">+ Tambah Paket</button>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Nama Paket</th>
                        <th>Tipe</th>
                        <th>Target</th>
                        <th>Cakupan</th>
                        <th>Harga (IDR)</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($packages as $pkg)
                        <tr>
                            <td>
                                <b>{{ $pkg->name }}</b>
                                <p class="text-[10px] text-slate-400">{{ $pkg->slug }}</p>
                            </td>
                            <td>{{ $pkg->isUnlimitedAnnual() ? 'Unlimited (' . $pkg->duration_days . ' hari)' : 'Token (min ' . $pkg->min_quantity . ')' }}</td>
                            <td>{{ ucfirst($pkg->target_partner_type) }}</td>
                            <td>{{ $pkg->scope === 'include_children' ? 'Include Downline' : 'Self Only' }}</td>
                            <td><b>Rp{{ number_format($pkg->price_idr, 0, ',', '.') }}</b></td>
                            <td><span class="badge {{ $pkg->is_active ? 'badge-green' : 'badge-slate' }}">{{ $pkg->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td>
                                <form method="POST" action="{{ route('admin.siap.pusat.packages.toggle', $pkg) }}">
                                    @csrf
                                    <button type="submit" class="text-xs font-bold text-[var(--brand)]">{{ $pkg->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div x-show="showAdd" style="display: none;" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
        <form method="POST" action="{{ route('admin.siap.pusat.packages.store') }}" class="my-6 w-full max-w-lg rounded-2xl bg-white shadow-2xl">
            @csrf
            <div class="flex items-center justify-between border-b border-slate-100 p-5">
                <h2 class="text-lg font-bold text-[var(--ink)]">Tambah Paket Baru</h2>
                <button type="button" @click="showAdd = false" class="icon-btn">✕</button>
            </div>
            <div class="grid gap-4 p-5 sm:grid-cols-2">
                <label class="sm:col-span-2">
                    <span class="label">Nama Paket</span>
                    <input name="name" class="input" required placeholder="Contoh: Paket Unlimited Sekolah 1 Tahun">
                </label>
                <label>
                    <span class="label">Jenis Penagihan</span>
                    <select name="billing_type" class="input" required>
                        <option value="unlimited_annual">Unlimited 1 Tahun</option>
                        <option value="token_pack">Harga Token</option>
                    </select>
                </label>
                <label>
                    <span class="label">Target Mitra</span>
                    <select name="target_partner_type" class="input" required>
                        <option value="any">Semua</option>
                        <option value="distributor">Distributor</option>
                        <option value="teacher">Teacher / Sekolah</option>
                    </select>
                </label>
                <label>
                    <span class="label">Cakupan</span>
                    <select name="scope" class="input" required>
                        <option value="self_only">Self Only</option>
                        <option value="include_children">Termasuk Downline</option>
                    </select>
                </label>
                <label>
                    <span class="label">Harga (Rp)</span>
                    <input name="price_idr" type="number" min="1000" class="input" required value="15000000">
                </label>
                <label>
                    <span class="label">Durasi (Hari)</span>
                    <input name="duration_days" type="number" min="1" class="input" value="365">
                </label>
                <label>
                    <span class="label">Minimum Pembelian</span>
                    <input name="min_quantity" type="number" min="1" class="input" value="1" required>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">Deskripsi</span>
                    <input name="description" class="input" placeholder="Deskripsi singkat paket">
                </label>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-100 p-5">
                <button type="button" @click="showAdd = false" class="btn-secondary">Batal</button>
                <button type="submit" class="btn-primary">Simpan Paket</button>
            </div>
        </form>
    </div>
</div>
@endsection
