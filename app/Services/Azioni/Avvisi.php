<?php

namespace App\Services\Azioni;

use App\Models\Avviso;
use Illuminate\Http\Request;

/** Avvisi ricevuti nel registro. Vale per le pagine e per le API. */
class Avvisi extends Azione
{
    public function index(Request $request): array
    {
        $vista = $request->query('vista') === 'tutti' ? 'tutti' : 'nuovi';

        return ['vista' => $vista, 'avvisi' => Avviso::where('user_id', $request->user()->id)->when($vista === 'nuovi', fn ($q) => $q->whereNull('letto_il'))->orderByDesc('id')->paginate(30)->withQueryString()];
    }

    public function letti(Request $request): Esito
    {
        $dati = $request->validate(['avvisi' => 'nullable|array|max:100', 'avvisi.*' => 'integer']);
        Avviso::where('user_id', $request->user()->id)->whereNull('letto_il')->when(isset($dati['avvisi']), fn ($q) => $q->whereIn('id', $dati['avvisi']))->update(['letto_il' => now()]);

        return $this->fatto(isset($dati['avvisi']) ? 'Avviso segnato come letto.' : 'Avvisi segnati come letti.');
    }
}
