<?php

namespace App\Services;

use App\Models\SiapAttempt;
use App\Models\SiapCategory;
use App\Models\SiapOrder;
use App\Models\User;
use Carbon\Carbon;

class SuperFingerService
{
    public const FINGER_LABELS = [
        'thumb_right' => 'Jempol Kanan',
        'index_right' => 'Telunjuk Kanan',
        'middle_right' => 'Tengah Kanan',
        'ring_right' => 'Manis Kanan',
        'pinky_right' => 'Kelingking Kanan',
        'thumb_left' => 'Jempol Kiri',
        'index_left' => 'Telunjuk Kiri',
        'middle_left' => 'Tengah Kiri',
        'ring_left' => 'Manis Kiri',
        'pinky_left' => 'Kelingking Kiri',
    ];

    /**
     * Digital-root (1-9) to Psycho Geometric shape mapping.
     */
    private const DIGIT_TO_SHAPE = [
        1 => 'triangle',
        2 => 'circle',
        3 => 'square',
        4 => 'square',
        5 => 'circle',
        6 => 'squiggle',
        7 => 'squiggle',
        8 => 'triangle',
        9 => 'rectangle',
    ];

    /**
     * Find the latest paid SIAP order for the current actor that unlocks Super Finger scanning.
     */
    public function findLatestPaidOrderForActor(?User $user, ?string $guestToken): ?SiapOrder
    {
        if (! $user && ! $guestToken) {
            return null;
        }

        return SiapOrder::query()
            ->where('status', SiapOrder::STATUS_PAID)
            ->whereIn('product_type', [
                SiapOrder::PRODUCT_SUPER_FINGER,
                SiapOrder::PRODUCT_BUNDLE,
            ])
            ->where(function ($query) use ($user, $guestToken) {
                if ($user) {
                    $query->where('user_id', $user->id);
                } else {
                    $query->where('guest_token', $guestToken);
                }
            })
            ->latest('paid_at')
            ->latest('id')
            ->first();
    }

