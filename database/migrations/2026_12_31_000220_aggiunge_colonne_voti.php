<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Griglia delle valutazioni: ogni voto sta in una colonna numerata del suo periodo e del suo tipo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voti', function (Blueprint $t) {
            $t->unsignedTinyInteger('colonna')->nullable();
            $t->boolean('recuperato')->default(false);
            $t->text('nota_interna')->nullable();
        });
        // Le prove già registrate prendono la colonna in ordine di data; la stessa prova sta nella stessa colonna.
        $periodi = DB::table('periodi')->orderBy('inizio')->get(['inizio', 'fine']);
        $contatori = [];
        DB::transaction(function () use ($periodi, &$contatori) {
            foreach (DB::table('voti')->select('classe_id', 'materia_id', 'tipo', 'data', 'descrizione')->distinct()->orderBy('data')->orderBy('descrizione')->get() as $v) {
                $g = substr($v->data, 0, 10);
                $p = $periodi->search(fn ($x) => substr($x->inizio, 0, 10) <= $g && $g <= substr($x->fine, 0, 10));
                $k = "$v->classe_id-$v->materia_id-$v->tipo-$p";
                $contatori[$k] = min(255, ($contatori[$k] ?? 0) + 1);
                DB::table('voti')->where(['classe_id' => $v->classe_id, 'materia_id' => $v->materia_id, 'tipo' => $v->tipo, 'data' => $v->data])
                    ->where('descrizione', $v->descrizione)->update(['colonna' => $contatori[$k]]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('voti', fn (Blueprint $t) => $t->dropColumn(['colonna', 'recuperato', 'nota_interna']));
    }
};
