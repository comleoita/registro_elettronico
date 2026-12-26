<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riunioni', fn (Blueprint $t) => $t->boolean('avvisa_dirigente')->default(false));
        // Il dirigente è invitato anche alle riunioni già in calendario.
        $d = DB::table('users')->where('ruolo', 'dirigente')->where('attivo', true)->first();
        if (! $d) {
            return;
        }
        $senza = DB::table('riunioni')->whereIn('stato', ['calendarizzata', 'convocata'])->whereNotIn('id', DB::table('riunione_partecipanti')->where('user_id', $d->id)->select('riunione_id'))->pluck('id');
        foreach ($senza as $id) {
            DB::table('riunione_partecipanti')->insert(['riunione_id' => $id, 'user_id' => $d->id, 'nome' => trim("$d->cognome $d->nome"), 'ruolo' => 'dirigente', 'vota' => true]);
        }
        // Chi lo aveva già fra i convocati continua ad avvisarlo.
        DB::table('riunioni')->whereNotIn('id', $senza)->whereIn('stato', ['calendarizzata', 'convocata'])->update(['avvisa_dirigente' => true]);
    }

    public function down(): void
    {
        Schema::table('riunioni', fn (Blueprint $t) => $t->dropColumn('avvisa_dirigente'));
    }
};
