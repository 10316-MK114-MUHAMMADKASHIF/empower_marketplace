<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(PackageSeeder::class);
        $this->call(QuestionnaireSeeder::class);
        $this->call(CompliancePolicySeeder::class);
        $this->call(IntakeSectionSeeder::class);

        // Admin user for local development
        User::factory()->create([
            'name' => 'Admin',
            'email' => 'muhammadkashif8@carecloud.com',
            'role' => UserRole::Admin,
        ]);

        User::factory()->create([
            'name' => 'Casey',
            'email' => 'cwessel@carecloud.com',
            'role' => UserRole::Admin,
        ]);

        // Team admins: they sign in with this temporary password and must choose their own on
        // first login (RequirePasswordChange).
        $temporaryPassword = 'Empower@2026!';

        foreach ([
            'Mitchell Brie' => 'mbrie@empowerhcp.com',
            'Abdullah Jahangir' => 'abdullahjahangir@carecloud.com',
            'Adnan Ali' => 'adnanali2@carecloud.com',
            'Lorraine' => 'lorraine@empowerhcp.com',
        ] as $name => $email) {
            User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'role' => UserRole::Admin,
                'password' => $temporaryPassword,
                'must_change_password' => true,
            ]);
        }

        // Sample client user for local development
        // User::factory()->create([
        //     'name' => 'Test Client',
        //     'email' => 'client@empower.test',
        //     'role' => UserRole::Client,
        // ]);
    }
}
