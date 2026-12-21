@extends('layouts.siap-v2', ['mode' => 'pusat'])

@section('title', __('app.siap_simulate_menu') . ' — Admin SIAP')

@section('content')
    <div class="mx-auto max-w-4xl space-y-5">
        @if (session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if (session('info'))
            <div class="rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800">{{ session('info') }}</div>
        @endif
        @if (session('error'))
            <div class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</div>
        @endif

        <div class="flex min-h-[70vh] items-center justify-center rounded-3xl bg-slate-900/5 p-4 sm:p-8">
            <div role="dialog" aria-modal="true" aria-labelledby="sim-modal-title"
                class="card w-full max-w-xl p-6 shadow-2xl sm:p-8">
                <div class="mb-5 flex items-center gap-3.5">
                    <span class="stat-icon brand !h-12 !w-12 shrink-0">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="9"/>
                            <circle cx="12" cy="12" r="5"/>
                            <circle cx="12" cy="12" r="1.5" fill="currentColor"/>
                        </svg>
                    </span>
                    <div>
                        <span class="badge badge-amber">{{ __('app.siap_sim_modal_badge') }}</span>
                        <h1 id="sim-modal-title" class="mt-1.5 text-xl font-bold text-[var(--ink)] sm:text-2xl">
                            {{ __('app.siap_sim_modal_title') }}
                        </h1>
                    </div>
                </div>

                <p class="body-text">
                    {{ __('app.siap_sim_modal_intro') }}
                </p>

                <ul class="my-5 space-y-3">
                    <li class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-sm text-amber-950">
                        <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
                        <span>{{ __('app.siap_sim_modal_point_temp') }}</span>
                    </li>
                    <li class="flex items-start gap-3 rounded-2xl border border-blue-200 bg-blue-50 p-3.5 text-sm text-blue-950">
                        <svg class="mt-0.5 h-5 w-5 shrink-0 text-blue-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 3v4m0 10v4M3 12h4m10 0h4m-2.6-6.4-2.8 2.8M8.4 15.6l-2.8 2.8m0-12.8 2.8 2.8m7.2 7.2 2.8 2.8"/></svg>
                        <span>{{ __('app.siap_sim_modal_point_replay') }}</span>
                    </li>
                    <li class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-3.5 text-sm text-slate-800">
                        <svg class="mt-0.5 h-5 w-5 shrink-0 text-slate-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                        <span>{{ __('app.siap_sim_modal_point_sandbox') }}</span>
                    </li>
                </ul>

                <div class="mb-6 rounded-xl border px-3.5 py-2.5 text-xs font-semibold {{ ($sandboxConfigured && $sandboxWebhookConfigured) ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800' }}">
                    {{ ($sandboxConfigured && $sandboxWebhookConfigured) ? '✓ ' . __('app.siap_sim_sandbox_ready') : '⚠ ' . __('app.siap_sim_sandbox_missing') }}
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <a href="{{ route('admin.siap.index') }}" class="btn-secondary">
                        {{ __('app.siap_sim_cancel_btn') }}
                    </a>
                    <form action="{{ route('admin.siap.simulate.start') }}" method="POST" class="m-0">
                        @csrf
                        <button type="submit" class="btn-primary">
                            <span>{{ __('app.siap_sim_start_btn') }}</span>
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
