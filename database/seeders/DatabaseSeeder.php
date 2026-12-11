<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // Contul inițial: userul și parola vin din .env. Codul e public, deci nu există parolă implicită:
        // dacă OFERTARE_ADMIN_PASSWORD lipsește, se generează una aleatorie și se afișează o singură dată.
        $email = env('OFERTARE_ADMIN_EMAIL', 'ofertare@starsecurity.ro');
        if (! User::query()->where('email', $email)->exists()) {
            $parola = (string) env('OFERTARE_ADMIN_PASSWORD');
            if (mb_strlen($parola) < 12) {
                $parola = Str::password(16, symbols: false);
                $this->command?->warn("Cont creat: $email / parola: $parola  (schimb-o după prima autentificare)");
            }
            User::query()->create([
                'name' => env('OFERTARE_ADMIN_NAME', 'Administrator ofertare'),
                'email' => $email,
                'password' => Hash::make($parola),
                'email_verified_at' => now(),
            ]);
        }

        $this->call(OfertareSeeder::class);
    }
}
