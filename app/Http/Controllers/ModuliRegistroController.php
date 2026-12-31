<?php

namespace App\Http\Controllers;

use App\Services\Sito;
use App\Support\ModuliRegistro;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Moduli del registro: la dirigenza sceglie quali usare, uno per uno. */
class ModuliRegistroController extends Controller
{
    public function index(Sito $sito)
    {
        return view('moduli-registro.index', ['moduli' => collect(ModuliRegistro::TUTTI)->filter(fn ($m, $k) => ModuliRegistro::adatto($k))->map(fn ($m, $k) => [
            'nome' => $m[0], 'icona' => $m[1], 'testo' => $m[2], 'acceso' => $si = ModuliRegistro::acceso($k), 'sviluppo' => in_array($k, ModuliRegistro::IN_SVILUPPO, true), 'avviso' => ModuliRegistro::avviso($k),
            'manca' => ModuliRegistro::manca($k), 'blocco' => $si ? ModuliRegistro::blocco($k) : null, 'conseguenze' => $si ? ModuliRegistro::conseguenze($k) : [],
        ]), 'esclusi' => array_column(array_filter(ModuliRegistro::TUTTI, fn ($k) => ! ModuliRegistro::adatto($k), ARRAY_FILTER_USE_KEY), 0), 'inLinea' => $sito->attivo(), 'mancano' => $sito->indirizziMancanti()]);
    }

    public function imposta(Request $request, string $modulo)
    {
        abort_unless(isset(ModuliRegistro::TUTTI[$modulo]), 404);
        $si = $request->validate(['acceso' => 'required|boolean'])['acceso'];
        if (! $si && ($motivo = ModuliRegistro::blocco($modulo))) {
            throw ValidationException::withMessages(['acceso' => $motivo]);
        }
        if ($si && ! ModuliRegistro::adatto($modulo)) {
            throw ValidationException::withMessages(['acceso' => '"'.ModuliRegistro::TUTTI[$modulo][0].'" serve solo alle scuole secondarie di II grado.']);
        }
        if ($si && ($altro = ModuliRegistro::manca($modulo))) {
            throw ValidationException::withMessages(['acceso' => "Prima attiva \"$altro\": questo modulo non funziona da solo."]);
        }
        if ((bool) $si !== ModuliRegistro::acceso($modulo)) {
            ModuliRegistro::imposta($modulo, (bool) $si);
        }
        $nome = ModuliRegistro::TUTTI[$modulo][0];
        if ($modulo === 'protocollo' && ! $si && ModuliRegistro::acceso('sito')) {
            return redirect()->route('gestione-sito.registro')->with('ok', "\"$nome\" è disattivo. Ora scrivi qui gli indirizzi dell'albo online e di Amministrazione trasparente.");
        }
        $dopo = $modulo === 'protocollo' && $si ? ' I documenti fatti nel frattempo non hanno il numero: usa "Recupera quelli già fatti" nelle impostazioni del protocollo.' : '';

        return $this->fatto("\"$nome\" è ".($si ? 'attivo' : 'disattivo').'.'.$dopo, 'impostazioni.moduli');
    }
}
