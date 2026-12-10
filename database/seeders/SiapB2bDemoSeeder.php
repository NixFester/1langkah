<?php

namespace Database\Seeders;

use App\Models\SiapAssessment;
use App\Models\SiapPackage;
use App\Models\SiapParticipant;
use App\Models\SiapPartner;
use App\Models\SiapSession;
use App\Models\SiapSessionParticipant;
use App\Models\User;
use App\Services\Siap\SiapEntitlementService;
use App\Services\Siap\SiapPartnerTreeService;
use Illuminate\Database\Seeder;

class SiapB2bDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SiapB2bCoreSeeder::class);
        $this->seedDemoHierarchy();
    }

    private function seedDemoHierarchy(): void
    {
        if (SiapPartner::where('code', 'DIST-JB01')->exists()) {
            return;
        }

        $treeService = app(SiapPartnerTreeService::class);
        $entitlementService = app(SiapEntitlementService::class);

        $distJabar = $treeService->createPartner([
            'type' => SiapPartner::TYPE_DISTRIBUTOR,
            'code' => 'DIST-JB01',
            'organization_name' => 'Distributor Jawa Barat',
            'organization_type' => 'distributor',
            'pic_name' => 'Raka Pradana',
            'email' => 'dist@1langkah.com',
            'password' => 'password',
            'phone' => '+6281211112222',
            'city' => 'Bandung',
            'initial_tokens' => 1000,
        ]);

        $subDistBandung = $treeService->createPartner([
            'type' => SiapPartner::TYPE_DISTRIBUTOR,
            'code' => 'DIST-BDG1',
            'organization_name' => 'Sub-Distributor Bandung',
            'organization_type' => 'distributor',
            'pic_name' => 'Maya Lestari',
            'email' => 'subdist@1langkah.com',
            'password' => 'password',
            'city' => 'Bandung',
            'initial_tokens' => 300,
        ], $distJabar);

        $sma8 = $treeService->createPartner([
            'type' => SiapPartner::TYPE_TEACHER,
            'code' => 'TCH-SMA8',
            'organization_name' => 'SMA Negeri 8 Bandung',
            'organization_type' => 'school',
            'pic_name' => 'Drs. Hendra Wijaya',
            'email' => 'sekolah@1langkah.com',
            'password' => 'password',
            'city' => 'Bandung',
            'mou_expires_at' => now()->addYears(5)->toDateString(),
        ], $subDistBandung);

        $teacherAnnualPkg = SiapPackage::where('slug', 'unlimited-teacher-1y')->first();
        if ($teacherAnnualPkg) {
            $entitlementService->activateSubscription($sma8, $teacherAnnualPkg, null, null, 'MOU Sekolah Demo 1 Tahun');
        }

        $klinikTumbuh = $treeService->createPartner([
            'type' => SiapPartner::TYPE_TEACHER,
            'code' => 'TCH-TMBU',
            'organization_name' => 'Klinik Psikologi Tumbuh',
            'organization_type' => 'psychologist',
            'pic_name' => 'Dr. Andini Putri',
            'email' => 'mitra@tumbuh.id',
            'password' => 'password',
            'city' => 'Jakarta Selatan',
            'initial_tokens' => 250,
        ], $distJabar);

        $assessment = SiapAssessment::where('is_active', true)->first();
        if ($assessment && ! SiapParticipant::where('activation_code', 'SIAP-USER-2026')->exists()) {
            $participant = SiapParticipant::create([
                'siap_partner_id' => $klinikTumbuh->id,
                'code' => 'P-001',
                'full_name' => 'Ahmad Rizky',
                'email' => 'ahmad.rizky@email.com',
                'phone' => '+6281234567890',
                'birth_date' => '2004-05-14',
                'gender' => 'male',
                'activation_code' => 'SIAP-USER-2026',
                'activation_code_sent_at' => now(),
                'activation_code_expires_at' => now()->addDays(90),
                'status' => SiapParticipant::STATUS_INVITED,
            ]);

            $session = SiapSession::create([
                'siap_partner_id' => $klinikTumbuh->id,
                'siap_assessment_id' => $assessment->id,
                'session_code' => 'SIAP-26-DEMO',
                'title' => 'Pemetaan Potensi Demo',
                'purpose' => 'Asesmen Demo',
                'time_limit_minutes' => 15,
                'max_attempts' => 1,
                'status' => SiapSession::STATUS_ACTIVE,
            ]);

            SiapSessionParticipant::create([
                'siap_session_id' => $session->id,
                'siap_participant_id' => $participant->id,
                'entitlement_source' => 'token',
                'status' => SiapSessionParticipant::STATUS_NOT_STARTED,
            ]);
        }

        if (! User::where('email', 'admin@1langkah.com')->exists()) {
            User::factory()->create([
                'name' => 'Super Admin SIAP',
                'email' => 'admin@1langkah.com',
                'role' => 'superadmin',
            ]);
        }
    }
}
