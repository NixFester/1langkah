@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', 'Jaringan & Mitra — Pusat SIAP')

@section('content')
<div x-data="{ showAdd: false, showMou: false, mouPartnerId: '{{ $selectedPartner?->id ?? '' }}', grantType: 'tokens' }">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[var(--ink)] sm:text-[28px]">Pohon Jaringan &amp; Mitra</h1>
            <p class="mt-1 text-sm text-slate-500">Overview top-down: Pusat → Distributor → Sub-Distributor / Teacher → Customer.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" @click="showMou = true" class="btn-secondary">Aktivasi MOU / Grant Token</button>
            <button type="button" @click="showAdd = true" class="btn-primary">+ Tambah Distributor / Teacher</button>
        </div>
    </div>

    <div class="grid gap-6 {{ $selectedPartner ? 'lg:grid-cols-[1.35fr_.65fr]' : '' }}">
        <div class="card min-w-0 overflow-hidden">
            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>Hierarki Organisasi</th>
                            <th>Tipe</th>
                            <th>Token</th>
                            <th>Paket Aktif</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($partners as $p)
                            @php
                                $activeSub = $p->subscriptions->first(fn ($s) => $s->isCurrentlyActive());
                            @endphp
                            <tr>
                                <td>
                                    <div style="padding-left: {{ $p->depth * 18 }}px;">
                                        <b class="block text-[var(--ink)]">{{ $p->organization_name }}</b>
                                        <span class="text-[10px] text-slate-400">{{ $p->code }} · {{ $p->pic_name }} · {{ $p->participants_count }} customer</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge {{ $p->isDistributor() ? 'badge-amber' : 'badge-green' }}">
                                        {{ $p->isDistributor() ? 'Distributor' : 'Teacher' }}
                                    </span>
                                </td>
                                <td><b>{{ number_format($p->wallet?->available_tokens ?? 0, 0, ',', '.') }}</b></td>
                                <td>
                                    @if($activeSub)
                                        <span class="badge badge-green">{{ $activeSub->package?->name }}</span>
                                    @else
                                        <span class="text-xs text-slate-400">Token</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $p->verification_status === 'verified' ? 'badge-green' : 'badge-slate' }}">
                                        {{ ucfirst($p->verification_status) }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('admin.siap.pusat.network', ['partner' => $p->id]) }}" class="text-xs font-bold text-[var(--brand)] hover:underline">Detail</a>
                                        <button type="button" @click="mouPartnerId = '{{ $p->id }}'; showMou = true" class="text-xs font-semibold text-slate-600 hover:text-[var(--ink)]">Grant</button>
                                        <form method="POST" action="{{ route('admin.siap.pusat.network.toggle-status', $p) }}">
                                            @csrf
                                            <button type="submit" class="text-[11px] text-slate-400 hover:text-red-600">
                                                {{ $p->verification_status === 'verified' ? 'Suspend' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-10 text-center text-xs text-slate-400">Belum ada data mitra.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($selectedPartner)
            <div class="card h-fit min-w-0 p-5">
                <div class="flex items-start justify-between border-b border-slate-100 pb-4">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--brand)]">{{ strtoupper($selectedPartner->type) }}</p>
                        <h3 class="mt-1 text-lg font-bold text-[var(--ink)]">{{ $selectedPartner->organization_name }}</h3>
                        <p class="text-xs text-slate-500">PIC: {{ $selectedPartner->pic_name }} · {{ $selectedPartner->city }}</p>
                    </div>
                    <a href="{{ route('admin.siap.pusat.network') }}" class="text-xs text-slate-400">Tutup</a>
                </div>

                @if($selectedPartner->children->isNotEmpty())
                    <h4 class="mt-4 text-xs font-bold uppercase tracking-wider text-slate-500">Downline Langsung ({{ $selectedPartner->children->count() }})</h4>
                    <ul class="mt-2 space-y-2 text-xs">
                        @foreach($selectedPartner->children as $child)
                            <li class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2">
                                <span><b>{{ $child->organization_name }}</b> ({{ $child->type }})</span>
                                <span>{{ $child->wallet?->available_tokens ?? 0 }}T</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <h4 class="mt-5 text-xs font-bold uppercase tracking-wider text-slate-500">List of Customers ({{ $selectedPartner->participants->count() }})</h4>
                <div class="mt-2 max-h-72 space-y-2 overflow-y-auto text-xs">
                    @forelse($selectedPartner->participants as $cust)
                        <div class="flex items-center justify-between rounded-lg border border-slate-100 px-3 py-2">
                            <div>
                                <b class="block">{{ $cust->full_name }}</b>
                                <span class="text-[10px] text-slate-400">{{ $cust->activation_code }}</span>
                            </div>
                            <span class="badge {{ $cust->status === 'active' ? 'badge-green' : 'badge-amber' }}">{{ $cust->status }}</span>
                        </div>
                    @empty
                        <p class="text-slate-400">Belum ada peserta.</p>
                    @endforelse
                </div>
            </div>
        @endif
    </div>

    {{-- Modal: Tambah Distributor / Teacher --}}
    <div x-show="showAdd" style="display: none;" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
        <form method="POST" action="{{ route('admin.siap.pusat.network.store') }}" class="my-6 w-full max-w-xl rounded-2xl bg-white shadow-2xl">
            @csrf
            <div class="flex items-start justify-between border-b border-slate-100 p-5 sm:p-6">
                <div>
                    <h2 class="text-lg font-bold text-[var(--ink)]">Tambah Distributor / Teacher</h2>
                    <p class="mt-1 text-xs text-slate-500">Buat akun baru di bawah Pusat atau di bawah Distributor tertentu.</p>
                </div>
                <button type="button" @click="showAdd = false" class="icon-btn">✕</button>
            </div>
            <div class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                <label>
                    <span class="label">Tipe Mitra</span>
                    <select name="type" class="input" required>
                        <option value="distributor">Distributor</option>
                        <option value="teacher">Teacher / Mitra</option>
                    </select>
                </label>
                <label>
                    <span class="label">Induk Jaringan</span>
                    <select name="parent_id" class="input">
                        <option value="">Pusat (Langsung)</option>
                        @foreach($distributors as $dist)
                            <option value="{{ $dist->id }}">{{ $dist->organization_name }} ({{ $dist->code }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">Nama Organisasi</span>
                    <input name="organization_name" class="input" required placeholder="Contoh: Distributor Jawa Barat">
                </label>
                <label>
                    <span class="label">Nama PIC</span>
                    <input name="pic_name" class="input" required>
                </label>
                <label>
                    <span class="label">Email Login</span>
                    <input name="email" type="email" class="input" required>
                </label>
                <label>
                    <span class="label">Kata Sandi</span>
                    <input name="password" type="password" class="input" required minlength="6">
                </label>
                <label>
                    <span class="label">Token Awal (Opsional)</span>
                    <input name="initial_tokens" type="number" min="0" value="0" class="input">
                </label>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-100 p-5">
                <button type="button" @click="showAdd = false" class="btn-secondary">Batal</button>
                <button type="submit" class="btn-primary">Simpan Mitra</button>
            </div>
        </form>
    </div>

    {{-- Modal: Grant Token / Aktivasi MOU Paket 1 Tahun --}}
    <div x-show="showMou" style="display: none;" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/50 p-4">
        <form method="POST" action="{{ route('admin.siap.pusat.network.mou-grant') }}" class="my-6 w-full max-w-md rounded-2xl bg-white shadow-2xl">
            @csrf
            <div class="flex items-start justify-between border-b border-slate-100 p-5">
                <div>
                    <h2 class="text-lg font-bold text-[var(--ink)]">Grant Token / Aktivasi MOU</h2>
                    <p class="mt-1 text-xs text-slate-500">Untuk deal offline sekolah (mis. MOU Rp15 jt) atau top-up manual.</p>
                </div>
                <button type="button" @click="showMou = false" class="icon-btn">✕</button>
            </div>
            <div class="space-y-4 p-5">
                <label class="block">
                    <span class="label">Pilih Mitra / Distributor</span>
                    <select name="siap_partner_id" x-model="mouPartnerId" class="input" required>
                        <option value="" disabled>Pilih mitra</option>
                        @foreach($partners as $p)
                            <option value="{{ $p->id }}">{{ $p->organization_name }} ({{ $p->code }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="label">Jenis Pemberian</span>
                    <select name="grant_type" x-model="grantType" class="input">
                        <option value="tokens">Kredit Token</option>
                        <option value="package">Aktivasi Paket Unlimited 1 Tahun</option>
                    </select>
                </label>
                <label x-show="grantType === 'tokens'" class="block">
                    <span class="label">Jumlah Token</span>
                    <input name="token_amount" type="number" min="1" value="100" class="input">
                </label>
                <label x-show="grantType === 'package'" style="display: none;" class="block">
                    <span class="label">Pilih Paket Tahunan</span>
                    <select name="siap_package_id" class="input">
                        @foreach($packages as $pkg)
                            <option value="{{ $pkg->id }}">{{ $pkg->name }} (Rp{{ number_format($pkg->price_idr, 0, ',', '.') }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="label">Catatan MOU</span>
                    <input name="notes" class="input" placeholder="Nomor MOU / keterangan transfer">
                </label>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-100 p-5">
                <button type="button" @click="showMou = false" class="btn-secondary">Batal</button>
                <button type="submit" class="btn-primary">Eksekusi Grant</button>
            </div>
        </form>
    </div>
</div>
@endsection
