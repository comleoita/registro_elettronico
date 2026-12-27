<?php

namespace App\Services;

use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Materia;

/**
 * L'educazione civica è affidata a tutti i docenti della classe (L. 92/2019, art. 2).
 *
 * In ogni classe c'è una cattedra senza ore proprie, intestata al coordinatore, che segue i cambi di coordinatore
 * e di docenti. I permessi la aprono a tutti i docenti della classe; il voto dello scrutinio lo propone il coordinatore.
 */
class EducazioneCivica
{
    /** Vero mentre si caricano molti dati insieme: l'allineamento si fa una volta sola alla fine. */
    public static bool $sospesa = false;

    public static function osserva(): void
    {
        // Mai restituire false: fermerebbe gli altri ascoltatori della classe.
        Classe::saved(function (Classe $c): void {
            if ($c->wasRecentlyCreated || $c->wasChanged('coordinatore_id')) {
                self::allinea($c);
            }
        });
        Cattedra::saved(fn (Cattedra $k) => self::cambiata($k));
        Cattedra::deleted(fn (Cattedra $k) => self::cambiata($k));
    }

    private static function cambiata(Cattedra $k): void
    {
        if (! self::$sospesa && ! $k->civica() && ($classe = Classe::find($k->classe_id))) {
            self::allinea($classe);
        }
    }

    public static function materia(): ?Materia
    {
        return Materia::where('tipo', 'civica')->orderBy('id')->first();
    }

    /** Le classi degli anni conclusi restano come sono state chiuse. */
    public static function allinea(Classe $classe): void
    {
        if (self::$sospesa || ! $classe->annoScolastico || $classe->annoScolastico->fine->lt(today()) || ! ($materia = self::materia())) {
            return;
        }
        $righe = Cattedra::where(['classe_id' => $classe->id, 'materia_id' => $materia->id])->orderBy('id')->get();
        $automatica = $righe->firstWhere('ore_settimanali', 0);
        $altri = Cattedra::with('materia')->where('classe_id', $classe->id)->where('materia_id', '!=', $materia->id)->orderBy('id')->get()->reject->sostegno()->pluck('docente_id');
        $docente = $classe->coordinatore_id ?? ($automatica && $altri->contains($automatica->docente_id) ? $automatica->docente_id : $altri->first());
        $gia = $docente ? $righe->first(fn ($r) => $r->docente_id === $docente && $r->ore_settimanali > 0) : null;
        if (! $docente || $gia) {
            $automatica?->delete();
        } elseif (! $automatica) {
            Cattedra::create(['classe_id' => $classe->id, 'materia_id' => $materia->id, 'docente_id' => $docente, 'tipo' => 'titolare', 'ore_settimanali' => 0]);
        } elseif ($automatica->docente_id !== $docente) {
            $automatica->sostituzioni()->delete();
            $automatica->update(['docente_id' => $docente]);
        }
    }

    public static function allineaTutte(): void
    {
        // Senza anno_corrente(): durante l'installazione l'anno non c'è ancora e il valore vuoto resterebbe in memoria.
        Classe::whereRelation('annoScolastico', 'fine', '>=', today()->format('Y-m-d'))->get()->each(fn ($c) => self::allinea($c));
    }
}
