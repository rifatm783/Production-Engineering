<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $username = config('admin.username');
        $password = config('admin.password');

        if (! $password) {
            throw new RuntimeException('Isi ADMIN_PASSWORD di file .env sebelum menjalankan seeder.');
        }

        User::updateOrCreate(
            ['username' => $username],
            [
                'name' => config('admin.name'),
                'email' => config('admin.email') ?: null,
                'password' => $password,
                'role' => User::ROLE_ADMIN,
                'status' => User::STATUS_ACTIVE,
            ]
        );

        $this->command?->info("Akun Admin/Supervisor \"{$username}\" siap digunakan.");
    }
}
