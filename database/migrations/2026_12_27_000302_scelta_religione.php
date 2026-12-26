<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Scelta sull'insegnamento della religione cattolica; il campo irc resta allineato per chi lo usa già. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alunni', fn (Blueprint $t) => $t->string('religione', 12)->default('avvale')->after('irc'));
        // Di chi non si avvaleva non si conosce la scelta: la segreteria la completa.
        DB::table('alunni')->where('irc', false)->update(['religione' => 'non_avvale']);

        // Nelle scuole già avviate mancano le materie per chi non si avvale; nelle nuove le crea il seeder.
        if (DB::table('materie')->exists()) {
            foreach ([['Attività alternativa alla religione cattolica', 'ALT', 'alternativa', 11], ['Studio assistito durante l\'ora di religione', 'STU', 'studio', 12]] as [$nome, $sigla, $tipo, $ordine]) {
                DB::table('materie')->insertOrIgnore(['nome' => $nome, 'sigla' => $sigla, 'tipo' => $tipo, 'fa_media' => false, 'ordine' => $ordine, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('alunni', fn (Blueprint $t) => $t->dropColumn('religione'));
    }
};
