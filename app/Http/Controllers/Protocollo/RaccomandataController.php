<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\Protocollo\Raccomandata;
use App\Models\Protocollo\Registrazione;
use App\Services\Protocollo;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Numeri delle raccomandate e ricevute di ritorno. */
class RaccomandataController extends Controller
{
    public function __construct(private Protocollo $protocollo) {}

    public function store(Request $request, Registrazione $registrazione)
    {
        $this->consenti($registrazione->vede($request->user()));
        abort_if($registrazione->annullata_il || $registrazione->verso === 'entrata', 422);
        $d = $request->validate(['destinatario' => 'required|string|max:200', 'numero' => ['required', 'string', 'max:40', Rule::unique('protocollo_raccomandate', 'numero')->where('registrazione_id', $registrazione->id)], 'spedita_il' => 'required|date|before_or_equal:today'], ['numero.unique' => 'Questa raccomandata è già annotata.']);
        $r = Raccomandata::create($d + ['registrazione_id' => $registrazione->id]);
        $this->protocollo->annota($registrazione, 'raccomandata spedita', null, "{$r->numero} a {$r->destinatario}, {$r->spedita_il->format('d/m/Y')}");

        return $this->fatto('Raccomandata annotata.');
    }

    public function update(Request $request, Raccomandata $raccomandata)
    {
        $r = $raccomandata->registrazione;
        $this->consenti($r->vede($request->user()));
        abort_if($r->annullata_il, 422);
        $d = $request->validate(['esito' => ['required', Rule::in(array_keys(Arr::except(Raccomandata::ESITI, 'attesa')))], 'esito_il' => 'required|date|before_or_equal:today|after_or_equal:'.$raccomandata->spedita_il->format('Y-m-d'), 'ricevuta' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240'], ['esito_il.after_or_equal' => 'La data non può essere prima della spedizione.'], ['esito_il' => 'data']);
        $file = $request->file('ricevuta') ? $this->protocollo->aggiungi($r, $request->file('ricevuta'), "Ricevuta di ritorno {$raccomandata->numero}") : null;
        $raccomandata->update(Arr::except($d, 'ricevuta') + array_filter(['documento_id' => $file?->id]));
        $this->protocollo->annota($r, 'ricevuta di ritorno', null, "{$raccomandata->numero}: ".mb_strtolower(Raccomandata::ESITI[$d['esito']])." il {$raccomandata->esito_il->format('d/m/Y')}");

        return $this->fatto('Ricevuta di ritorno annotata.');
    }
}
