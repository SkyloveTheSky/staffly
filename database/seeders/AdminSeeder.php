<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Admin;


class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Aucun administrateur de démonstration ne sera créé hors des environnements local et test.');

            return;
        }

        Admin::query()->firstOrCreate(
            ['email_admin' => env('DEMO_ADMIN_EMAIL', 'admin@example.test')],
            [
                'name_admin' => 'Demo',
                'first_name_admin' => 'Admin',
                'password_admin' => env('DEMO_ADMIN_PASSWORD', 'password'),
                'post_admin' => 'Démo',
                'number_phone_admin' => '000000000',
            ]
        );
    }
}
