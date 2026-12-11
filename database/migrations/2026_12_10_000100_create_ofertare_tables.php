<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Profilul firmei: datele fixe, introduse o singură dată.
        Schema::create('company_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('denumire');
            $t->string('cui');
            $t->string('orc')->nullable();
            $t->string('sediu')->nullable();
            $t->string('reprezentant')->nullable();
            $t->string('functie')->default('administrator');
            $t->text('iban')->nullable();          // criptat (cast encrypted)
            $t->string('banca')->nullable();
            $t->string('email')->nullable();
            $t->string('telefon')->nullable();
            $t->string('caen')->default('8001 – Activități de protecție și gardă');
            $t->string('licenta_igpr')->nullable();
            $t->string('licenta_ancom')->nullable();
            $t->text('prezentare')->nullable();
            $t->text('acoperire')->nullable();
            $t->text('persoane_decizie')->nullable();
            $t->timestamps();
        });

        // Documentele oficiale ale firmei, cu dată de expirare.
        Schema::create('company_documents', function (Blueprint $t) {
            $t->id();
            $t->string('tip');            // onrc, igpr, rof_dispecerat, ancom, experienta, altul
            $t->string('denumire');
            $t->string('path')->nullable();
            $t->date('emis_la')->nullable();
            $t->date('expira_la')->nullable();
            $t->timestamps();
        });

        Schema::create('experience_contracts', function (Blueprint $t) {
            $t->id();
            $t->string('obiect');
            $t->string('beneficiar');
            $t->string('contract_nr')->nullable();
            $t->decimal('valoare', 14, 2)->nullable();
            $t->string('perioada')->nullable();
            $t->string('calitate')->default('Contractant unic');
            $t->timestamps();
        });

        // Seturi de șabloane (un set = un tip de procedură).
        Schema::create('template_sets', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('nume');
            $t->string('tip_procedura')->nullable();
            $t->string('model_cost')->default('ora');   // ora | abonament
            $t->text('descriere')->nullable();
            $t->timestamps();
        });

        Schema::create('template_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('template_set_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('ordine');
            $t->string('document');          // denumirea din opis
            $t->string('sectiune_seap')->nullable();
            $t->string('path');              // pe discul de stocare
            $t->unsignedInteger('versiune')->default(1);
            $t->boolean('se_depune')->default(true);
            $t->json('campuri')->nullable(); // câmpurile ${...} găsite la încărcare
            $t->timestamps();
        });

        Schema::create('tenders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('template_set_id')->nullable()->constrained()->nullOnDelete();
            $t->string('titlu');
            $t->string('status')->default('ciorna');   // ciorna, extragere, de_aprobat, validata, depusa, castigata, pierduta
            $t->string('etapa_lucru')->nullable();     // mesaj de progres pentru coada de lucru
            $t->text('eroare')->nullable();
            $t->json('fisa')->nullable();              // {camp: {value, page, doc, quote, confirmed}}
            $t->json('continut')->nullable();          // texte variabile redactate de AI
            $t->json('pret')->nullable();              // parametrii calculatorului
            $t->decimal('pret_unitar', 10, 2)->nullable();
            $t->json('verificari')->nullable();
            $t->string('pachet_path')->nullable();
            $t->timestamp('pachet_generat_la')->nullable();
            $t->json('ai_usage')->nullable();
            $t->foreignId('aprobat_de')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('aprobat_la')->nullable();
            $t->text('comentariu_respingere')->nullable();          // tokeni folosiți, pentru costul pe ofertă
            $t->timestamps();
        });

        Schema::create('tender_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $t->string('nume_original');
            $t->string('path');
            $t->string('pdf_path')->nullable();       // PDF-ul convertit, pentru DOCX
            $t->boolean('scanat')->default(false);    // fără text: se trimite AI-ului ca PDF
            $t->string('mime')->nullable();
            $t->unsignedInteger('pagini')->nullable();
            $t->longText('text')->nullable();          // text pe pagini, separate prin \f
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['tender_files', 'tenders', 'template_files', 'template_sets', 'experience_contracts', 'company_documents', 'company_profiles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
