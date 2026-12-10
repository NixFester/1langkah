<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            // ── Core System Options (Roles, Levels, Types, Statuses) ─────────
            OptionSeeder::class,

            // ── Default Production Staff / Admin Accounts ────────────────────
            ProductionReadyUserSeeder::class,

            // ── Gamification Defaults (XP Rewards & Achievements) ────────────
            XpRewardsSeeder::class,
            AchievementSeeder::class,

            // ── SIAP Assessments (Psycho Geometric + Multiple Intelligence) ───
            SiapAssessmentSeeder::class,

            // ── SIAP B2B Core Packages & Catalog Metadata ────────────────────
            SiapB2bCoreSeeder::class,
        ]);
    }
}
