<?php

namespace App\Services;

use App\Models\Inventario\Discarico;
use App\Models\Inventario\Ricognizione;

/** Dati dei documenti dell'inventario: gli stessi per chi li scarica e per il protocollo. */
class DocumentiInventario
{
    /** Giorni entro cui va concluso il passaggio di consegne (art. 30, c. 5). */
    public const GIORNI_CONSEGNE = 60;

    public static function discarico(Discarico $d): array
    {
        return ['d' => $d->loadMissing(['righe.bene.registro', 'allegati'])];
    }

    public static function ricognizione(Ricognizione $x): array
    {
        set_time_limit(600);
        $rilievi = $x->rilievi()->with(['bene.registro', 'aula'])->get()
            ->sortBy(fn ($r) => [$r->bene?->registro_id ?? PHP_INT_MAX, $r->bene?->numero_inventario ?? $r->id])->values();

        return ['x' => $x, 'gruppi' => [
            'Beni esistenti' => $rilievi->where('esito', 'trovato'),
            'Beni mancanti' => $rilievi->where('esito', 'mancante'),
            'Beni non più utilizzabili' => $rilievi->where('esito', 'inservibile'),
            'Beni trovati e non iscritti' => $rilievi->where('esito', 'non_iscritto'),
        ] + ($x->chiusa_il ? [] : ['Beni ancora da controllare' => $rilievi->whereNull('esito')])];
    }

    /** Giorni passati dalla cessazione, se sono più di quelli consentiti. */
    public static function ritardo(Ricognizione $x): ?int
    {
        if ($x->tipo !== 'consegne' || ! $x->cessazione_il) {
            return null;
        }
        $giorni = (int) $x->cessazione_il->diffInDays($x->chiusa_il ?? today());

        return $giorni > self::GIORNI_CONSEGNE ? $giorni : null;
    }
}
