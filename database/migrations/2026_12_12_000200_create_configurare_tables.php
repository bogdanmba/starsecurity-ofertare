<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tot ce poate configura firma din interfață, fără programare. */
return new class extends Migration
{
    public function up(): void
    {
        // Suprascrieri ale config/ofertare.php (cheie = calea din config, ex. "legal.salariu_minim").
        Schema::create('setari', function (Blueprint $t) {
            $t->string('cheie')->primary();
            $t->json('valoare')->nullable();
            $t->timestamps();
        });

        // Paragrafe standard ale firmei, inserate în propunerea tehnică.
        Schema::create('text_blocks', function (Blueprint $t) {
            $t->id();
            $t->string('categorie');          // amplasament, vulnerabilitate, obiectiv, consemn, normare
            $t->string('titlu');
            $t->text('continut');
            $t->unsignedInteger('ordine')->default(0);
            $t->timestamps();
        });

        // Câmpuri proprii ale firmei: apar în fișa procedurii și se folosesc în șabloane ca ${cheie}.
        Schema::create('campuri_proprii', function (Blueprint $t) {
            $t->id();
            $t->string('cheie')->unique();
            $t->string('eticheta');
            $t->text('descriere')->nullable();
            $t->string('tip')->default('text');  // text, numar, suma, data
            $t->boolean('critic')->default(false);
            $t->string('valoare_implicita')->nullable();
            $t->unsignedInteger('ordine')->default(0);
            $t->timestamps();
        });

        // Etichete de căutare pentru extragerea fără AI: „valoarea vine după textul X”.
        Schema::create('etichete_extragere', function (Blueprint $t) {
            $t->id();
            $t->string('camp');
            $t->string('eticheta');
            $t->timestamps();
        });

        // Verificări proprii: câmp, operator, valoare, nivel.
        Schema::create('reguli_verificare', function (Blueprint $t) {
            $t->id();
            $t->foreignId('template_set_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('camp');
            $t->string('operator');
            $t->string('valoare')->nullable();
            $t->string('nivel')->default('avertisment');
            $t->string('mesaj');
            $t->boolean('activ')->default(true);
            $t->timestamps();
        });

        // Documentele firmei din opis (garanție, DUAE, ONRC...), configurabile pe tip de ofertă.
        Schema::table('template_sets', function (Blueprint $t) {
            $t->json('documente_firma')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('template_sets', fn (Blueprint $t) => $t->dropColumn('documente_firma'));
        foreach (['reguli_verificare', 'etichete_extragere', 'campuri_proprii', 'text_blocks', 'setari'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
