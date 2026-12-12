<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Radar licitații: anunțurile găsite la verificarea zilnică și jurnalul verificărilor. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('radar_licitatii', function (Blueprint $t) {
            $t->id();
            $t->string('sursa')->default('licitatiipublice');
            $t->string('cod_extern');                 // codul anunțului pe site (parametrul ch)
            $t->string('titlu');                      // fără cont, site-ul îl arată trunchiat
            $t->string('tip_procedura')->nullable();
            $t->string('localizare')->nullable();
            $t->decimal('valoare_estimata', 16, 2)->nullable();
            $t->string('moneda', 8)->nullable();
            $t->date('data_publicare')->nullable();
            $t->dateTime('termen_limita')->nullable();
            $t->boolean('termen_are_ora')->default(false);
            $t->string('domeniu')->nullable();
            $t->json('documente')->nullable();        // numele fișierelor din documentație
            $t->string('url');
            // noua → urmarita / ignorata / preluata (a devenit ofertă în aplicație)
            $t->string('status')->default('noua');
            $t->string('motiv_ignorare')->nullable();
            $t->timestamp('vazuta_la')->nullable();   // null = alertă necitită
            $t->timestamp('gasita_la')->nullable();
            $t->timestamp('ultima_verificare_la')->nullable();
            $t->foreignId('tender_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();

            $t->unique(['sursa', 'cod_extern']);
            $t->index(['status', 'termen_limita']);
        });

        Schema::create('radar_verificari', function (Blueprint $t) {
            $t->id();
            $t->timestamp('pornita_la');
            $t->timestamp('terminata_la')->nullable();
            $t->unsignedInteger('gasite')->default(0);
            $t->unsignedInteger('noi')->default(0);
            $t->unsignedInteger('ignorate_automat')->default(0);
            $t->string('declansata_de')->default('program');  // program / utilizator
            $t->text('eroare')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radar_verificari');
        Schema::dropIfExists('radar_licitatii');
    }
};
