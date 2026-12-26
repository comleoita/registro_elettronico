<?php

namespace App\Http\Controllers;

use App\Models\LogAttivita;
use App\Services\EsportaTabella;
use App\Services\ImportaAnagrafica;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Exception;

class ImportazioneController extends Controller
{
    public function form(string $tipo)
    {
        return view('importazione.form', ['tipo' => $tipo, 'campi' => ImportaAnagrafica::CAMPI[$tipo]]);
    }

    public function modello(string $tipo, string $formato, EsportaTabella $esporta)
    {
        abort_unless(in_array($formato, ['csv', 'xlsx'], true), 404);

        return $esporta->risposta($formato, "Modello importazione $tipo", array_column(ImportaAnagrafica::CAMPI[$tipo], 0), []);
    }

    public function anteprima(Request $request, string $tipo, ImportaAnagrafica $servizio)
    {
        $request->validate(['file' => 'required|file|max:10240|extensions:csv,txt,xlsx,xls']);
        $file = $request->file('file');
        try {
            $letto = $servizio->leggi($tipo, $file->getRealPath(), $file->getClientOriginalExtension());
        } catch (Exception) {
            return back()->withErrors('Il file non è leggibile: verifica che sia un CSV o un foglio Excel valido.');
        }
        if (array_diff(['cognome', 'nome'], $letto['campi'])) {
            return back()->withErrors('La prima riga deve contenere almeno le colonne Cognome e Nome.');
        }
        if (count($letto['righe']) > ImportaAnagrafica::MAX_RIGHE) {
            return back()->withErrors('Il file supera le '.ImportaAnagrafica::MAX_RIGHE.' righe: dividilo in più parti.');
        }
        $righe = $servizio->verifica($tipo, $letto['righe']);
        Storage::put($this->percorso($request, $tipo), json_encode($righe));

        return view('importazione.anteprima', ['tipo' => $tipo, 'righe' => $righe, 'ignorate' => $letto['ignorate'], 'campi' => $letto['campi'], 'etichette' => ImportaAnagrafica::CAMPI[$tipo]]);
    }

    public function conferma(Request $request, string $tipo, ImportaAnagrafica $servizio)
    {
        $percorso = $this->percorso($request, $tipo);
        if (! Storage::exists($percorso)) {
            return redirect()->route('importazione.form', $tipo)->withErrors('Anteprima scaduta: ricarica il file.');
        }
        $esito = $servizio->esegui($tipo, $servizio->verifica($tipo, json_decode(Storage::get($percorso), true)));
        Storage::delete($percorso);
        LogAttivita::scrivi('importazione', null, ['tipo' => $tipo] + $esito);

        return $this->fatto("Importazione completata: {$esito['creati']} creati, {$esito['aggiornati']} aggiornati, {$esito['scartati']} scartati.", "$tipo.index");
    }

    private function percorso(Request $request, string $tipo): string
    {
        return "importazioni/{$request->user()->id}-$tipo.json";
    }
}
