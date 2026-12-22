@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Buat Sesi Asesmen — SIAP 1LANGKAH')

@section('content')
<div x-data="{ step: 1, selectedAssessment: {{ $selectedAssessmentId }}, selectedCount: 0 }">
    <div class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Buat Sesi Asesmen</h1>
        <p class="mt-1 text-sm text-slate-500">Siapkan instrumen, informasi sesi, dan pilih peserta terdaftar dalam beberapa langkah.</p>
    </div>

    <div class="mb-7 flex items-center justify-center">
        @foreach(['Pilih Instrumen', 'Informasi Sesi', 'Data Peserta', 'Konfirmasi'] as $i => $lbl)
            <div class="flex items-center">
                <div class="flex flex-col items-center">
                    <div :class="step > {{ $i + 1 }} ? 'bg-[var(--brand)] text-white' : (step === {{ $i + 1 }} ? 'bg-[var(--ink)] text-white' : 'bg-slate-200 text-slate-500')"
                         class="grid h-8 w-8 place-items-center rounded-full text-xs font-bold">
                        {{ $i + 1 }}
                    </div>
                    <span class="mt-2 hidden text-[10px] font-semibold text-slate-500 sm:block">{{ $lbl }}</span>
                </div>
                @if($i < 3)
                    <div :class="step > {{ $i + 1 }} ? 'bg-[var(--brand)]' : 'bg-slate-200'" class="mx-2 h-px w-6 sm:mx-4 sm:w-24"></div>
                @endif
            </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('siap.partner.sessions.store') }}" class="card mx-auto min-w-0 max-w-4xl p-5 sm:p-7">
        @csrf

        <div x-show="step === 1">
            <h2 class="section-title">Pilih Instrumen Asesmen</h2>
            <p class="mb-5 text-sm text-slate-500">
                {{ $activeSubscription ? 'Paket Unlimited 1 Tahun Anda aktif (0 token per peserta).' : 'Setiap peserta dikenakan biaya token sesuai instrumen.' }}
            </p>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach($assessments as $assessment)
                    <label @click="selectedAssessment = {{ $assessment->id }}"
                           :class="selectedAssessment === {{ $assessment->id }} ? 'border-[var(--brand)] bg-[var(--brand-wash)] ring-1 ring-[var(--brand)]' : 'border-slate-200 hover:border-slate-300'"
                           class="flex cursor-pointer items-center gap-3 rounded-xl border p-4 text-left">
                        <input type="radio" name="siap_assessment_id" value="{{ $assessment->id }}"
                               x-model.number="selectedAssessment" class="sr-only">
                        <div class="stat-icon brand">{{ $assessment->token_cost }}T</div>
                        <div class="flex-1">
                            <p class="text-sm font-bold">{{ $assessment->title }}</p>
                            <p class="mt-1 text-[10px] text-slate-500">{{ $assessment->time_limit_minutes }} menit • {{ $assessment->question_count }} soal</p>
                        </div>
                    </label>
                @endforeach
            </div>
        </div>

        <div x-show="step === 2" style="display: none;">
            <h2 class="section-title">Informasi Sesi</h2>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <label class="sm:col-span-2">
                    <span class="label">Nama sesi asesmen</span>
                    <input name="title" class="input" placeholder="Contoh: Seleksi Kelas XII IPA 1" required value="{{ old('title', 'Sesi Asesmen SIAP') }}">
                </label>
                <label>
                    <span class="label">Tujuan asesmen</span>
                    <input name="purpose" class="input" placeholder="Pemetaan minat & potensi" value="{{ old('purpose') }}">
                </label>
                <label>
                    <span class="label">Batas waktu (menit)</span>
                    <input name="time_limit_minutes" type="number" min="5" max="240" class="input" value="{{ old('time_limit_minutes', 30) }}" required>
                </label>
                <label>
                    <span class="label">Maksimum percobaan</span>
                    <input name="max_attempts" type="number" min="1" max="10" class="input" value="{{ old('max_attempts', 1) }}" required>
                </label>
                <label>
                    <span class="label">Aktifkan langsung</span>
                    <select name="activate_now" class="input">
                        <option value="1" selected>Ya, aktifkan sesi sekarang</option>
                        <option value="0">Jadwalkan terlebih dahulu</option>
                    </select>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">Deskripsi sesi</span>
                    <input name="description" class="input" placeholder="Informasi tambahan untuk peserta..." value="{{ old('description') }}">
                </label>
            </div>
        </div>

        <div x-show="step === 3" style="display: none;">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="section-title">Data Peserta</h2>
                    <p class="text-sm text-slate-500">Pilih peserta yang sudah terdaftar di menu Data Peserta.</p>
                </div>
                <span class="badge badge-green" x-text="selectedCount + ' dipilih'"></span>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table data-mobile-name-col="1">
                    <thead>
                        <tr>
                            <th>Pilih</th>
                            <th>Peserta</th>
                            <th>Email</th>
                            <th>Status Kode</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($participants as $participant)
                            <tr>
                                <td>
                                    <input type="checkbox" name="participant_ids[]" value="{{ $participant->id }}"
                                           @change="selectedCount = $el.closest('tbody').querySelectorAll('input:checked').length"
                                           class="h-4 w-4 accent-[var(--brand)]">
                                </td>
                                <td>
                                    <b>{{ $participant->full_name }}</b>
                                    <p class="text-[10px] text-slate-400">{{ $participant->code }} · {{ $participant->activation_code }}</p>
                                </td>
                                <td>{{ $participant->email }}</td>
                                <td>
                                    <span class="badge {{ $participant->activation_code_sent_at ? 'badge-green' : 'badge-amber' }}">
                                        {{ $participant->activation_code_sent_at ? 'Sudah Terkirim' : 'Belum Terkirim' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-8 text-center text-xs text-slate-500">
                                    Belum ada peserta. Tambahkan peserta di <a href="{{ route('siap.partner.participants') }}" class="font-bold text-[var(--brand)] underline">Data Peserta</a> terlebih dahulu.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div x-show="step === 4" style="display: none;">
            <h2 class="section-title">Konfirmasi Sesi</h2>
            <p class="mb-5 text-sm text-slate-500">Periksa rincian kuota sebelum membuat sesi asesmen.</p>
            <div class="rounded-xl bg-[var(--ink)] p-5 text-white">
                <div class="grid grid-cols-3 gap-4 text-center">
                    <div>
                        <p class="text-[10px] text-slate-400">SALDO TERSEDIA</p>
                        <b class="text-xl">{{ $wallet?->available_tokens ?? 0 }} Token</b>
                    </div>
                    <div class="border-x border-white/10">
                        <p class="text-[10px] text-slate-400">PESERTA DIPILIH</p>
                        <b class="text-xl" x-text="selectedCount + ' Orang'"></b>
                    </div>
                    <div>
                        <p class="text-[10px] text-slate-400">ESTIMASI BIAYA</p>
                        <b class="text-xl text-[var(--brand-light)]"
                           x-text="{{ $activeSubscription ? "'0 Token (Paket Aktif)'" : "(selectedCount + ' Token')" }}"></b>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-7 flex justify-between border-t border-slate-100 pt-5">
            <button type="button" @click="step > 1 ? step-- : window.location='{{ route('siap.partner.sessions') }}'" class="btn-secondary">
                ← <span x-text="step === 1 ? 'Batal' : 'Kembali'"></span>
            </button>
            <button type="button" x-show="step < 4" @click="step++" class="btn-primary">Lanjutkan →</button>
            <button type="submit" x-show="step === 4" style="display: none;" class="btn-primary">Konfirmasi &amp; Buat Sesi →</button>
        </div>
    </form>
</div>
@endsection
