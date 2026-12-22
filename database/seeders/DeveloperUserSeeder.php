<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DeveloperUserSeeder extends Seeder
{
    /**
     * Seed the developer account using environment-configured credentials.
     */
    public function run(): void
    {
        $password = config('app.seed_developer_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Set SEED_DEVELOPER_PASSWORD in .env before running DeveloperUserSeeder.');
        }

        $email = (string) config('app.seed_developer_email', 'developer@voltcraft.local');
        $name = (string) config('app.seed_developer_name', 'Voltcraft Developer');

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_admin' => true,
            'is_developer' => true,
            'accessible_pages' => null,
        ])->save();
    }
}
