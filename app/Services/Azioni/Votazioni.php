<?php

namespace App\Services\Azioni;

use App\Models\Riunione;
use App\Models\Votazione;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Voto durante una riunione. Vale per le pagine e per le API. */
class Votazioni extends Azione
{
    public function vota(Request $request, Votazione $votazione): Esito
    {
        $r = $votazione->riunione;
        $io = $r->partecipazione($request->user());
        $this->consenti($io && $io->vota && $io->presente());
        $dati = $request->validate(['opzione' => ['required', Rule::exists('votazione_opzioni', 'id')->where('votazione_id', $votazione->id)]], ['opzione.required' => 'Scegli una risposta.']);
        if ($r->stato !== 'in_corso' || ! $votazione->inCorso()) {
            $this->rifiuta('La votazione non è aperta.');
        }

        return $votazione->vota($io, $votazione->opzioni->firstWhere('id', (int) $dati['opzione'])) ? $this->fatto('Voto registrato.') : $this->rifiuta('Hai già votato: il voto non si può cambiare.');
    }
}
