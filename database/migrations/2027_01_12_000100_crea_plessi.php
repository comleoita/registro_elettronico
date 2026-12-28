<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plessi', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 80)->unique();
            $t->string('codice', 10)->nullable();
            $t->string('indirizzo', 150)->nullable();
            $t->string('comune', 100)->nullable();
            $t->string('telefono', 30)->nullable();
            $t->string('email', 150)->nullable();
            $t->json('ordini')->nullable();
            $t->json('ore')->nullable();
            $t->foreignId('responsabile_id')->nullable()->constrained('docenti')->nullOnDelete();
            $t->timestamps();
        });
        // Due plessi possono avere entrambi una 1ª A.
        Schema::table('classi', function (Blueprint $t) {
            $t->unique(['anno_scolastico_id', 'ordine', 'anno', 'sezione', 'sede'], 'classi_nome_unico');
            $t->dropUnique(['anno_scolastico_id', 'ordine', 'anno', 'sezione']);
        });
        Schema::table('libri_elenchi', function (Blueprint $t) {
            $t->string('sede', 80)->nullable();
            $t->unique(['anno_inizio', 'ordine', 'anno', 'sezione', 'sede'], 'libri_elenchi_nome_unico');
            $t->dropUnique(['anno_inizio', 'ordine', 'anno', 'sezione']);
        });
        $sedi = DB::table('classi')->whereNotNull('sede')->distinct()->pluck('sede')->merge(DB::table('aule')->whereNotNull('sede')->distinct()->pluck('sede'));
        foreach ($sedi->filter(fn ($s) => trim($s) !== '')->unique(fn ($s) => mb_strtolower($s)) as $s) {
            DB::table('plessi')->insert(['nome' => $s, 'created_at' => now(), 'updated_at' => now()]);
            // MySQL non distingue le maiuscole, SQLite sì: si tiene una sola grafia.
            foreach (['classi', 'aule'] as $tabella) {
                DB::table($tabella)->whereRaw('lower(sede) = ?', [mb_strtolower($s)])->update(['sede' => $s]);
            }
        }
        foreach (DB::table('libri_elenchi')->join('classi', 'classi.id', '=', 'libri_elenchi.consiglio_id')->whereNotNull('classi.sede')->pluck('classi.sede', 'libri_elenchi.id') as $id => $sede) {
            DB::table('libri_elenchi')->where('id', $id)->update(['sede' => $sede]);
        }
        // Scuole già avviate: il tipo si ricava dalle classi, poi la dirigenza può cambiarlo.
        $ordini = DB::table('classi')->distinct()->pluck('ordine')->sort()->values()->all();
        $tipo = match (true) {
            ! $ordini => null, count($ordini) === 1 => $ordini[0], ! in_array('secondo_grado', $ordini, true) => 'comprensivo', default => 'omnicomprensivo'
        };
        if ($tipo) {
            DB::table('impostazioni')->updateOrInsert(['chiave' => 'istituto_tipo'], ['valore' => $tipo]);
        }
    }

    public function down(): void
    {
        Schema::table('classi', function (Blueprint $t) {
            $t->unique(['anno_scolastico_id', 'ordine', 'anno', 'sezione']);
            $t->dropUnique('classi_nome_unico');
        });
        Schema::table('libri_elenchi', function (Blueprint $t) {
            $t->unique(['anno_inizio', 'ordine', 'anno', 'sezione']);
            $t->dropUnique('libri_elenchi_nome_unico');
            $t->dropColumn('sede');
        });
        Schema::dropIfExists('plessi');
        DB::table('impostazioni')->where('chiave', 'istituto_tipo')->delete();
    }
};
