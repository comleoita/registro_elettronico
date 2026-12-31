<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scioperi', function (Blueprint $t) {
            $t->id();
            $t->date('data');
            $t->string('durata', 10)->default('giornata');
            $t->string('personale', 10)->default('tutti');
            $t->text('sigle');
            $t->text('motivazioni')->nullable();
            $t->text('rappresentativita')->nullable();
            $t->text('voti_rsu')->nullable();
            $t->text('precedenti')->nullable();
            $t->text('servizi')->nullable();
            $t->string('assenze_alunni', 15)->default('normali');
            $t->date('risposte_entro')->nullable();
            $t->dateTime('invitati_il')->nullable();
            $t->string('stato', 10)->default('attivo');
            $t->json('totali')->nullable();
            $t->decimal('trattenute', 10, 2)->nullable();
            $t->dateTime('chiuso_il')->nullable();
            $t->dateTime('nominativi_eliminati_il')->nullable();
            $t->foreignId('circolare_famiglie_id')->nullable()->constrained('circolari')->nullOnDelete();
            $t->foreignId('circolare_personale_id')->nullable()->constrained('circolari')->nullOnDelete();
            $t->foreignId('notizia_id')->nullable()->constrained('sito_contenuti')->nullOnDelete();
            $t->foreignId('autore_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('data');
        });
        // Scelta e stato sono cifrati: l'adesione a uno sciopero può rivelare le idee sindacali di chi lavora.
        Schema::create('sciopero_risposte', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sciopero_id')->constrained('scioperi')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->text('scelta');
            $t->timestamps();
            $t->unique(['sciopero_id', 'user_id']);
        });
        Schema::create('sciopero_presenze', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sciopero_id')->constrained('scioperi')->cascadeOnDelete();
            $t->string('persona', 20);
            $t->text('stato');
            $t->foreignId('registrata_da')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['sciopero_id', 'persona']);
        });
        Schema::create('sciopero_classi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sciopero_id')->constrained('scioperi')->cascadeOnDelete();
            $t->foreignId('classe_id')->constrained('classi')->cascadeOnDelete();
            $t->string('decisione', 10);
            $t->unsignedTinyInteger('ora')->nullable();
            $t->foreignId('variazione_id')->nullable()->constrained('variazioni_orario')->nullOnDelete();
            $t->timestamps();
            $t->unique(['sciopero_id', 'classe_id']);
        });
        Schema::create('sciopero_servizi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sciopero_id')->constrained('scioperi')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('servizio', 150);
            $t->dateTime('sostituzione_chiesta_il')->nullable();
            $t->string('esito', 10)->nullable();
            $t->timestamps();
            $t->unique(['sciopero_id', 'user_id']);
        });
        Schema::table('assenze_docenti', fn (Blueprint $t) => $t->foreignId('sciopero_id')->nullable()->constrained('scioperi')->cascadeOnDelete());
    }

    public function down(): void
    {
        Schema::table('assenze_docenti', fn (Blueprint $t) => $t->dropConstrainedForeignId('sciopero_id'));
        foreach (['sciopero_servizi', 'sciopero_classi', 'sciopero_presenze', 'sciopero_risposte', 'scioperi'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
