<?php

namespace App\Http\Api\Risorse;

use App\Models\DisponibilitaColloquio;
use App\Models\Materiale;

class Ricevimento extends Risorsa
{
    public static function ricevimento(DisponibilitaColloquio $d): array
    {
        return ['id' => $d->id, 'data' => self::giorno($d->data), 'inizio' => self::ora($d->inizio), 'fine' => self::ora($d->fine), 'modalita' => $d->modalita, 'luogo' => $d->luogo, 'note' => $d->note, 'posti' => (int) $d->posti, 'attivo' => (bool) $d->attiva,
            'prenotazioni' => self::tutte($d->prenotazioni, fn ($p) => ['id' => $p->id, 'da' => $p->genitore?->nominativo ?? 'Lo studente, maggiorenne', 'studente' => self::alunno($p->alunno), 'classe' => $p->alunno->classe?->nome, 'messaggio' => $p->messaggio, 'esito' => $p->esito])];
    }

    public static function materiale(Materiale $m): array
    {
        return ['id' => $m->id, 'titolo' => $m->titolo, 'descrizione' => $m->descrizione, 'classe' => self::classe($m->classe), 'materia' => $m->materia_gruppo, 'link' => $m->link, 'allegati' => self::allegati($m->allegati), 'solo_studenti_seguiti' => $m->materia->tipo === 'sostegno'];
    }
}
