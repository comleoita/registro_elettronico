<?php

namespace App\Services;

use App\Models\Inventario\Discarico;
use App\Models\Inventario\Ricognizione;
use App\Models\Magazzino\Bene;
use App\Support\ElencoPdf;
use Barryvdh\DomPDF\Facade\Pdf;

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

    /** Con molti beni il verbale riporta i totali e gli elenchi seguono in allegato, nello stesso file. */
    public static function verbaleRicognizione(Ricognizione $x): string
    {
        $dati = self::ricognizione($x);
        $lungo = array_sum(array_map('count', $dati['gruppi'])) > ElencoPdf::SOGLIA;
        $pdf = Pdf::loadView('pdf.inventario.ricognizione', $dati + ['lungo' => $lungo])->setPaper('a4')->output();
        if (! $lungo) {
            return $pdf;
        }
        $colonne = ['Inv.', 'Descrizione', 'Inventario', 'Dove', 'Stato', 'Valore', ...($x->tipo === 'rinnovo' ? ['Nuovo valore'] : [])];

        return ElencoPdf::crea(array_map(fn ($g) => ['colonne' => $colonne, 'righe' => $g->map(fn ($r) => [$r->bene?->numero_inventario, $r->descrizione.($r->note ? " ({$r->note})" : ''), $r->bene?->registro?->nome, $r->aula?->nome, $r->stato ? Bene::STATI[$r->stato] : '',
            Magazzino::euro($r->valore_prima), ...($x->tipo === 'rinnovo' ? [Magazzino::euro($r->valore_nuovo)] : [])])->values()->all()], array_filter($dati['gruppi'], fn ($g) => $g->isNotEmpty())), $pdf);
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
