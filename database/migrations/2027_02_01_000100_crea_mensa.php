<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mensa: iscrizioni, turni, pasti, disdette, diete e menu. Nessun pagamento e nessun dato sul reddito. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensa_turni', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 60);
            $t->string('sede', 120)->nullable();
            $t->string('ora', 5);
            $t->timestamps();
        });
        Schema::create('mensa_turno_classi', function (Blueprint $t) {
            $t->foreignId('classe_id')->primary()->constrained('classi')->cascadeOnDelete();
            $t->foreignId('turno_id')->constrained('mensa_turni')->cascadeOnDelete();
        });
        Schema::create('mensa_fasce', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 60);
            $t->decimal('prezzo', 6, 2);
            $t->timestamps();
        });
        Schema::create('mensa_iscrizioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici')->cascadeOnDelete();
            $t->json('giorni');
            $t->date('dal');
            $t->date('al')->nullable();
            $t->boolean('da_casa')->default(false);
            $t->foreignId('fascia_id')->nullable()->constrained('mensa_fasce')->nullOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['alunno_id', 'anno_scolastico_id']);
        });
        Schema::create('mensa_disdette', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->date('data')->index();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['alunno_id', 'data']);
        });
        // Una riga per chi era atteso a mensa (alunno) o per l'adulto in servizio (user_id).
        Schema::create('mensa_pasti', function (Blueprint $t) {
            $t->id();
            $t->date('data')->index();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            $t->boolean('presente')->default(true);
            $t->boolean('da_casa')->default(false);
            $t->foreignId('registrato_da')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('corretto_da')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('corretto_il')->nullable();
            $t->timestamps();
            $t->unique(['alunno_id', 'data']);
            $t->unique(['user_id', 'data']);
        });
        // Testi e certificato sono dati sulla salute o sulle convinzioni: si salvano cifrati.
        Schema::create('mensa_diete', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->text('indicazione');
            $t->text('motivo')->nullable();
            $t->text('risposta')->nullable();
            $t->date('scadenza')->nullable();
            $t->string('stato', 15)->default('richiesta')->index();
            $t->text('nome_file')->nullable();
            $t->string('percorso')->nullable();
            $t->string('mime', 60)->nullable();
            $t->unsignedInteger('dimensione')->nullable();
            $t->string('sha256', 64)->nullable();
            $t->foreignId('richiesta_da')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('deciso_da')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('deciso_il')->nullable();
            $t->timestamps();
        });
        Schema::create('mensa_menu', function (Blueprint $t) {
            $t->id();
            $t->unsignedTinyInteger('settimana');
            $t->unsignedTinyInteger('giorno');
            $t->text('piatti');
            $t->json('allergeni')->nullable();
            $t->timestamps();
            $t->unique(['settimana', 'giorno']);
        });
    }

    public function down(): void
    {
        foreach (['mensa_menu', 'mensa_diete', 'mensa_pasti', 'mensa_disdette', 'mensa_iscrizioni', 'mensa_fasce', 'mensa_turno_classi', 'mensa_turni'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
