<?php

use App\Models\Modello;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('autorizzazioni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anno_scolastico_id')->constrained('anni_scolastici');
            $t->foreignId('autore_id')->constrained('users');
            $t->string('tipo', 20);
            $t->string('titolo', 150);
            $t->date('dal');
            $t->date('al');
            $t->string('inizio', 5)->nullable();
            $t->string('fine', 5)->nullable();
            $t->string('luogo', 150)->nullable();
            $t->decimal('costo', 8, 2)->nullable();
            $t->string('altri_accompagnatori', 300)->nullable();
            $t->date('scadenza');
            $t->longText('testo');
            $t->json('classi');
            $t->json('singoli');
            $t->timestamp('pubblicata_il')->nullable();
            $t->timestamp('annullata_il')->nullable();
            $t->date('promemoria_il')->nullable();
            $t->timestamps();
            $t->index(['dal', 'al']);
        });
        Schema::create('autorizzazione_docente', function (Blueprint $t) {
            $t->foreignId('autorizzazione_id')->constrained('autorizzazioni')->cascadeOnDelete();
            $t->foreignId('docente_id')->constrained('docenti')->cascadeOnDelete();
            $t->primary(['autorizzazione_id', 'docente_id']);
        });
        Schema::create('autorizzazione_alunno', function (Blueprint $t) {
            $t->foreignId('autorizzazione_id')->constrained('autorizzazioni')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('classe_id')->nullable()->constrained('classi')->nullOnDelete();
            $t->primary(['autorizzazione_id', 'alunno_id']);
            $t->index('alunno_id');
        });
        // Una riga per ogni risposta: le precedenti non si toccano e formano lo storico.
        Schema::create('autorizzazione_risposte', function (Blueprint $t) {
            $t->id();
            $t->foreignId('autorizzazione_id')->constrained('autorizzazioni')->cascadeOnDelete();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('come', 10);
            $t->boolean('esito');
            $t->text('nota')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['autorizzazione_id', 'alunno_id']);
        });
        Modello::installa(['autorizzazione']);
    }

    public function down(): void
    {
        foreach (['autorizzazione_risposte', 'autorizzazione_alunno', 'autorizzazione_docente', 'autorizzazioni'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('modelli')->where('tipo', 'autorizzazione')->delete();
    }
};
