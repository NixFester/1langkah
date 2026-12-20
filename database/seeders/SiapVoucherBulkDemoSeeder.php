<?php

namespace Database\Seeders;

use App\Models\PromoCode;
use App\Models\SiapAssessment;
use App\Models\SiapAttempt;
use App\Models\SiapBulkBatch;
use App\Models\SiapBulkBatchItem;
use App\Models\User;
use App\Services\Siap\SiapBulkBatchService;
use App\Services\SiapAssessmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Seeder data contoh (demo) untuk fitur Voucher SIAP + Batch Bulk Sekolah.
 *
 * Menyiapkan satu set data siap pakai agar perekaman demo cukup membuka
 * halaman dan mengklik tombol — tanpa input manual.
 *
 * Isi:
 * - 4 akun demo (admin SIAP, peserta retail, 2 peserta sekolah)
 * - 2 asesmen aktif (dibuat otomatis bila belum ada)
 * - 1 kode voucher harga final aktif (Rp35.000) untuk Asesmen Lengkap
 * - 1 batch sekolah yang sudah LUNAS beserta 2 kode peserta sekali pakai
 * - 3 attempt asesmen selesai (retail, Rani, Bima) dengan hasil terhitung
 */
class SiapVoucherBulkDemoSeeder extends Seeder
{
    /**
     * Kode voucher demo (harga final Rp35.000 untuk Asesmen Lengkap).
     */
    public const VOUCHER_CODE = 'DEMO-SIAP-35';

    /**
     * Nama sekolah pada batch demo.
     */
    public const SCHOOL_NAME = 'SMA Demo 1Langkah';

    /**
     * Harga per kursi pada batch demo.
     */
    public const PRICE_PER_SEAT = 100000;

    /**
     * Kode peserta pada batch demo (urutan sesuai roster).
     *
     * @var array<int, string>
     */
    public const PARTICIPANT_CODES = [
        'BLK-DEMO1-RANI',
        'BLK-DEMO2-BIMA',
    ];

    /**
     * @var array<int, array{name: string, username: string, email: string, password: string, role: string, phone?: string, birth_place?: string, birth_date?: string, address?: string}>
     */
    private const USERS = [
        [
            'name' => 'Admin Demo SIAP',
            'username' => 'demo.siap.admin',
            'email' => 'admin.demo@1langkah.test',
            'password' => 'SIAP-Demo-Admin-2026!',
            'role' => 'admin',
        ],
        [
            'name' => 'Peserta Retail Demo',
            'username' => 'demo.siap.retail',
            'email' => 'retail.demo@1langkah.test',
            'password' => 'SIAP-Demo-Retail-2026!',
            'role' => 'student',
            'phone' => '081234567801',
            'birth_place' => 'Jakarta',
            'birth_date' => '2007-05-15',
            'address' => 'Jl. Demo SIAP No. 1, Jakarta',
        ],
        [
            'name' => 'Rani Demo',
            'username' => 'demo.siap.rani',
            'email' => 'rani.demo@1langkah.test',
            'password' => 'SIAP-Demo-Rani-2026!',
            'role' => 'student',
            'phone' => '081234567802',
            'birth_place' => 'Jakarta',
            'birth_date' => '2008-06-20',
            'address' => 'Jl. Demo SIAP No. 2, Jakarta',
        ],
        [
            'name' => 'Bima Demo',
            'username' => 'demo.siap.bima',
            'email' => 'bima.demo@1langkah.test',
            'password' => 'SIAP-Demo-Bima-2026!',
            'role' => 'student',
            'phone' => '081234567803',
            'birth_place' => 'Bandung',
            'birth_date' => '2008-09-10',
            'address' => 'Jl. Demo SIAP No. 3, Bandung',
        ],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('SiapVoucherBulkDemoSeeder hanya boleh dijalankan saat APP_ENV=local.');
        }

        $users = $this->seedUsers();
        $assessments = $this->ensureAssessments();

