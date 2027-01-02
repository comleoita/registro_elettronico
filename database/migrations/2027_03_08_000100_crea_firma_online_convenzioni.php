<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fsl_strutture', fn (Blueprint $t) => $t->string('rappresentante_cf', 16)->nullable()->after('rappresentante'));
        // Esito del controllo della firma; vuoto per i file che il registro non ha controllato.
        Schema::table('fsl_documenti', fn (Blueprint $t) => $t->json('verifica')->nullable()->after('firma'));

        // Collegamenti con cui il legale rappresentante firma la convenzione senza avere un account.
        Schema::create('fsl_collegamenti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('convenzione_id')->constrained('fsl_convenzioni')->cascadeOnDelete();
            $t->string('impronta_token', 64)->unique();
            $t->text('token');
            $t->string('rappresentante', 120);
            $t->string('codice_fiscale', 16);
            $t->string('identificativo', 16);
            $t->string('percorso');
            $t->string('sha256', 64);
            $t->dateTime('scade_il');
            $t->unsignedTinyInteger('tentativi')->default(0);
            $t->dateTime('inviato_il')->nullable();
            $t->string('inviato_a', 160)->nullable();
            $t->dateTime('confermato_il')->nullable();
            $t->dateTime('firmato_il')->nullable();
            $t->dateTime('chiuso_il')->nullable();
            $t->string('motivo', 20)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fsl_collegamenti');
        Schema::table('fsl_documenti', fn (Blueprint $t) => $t->dropColumn('verifica'));
        Schema::table('fsl_strutture', fn (Blueprint $t) => $t->dropColumn('rappresentante_cf'));
    }
};
