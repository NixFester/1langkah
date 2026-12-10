@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Pengaturan Akun — SIAP 1LANGKAH')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Pengaturan Akun</h1>
        <p class="mt-1 text-sm text-slate-500">Kelola profil organisasi dan informasi penanggung jawab.</p>
    </div>

    <form method="POST" action="{{ route('siap.partner.settings.update') }}" class="card max-w-3xl p-6">
        @csrf
        <h2 class="section-title">Profil Organisasi</h2>
        <div class="mt-5 grid gap-4 sm:grid-cols-2">
            <label>
                <span class="label">Nama Organisasi</span>
                <input name="organization_name" class="input" value="{{ old('organization_name', $partner->organization_name) }}" required>
            </label>
            <label>
                <span class="label">Jenis Organisasi</span>
                <input name="organization_type" class="input" value="{{ old('organization_type', $partner->organization_type) }}">
            </label>
            <label>
                <span class="label">Nama Penanggung Jawab (PIC)</span>
                <input name="pic_name" class="input" value="{{ old('pic_name', $partner->pic_name) }}" required>
            </label>
            <label>
                <span class="label">Nomor Telepon</span>
                <input name="phone" class="input" value="{{ old('phone', $partner->phone) }}">
            </label>
            <label>
                <span class="label">Kota</span>
                <input name="city" class="input" value="{{ old('city', $partner->city) }}">
            </label>
            <label class="sm:col-span-2">
                <span class="label">Alamat Lengkap</span>
                <input name="address" class="input" value="{{ old('address', $partner->address) }}">
            </label>
        </div>
        <button type="submit" class="btn-primary mt-6">Simpan Perubahan</button>
    </form>
@endsection
