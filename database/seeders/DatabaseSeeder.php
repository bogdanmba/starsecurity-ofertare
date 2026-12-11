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
        // User::factory(10)->create();

        User::query()->firstOrCreate(['email' => 'ofertare@starsecurity.ro'], [
            'name' => 'Administrator ofertare',
            'password' => bcrypt(env('OFERTARE_ADMIN_PASSWORD', 'schimba-parola')),
            'email_verified_at' => now(),
        ]);

        $this->call(OfertareSeeder::class);
    }
}
