<?php

namespace Database\Seeders;

use App\Models\Alunno;
use App\Models\Docente;
use App\Models\Genitore;
use App\Models\User;
use App\Services\SchedePersone;
use App\Support\CodiceFiscale;
use Illuminate\Support\Carbon;

/** Codici fiscali per le persone inventate delle scuole di prova. Il codice del comune (Z999) non esiste: non sono di nessuno. */
class CodiciInventati
{
    private const MASCHILI = ['Andrea', 'Luca', 'Nicola', 'Mattia', 'Elia', 'Enea', 'Gianluca'];

    private const FEMMINILI = ['Irene', 'Noemi', 'Alice', 'Beatrice', 'Agnese', 'Rachele', 'Matilde', 'Adele', 'Miriam', 'Carmen'];

    public static function assegna(): void
    {
        $usati = [];
        foreach ([Alunno::class, Docente::class, Genitore::class] as $modello) {
            foreach ($modello::whereNull('codice_fiscale')->with('user')->orderBy('id')->get() as $p) {
                self::scrivi($p, $usati);
                $p->user?->forceFill($p->only(['codice_fiscale', 'sesso', 'data_nascita', 'luogo_nascita']))->saveQuietly();
            }
        }
        foreach (SchedePersone::senzaCodice('personale')->orderBy('id')->get() as $p) {
            self::scrivi($p, $usati);
        }
    }

    private static function scrivi(Alunno|Docente|Genitore|User $p, array &$usati): void
    {
        $f = (str_ends_with($p->nome, 'a') && ! in_array($p->nome, self::MASCHILI, true)) || in_array($p->nome, self::FEMMINILI, true);
        $sesso = $p->sesso ?? ($f ? 'F' : 'M');
        $data = $p->data_nascita ?? Carbon::create(1968 + $p->id % 20, 1 + $p->id % 12, 1 + $p->id * 7 % 28);
        for ($n = 999; ! isset($cf) || isset($usati[$cf]); $n--) {
            $cf = CodiceFiscale::calcola($p->cognome, $p->nome, $sesso, $data, "Z$n");
        }
        $usati[$cf] = true;
        $p->forceFill(['codice_fiscale' => $cf, 'sesso' => $sesso, 'data_nascita' => $data, 'luogo_nascita' => $p->luogo_nascita ?? 'Città di Esempio'])->saveQuietly();
    }
}
