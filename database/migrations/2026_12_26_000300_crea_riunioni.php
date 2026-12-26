<?php

use App\Models\Modello;
use App\Models\TipoRiunione;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riunioni_tipi', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 100);
            $t->string('ambito', 20)->default('istituto');
            $t->json('gruppi')->nullable();
            $t->boolean('con_dirigente')->default(false);
            $t->text('odg')->nullable();
            $t->string('firma', 20)->default('codice');
            $t->string('firmatari', 20)->default('presidenza');
            $t->foreignId('modello_convocazione_id')->nullable()->constrained('modelli')->nullOnDelete();
            $t->foreignId('modello_verbale_id')->nullable()->constrained('modelli')->nullOnDelete();
            $t->boolean('di_sistema')->default(false);
            $t->boolean('attivo')->default(true);
            $t->timestamps();
        });
        Schema::create('riunioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici');
            $t->foreignId('tipo_id')->constrained('riunioni_tipi');
            $t->string('titolo', 150);
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            $t->foreignId('materia_id')->nullable()->constrained('materie')->nullOnDelete();
            $t->date('data')->index();
            $t->string('inizio', 5);
            $t->string('fine', 5);
            $t->foreignId('aula_id')->nullable()->constrained('aule')->nullOnDelete();
            $t->string('luogo', 120)->nullable();
            $t->string('collegamento', 300)->nullable();
            $t->string('stato', 20)->default('calendarizzata');
            $t->string('firma', 20)->default('codice');
            $t->string('firmatari', 20)->default('presidenza');
            $t->longText('convocazione')->nullable();
            $t->longText('verbale')->nullable();
            $t->timestamp('convocata_il')->nullable();
            $t->string('aperta_alle', 5)->nullable();
            $t->string('chiusa_alle', 5)->nullable();
            $t->timestamp('terminata_il')->nullable();
            $t->string('impronta', 64)->nullable();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('riunione_partecipanti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('riunione_id')->constrained('riunioni')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('nome', 120);
            $t->string('ruolo', 20)->default('membro');
            $t->boolean('vota')->default(true);
            $t->timestamp('letta_il')->nullable();
            $t->string('presenza', 20)->nullable();
            $t->string('entrata', 5)->nullable();
            $t->string('uscita', 5)->nullable();
            $t->boolean('deve_firmare')->default(false);
            $t->timestamp('firmata_il')->nullable();
            $t->string('firma_tipo', 20)->nullable();
            $t->longText('firma_immagine')->nullable();
            $t->string('firma_impronta', 64)->nullable();
            $t->unique(['riunione_id', 'user_id']);
        });
        Schema::create('riunione_punti', function (Blueprint $t) {
            $t->id();
            $t->foreignId('riunione_id')->constrained('riunioni')->cascadeOnDelete();
            $t->unsignedSmallInteger('ordine');
            $t->string('titolo', 300);
            $t->longText('testo')->nullable();
        });
        // Nel voto segreto si salva solo chi ha votato: la scelta incrementa un totale e non è ricostruibile.
        Schema::create('votazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('riunione_id')->constrained('riunioni')->cascadeOnDelete();
            $t->foreignId('punto_id')->nullable()->constrained('riunione_punti')->nullOnDelete();
            $t->string('domanda', 500);
            $t->boolean('segreta')->default(false);
            $t->unsignedSmallInteger('minuti')->nullable();
            $t->unsignedSmallInteger('aventi_diritto')->nullable();
            $t->timestamp('aperta_il')->nullable();
            $t->timestamp('scade_il')->nullable();
            $t->timestamp('chiusa_il')->nullable();
            $t->timestamps();
        });
        Schema::create('votazione_opzioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('votazione_id')->constrained('votazioni')->cascadeOnDelete();
            $t->string('nome', 100);
            $t->unsignedSmallInteger('voti')->default(0);
        });
        Schema::create('votazione_votanti', function (Blueprint $t) {
            $t->foreignId('votazione_id')->constrained('votazioni')->cascadeOnDelete();
            $t->foreignId('partecipante_id')->constrained('riunione_partecipanti')->cascadeOnDelete();
            $t->foreignId('opzione_id')->nullable()->constrained('votazione_opzioni')->nullOnDelete();
            $t->primary(['votazione_id', 'partecipante_id']);
        });
        Schema::create('delibere', function (Blueprint $t) {
            $t->id();
            $t->foreignId('riunione_id')->constrained('riunioni')->cascadeOnDelete();
            $t->foreignId('punto_id')->nullable()->constrained('riunione_punti')->nullOnDelete();
            $t->foreignId('votazione_id')->nullable()->constrained('votazioni')->nullOnDelete();
            $t->unsignedInteger('numero');
            $t->string('oggetto', 300);
            $t->longText('testo');
            $t->unsignedSmallInteger('favorevoli')->default(0);
            $t->unsignedSmallInteger('contrari')->default(0);
            $t->unsignedSmallInteger('astenuti')->default(0);
            $t->boolean('approvata')->default(true);
            $t->timestamps();
        });
        Modello::installa(['convocazione', 'verbale', 'delibera']);
        TipoRiunione::installa();
    }

    public function down(): void
    {
        foreach (['delibere', 'votazione_votanti', 'votazione_opzioni', 'votazioni', 'riunione_punti', 'riunione_partecipanti', 'riunioni', 'riunioni_tipi'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
