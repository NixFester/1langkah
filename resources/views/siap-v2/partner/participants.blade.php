@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Data Peserta — SIAP 1LANGKAH')

@section('content')
@php
    $createdFlash = session('siap_participant_created');
@endphp
<div x-data="{ showForm: false, showSuccess: {{ $createdFlash ? 'true' : 'false' }} }">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Data Peserta</h1>
            <p class="mt-1 text-sm text-slate-500">Kelola direktori peserta (Customer) dan buat kode aktivasi akses asesmen.</p>
        </div>
        <button type="button" @click="showForm = true" class="btn-primary">+ Tambah Peserta</button>
    </div>

    <div class="card min-w-0 overflow-hidden">
        <form method="GET" action="{{ route('siap.partner.participants') }}" class="flex flex-wrap gap-3 p-4">
            <input name="q" value="{{ $query }}" class="input h-10 min-w-0 w-full sm:max-w-md sm:flex-1" placeholder="Cari nama, email, ID peserta, atau kode aktivasi...">
            <button type="submit" class="btn-secondary">Cari</button>
        </form>

        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Peserta</th>
                        <th>Kontak</th>
                        <th>Kode Aktivasi</th>
                        <th>Total Sesi</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($participants as $participant)
                        <tr>
                            <td>
                                <div class="flex items-center gap-2">
                                    <div class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-[var(--brand-soft)] text-[10px] font-bold text-[var(--brand)]">
                                        {{ strtoupper(substr($participant->full_name, 0, 2)) }}
                                    </div>
                                    <div>
                                        <b>{{ $participant->full_name }}</b>
                                        <p class="text-[10px] text-slate-400">{{ $participant->code }}</p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <p>{{ $participant->email }}</p>
                                <p class="text-[10px] text-slate-400">{{ $participant->gender === 'female' ? 'Perempuan' : 'Laki-laki' }}</p>
                            </td>
                            <td>
                                <b class="tracking-wider text-[var(--brand)]">{{ $participant->activation_code }}</b>
                            </td>
                            <td>{{ $participant->session_participants_count }} asesmen</td>
                            <td>
                                <span class="badge {{ $participant->status === 'active' ? 'badge-green' : ($participant->isExpired() ? 'badge-slate' : 'badge-amber') }}">
                                    {{ $participant->status === 'active' ? 'Aktif' : ($participant->isExpired() ? 'Kedaluwarsa' : 'Undangan Terkirim') }}
                                </span>
                            </td>
                            <td>
                                <form method="POST" action="{{ route('siap.partner.participants.resend', $participant) }}">
                                    @csrf
                                    <button type="submit" class="text-xs font-bold text-[var(--brand)] hover:underline">
                                        Kirim Ulang Kode
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 text-center text-xs text-slate-400">Belum ada peserta terdaftar. Klik "+ Tambah Peserta" untuk memulai.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal: Tambah Peserta Baru (matching Figma .make prompt #61) --}}
    <div x-show="showForm" style="display: none;" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
        <form method="POST" action="{{ route('siap.partner.participants.store') }}" class="my-6 w-full max-w-2xl rounded-2xl bg-white shadow-2xl">
            @csrf
            <div class="flex items-start justify-between border-b border-slate-100 p-5 sm:p-6">
                <div>
                    <h2 class="text-lg font-bold text-[var(--ink)]">Tambah Peserta Baru</h2>
                    <p class="mt-1 text-xs text-slate-500">Data peserta digunakan untuk membuat akses asesmen dan kode aktivasi.</p>
                </div>
                <button type="button" @click="showForm = false" class="icon-btn">✕</button>
            </div>

            <div class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                <label class="sm:col-span-2">
                    <span class="label">Nama Lengkap</span>
                    <input name="full_name" class="input" placeholder="Contoh: Rina Maharani" required>
                </label>
                <label>
                    <span class="label">Tanggal Lahir</span>
                    <input name="birth_date" type="date" class="input" required>
                </label>
                <label>
                    <span class="label">Jenis Kelamin</span>
                    <select name="gender" class="input" required>
                        <option value="" disabled selected>Pilih jenis kelamin</option>
                        <option value="female">Perempuan</option>
                        <option value="male">Laki-laki</option>
                    </select>
                </label>
                <label>
                    <span class="label">Golongan Darah (Opsional)</span>
                    <select name="blood_type" class="input">
                        <option value="">Belum diketahui</option>
                        <option value="A">A</option>
                        <option value="B">B</option>
                        <option value="AB">AB</option>
                        <option value="O">O</option>
                    </select>
                </label>
                <label>
                    <span class="label">Alamat Email</span>
                    <input name="email" type="email" class="input" placeholder="nama@email.com" required>
                </label>
                <label>
                    <span class="label">Nomor Telepon</span>
                    <input name="phone" type="tel" class="input" placeholder="+62 812 3456 7890" required>
                </label>
                <label>
                    <span class="label">Asesmen yang Diberikan</span>
                    <select name="siap_assessment_id" class="input" required>
                        @foreach($assessments as $assessment)
                            <option value="{{ $assessment->id }}">
                                {{ $assessment->title }} ({{ $activeSubscription ? 'Gratis / Paket Aktif' : ($assessment->token_cost . ' Token') }})
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">Catatan Tambahan</span>
                    <textarea name="notes" class="min-h-20 w-full rounded-lg border border-slate-200 p-3 text-xs outline-none focus:border-[var(--brand)]" placeholder="Catatan internal untuk peserta, bila diperlukan..."></textarea>
                </label>

                <div class="sm:col-span-2 rounded-xl border border-[var(--brand-border)] bg-[var(--brand-wash)] p-4">
                    <p class="text-xs font-bold text-[var(--ink)]">Ringkasan Penggunaan Token / Paket</p>
                    <div class="mt-2 grid grid-cols-3 gap-2 text-center">
                        <div>
                            <p class="text-[9px] text-slate-400">SALDO SAAT INI</p>
                            <b class="text-sm">{{ $wallet?->available_tokens ?? 0 }} token</b>
                        </div>
                        <div class="border-x border-slate-200">
                            <p class="text-[9px] text-slate-400">BIAYA AKTIVASI</p>
                            <b class="text-sm text-red-600">{{ $activeSubscription ? '0 (Paket 1 Th)' : '−1 token' }}</b>
                        </div>
                        <div>
                            <p class="text-[9px] text-slate-400">SISA SALDO</p>
                            <b class="text-sm text-[var(--brand)]">
                                {{ $activeSubscription ? ($wallet?->available_tokens ?? 0) : max(0, ($wallet?->available_tokens ?? 0) - 1) }} token
                            </b>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-col-reverse gap-2 border-t border-slate-100 p-5 sm:flex-row sm:justify-end">
                <button type="button" @click="showForm = false" class="btn-secondary">Batal</button>
                <button type="submit" class="btn-primary">Simpan &amp; Kirim Kode Aktivasi</button>
            </div>
        </form>
    </div>

    {{-- Modal: Konfirmasi Kode Aktivasi --}}
    @if($createdFlash)
        <div x-show="showSuccess" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 text-center shadow-2xl sm:p-8">
                <div class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-emerald-50 text-xl font-bold text-emerald-600">✓</div>
                <h2 class="mt-4 text-xl font-bold text-[var(--ink)]">Peserta Berhasil Ditambahkan</h2>
                <p class="mt-2 text-sm leading-6 text-slate-500">Kode aktivasi telah dibuat untuk akses portal pengguna.</p>

                <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 text-left text-xs">
                    <div class="flex justify-between gap-4">
                        <span class="text-slate-500">Peserta</span>
                        <b>{{ $createdFlash['name'] }}</b>
                    </div>
                    <div class="mt-3 flex justify-between gap-4">
                        <span class="text-slate-500">Dikirim ke</span>
                        <b class="truncate">{{ $createdFlash['email'] }}</b>
                    </div>
                    <div class="mt-3 flex justify-between gap-4">
                        <span class="text-slate-500">Kode aktivasi</span>
                        <b class="tracking-wider text-[var(--brand)]">{{ $createdFlash['code'] }}</b>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div class="rounded-xl bg-red-50 p-3">
                        <p class="text-[9px] font-bold text-red-500">TOKEN DIKURANGI</p>
                        <b class="mt-1 block text-lg text-red-700">{{ $createdFlash['tokens_deducted'] }} Token</b>
                    </div>
                    <div class="rounded-xl bg-emerald-50 p-3">
                        <p class="text-[9px] font-bold text-emerald-600">SALDO TERSISA</p>
                        <b class="mt-1 block text-lg text-emerald-800">{{ $createdFlash['remaining_tokens'] }} Token</b>
                    </div>
                </div>

                <button type="button" @click="showSuccess = false" class="btn-primary mt-6 w-full">Selesai</button>
            </div>
        </div>
    @endif
</div>
@endsection