        $this->seedVoucher($users['demo.siap.admin']);
        $this->seedBatch($users['demo.siap.admin'], $assessments);
        $this->seedAttempts($users, $assessments);
    }

    /**
     * Buat (atau perbarui) akun demo.
     *
     * @return array<string, User> Peta username => user
     */
    private function seedUsers(): array
    {
        $users = [];

        foreach (self::USERS as $user) {
            $users[$user['username']] = User::updateOrCreate(
                ['email' => $user['email']],
                [
                    ...$user,
                    'password' => Hash::make($user['password']),
                    'email_verified_at' => now(),
                ],
            );
        }

        return $users;
    }

    /**
     * Pastikan tersedia minimal dua asesmen aktif.
     *
     * @return array<int, SiapAssessment>
     */
    private function ensureAssessments(): array
    {
        if (SiapAssessment::where('is_active', true)->count() < 2) {
            $this->call(SiapAssessmentSeeder::class);
        }

        return SiapAssessment::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->take(2)
            ->values()
            ->all();
    }

    /**
     * Buat kode voucher harga final yang aktif dan belum terpakai.
     */
    private function seedVoucher(User $admin): void
    {
        PromoCode::updateOrCreate(
            ['code' => self::VOUCHER_CODE],
            [
                'name' => 'Demo Harga Final Asesmen Lengkap',
                'type' => PromoCode::TYPE_FINAL_PRICE,
                'value' => 35000,
                'channel' => PromoCode::CHANNEL_SIAP,
                'product_type' => PromoCode::PRODUCT_ASSESSMENT_FULL,
                'max_uses' => 5,
                'used_count' => 0,
                'min_purchase' => 0,
                'is_active' => true,
                'created_by' => $admin->id,
                'description' => 'Kode demo lokal - belum dipakai',
            ],
        );
    }

    /**
     * Buat batch sekolah demo yang sudah lunas beserta kode pesertanya.
     *
     * @param  array<int, SiapAssessment>  $assessments
     */
    private function seedBatch(User $admin, array $assessments): void
    {
        if ($assessments === []) {
            return;
        }

        $batch = SiapBulkBatch::firstOrNew(['school_name' => self::SCHOOL_NAME]);

        if (! $batch->exists) {
            $batch->fill([
                'contact_name' => 'Guru Demo',
                'contact_phone' => '081234567800',
                'price_per_seat_idr' => self::PRICE_PER_SEAT,
                'notes' => 'Data demo lokal - bukan pembayaran sekolah nyata',
                'created_by' => $admin->id,
                'status' => SiapBulkBatch::STATUS_PENDING_PAYMENT,
            ])->save();
        }

        if ($batch->items()->count() === 0) {
            $roster = [
                ['name' => 'Rani Demo', 'assessment' => $assessments[0]],
                ['name' => 'Bima Demo', 'assessment' => $assessments[1] ?? $assessments[0]],
            ];

            foreach ($roster as $index => $row) {
                $batch->items()->create([
                    'participant_name' => $row['name'],
                    'siap_assessment_id' => $row['assessment']->id,
                    'sort_order' => $index + 1,
                ]);
            }

            $batch->recalculateTotals();
        }

        if (! $batch->isPaid()) {
            app(SiapBulkBatchService::class)->issueCodes($batch, $admin->id);
            $batch->refresh();
        }

        // Kode demo dibuat deterministik supaya mudah dipandu saat perekaman.
        foreach ($batch->items()->orderBy('sort_order')->get() as $index => $item) {
            if ($item->status === SiapBulkBatchItem::STATUS_USED) {
                continue;
            }

            $code = self::PARTICIPANT_CODES[$index] ?? null;

            if ($code !== null && $item->code !== $code) {
                $item->update(['code' => $code]);
            }
        }
    }

    /**
     * Buat attempt asesmen selesai untuk retail dan kedua peserta sekolah.
     *
     * @param  array<string, User>  $users
     * @param  array<int, SiapAssessment>  $assessments
     */
    private function seedAttempts(array $users, array $assessments): void
    {
        if ($assessments === []) {
            return;
        }

        $service = app(SiapAssessmentService::class);

        $plan = [
            ['username' => 'demo.siap.retail', 'assessment' => $assessments[0]],
            ['username' => 'demo.siap.rani', 'assessment' => $assessments[0]],
            ['username' => 'demo.siap.bima', 'assessment' => $assessments[1] ?? $assessments[0]],
        ];

        foreach ($plan as $row) {
            $user = $users[$row['username']] ?? null;
            $assessment = $row['assessment'];

            if (! $user || ! $assessment) {
                continue;
            }

            $alreadyDone = SiapAttempt::where('user_id', $user->id)
                ->where('siap_assessment_id', $assessment->id)
                ->where('status', SiapAttempt::STATUS_COMPLETED)
                ->exists();

            if ($alreadyDone) {
                continue;
            }

            $answers = $this->buildDemoAnswers($assessment);
            $result = $service->calculateResults($assessment, $answers);

            SiapAttempt::create([
                'user_id' => $user->id,
                'siap_assessment_id' => $assessment->id,
                'status' => SiapAttempt::STATUS_COMPLETED,
                'participant_name' => $user->name,
                'google_email' => $this->demoGoogleEmail($user->username),
                'birth_place' => $user->birth_place ?? null,
                'birth_date' => $user->birth_date ?? null,
                'address' => $user->address ?? null,
                'whatsapp' => $user->phone ?? null,
                'answers' => $answers,
                'scores' => $result['scores'],
                'dominant_profile' => $result['dominant_profile'],
                'is_full_unlocked' => false,
                'is_shared_with_participant' => false,
                'time_spent_seconds' => 600,
                'started_at' => now()->subMinutes(30),
                'completed_at' => now()->subMinutes(20),
            ]);
        }
    }

    /**
     * Susun jawaban contoh yang tersebar ke seluruh kategori asesmen.
     *
     * @return array<int, int|string>
     */
    private function buildDemoAnswers(SiapAssessment $assessment): array
    {
        $answers = [];
        $questions = $assessment->questions()->where('is_active', true)->orderBy('sort_order')->get();

        if ($assessment->isForcedChoice()) {
            $pattern = [0, 1, 0, 2, 0, 3, 4];

            foreach ($questions->values() as $index => $question) {
                $options = is_array($question->options) ? array_values($question->options) : [];

                if ($options === []) {
                    continue;
                }

                $pickIndex = $pattern[$index % count($pattern)] % count($options);
                $answers[$question->id] = $options[$pickIndex]['key'] ?? 'A';
            }

            return $answers;
        }

        $likertPattern = [4, 4, 3, 2, 3, 4, 2, 3];

        foreach ($questions->values() as $index => $question) {
            $answers[$question->id] = $likertPattern[$index % count($likertPattern)];
        }

        return $answers;
    }

    /**
     * Email Google dummy untuk formulir data diri asesmen.
     */
    private function demoGoogleEmail(string $username): string
    {
        $local = str_starts_with($username, 'demo.siap.')
            ? substr($username, strlen('demo.siap.'))
            : $username;

        return $local.'.demo@gmail.com';
    }
}
