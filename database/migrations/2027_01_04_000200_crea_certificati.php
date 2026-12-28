<?php

use App\Models\Certificato;
use App\Models\Modello;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL e MariaDB fanno rispettare la lunghezza: "certificato_…" non stava in 20 caratteri.
        Schema::table('modelli', fn (Blueprint $t) => $t->string('tipo', 40)->change());
        // Risultati degli esami di Stato: l'esame si svolge fuori dal registro, i dati li scrive la segreteria.
        Schema::create('esami_stato', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alunno_id')->constrained('alunni')->cascadeOnDelete();
            $t->string('ordine', 20);
            $t->string('anno_scolastico', 9);
            $t->string('indirizzo', 160)->nullable();
            $t->unsignedTinyInteger('voto');
            $t->boolean('lode')->default(false);
            $t->string('commissione', 60)->nullable();
            $t->date('data')->nullable();
            $t->string('diploma', 60)->nullable();
            $t->timestamps();
            $t->unique(['alunno_id', 'ordine']);
        });

        // Registro dei certificati: uno di studio e uno di servizio, con numero progressivo per anno che non si riusa.
        Schema::create('certificati', function (Blueprint $t) {
            $t->id();
            $t->string('registro', 10);
            $t->unsignedSmallInteger('anno');
            $t->unsignedInteger('numero');
            $t->string('gettone', 36)->nullable()->unique();
            $t->string('tipo', 20)->index();
            $t->string('titolo', 150);
            $t->string('intestatario', 170)->index();
            $t->string('codice_fiscale', 16)->nullable();
            $t->foreignId('alunno_id')->nullable()->constrained('alunni')->nullOnDelete();
            $t->foreignId('docente_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->longText('testo'); // cifrato
            $t->string('uso', 15);
            $t->string('bollo', 10);
            $t->string('bollo_note', 200)->nullable();
            $t->boolean('firma_a_mano')->default(false);
            $t->boolean('visibile')->default(false);
            $t->dateTime('emesso_il');
            $t->foreignId('emesso_da')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('annullato_il')->nullable();
            $t->foreignId('annullato_da')->nullable()->constrained('users')->nullOnDelete();
            $t->string('annullamento_motivo', 300)->nullable();
            $t->timestamps();
            $t->unique(['registro', 'anno', 'numero']);
        });
        Modello::installa(array_map(fn ($t) => "certificato_$t", array_keys(Certificato::TIPI)));
    }

    public function down(): void
    {
        Schema::dropIfExists('certificati');
        Schema::dropIfExists('esami_stato');
        DB::table('modelli')->where('tipo', 'like', 'certificato_%')->delete();
    }
};
