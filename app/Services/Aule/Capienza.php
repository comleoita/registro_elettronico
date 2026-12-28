<?php

namespace App\Services\Aule;

use App\Models\AnnoScolastico;
use App\Models\Aula;
use App\Models\Impostazione;
use App\Models\Iscrizione;
use App\Support\TipoScuola;
use Illuminate\Support\Collection;

/**
 * Propone quanti alunni stanno in un'aula partendo dal disegno. Decide la scuola: la proposta non sostituisce le valutazioni
 * di chi si occupa della sicurezza.
 *
 * D.M. 26/8/1992, punto 5: 26 persone per aula, di più solo con una dichiarazione del titolare dell'attività; porte che si
 * aprono verso l'esodo se le persone superano 25; 0,4 persone per metro quadro in palestra. I metri quadri per alunno vengono
 * dal D.M. 18/12/1975, oggi solo un riferimento, e si possono cambiare.
 */
class Capienza
{
    public const PERSONE = 26;

    /** @return array{mq: float, persone: int, adulti: int, dichiarazione: bool} */
    public static function regole(): array
    {
        $s = json_decode((string) impostazione('aule_capienza'), true) ?: [];

        return $s + ['mq' => TipoScuola::ha('secondo_grado') ? 1.96 : 1.8, 'persone' => self::PERSONE, 'adulti' => 1, 'dichiarazione' => false];
    }

    public static function salvaRegole(array $r): void
    {
        Impostazione::scrivi('aule_capienza', json_encode($r));
    }

    /** Proposta per un'aula disegnata: metri quadri, posti e da che cosa dipendono. @return array{mq: float, posti: int, perche: string}|null */
    public function proposta(Aula $a): ?array
    {
        $spazio = $a->spazio;
        if (! $spazio || $a->tipo === 'altro') {
            return null;
        }
        $r = self::regole();
        $mq = $spazio->area;
        if ($a->tipo === 'palestra') {
            return ['mq' => $mq, 'posti' => (int) floor($mq * 0.4 + 1e-6), 'perche' => '0,4 persone per m²'];
        }
        $posti = (int) floor($mq / $r['mq'] + 1e-6);
        $perche = Geometria::numero($r['mq']).' m² per alunno';
        $limite = ($r['dichiarazione'] ? $r['persone'] : self::PERSONE) - $r['adulti'];
        if ($posti > $limite) {
            [$posti, $perche] = [$limite, ($limite + $r['adulti']).' persone per aula'];
        }
        $porte = collect($spazio->porte);
        if ($posti + $r['adulti'] > 25 && $porte->isNotEmpty() && ! $porte->contains('esodo', true)) {
            [$posti, $perche] = [25 - $r['adulti'], 'la porta non si apre verso l\'uscita'];
        }

        return ['mq' => $mq, 'posti' => max(0, $posti), 'perche' => $perche];
    }

    /** Frequentanti per classe dell'anno corrente; prima dell'inizio delle lezioni contano gli iscritti del primo giorno. @return Collection<int, int> */
    public static function alunni(?AnnoScolastico $anno = null): Collection
    {
        $anno ??= anno_corrente();
        $g = $anno ? max(today()->format('Y-m-d'), $anno->inizio->format('Y-m-d')) : today()->format('Y-m-d');
        if ($anno && $g > $anno->fine->format('Y-m-d')) {
            $g = $anno->fine->format('Y-m-d');
        }

        return Iscrizione::whereHas('classe', fn ($q) => $q->where('anno_scolastico_id', $anno?->id))->where('dal', '<=', $g)->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $g))
            ->selectRaw('classe_id, count(*) as n')->groupBy('classe_id')->pluck('n', 'classe_id')->map(fn ($n) => (int) $n);
    }
}
