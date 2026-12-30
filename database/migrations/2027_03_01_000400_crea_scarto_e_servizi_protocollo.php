<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('protocollo_registrazioni', fn (Blueprint $t) => $t->dateTime('scartata_il')->nullable()->index());
        Schema::table('protocollo_versamenti', function (Blueprint $t) {
            $t->dateTime('inviato_il')->nullable();
            $t->string('errore', 300)->nullable();
        });
        Schema::create('protocollo_scarti', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('fino_a'); // anno più recente dei documenti proposti
            $t->string('stato', 12)->default('proposta')->index();
            $t->date('inviata_il')->nullable();
            $t->string('autorizzazione', 300)->nullable();
            $t->date('autorizzata_il')->nullable();
            $t->dateTime('eseguito_il')->nullable();
            $t->string('modalita', 500)->nullable();
            $t->foreignId('verbale_id')->nullable()->constrained('protocollo_registrazioni')->nullOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('protocollo_scarto_righe', function (Blueprint $t) {
            $t->id();
            $t->foreignId('scarto_id')->constrained('protocollo_scarti')->cascadeOnDelete();
            $t->foreignId('registrazione_id')->constrained('protocollo_registrazioni');
            $t->string('esclusa', 300)->nullable(); // perché si conserva ancora
            $t->unique(['scarto_id', 'registrazione_id']);
        });
        Schema::create('protocollo_verifiche', function (Blueprint $t) {
            $t->id();
            $t->foreignId('documento_id')->unique()->constrained('protocollo_documenti');
            $t->string('esito', 12)->index();
            $t->string('errore', 300)->nullable();
            $t->json('firme')->nullable();
            $t->dateTime('verificata_il');
        });
        Schema::create('protocollo_marche', function (Blueprint $t) {
            $t->id();
            $t->morphs('oggetto');
            $t->char('sha256', 64);
            $t->dateTime('ora');
            $t->string('autorita', 200);
            $t->string('seriale', 80);
            $t->longText('token');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['protocollo_marche', 'protocollo_verifiche', 'protocollo_scarto_righe', 'protocollo_scarti'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('protocollo_versamenti', fn (Blueprint $t) => $t->dropColumn(['inviato_il', 'errore']));
        Schema::table('protocollo_registrazioni', function (Blueprint $t) {
            $t->dropIndex(['scartata_il']);
            $t->dropColumn('scartata_il');
        });
    }
};
