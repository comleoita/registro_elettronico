<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aule_regole', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20);
            $t->json('parametri')->nullable();
            $t->boolean('obbligatoria')->default(false);
            $t->unsignedTinyInteger('peso')->default(3); // conta solo per le preferenze, da 1 a 5
            $t->boolean('attiva')->default(true);
            $t->timestamps();
        });
        Schema::create('aule_proposte', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->string('nome', 80);
            $t->json('assegnazioni'); // classe => aula o vuoto
            $t->json('bloccate')->nullable(); // classi che il calcolo non sposta
            $t->json('prima')->nullable(); // aule che c'erano prima della conferma, per tornare indietro
            $t->timestamp('confermata_il')->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        // Le regole di base ci sono sempre: la scuola le accende, le spegne o ne cambia l'importanza.
        foreach ([['capienza', true, 5], ['sede', true, 5], ['conserva', false, 2]] as [$tipo, $obbligatoria, $peso]) {
            DB::table('aule_regole')->insert(['tipo' => $tipo, 'obbligatoria' => $obbligatoria, 'peso' => $peso, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('aule_proposte');
        Schema::dropIfExists('aule_regole');
    }
};
