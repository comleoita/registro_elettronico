<?php

namespace App\Services\Sidi;

use Illuminate\Support\Collection;

/** Flusso 00EF: solo l'esito finale, senza voti. Tracciato "Esiti finali, dettaglio flussi" 5.0. */
class Esiti extends Flusso
{
    public static function nome(): string
    {
        return 'Esiti finali senza voti';
    }

    public static function descrizione(): string
    {
        return 'Solo l\'esito, per i percorsi di istruzione e formazione professionale (indirizzi Q3 e Q4). Negli altri indirizzi l\'esito sta già nel file degli scrutini.';
    }

    public static function sigla(): string
    {
        return '00EF';
    }

    public static function versione(): string
    {
        return 'sidi_versione_esiti';
    }

    public static function archivio(): string
    {
        return 'ESITI_FINALI';
    }

    public static function proponeTutte(): bool
    {
        return false;
    }

    public function ammesse(Collection $classi): Collection
    {
        return $classi->filter(fn ($c) => $c->ordine === 'secondo_grado' && $c->anno <= 4)->values();
    }

    protected function componi(string $scuola, Collection $classi): void
    {
        $righe = [];
        $iscrizioni = $this->iscrizioni($classi)->groupBy('classe_id');
        foreach ($classi as $c) {
            $s = Scrutini::finale($c);
            if (! $s) {
                $this->avvisi[] = "{$c->nome}: lo scrutinio finale non è chiuso, la classe resta fuori.";

                continue;
            }
            $esiti = $s->esiti->keyBy('alunno_id');
            foreach ($iscrizioni[$c->id] ?? [] as $i) {
                $e = $esiti[$i->alunno_id] ?? null;
                if ($i->al && $s->data && $i->al->lt($s->data)) {
                    continue;
                }
                $esito = Scrutini::esito($c, $e);
                $errori = array_filter([$i->alunno->codice_sidi ? null : 'manca il codice SIDI', $esito ? null : ($e?->esito === 'estero' ? 'anno all\'estero: l\'esito si inserisce a mano sul SIDI' : 'manca l\'esito')]);
                if ($errori) {
                    $this->escludi($i->alunno, $c, $errori);

                    continue;
                }
                $righe[] = [$scuola, self::anno($c), $i->alunno->codice_sidi, (string) $c->anno, (string) Scrutini::validita($e), (string) $esito, (string) Scrutini::integrazione($e)];
            }
        }
        $this->alunni = count($righe);
        $this->strutture = ['001TB_ALU_ESI_FIN.TXT' => ['colonne' => ['Codice Ministeriale Scuola', 'Anno Scolastico', 'Codice Alunno SIDI', 'Anno di corso', 'Validità dell\'anno scolastico', 'Codice Esito finale SIDI', 'Codice Esito integrazione dello scrutinio'], 'righe' => $righe]];
    }
}
