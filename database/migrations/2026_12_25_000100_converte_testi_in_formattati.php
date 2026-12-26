<?php

use App\Support\TestoFormattato;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Circolari e verbali scritti come testo semplice diventano HTML, mantenendo paragrafi e a capo. */
    public function up(): void
    {
        foreach (['circolari' => 'testo', 'scrutini' => 'verbale', 'eventi_agenda' => 'descrizione'] as $tabella => $campo) {
            DB::table($tabella)->whereNotNull($campo)->orderBy('id')->each(function ($r) use ($tabella, $campo) {
                DB::table($tabella)->where('id', $r->id)->update([$campo => TestoFormattato::pulisci($r->$campo) ?? ($campo === 'testo' ? '' : null)]);
            });
        }
    }

    public function down(): void {}
};
