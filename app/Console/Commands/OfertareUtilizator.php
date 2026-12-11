<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/** Aplicația e internă: conturile se creează de administrator, nu prin înregistrare publică. */
class OfertareUtilizator extends Command
{
    protected $signature = 'ofertare:utilizator {email} {nume}';

    protected $description = 'Creează un cont de utilizator (parola se cere interactiv)';

    public function handle(): int
    {
        $parola = $this->secret('Parola (minim 12 caractere)');
        if (mb_strlen((string) $parola) < 12) {
            $this->error('Parola e prea scurtă.');

            return self::FAILURE;
        }
        User::query()->updateOrCreate(['email' => $this->argument('email')], [
            'name' => $this->argument('nume'), 'password' => Hash::make($parola), 'email_verified_at' => now(),
        ]);
        $this->info('Cont salvat.');

        return self::SUCCESS;
    }
}
