<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('protocollo_assegnazioni', function (Blueprint $t) {
            $t->dateTime('rifiutata_il')->nullable();
            $t->string('rifiuto_motivo', 500)->nullable();
        });
        Schema::table('protocollo_emergenze', function (Blueprint $t) {
            $t->json('conteggi')->nullable(); // giorno => operazioni registrate a mano
            $t->string('proroga', 300)->nullable();
        });
        Schema::create('protocollo_buste', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registrazione_id')->unique()->constrained('protocollo_registrazioni');
            $t->string('gara', 200)->index();
            $t->dateTime('scade_il');
            $t->dateTime('aperta_il')->nullable();
            $t->foreignId('aperta_da')->nullable()->constrained('users')->nullOnDelete();
            $t->string('presenti', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('protocollo_raccomandate', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registrazione_id')->constrained('protocollo_registrazioni');
            $t->string('destinatario', 200);
            $t->string('numero', 40);
            $t->date('spedita_il');
            $t->string('esito', 15)->default('attesa')->index();
            $t->date('esito_il')->nullable();
            $t->foreignId('documento_id')->nullable()->constrained('protocollo_documenti')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocollo_raccomandate');
        Schema::dropIfExists('protocollo_buste');
        Schema::table('protocollo_emergenze', fn (Blueprint $t) => $t->dropColumn(['conteggi', 'proroga']));
        Schema::table('protocollo_assegnazioni', fn (Blueprint $t) => $t->dropColumn(['rifiutata_il', 'rifiuto_motivo']));
    }
};
