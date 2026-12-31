<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Un'importazione può riguardare un solo minisito: quello che copia resta lì. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sito_importazioni', fn (Blueprint $t) => $t->foreignId('minisito_id')->nullable()->constrained('minisiti')->cascadeOnDelete());
        Schema::table('sito_importazione_voci', fn (Blueprint $t) => $t->foreignId('minisito_contenuto_id')->nullable()->constrained('minisito_contenuti')->nullOnDelete());
        Schema::table('sito_reindirizzamenti', fn (Blueprint $t) => $t->foreignId('minisito_contenuto_id')->nullable()->constrained('minisito_contenuti')->cascadeOnDelete());
    }

    public function down(): void
    {
        Schema::table('sito_reindirizzamenti', fn (Blueprint $t) => $t->dropConstrainedForeignId('minisito_contenuto_id'));
        Schema::table('sito_importazione_voci', fn (Blueprint $t) => $t->dropConstrainedForeignId('minisito_contenuto_id'));
        Schema::table('sito_importazioni', fn (Blueprint $t) => $t->dropConstrainedForeignId('minisito_id'));
    }
};
