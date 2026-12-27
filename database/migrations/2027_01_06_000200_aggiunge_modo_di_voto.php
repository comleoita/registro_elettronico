<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Frasi dei modelli che dipendono da come si vota: diventano segnaposto, il resto del testo non cambia. */
    private const FRASI = [
        'manifesto_elezione' => [
            'Si entra nel registro elettronico con le proprie credenziali e si apre la voce "Elezioni". [preferenze]' => '[come_si_vota] [preferenze]',
            ' Chi non ha le credenziali vota a scuola con un codice consegnato dalla commissione elettorale.' => '',
        ],
        'verbale_elezione' => ['Le votazioni si sono svolte [periodo].' => 'Le votazioni si sono svolte [modo_voto], [periodo].'],
    ];

    public function up(): void
    {
        Schema::table('elezioni', fn (Blueprint $t) => $t->string('modo_voto', 20)->default('entrambi'));
        foreach (self::FRASI as $tipo => $frasi) {
            // Nei testi salvati le virgolette possono essere scritte come codici HTML.
            foreach (['&#34;', '&quot;'] as $virgolette) {
                foreach ($frasi as $prima => $dopo) {
                    $frasi[str_replace('"', $virgolette, $prima)] = $dopo;
                }
            }
            foreach (DB::table('modelli')->where('tipo', $tipo)->get() as $m) {
                DB::table('modelli')->where('id', $m->id)->update(['testo' => strtr($m->testo, $frasi), 'originale' => strtr($m->originale, $frasi)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('elezioni', fn (Blueprint $t) => $t->dropColumn('modo_voto'));
    }
};
