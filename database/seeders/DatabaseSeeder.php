<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => 'password',
                'role' => User::ROLE_USER,
            ]
        );

        $this->call([
            SuperAdminSeeder::class,
            StructureOrganizationUserSeeder::class,
            StructureOrganizationUserInitialSeeder::class,
            StructureOrganizationSeeder::class,
            FabricationConstructionContractSeeder::class,
            WorkshopEfficiencyMasterSeeder::class,
            BengkelPicSeeder::class,
            BengkelTaskSeeder::class,
        ]);
    }
}
