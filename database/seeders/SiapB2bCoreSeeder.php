<?php

namespace Database\Seeders;

use App\Models\SiapAssessment;
use App\Models\SiapPackage;
use App\Models\SiapPartner;
use Illuminate\Database\Seeder;

class SiapB2bCoreSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedPackages();
        $this->syncAssessmentsMetadata();
    }

    private function seedPackages(): void
    {
        SiapPackage::updateOrCreate(
            ['slug' => 'token-custom'],
            [
                'name' => 'Token Asesmen SIAP',
                'description' => 'Saldo token fleksibel untuk penyelenggaraan asesmen (Rp10.000/token, minimal 50 token).',
                'billing_type' => SiapPackage::BILLING_TOKEN_PACK,
                'target_partner_type' => 'any',
                'token_amount' => null,
                'min_quantity' => 50,
                'duration_days' => null,
                'price_idr' => 10000,
                'scope' => SiapPackage::SCOPE_SELF_ONLY,
                'is_active' => true,
            ]
        );

        SiapPackage::updateOrCreate(
            ['slug' => 'unlimited-teacher-1y'],
            [
                'name' => 'Paket Unlimited Sekolah / Mitra (1 Tahun)',
                'description' => 'Akses asesmen tanpa batas selama 365 hari untuk organisasi sekolah atau mitra tunggal.',
                'billing_type' => SiapPackage::BILLING_UNLIMITED_ANNUAL,
                'target_partner_type' => SiapPartner::TYPE_TEACHER,
                'token_amount' => null,
                'min_quantity' => 1,
                'duration_days' => 365,
                'price_idr' => 15000000,
                'scope' => SiapPackage::SCOPE_SELF_ONLY,
                'is_active' => true,
            ]
        );

        SiapPackage::updateOrCreate(
            ['slug' => 'unlimited-distributor-1y'],
            [
                'name' => 'Paket Unlimited Distributor + Jaringan (1 Tahun)',
                'description' => 'Lisensi tahunan tanpa batas yang mencakup Distributor dan seluruh Teacher di bawah jaringannya.',
                'billing_type' => SiapPackage::BILLING_UNLIMITED_ANNUAL,
                'target_partner_type' => SiapPartner::TYPE_DISTRIBUTOR,
                'token_amount' => null,
                'min_quantity' => 1,
                'duration_days' => 365,
                'price_idr' => 50000000,
                'scope' => SiapPackage::SCOPE_INCLUDE_CHILDREN,
                'is_active' => true,
            ]
        );
    }

    private function syncAssessmentsMetadata(): void
    {
        SiapAssessment::where('slug', 'psycho-geometric')->update([
            'category_name' => 'Psikologi & Kepribadian',
            'token_cost' => 1,
            'license_status' => 'validated',
            'target_audience' => 'Siswa, mahasiswa & profesional',
            'requires_biometric' => false,
        ]);

        SiapAssessment::where('slug', 'multiple-intelligence')->update([
            'category_name' => 'Kecerdasan & Kognitif',
            'token_cost' => 1,
            'license_status' => 'validated',
            'target_audience' => 'Siswa & pencari bakat',
            'requires_biometric' => false,
        ]);
    }
}
