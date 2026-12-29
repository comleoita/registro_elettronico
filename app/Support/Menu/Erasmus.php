<?php

namespace App\Support\Menu;

use App\Models\Erasmus\AlunnoEtwinning;
use App\Models\Erasmus\Avviso;
use App\Models\Erasmus\Candidatura;
use App\Models\Erasmus\Partecipante;
use App\Models\Erasmus\Progetto;
use App\Models\User;

/** Progetti Erasmus+ ed eTwinning, sotto "Attività". Studenti, famiglie e ATA trovano la voce solo se c'è qualcosa per loro. */
class Erasmus implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! modulo('erasmus')) {
            return [];
        }
        $gestisce = $u->vedeErasmus();
        if (! $gestisce && ! $u->personale() && ! self::riguarda($u)) {
            return [];
        }
        $voci = ['Erasmus ed eTwinning' => route('erasmus.index')] + ($gestisce ? ['eTwinning' => route('erasmus.etwinning.index')] : []);

        return ['Attività' => $u->ata() ? ['icona' => 'erasmus', 'descrizione' => 'Selezioni e mobilità che ti riguardano', 'voci' => $voci] : $voci];
    }

    private static function riguarda(User $u): bool
    {
        return Avviso::pubblicati()->whereNull('definitiva_il')->get()->contains(fn ($a) => $a->per($u)) || Partecipante::di($u)->exists() || Candidatura::di($u)->exists()
            || AlunnoEtwinning::di($u)->exists() || Progetto::whereHas('persone', fn ($q) => $q->where('users.id', $u->id))->exists();
    }
}
