<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici');
            $t->foreignId('autore_id')->constrained('users');
            $t->string('titolo', 150);
            $t->longText('descrizione')->nullable();
            $t->json('domande');
            $t->json('ruoli');
            $t->json('classi');
            $t->boolean('anonima')->default(true);
            $t->boolean('per_classe')->default(false);
            $t->boolean('esiti_pubblici')->default(false);
            $t->unsignedSmallInteger('soglia')->default(5);
            $t->date('apre');
            $t->date('chiude');
            $t->timestamp('pubblicata_il')->nullable();
            $t->timestamp('chiusa_il')->nullable();
            $t->boolean('consolidata')->default(false);
            $t->date('promemoria_il')->nullable();
            $t->timestamps();
        });
        // Le righe nascono tutte insieme alla pubblicazione: chi risponde cambia solo un sì/no, senza data né ordine.
        Schema::create('consultazione_destinatari', function (Blueprint $t) {
            $t->foreignId('consultazione_id')->constrained('consultazioni')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            $t->boolean('risposto')->default(false);
            $t->primary(['consultazione_id', 'user_id']);
            $t->index(['user_id', 'risposto']);
        });
        // Solo totali: nessun legame con chi ha risposto, né fra le risposte di una stessa persona. Valore vuoto: quante persone hanno risposto.
        Schema::create('consultazione_conteggi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultazione_id')->constrained('consultazioni')->cascadeOnDelete();
            $t->string('domanda', 12);
            $t->string('valore', 12);
            $t->unsignedBigInteger('classe_id')->nullable();
            $t->unsignedInteger('numero')->default(0);
            $t->index(['consultazione_id', 'domanda']);
        });
        // Testi delle consultazioni anonime: chiave casuale e, su SQLite, nessun numero di riga nascosto che riveli l'ordine di arrivo.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('create table "consultazione_testi" ("id" varchar not null primary key, "consultazione_id" integer not null references "consultazioni"("id") on delete cascade, "domanda" varchar not null, "testo" text not null) without rowid');
        } else {
            Schema::create('consultazione_testi', function (Blueprint $t) {
                $t->char('id', 36)->primary();
                $t->foreignId('consultazione_id')->constrained('consultazioni')->cascadeOnDelete();
                $t->string('domanda', 12);
                $t->text('testo');
            });
        }
        // Si riempie solo per le consultazioni nominali.
        Schema::create('consultazione_nominali', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultazione_id')->constrained('consultazioni')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->json('risposte');
            $t->timestamp('created_at')->nullable();
            $t->unique(['consultazione_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['consultazione_nominali', 'consultazione_testi', 'consultazione_conteggi', 'consultazione_destinatari', 'consultazioni'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
