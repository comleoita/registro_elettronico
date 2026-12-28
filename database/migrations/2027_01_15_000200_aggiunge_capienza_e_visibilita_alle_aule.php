<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aule', function (Blueprint $t) {
            $t->boolean('pubblica')->default(false); // la vedono anche gli esterni
            $t->boolean('accessibile')->nullable(); // vuoto: si ricava dal disegno
            $t->date('capienza_confermata_il')->nullable();
            $t->foreignId('luogo_id')->nullable()->constrained('sito_contenuti')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('aule', function (Blueprint $t) {
            $t->dropConstrainedForeignId('luogo_id');
            $t->dropColumn(['pubblica', 'accessibile', 'capienza_confermata_il']);
        });
    }
};
