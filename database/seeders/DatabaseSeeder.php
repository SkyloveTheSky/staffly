<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Les seeders de démonstration sont désactivés hors des environnements local et test.');

            return;
        }

        $this->call([
            AdminSeeder::class,
            DemoDataSeeder::class,
        ]);
    }
}
