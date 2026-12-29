<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Il DSGA diventa un ruolo: chi aveva l'incarico cambia ruolo e l'incarico resta, chiuso, nello storico. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dsga_scadenze', function (Blueprint $t) {
            $t->id();
            // Le scadenze di legge hanno una chiave e un anno; quelle aggiunte a mano no.
            $t->string('chiave', 40)->nullable();
            $t->unsignedSmallInteger('anno')->nullable();
            $t->string('titolo', 200);
            $t->date('scadenza');
            $t->string('note', 500)->nullable();
            $t->dateTime('fatto_il')->nullable();
            $t->string('fatto_da', 150)->nullable();
            $t->timestamps();
            $t->unique(['chiave', 'anno']);
        });

        $oggi = today()->format('Y-m-d');
        $attivi = DB::table('incarichi')->where('tipo', 'dsga')->where('dal', '<=', $oggi)->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $oggi))->pluck('user_id');
        DB::table('users')->whereIn('id', $attivi)->whereIn('ruolo', ['segreteria', 'ata'])->update(['ruolo' => 'dsga']);
        DB::table('incarichi')->where('tipo', 'dsga')->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $oggi))->update(['al' => today()->subDay()->format('Y-m-d')]);
        DB::table('incarichi')->where('tipo', 'dsga')->update(['tipo' => 'altro', 'titolo' => 'DSGA']);

        // Dove la segreteria aveva l'obbligo del codice temporaneo o l'accesso a un servizio, vale anche per il DSGA.
        $ruoli = (string) DB::table('impostazioni')->where('chiave', 'due_fattori_ruoli')->value('valore');
        if (in_array('segreteria', explode(',', $ruoli), true)) {
            DB::table('impostazioni')->where('chiave', 'due_fattori_ruoli')->update(['valore' => $ruoli.',dsga']);
        }
        foreach (DB::table('sso_applicazioni')->get(['id', 'ruoli']) as $a) {
            $r = json_decode((string) $a->ruoli, true);
            if (is_array($r) && in_array('segreteria', $r, true) && ! in_array('dsga', $r, true)) {
                DB::table('sso_applicazioni')->where('id', $a->id)->update(['ruoli' => json_encode([...$r, 'dsga'])]);
            }
        }
        Cache::forget('impostazioni');
    }

    public function down(): void
    {
        Schema::dropIfExists('dsga_scadenze');
        DB::table('users')->where('ruolo', 'dsga')->update(['ruolo' => 'segreteria']);
    }
};
