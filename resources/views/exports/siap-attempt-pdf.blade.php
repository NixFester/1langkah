<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Hasil Lengkap Asesmen SIAP — {{ $attempt->participant_name ?? $attempt->user?->name ?? 'Peserta' }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #111827; margin: 24px; font-size: 12px; line-height: 1.5; }
        .toolbar { display: flex; justify-content: flex-end; gap: 8px; margin-bottom: 16px; }
        .btn { background: #E50000; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 12px; text-decoration: none; display: inline-block; }
        .btn-secondary { background: #f3f4f6; color: #374151; border: 1px solid #d1d5db; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #E50000; padding-bottom: 14px; margin-bottom: 18px; gap: 16px; }
        .title { font-size: 20px; font-weight: bold; margin: 0 0 4px 0; color: #111827; }
        .subtitle { color: #4b5563; margin: 2px 0; }
        .section { margin-top: 18px; }
        .section-title { font-size: 14px; font-weight: bold; color: #111827; margin: 0 0 8px 0; border-bottom: 1px solid #e5e7eb; padding-bottom: 4px; }
        .meta-grid { display: table; width: 100%; border-collapse: collapse; margin-bottom: 12px; background: #f9fafb; border: 1px solid #e5e7eb; }
        .meta-row { display: table-row; }
        .meta-cell { display: table-cell; padding: 8px 12px; border-bottom: 1px solid #e5e7eb; width: 50%; vertical-align: top; }
        .highlight { background: #fef2f2; border: 1px solid #fecaca; border-radius: 6px; padding: 12px 14px; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #d1d5db; padding: 7px 10px; text-align: left; vertical-align: top; }
        th { background-color: #f3f4f6; font-weight: bold; text-transform: uppercase; font-size: 10px; }
        .card { border: 1px solid #e5e7eb; border-radius: 6px; padding: 10px 12px; margin-bottom: 10px; page-break-inside: avoid; }
        .card-header { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 4px; }
        .card-title { font-size: 13px; font-weight: bold; margin: 0; }
        .detail-label { font-weight: bold; margin-top: 6px; display: block; color: #1f2937; }
        ul { margin: 2px 0 0 18px; padding: 0; }
        .disclaimer { margin-top: 18px; padding-top: 10px; border-top: 1px solid #e5e7eb; font-size: 11px; color: #6b7280; }
        @media print {
            .no-print { display: none !important; }
            body { margin: 0; }
        }
    </style>
</head>
<body onload="window.print()">
    @php
        $assessment = $attempt->assessment;
        $participantName = $attempt->participant_name ?? $attempt->user?->name ?? 'Peserta';
        $dominantProfile = $attempt->dominant_profile ?? [];
        $topPct = $scores[0]['percentage'] ?? 0;
    @endphp

    <div class="toolbar no-print">
        <a href="{{ route('siap.results', $attempt) }}" class="btn btn-secondary">&larr; Kembali ke Hasil</a>
        <button type="button" class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="header">
        <div>
            <h1 class="title">Laporan Hasil Lengkap Asesmen SIAP</h1>
            <p class="subtitle"><strong>{{ $assessment?->title }}</strong> · ID Laporan: SIAP-{{ $attempt->id }}</p>
            <p class="subtitle">Dicetak pada: {{ now()->format('d/m/Y H:i') }}</p>
        </div>
        <div style="text-align: right;">
            <strong style="color: #15803d;">FULL RESULT UNLOCKED</strong><br>
            @if($certificate)
                <small>No. Sertifikat: <strong>{{ $certificate->certificate_number }}</strong></small>
            @endif
        </div>
    </div>

    <div class="meta-grid">
        <div class="meta-row">
            <div class="meta-cell">
                <strong>Nama Peserta:</strong> {{ $participantName }}<br>
                <strong>Email Google:</strong> {{ $attempt->google_email ?? $attempt->user?->email ?? '-' }}<br>
                <strong>No. WhatsApp:</strong> {{ $attempt->whatsapp ?? '-' }}
            </div>
            <div class="meta-cell">
                <strong>TTL:</strong> {{ $attempt->formatted_ttl }}<br>
                <strong>Alamat:</strong> {{ $attempt->address ?? '-' }}<br>
                <strong>Tanggal Selesai:</strong> {{ $attempt->completed_at?->format('d/m/Y H:i') ?? '-' }}
            </div>
        </div>
    </div>

    <div class="highlight">
        <strong>Profil Dominan:</strong> {{ $dominantProfile['label'] ?? '-' }}
        (Skor tertinggi: <strong>{{ $topPct }}%</strong>)
    </div>

    <div class="section">
        <h2 class="section-title">Ringkasan Skor Seluruh Kategori</h2>
        <table>
            <thead>
                <tr>
                    <th style="width: 36px;">No</th>
                    <th>Kategori</th>
                    <th style="width: 140px;">Label</th>
                    <th style="width: 80px;">Skor</th>
                    <th>Ringkasan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($scores as $idx => $s)
                    @php
                        $cat = $categoriesBySlug->get($s['slug'] ?? '');
                    @endphp
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td>
                            <strong>
                                @if(!empty($s['symbol'])){{ $s['symbol'] }} @endif{{ $s['name'] ?? '-' }}
                            </strong>
                        </td>
                        <td>{{ $cat?->label ?? ($s['label'] ?? '-') }}</td>
                        <td><strong>{{ $s['percentage'] ?? 0 }}%</strong></td>
                        <td>{{ $cat?->description ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="section">
        <h2 class="section-title">Interpretasi Lengkap per Kategori</h2>
        @foreach($scores as $i => $s)
            @php
                $cat = $categoriesBySlug->get($s['slug'] ?? '');
                $details = $cat?->details ?? [];
            @endphp
            @if($cat)
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            #{{ $i + 1 }} — @if($cat->symbol){{ $cat->symbol }} @endif{{ $cat->name }}
                        </h3>
                        <strong>{{ $s['percentage'] ?? 0 }}%</strong>
                    </div>
                    <p style="margin: 2px 0 6px 0; color: #4b5563;">{{ $cat->description }}</p>

                    @if($assessment?->isForcedChoice())
                        @foreach([
                            'Love Language' => 'love_language',
                            'Personal Strength' => 'personal_strength',
                            'Learning Style & Strategy' => 'learning_style',
                            'Communication Style' => 'communication_style',
                            'Teamwork Style' => 'teamwork_style',
                            'Academic Exploration' => 'academic_exploration',
                            'Career Exploration' => 'career_exploration',
                            'Entrepreneurship Potential' => 'entrepreneurship_potential',
                            'Practice (Latihan Mingguan)' => 'practice',
                        ] as $secTitle => $secKey)
                            @if(!empty($details[$secKey]))
                                <span class="detail-label">{{ $secTitle }}</span>
                                <span>{{ $details[$secKey] }}</span>
                            @endif
                        @endforeach
                    @else
                        @if(!empty($details['personal_strength']))
                            <span class="detail-label">Personal Strength</span>
                            <ul>
                                @foreach((array) $details['personal_strength'] as $point)
                                    <li>{{ $point }}</li>
                                @endforeach
                            </ul>
                        @endif

                        @if(!empty($details['learning_style']))
                            <span class="detail-label">Learning Style &amp; Learning Strategy</span>
                            <ul>
                                @foreach((array) $details['learning_style'] as $tip)
                                    <li>{{ $tip }}</li>
                                @endforeach
                            </ul>
                        @endif

                        @foreach([
                            'Academic Exploration' => 'academic_exploration',
                            'Career Exploration' => 'career_exploration',
                            'Entrepreneurship Potential' => 'entrepreneurship_potential',
                        ] as $secTitle => $secKey)
                            @if(!empty($details[$secKey]))
                                <span class="detail-label">{{ $secTitle }}</span>
                                <span>{{ $details[$secKey] }}</span>
                            @endif
                        @endforeach

                        @if(!empty($details['daily_practice']))
                            <span class="detail-label">Praktik Sehari-hari</span>
                            <ul>
                                @foreach((array) $details['daily_practice'] as $practice)
                                    <li>{{ $practice }}</li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>
            @endif
        @endforeach
    </div>

    @if(!empty($recommendations))
        <div class="section" style="page-break-inside: avoid;">
            <h2 class="section-title">Rekomendasi Pengembangan Personal</h2>
            <table>
                <thead>
                    <tr>
                        <th style="width: 28%;">Fokus Pengembangan</th>
                        <th>Rekomendasi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($recommendations as $row)
                        <tr>
                            <td><strong>{{ $row['focus'] }}</strong></td>
                            <td style="white-space: pre-line;">{{ $row['recommendation'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if($assessment?->disclaimer)
        <p class="disclaimer">{{ $assessment->disclaimer }}</p>
    @endif
</body>
</html>
