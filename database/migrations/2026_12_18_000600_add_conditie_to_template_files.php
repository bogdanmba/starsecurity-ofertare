<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('template_files', function (Blueprint $table) {
            // câmpul din fișă care trebuie să fie completat ca documentul să intre în pachet
            // (ex. Formularele 1 și 5 doar dacă se cere garanție de participare)
            $table->string('conditie')->nullable()->after('se_depune');
        });
    }

    public function down(): void
    {
        Schema::table('template_files', function (Blueprint $table) {
            $table->dropColumn('conditie');
        });
    }
};
