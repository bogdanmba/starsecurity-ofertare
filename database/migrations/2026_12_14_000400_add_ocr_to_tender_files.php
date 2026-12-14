<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tender_files', function (Blueprint $table) {
            $table->boolean('ocr')->default(false)->after('scanat');
        });
    }

    public function down(): void
    {
        Schema::table('tender_files', function (Blueprint $table) {
            $table->dropColumn('ocr');
        });
    }
};
