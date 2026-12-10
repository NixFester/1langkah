@extends('layouts.siap-v2', ['mode' => 'partner'])

@section('title', 'Jaringan Saya — SIAP 1LANGKAH')

@section('content')
<div x-data="{ showAddChild: false, showTransfer: false, transferTargetId: '', transferTargetName: '' }">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Jaringan Distributor</h1>
            <p class="mt-1 text-sm text-slate-500">Kelola Sub-Distributor, List of Teachers, distribusi token, dan pantau daftar peserta di jaringan Anda.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" @click="showTransfer = true" class="btn-secondary">Transfer Token</button>
            <button type="button" @click="showAddChild = true" class="btn-primary">+ Tambah Sub-Dist / Teacher</button>
        </div>
    </div>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="card p-4">
            <p class="text-xs text-slate-500">Sub-Distributor</p>
            <b class="mt-1 block text-2xl text-[var(--ink)]">{{ $stats['total_distributors'] }}</b>
        </div>
        <div class="card p-4">
            <p class="text-xs text-slate-500">List of Teachers</p>
            <b class="mt-1 block text-2xl text-[var(--brand)]">{{ $stats['total_teachers'] }}</b>
        </div>
        <div class="card p-4">
            <p class="text-xs text-slate-500">Total Customer Jaringan</p>
            <b class="mt-1 block text-2xl text-[var(--ink)]">{{ $stats['total_participants'] }}</b>
        </div>
        <div class="card p-4">
            <p class="text-xs text-slate-500">Saldo Token Anda</p>
            <b class="mt-1 block text-2xl text-emerald-700">{{ number_format($wallet?->available_tokens ?? 0, 0, ',', '.') }}</b>
        </div>
    </div>

    <div class="grid gap-6 {{ $selectedTeacher ? 'lg:grid-cols-[1.25fr_.75fr]' : '' }}">
        <div class="card min-w-0 overflow-hidden">
            <div class="border-b border-slate-100 p-5">
                <h2 class="section-title">Sub-Distributor &amp; List of Teachers</h2>
                <p class="mt-1 text-xs text-slate-400">Klik "Lihat Customer" untuk memeriksa daftar peserta milik Teacher di bawah Anda.</p>
            </div>
            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>Organisasi</th>
                            <th>Tipe</th>
                            <th>Induk</th>
                            <th>Token</th>
                            <th>Customer</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($descendants as $child)
                            <tr>
                                <td>
                                    <div style="padding-left: {{ max(0, ($child->depth - $partner->depth - 1) * 14) }}px;">
                                        <b class="block text-[var(--ink)]">{{ $child->organization_name }}</b>
                                        <span class="text-[10px] text-slate-400">{{ $child->code }} · {{ $child->pic_name }}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge {{ $child->isDistributor() ? 'badge-amber' : 'badge-green' }}">
                                        {{ $child->isDistributor() ? 'Distributor' : 'Teacher / Mitra' }}
                                    </span>
                                </td>
                                <td class="text-xs">{{ $child->parent?->organization_name ?? $partner->organization_name }}</td>
                                <td><b>{{ number_format($child->wallet?->available_tokens ?? 0, 0, ',', '.') }}</b></td>
                                <td><b>{{ $child->participants_count }}</b> orang</td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('siap.partner.network', ['teacher' => $child->id]) }}"
                                           class="text-xs font-bold text-[var(--brand)] hover:underline">Lihat Customer</a>
                                        <button type="button"
                                                @click="transferTargetId = '{{ $child->id }}'; transferTargetName = '{{ addslashes($child->organization_name) }}'; showTransfer = true"
                                                class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-200">
                                            Kirim Token
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-10 text-center text-xs text-slate-400">Belum ada Sub-Distributor atau Teacher di bawah jaringan Anda.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($selectedTeacher)
            <div class="card h-fit min-w-0 overflow-hidden">
                <div class="flex items-start justify-between border-b border-slate-100 p-5">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--brand)]">List of Customers</p>
                        <h3 class="mt-1 text-base font-bold text-[var(--ink)]">{{ $selectedTeacher->organization_name }}</h3>
                        <p class="text-xs text-slate-500">PIC: {{ $selectedTeacher->pic_name }} · {{ $selectedTeacher->participants->count() }} peserta</p>
                    </div>
                    <a href="{{ route('siap.partner.network') }}" class="text-xs font-semibold text-slate-400 hover:text-slate-700">Tutup</a>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($selectedTeacher->participants as $cust)
                        <div class="flex items-center justify-between px-5 py-3.5 text-xs">
                            <div>
                                <b class="block text-[var(--ink)]">{{ $cust->full_name }}</b>
                                <span class="text-[10px] text-slate-400">{{ $cust->code }} · {{ $cust->email }}</span>
                            </div>
                            <span class="badge {{ $cust->status === 'active' ? 'badge-green' : 'badge-amber' }}">
                                {{ strtoupper($cust->status) }}
                            </span>
                        </div>
                    @empty
                        <p class="p-6 text-center text-xs text-slate-400">Teacher ini belum mendaftarkan peserta.</p>
                    @endforelse
                </div>
            </div>
        @endif
    </div>

    {{-- Modal: Tambah Sub-Distributor / Teacher --}}
    <div x-show="showAddChild" style="display: none;" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
        <form method="POST" action="{{ route('siap.partner.network.store') }}" class="my-6 w-full max-w-xl rounded-2xl bg-white shadow-2xl">
            @csrf
            <div class="flex items-start justify-between border-b border-slate-100 p-5 sm:p-6">
                <div>
                    <h2 class="text-lg font-bold text-[var(--ink)]">Tambah Sub-Distributor / Teacher</h2>
                    <p class="mt-1 text-xs text-slate-500">Akun baru otomatis terhubung di bawah pohon jaringan Anda.</p>
                </div>
                <button type="button" @click="showAddChild = false" class="icon-btn">✕</button>
            </div>
            <div class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                <label>
                    <span class="label">Tipe Akun</span>
                    <select name="type" class="input" required>
                        <option value="teacher">Teacher / Mitra Sekolah</option>
                        <option value="distributor">Sub-Distributor</option>
                    </select>
                </label>
                <label>
                    <span class="label">Induk Jaringan</span>
                    <select name="parent_id" class="input">
                        <option value="{{ $partner->id }}">{{ $partner->organization_name }} (Langsung)</option>
                        @foreach($descendants->where('type', 'distributor') as $subDist)
                            <option value="{{ $subDist->id }}">{{ $subDist->organization_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">Nama Organisasi / Sekolah / Klinik</span>
                    <input name="organization_name" class="input" required placeholder="Contoh: SMA Negeri 8 Bandung">
                </label>
                <label>
                    <span class="label">Nama Penanggung Jawab (PIC)</span>
                    <input name="pic_name" class="input" required placeholder="Contoh: Drs. Hendra Wijaya">
                </label>
                <label>
                    <span class="label">Email Login</span>
                    <input name="email" type="email" class="input" required placeholder="pic@sekolah.sch.id">
                </label>
                <label>
                    <span class="label">Kata Sandi</span>
                    <input name="password" type="password" class="input" required minlength="6" placeholder="Minimal 6 karakter">
                </label>
                <label>
                    <span class="label">Kota</span>
                    <input name="city" class="input" placeholder="Bandung">
                </label>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-100 p-5">
                <button type="button" @click="showAddChild = false" class="btn-secondary">Batal</button>
                <button type="submit" class="btn-primary">Simpan &amp; Buat Akun</button>
            </div>
        </form>
    </div>

    {{-- Modal: Transfer Token --}}
    <div x-show="showTransfer" style="display: none;" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
        <form method="POST" action="{{ route('siap.partner.network.transfer') }}" class="my-6 w-full max-w-md rounded-2xl bg-white shadow-2xl">
            @csrf
            <div class="flex items-start justify-between border-b border-slate-100 p-5">
                <div>
                    <h2 class="text-lg font-bold text-[var(--ink)]">Transfer Token Downline</h2>
                    <p class="mt-1 text-xs text-slate-500">Saldo Anda: <b>{{ number_format($wallet?->available_tokens ?? 0, 0, ',', '.') }}</b> token</p>
                </div>
                <button type="button" @click="showTransfer = false" class="icon-btn">✕</button>
            </div>
            <div class="space-y-4 p-5">
                <label class="block">
                    <span class="label">Penerima (Downline)</span>
                    <select name="target_partner_id" x-model="transferTargetId" class="input" required>
                        <option value="" disabled>Pilih Sub-Distributor / Teacher</option>
                        @foreach($descendants as $child)
                            <option value="{{ $child->id }}">{{ $child->organization_name }} ({{ $child->code }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="label">Jumlah Token</span>
                    <input name="amount" type="number" min="1" max="{{ max(1, $wallet?->available_tokens ?? 1) }}" value="100" class="input" required>
                </label>
                <label class="block">
                    <span class="label">Catatan (Opsional)</span>
                    <input name="notes" class="input" placeholder="Alokasi batch asesmen sekolah">
                </label>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-100 p-5">
                <button type="button" @click="showTransfer = false" class="btn-secondary">Batal</button>
                <button type="submit" class="btn-primary">Kirim Token Sekarang</button>
            </div>
        </form>
    </div>
</div>
@endsection
