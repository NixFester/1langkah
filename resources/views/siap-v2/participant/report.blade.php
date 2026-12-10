<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan Hasil — SIAP 1LANGKAH</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/siap-v2.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[var(--canvas)] p-4 py-8 text-[var(--ink)] sm:p-8">
    <div class="mx-auto mb-5 flex max-w-[900px] items-center justify-between">
        <a href="{{ route('siap.participant.portal') }}" class="text-sm font-semibold text-slate-500 hover:text-[var(--brand)]">
            ← Kembali ke Portal Saya
        </a>
        <button type="button" onclick="window.print()" class="btn-secondary">Cetak PDF</button>
    </div>

    @include('siap-v2.partials.report-body', ['attempt' => $attempt])
</body>
</html>
