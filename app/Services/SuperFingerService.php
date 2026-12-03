<?php

namespace App\Services;

use App\Models\SiapOrder;
use App\Models\User;

class SuperFingerService
{
    public const FINGER_LABELS = [
        'thumb_right' => 'Ibu Jari Kanan',
        'index_right' => 'Telunjuk Kanan',
        'middle_right' => 'Jari Tengah Kanan',
        'thumb_left' => 'Ibu Jari Kiri',
        'index_left' => 'Telunjuk Kiri',
        'middle_left' => 'Jari Tengah Kiri',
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
     * Deterministically classify visual fingertip metrics into a Potensi Dasar Kecerdasan profile
     * and persist the non-biometric result onto the paid SiapOrder.
     *
     * @param  array<string, mixed>  $metrics
     * @return array<string, mixed>
     */
    public function analyzeAndPersist(SiapOrder $order, array $metrics): array
    {
        $ridgeDensity = $this->clampScore((float) ($metrics['ridge_density'] ?? 50));
        $curvatureScore = $this->clampScore((float) ($metrics['curvature_score'] ?? 50));
        $symmetryRatio = $this->clampScore((float) ($metrics['symmetry_ratio'] ?? 50));
        $sharpnessScore = $this->clampScore((float) ($metrics['sharpness_score'] ?? 50));

        $fingerLabel = (string) ($metrics['finger_label'] ?? 'index_right');
        if (! array_key_exists($fingerLabel, self::FINGER_LABELS)) {
            $fingerLabel = 'index_right';
        }

        $archetypeSlug = $this->resolveArchetypeSlug(
            $ridgeDensity,
            $curvatureScore,
            $symmetryRatio
        );

        $archetypes = $this->archetypeCatalog();
        $profile = $archetypes[$archetypeSlug];

        // Scale the 3 dominant potentials deterministically from the captured visual metrics
        $baseScores = [
            min(96, max(72, (int) round(68 + ($curvatureScore * 0.16) + ($ridgeDensity * 0.12)))),
            min(93, max(68, (int) round(64 + ($symmetryRatio * 0.15) + ($ridgeDensity * 0.12)))),
            min(90, max(64, (int) round(60 + ($curvatureScore * 0.12) + ($symmetryRatio * 0.14)))),
        ];

        $dominantPotentials = [];
        foreach ($profile['potentials'] as $index => $potential) {
            $dominantPotentials[] = [
                'slug' => $potential['slug'],
                'name' => $potential['name'],
                'score' => $baseScores[$index] ?? 75,
                'color' => $potential['color'],
            ];
        }

        $scannedAt = now();

        $result = [
            'archetype_slug' => $archetypeSlug,
            'pattern_name' => $profile['pattern_name'],
            'pattern_badge' => $profile['pattern_badge'],
            'intelligence_title' => $profile['intelligence_title'],
            'summary' => $profile['summary'],
            'finger_label' => $fingerLabel,
            'finger_display' => self::FINGER_LABELS[$fingerLabel],
            'confidence_label' => $sharpnessScore >= 55 ? 'Estimasi Kamera HP · Kontras Baik' : 'Estimasi Kamera HP · Pencahayaan Cukup',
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
            'learning_tendency' => $profile['learning_tendency'],
            'growth_tip' => $profile['growth_tip'],
            'disclaimer' => 'Hasil ini merupakan estimasi awal berbasis pemindaian visual kamera smartphone terhadap kontur dan kerapatan alur permukaan jari. Untuk menguji ketepatan indikasi ini serta menggali analisis perilaku, gaya belajar, dan rekomendasi karier yang tervalidasi, lanjutkan ke Tes Online SIAP (Multiple Intelligence & Psycho Geometric) atau lakukan pemindaian 10 jari di mitra resmi 1Langkah.',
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

    private function resolveArchetypeSlug(int $ridgeDensity, int $curvatureScore, int $symmetryRatio): string
    {
        if ($curvatureScore >= 64 && $symmetryRatio >= 56) {
            return 'whorl_concentric';
        }

        if ($curvatureScore >= 56 && $ridgeDensity >= 58) {
            return 'whorl_composite';
        }

        if ($curvatureScore < 34 && $symmetryRatio >= 50) {
            return 'arch_structured';
        }

        if ($ridgeDensity >= 50 && $symmetryRatio < 52) {
            return 'loop_radial';
        }

        return 'loop_ulnar';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function archetypeCatalog(): array
    {
        return [
            'whorl_concentric' => [
                'pattern_name' => 'Pola Pusaran Konsentris (Whorl)',
                'pattern_badge' => 'WHORL • FOKUS INTI',
                'intelligence_title' => 'Potensi Dasar Analitis & Strategis',
                'summary' => 'Kombinasi kurvatura melingkar dan simetri alur yang terpusat mengindikasikan kecenderungan berpikir sistematis, mandiri, dan berorientasi target jangka panjang. Kamu cenderung kuat saat memecah masalah kompleks menjadi struktur yang terukur.',
                'potentials' => [
                    ['slug' => 'logical-mathematical', 'name' => 'Logical-Mathematical Intelligence', 'color' => '#2563EB'],
                    ['slug' => 'intrapersonal', 'name' => 'Intrapersonal Intelligence', 'color' => '#7C3AED'],
                    ['slug' => 'spatial', 'name' => 'Visual-Spatial Intelligence', 'color' => '#0D9488'],
                ],
                'core_traits' => [
                    'Mampu menjaga konsentrasi mendalam pada satu tujuan utama',
                    'Menyukai kejelasan logika, pola sebab-akibat, dan standar kualitas',
                    'Cenderung mengambil keputusan berdasarkan analisis objektif',
                    'Mandiri dalam mengevaluasi progres belajar diri sendiri',
                ],
                'learning_tendency' => 'Paling efektif belajar melalui kerangka konsep utuh, studi kasus analitis, diagram alur, dan tantangan pemecahan masalah bertingkat.',
                'growth_tip' => 'Imbangi keteguhan prinsip dengan diskusi terbuka agar ide strategismu lebih mudah diterima tim dengan ritme berbeda.',
            ],
            'whorl_composite' => [
                'pattern_name' => 'Pola Pusaran Ganda (Composite Whorl)',
                'pattern_badge' => 'COMPOSITE • MULTIDIMENSI',
                'intelligence_title' => 'Potensi Dasar Kreatif & Multidimensi',
                'summary' => 'Kepadatan alur yang tinggi dengan variasi arah lengkungan mencerminkan fleksibilitas sudut pandang dan daya hubung ide lintas bidang. Kamu mudah menangkap nuansa visual, bahasa, dan pola kreatif secara bersamaan.',
                'potentials' => [
                    ['slug' => 'spatial', 'name' => 'Visual-Spatial Intelligence', 'color' => '#0D9488'],
                    ['slug' => 'linguistic', 'name' => 'Linguistic Intelligence', 'color' => '#DC2626'],
                    ['slug' => 'musical', 'name' => 'Musical Intelligence', 'color' => '#D97706'],
                ],
                'core_traits' => [
                    'Cepat menghubungkan gagasan dari dua bidang yang tampak berbeda',
                    'Peka terhadap komposisi visual, ritme komunikasi, dan konteks',
                    'Adaptif menghadapi perubahan situasi yang dinamis',
                    'Kaya ide orisinal saat diberi ruang eksplorasi bebas',
                ],
                'learning_tendency' => 'Belajar optimal lewat proyek kreatif, peta pikiran (mind-map), analogi cerita, dan variasi media audio-visual.',
                'growth_tip' => 'Gunakan prioritas mingguan sederhana agar banyaknya ide hebat tidak membuat energi belajarmu terpecah.',
            ],
            'loop_ulnar' => [
                'pattern_name' => 'Pola Lengkungan Dinamis (Ulnar Loop)',
                'pattern_badge' => 'ULNAR LOOP • ADAPTIF',
                'intelligence_title' => 'Potensi Dasar Adaptif & Interpersonal',
                'summary' => 'Aliran alur yang mengalir selaras menuju satu sisi menunjukkan keluwesan beradaptasi, kepekaan sosial, dan kemudahan membangun jembatan komunikasi dengan berbagai karakter orang.',
                'potentials' => [
                    ['slug' => 'interpersonal', 'name' => 'Interpersonal Intelligence', 'color' => '#E11D48'],
                    ['slug' => 'linguistic', 'name' => 'Linguistic Intelligence', 'color' => '#2563EB'],
                    ['slug' => 'bodily-kinesthetic', 'name' => 'Bodily-Kinesthetic Intelligence', 'color' => '#059669'],
                ],
                'core_traits' => [
                    'Mudah membaca suasana kelompok dan menjaga kolaborasi tetap hangat',
                    'Cepat menyesuaikan gaya komunikasi dengan lawan bicara',
                    'Belajar cepat melalui praktik langsung dan interaksi sosial',
                    'Responsif terhadap umpan balik dan peluang baru',
                ],
                'learning_tendency' => 'Berkembang pesat dalam kelompok diskusi, simulasi peran, mentoring dua arah, dan praktik kolaboratif nyata.',
                'growth_tip' => 'Sisihkan waktu refleksi pribadi secara rutin agar keputusanmu tetap selaras dengan aspirasimu sendiri, bukan sekadar mengikuti arus.',
            ],
            'loop_radial' => [
                'pattern_name' => 'Pola Lengkungan Eksploratif (Radial Loop)',
                'pattern_badge' => 'RADIAL LOOP • INOVATIF',
                'intelligence_title' => 'Potensi Dasar Kritis & Inovatif',
                'summary' => 'Distribusi alur yang kontras dan asimetris menandakan rasa ingin tahu tinggi serta keberanian mempertanyakan cara lama. Kamu terdorong mencari pendekatan baru yang lebih cerdas dan efisien.',
                'potentials' => [
                    ['slug' => 'logical-mathematical', 'name' => 'Logical-Mathematical Intelligence', 'color' => '#2563EB'],
                    ['slug' => 'naturalistic', 'name' => 'Naturalistic Intelligence', 'color' => '#16A34A'],
                    ['slug' => 'spatial', 'name' => 'Visual-Spatial Intelligence', 'color' => '#9333EA'],
                ],
                'core_traits' => [
                    'Berani berpikir berbeda dan menemukan celah perbaikan yang luput dari orang lain',
                    'Cepat mengenali anomali atau pola perubahan di lingkungan sekitar',
                    'Tertantang oleh eksperimen dan hipotesis terbuka',
                    'Punya inisiatif tinggi saat menemukan topik yang memicu rasa penasaran',
                ],
                'learning_tendency' => 'Menikmati pembelajaran berbasis riset kecil, eksperimen langsung, debat sehat, dan eksplorasi fenomena nyata.',
                'growth_tip' => 'Latih kesabaran dalam mendokumentasikan langkah kerja agar terobosanmu mudah direplikasi dan dipahami orang lain.',
            ],
            'arch_structured' => [
                'pattern_name' => 'Pola Gelombang Terstruktur (Arch)',
                'pattern_badge' => 'ARCH • KONSISTEN',
                'intelligence_title' => 'Potensi Dasar Praktis & Sistematis',
                'summary' => 'Alur gelombang yang stabil dan simetris mencerminkan ketenangan eksekusi, ketahanan kerja bertahap, serta kecenderungan mengutamakan hasil nyata yang membumi dan dapat diandalkan.',
                'potentials' => [
                    ['slug' => 'bodily-kinesthetic', 'name' => 'Bodily-Kinesthetic Intelligence', 'color' => '#059669'],
                    ['slug' => 'naturalistic', 'name' => 'Naturalistic Intelligence', 'color' => '#16A34A'],
                    ['slug' => 'intrapersonal', 'name' => 'Intrapersonal Intelligence', 'color' => '#475569'],
                ],
                'core_traits' => [
                    'Stabil di bawah tekanan dan konsisten menuntaskan tanggung jawab',
                    'Menyukai langkah konkret yang teruji daripada spekulasi berlebihan',
                    'Terampil menguasai keahlian teknis melalui latihan berulang',
                    'Dapat diandalkan sebagai penopang utama eksekusi tim',
                ],
                'learning_tendency' => 'Paling cepat menyerap materi lewat contoh langkah demi langkah, praktik lapangan, dan latihan konsisten yang terukur.',
                'growth_tip' => 'Sesekali tantang diri mencoba metode baru lebih awal sebelum merasa seratus persen siap agar momentum belajarmu makin cepat.',
            ],
        ];
    }
}
