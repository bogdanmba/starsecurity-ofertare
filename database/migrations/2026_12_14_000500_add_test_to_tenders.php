<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            // licitațiile importate din seturile de test: setul și valorile corecte (asteptat.json)
            $table->string('test_set')->nullable()->index();
            $table->json('test_asteptat')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            $table->dropColumn(['test_set', 'test_asteptat']);
        });
    }
};
