<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NASCITA = ['sesso' => 1, 'luogo_nascita' => 80, 'provincia_nascita' => 2];

    private const RESIDENZA = ['indirizzo' => 160, 'cap' => 5, 'comune' => 80, 'provincia' => 2];

    /** @return array<string, array<string, int>> campi nuovi di ogni tabella con la lunghezza; 0 indica una data */
    private function campi(): array
    {
        $contatti = ['cellulare' => 30, 'foto' => 60];

        return [
            'alunni' => $contatti,
            'docenti' => self::NASCITA + self::RESIDENZA + $contatti,
            'genitori' => self::NASCITA + ['data_nascita' => 0] + self::RESIDENZA + $contatti,
            'users' => self::NASCITA + ['data_nascita' => 0] + self::RESIDENZA + ['telefono' => 30] + $contatti,
        ];
    }

    public function up(): void
    {
        foreach ($this->campi() as $tabella => $campi) {
            Schema::table($tabella, function (Blueprint $t) use ($campi) {
                foreach ($campi as $nome => $lunghezza) {
                    $lunghezza ? $t->string($nome, $lunghezza)->nullable() : $t->date($nome)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->campi() as $tabella => $campi) {
            Schema::table($tabella, fn (Blueprint $t) => $t->dropColumn(array_keys($campi)));
        }
    }
};
