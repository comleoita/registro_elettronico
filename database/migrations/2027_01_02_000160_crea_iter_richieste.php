<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Regole del dirigente per entrate e uscite; ogni richiesta conserva quelle con cui è partita.
        Schema::table('moduli', fn (Blueprint $t) => $t->json('regole')->nullable());
        Schema::table('richieste', fn (Blueprint $t) => $t->json('regole')->nullable());
        Schema::create('richieste_approvazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('richiesta_id')->constrained('richieste')->cascadeOnDelete();
            // Vuoto: ufficio dirigenza.
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('esito', 10)->nullable();
            $t->string('nota', 1000)->nullable();
            $t->foreignId('decisa_da')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('decisa_il')->nullable();
            $t->timestamps();
            $t->unique(['richiesta_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('richieste_approvazioni');
        Schema::table('richieste', fn (Blueprint $t) => $t->dropColumn('regole'));
        Schema::table('moduli', fn (Blueprint $t) => $t->dropColumn('regole'));
    }
};