    /**
     * Resolve an existing birth date (Y-m-d) for the current order/actor without prompting again.
     */
    public function resolveActorBirthDate(SiapOrder $order, ?User $user): ?string
    {
        $candidates = [
            $order->user?->birth_date,
            $user?->birth_date,
            $order->attempt?->birth_date,
            session('siap_sf_birth_date'),
        ];

        foreach ($candidates as $candidate) {
            if (! empty($candidate)) {
                try {
                    return Carbon::parse($candidate)->format('Y-m-d');
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        if ($order->guest_token) {
            $guestAttemptDate = SiapAttempt::query()
                ->where('guest_token', $order->guest_token)
                ->whereNotNull('birth_date')
                ->latest('id')
                ->value('birth_date');

            if (! empty($guestAttemptDate)) {
                try {
                    return Carbon::parse($guestAttemptDate)->format('Y-m-d');
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return null;
    }

    /**
     * Compute the base-10 digital root (1..9) from DDMMYYYY digits of the birth date.
     */
    public function computeBirthDateDigit(string $birthDate): int
    {
        $digits = Carbon::parse($birthDate)->format('dmY');
        $sum = array_sum(array_map('intval', str_split($digits)));

        return $sum > 0 ? (($sum - 1) % 9) + 1 : 9;
    }

    /**
     * Map a birth date to one of the 5 Psycho Geometric shape slugs.
     */
    public function resolveShapeFromBirthDate(string $birthDate): string
    {
        $digit = $this->computeBirthDateDigit($birthDate);

        return self::DIGIT_TO_SHAPE[$digit] ?? 'square';
    }

    /**
     * Deterministically map birth date to one of the 5 Psycho Geometric profiles,
     * attach visual gimmick scan metrics, and persist onto the paid SiapOrder.
     *
     * @param  array<string, mixed>  $metrics
     * @return array<string, mixed>
     */
    public function analyzeAndPersist(SiapOrder $order, array $metrics, string $birthDate): array
    {
        $ridgeDensity = $this->clampScore((float) ($metrics['ridge_density'] ?? 50));
        $curvatureScore = $this->clampScore((float) ($metrics['curvature_score'] ?? 50));
        $symmetryRatio = $this->clampScore((float) ($metrics['symmetry_ratio'] ?? 50));
        $sharpnessScore = $this->clampScore((float) ($metrics['sharpness_score'] ?? 50));

        $fingerLabel = (string) ($metrics['finger_label'] ?? 'all_ten');
        $fingersCaptured = max(1, min(10, (int) ($metrics['fingers_captured'] ?? ($fingerLabel === 'all_ten' ? 10 : 1))));

        if ($fingerLabel === 'all_ten') {
            $fingerDisplay = $fingersCaptured === 10
                ? '10 Sidik Jari Lengkap'
                : "{$fingersCaptured} Sidik Jari";
        } elseif (array_key_exists($fingerLabel, self::FINGER_LABELS)) {
            $fingerDisplay = self::FINGER_LABELS[$fingerLabel];
        } else {
            $fingerLabel = 'index_right';
            $fingerDisplay = self::FINGER_LABELS[$fingerLabel];
        }

        $shapeSlug = $this->resolveShapeFromBirthDate($birthDate);
        $profile = $this->resolveShapeProfile($shapeSlug);

        $dominantPotentials = $this->buildShapeStrengthBars(
            $shapeSlug,
            $profile['color'],
            $ridgeDensity,
            $curvatureScore,
            $symmetryRatio
        );

        $scannedAt = now();

        $result = [
            'archetype_slug' => $shapeSlug,
            'pattern_name' => $profile['name'],
            'pattern_badge' => strtoupper($shapeSlug).' · '.$profile['symbol'],
            'shape_symbol' => $profile['symbol'],
            'shape_color' => $profile['color'],
            'intelligence_title' => $profile['label'],
            'summary' => $profile['description'],
            'finger_label' => $fingerLabel,
            'finger_display' => $fingerDisplay,
            'fingers_captured' => $fingersCaptured,
            'confidence_label' => 'Indikasi Awal Super Finger',
            'metrics' => [
                'ridge_density' => $ridgeDensity,
                'curvature_score' => $curvatureScore,
                'symmetry_ratio' => $symmetryRatio,
                'sharpness_score' => $sharpnessScore,
            ],
            'visual_signature_hash' => isset($metrics['visual_signature_hash'])
                ? substr((string) $metrics['visual_signature_hash'], 0, 64)
                : null,
            'dominant_potentials' => $dominantPotentials,
            'core_traits' => $profile['core_traits'],
            'learning_tendency' => $profile['learning_style'],
            'growth_tip' => $profile['communication_style'],
            'disclaimer' => 'Hasil ini merupakan indikasi awal dari pemindaian Super Finger. Untuk analisis yang lebih faktual, komprehensif, dan tervalidasi secara perilaku—termasuk profil lengkap, gaya belajar, komunikasi, kerja tim, serta rekomendasi akademik & karier—lanjutkan ke Psycho Geometric Test dan Multiple Intelligence Test di SIAP.',
            'scanned_at' => $scannedAt->toIso8601String(),
        ];

        $order->update([
            'super_finger_result' => $result,
            'super_finger_scanned_at' => $scannedAt,
        ]);

        return $result;
    }

    private function clampScore(float $value): int
    {
        return (int) max(0, min(100, round($value)));
    }

    /**
     * @return array{name: string, label: string, symbol: string, color: string, description: string, core_traits: array<int, string>, learning_style: string, communication_style: string}
     */
    private function resolveShapeProfile(string $shapeSlug): array
    {
        $category = SiapCategory::query()
            ->where('slug', $shapeSlug)
            ->whereHas('assessment', fn ($q) => $q->where('slug', 'psycho-geometric'))
            ->first();

        $fallback = $this->fallbackShapeCatalog()[$shapeSlug] ?? $this->fallbackShapeCatalog()['square'];

        if (! $category) {
            return $fallback;
        }

        $details = is_array($category->details) ? $category->details : [];
        $rawStrengths = (string) ($details['personal_strength'] ?? '');
        $traits = collect(explode(';', $rawStrengths))
            ->map(fn ($item) => ucfirst(trim($item, " \t\n\r\0\x0B.")))
            ->filter()
            ->take(4)
            ->values()
            ->all();

        return [
            'name' => $category->name ?: $fallback['name'],
            'label' => $category->label ?: $fallback['label'],
            'symbol' => $category->symbol ?: $fallback['symbol'],
            'color' => $category->color ?: $fallback['color'],
            'description' => $category->description ?: $fallback['description'],
            'core_traits' => $traits !== [] ? $traits : $fallback['core_traits'],
            'learning_style' => (string) ($details['learning_style'] ?? $fallback['learning_style']),
            'communication_style' => (string) ($details['communication_style'] ?? $fallback['communication_style']),
        ];
    }

    /**
     * @return array<int, array{slug: string, name: string, score: int, color: string}>
     */
    private function buildShapeStrengthBars(
        string $shapeSlug,
        string $shapeColor,
        int $ridgeDensity,
        int $curvatureScore,
        int $symmetryRatio
    ): array {
        $dimensions = [
            'square' => [
                ['slug' => 'structured-analysis', 'name' => 'Ketelitian & Analisis Terstruktur', 'color' => $shapeColor],
                ['slug' => 'consistency', 'name' => 'Konsistensi & Standar Kualitas', 'color' => '#2563EB'],
                ['slug' => 'planning', 'name' => 'Perencanaan Sistematis', 'color' => '#0D9488'],
            ],
            'triangle' => [
                ['slug' => 'goal-focus', 'name' => 'Fokus Target & Eksekusi', 'color' => $shapeColor],
                ['slug' => 'decisiveness', 'name' => 'Ketegasan Pengambilan Keputusan', 'color' => '#B91C1C'],
                ['slug' => 'leadership', 'name' => 'Inisiatif & Penggerak Tim', 'color' => '#D97706'],
            ],
            'rectangle' => [
                ['slug' => 'adaptability', 'name' => 'Keterbukaan & Adaptabilitas', 'color' => $shapeColor],
                ['slug' => 'curiosity', 'name' => 'Rasa Ingin Tahu & Eksplorasi', 'color' => '#2563EB'],
                ['slug' => 'growth-readiness', 'name' => 'Kesiapan Bertumbuh & Transisi', 'color' => '#059669'],
            ],
            'circle' => [
                ['slug' => 'empathy', 'name' => 'Empati & Kepekaan Relasional', 'color' => $shapeColor],
                ['slug' => 'collaboration', 'name' => 'Kolaborasi & Harmonisasi Tim', 'color' => '#2563EB'],
                ['slug' => 'listening', 'name' => 'Komunikasi Suportif', 'color' => '#7C3AED'],
            ],
            'squiggle' => [
                ['slug' => 'creativity', 'name' => 'Kreativitas & Ide Orisinal', 'color' => $shapeColor],
                ['slug' => 'associative-thinking', 'name' => 'Koneksi Gagasan Lintas Bidang', 'color' => '#E11D48'],
                ['slug' => 'experimentation', 'name' => 'Keberanian Bereksperimen', 'color' => '#0D9488'],
            ],
        ];

        $items = $dimensions[$shapeSlug] ?? $dimensions['square'];
        $scores = [
            min(95, max(76, (int) round(72 + ($curvatureScore * 0.12) + ($ridgeDensity * 0.10)))),
            min(92, max(72, (int) round(68 + ($symmetryRatio * 0.12) + ($ridgeDensity * 0.10)))),
            min(89, max(68, (int) round(65 + ($curvatureScore * 0.10) + ($symmetryRatio * 0.12)))),
        ];

        $result = [];
        foreach ($items as $index => $item) {
            $result[] = [
                'slug' => $item['slug'],
                'name' => $item['name'],
                'score' => $scores[$index] ?? 78,
                'color' => $item['color'],
            ];
        }

        return $result;
    }

    /**
     * Embedded fallback copy matching the 5 Psycho Geometric categories.
     *
     * @return array<string, array<string, mixed>>
     */
    private function fallbackShapeCatalog(): array
    {
        return [
            'square' => [
                'name' => 'Square (Kotak)',
                'label' => 'Terstruktur • Teliti • Sistematis',
                'symbol' => '■',
                'color' => '#4783C8',
                'description' => 'Cenderung menyukai keteraturan, kejelasan, konsistensi, dan langkah yang terencana. Biasanya nyaman ketika tujuan, aturan, serta ekspektasi dijelaskan dengan rinci. Dalam situasi baru, ia dapat mengamati dan mengumpulkan informasi sebelum bertindak.',
                'core_traits' => [
                    'Teliti dan terorganisasi dalam menuntaskan pekerjaan',
                    'Konsisten serta dapat diandalkan menjaga standar kualitas',
                    'Memperhatikan detail dan kuat dalam mengikuti prosedur',
                    'Menyelesaikan tugas secara bertahap dan terukur',
                ],
                'learning_style' => 'Cenderung terbantu oleh materi runtut, contoh konkret, catatan terstruktur, agenda belajar, checklist, serta pemecahan tugas besar menjadi tahapan kecil.',
                'communication_style' => 'Cenderung menyukai komunikasi jelas, spesifik, runtut, dan berbasis fakta; tetap latih fleksibilitas saat informasi belum lengkap.',
            ],
            'triangle' => [
                'name' => 'Triangle (Segitiga)',
                'label' => 'Berorientasi tujuan • Tegas • Penggerak',
                'symbol' => '▲',
                'color' => '#DF2020',
                'description' => 'Cenderung berorientasi pada tujuan, hasil, tantangan, dan kemajuan. Dapat menikmati situasi yang memberi kesempatan mengambil inisiatif, membuat keputusan, dan melihat dampak tindakan.',
                'core_traits' => [
                    'Berani mengambil inisiatif dan fokus pada target',
                    'Tegas, cepat bertindak, dan berorientasi solusi',
                    'Kompetitif secara konstruktif dalam mengejar hasil',
                    'Mampu menggerakkan orang lain menuju tujuan bersama',
                ],
                'learning_style' => 'Cenderung terbantu oleh target menantang, pembelajaran berbasis proyek, studi kasus, dan penerapan langsung dengan batas waktu realistis.',
                'communication_style' => 'Cenderung langsung, ringkas, tegas, dan berorientasi keputusan; latih mendengar sampai tuntas serta mempertimbangkan masukan anggota.',
            ],
            'rectangle' => [
                'name' => 'Rectangle (Persegi Panjang)',
                'label' => 'Eksploratif • Transisi • Mencari arah',
                'symbol' => '▭',
                'color' => '#D18637',
                'description' => 'Dalam kerangka ini, Rectangle dipahami sebagai fase eksplorasi atau pencarian arah yang terbuka pada perspektif baru, pembelajaran lintas bidang, dan pertumbuhan diri bertahap.',
                'core_traits' => [
                    'Terbuka pada perubahan dan mau mencoba pendekatan baru',
                    'Adaptif serta peka terhadap pengalaman belajar yang beragam',
                    'Berpotensi menemukan sudut pandang unik lintas bidang',
                    'Mampu berkembang pesat saat eksplorasi disertai refleksi',
                ],
                'learning_style' => 'Dapat terbantu oleh variasi metode, eksperimen belajar 1–2 minggu, portofolio, dan umpan balik berkala untuk menemukan kebiasaan inti.',
                'communication_style' => 'Nyaman dengan pertanyaan terbuka dan ruang merumuskan gagasan; latih menyatakan komitmen dan prioritas sementara dengan jelas.',
            ],
            'circle' => [
                'name' => 'Circle (Lingkaran)',
                'label' => 'Empatik • Kolaboratif • Relasional',
                'symbol' => '●',
                'color' => '#439D8A',
                'description' => 'Cenderung memperhatikan hubungan, suasana, dan kebutuhan orang lain. Dapat menikmati kerja sama, mendengarkan, serta membangun rasa kebersamaan dalam kelompok.',
                'core_traits' => [
                    'Empatik, suportif, dan menjadi pendengar yang baik',
                    'Mampu membangun relasi hangat dan menjaga keharmonisan',
                    'Kooperatif dan peka terhadap dinamika suasana kelompok',
                    'Sering berperan sebagai penghubung dan fasilitator tim',
                ],
                'learning_style' => 'Cenderung terbantu oleh diskusi terarah, belajar berpasangan/kelompok, tutor sebaya, dan mengaitkan materi dengan pengalaman nyata.',
                'communication_style' => 'Cenderung hangat, suportif, dan memperhatikan perasaan lawan bicara; latih menyampaikan kritik serta batas diri secara jujur dan sopan.',
            ],
            'squiggle' => [
                'name' => 'Squiggle (Garis Bergelombang)',
                'label' => 'Kreatif • Imajinatif • Eksperimental',
                'symbol' => '〰',
                'color' => '#8065CF',
                'description' => 'Cenderung tertarik pada gagasan, kemungkinan, kreativitas, dan cara pandang yang tidak biasa. Dapat menikmati kebebasan bereksperimen dan menghubungkan ide dari berbagai bidang.',
                'core_traits' => [
                    'Imajinatif dan produktif menghasilkan banyak ide baru',
                    'Fleksibel, ingin tahu, dan melihat hubungan yang tidak biasa',
                    'Berani bereksperimen dengan pendekatan kreatif',
                    'Mampu menawarkan alternatif solusi pemecah kebuntuan',
                ],
                'learning_style' => 'Cenderung terbantu oleh proyek kreatif, mind map, prototipe, dan brainstorming dengan tahapan jelas agar ide tuntas dikerjakan.',
                'communication_style' => 'Cenderung ekspresif dan asosiatif menggunakan cerita atau analogi visual; latih merangkum inti agar ide siap dijalankan tim.',
            ],
        ];
    }
}
