<?php

namespace App\Http\Controllers;

use App\Models\Allegato;
use App\Models\Autorizzazione;
use App\Models\Circolare;
use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Elemento;
use App\Models\DocumentoAlunno;
use App\Models\DocumentoDidattico;
use App\Models\Inventario\Discarico;
use App\Models\LogAttivita;
use App\Models\Materiale;
use App\Models\Richiesta;
use App\Models\Riunione;
use App\Services\ArchivioRiservato;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AllegatoController extends Controller
{
    public function __invoke(Request $request, Allegato $allegato)
    {
        $u = $request->user();
        $o = $allegato->allegabile;
        $this->consenti(match (true) {
            $o instanceof Circolare => $u->gestione() || $o->autore_id === $u->id || ($o->pubblicata_il && $o->destinatari()->where('users.id', $u->id)->exists()),
            $o instanceof Materiale => $u->dirigenza() || $u->insegnaIn($o->classe) || $u->alunniSeguiti()->contains(fn ($a) => $a->classe?->id === $o->classe_id && Materiale::whereKey($o->id)->perFamiglia($a, $a->classe)->exists()),
            $o instanceof DocumentoAlunno => $o->vede($u),
            $o instanceof DocumentoDidattico => $o->vede($u),
            $o instanceof Riunione => $o->vede($u),
            $o instanceof Richiesta => $o->riservataA($u),
            $o instanceof Autorizzazione => $o->vede($u) || $o->riguarda($u),
            // Denunce e relazioni del discarico: solo chi legge gli inventari.
            $o instanceof Discarico => $u->vedeInventario(),
            $o instanceof Annuncio, $o instanceof Elemento, $o instanceof Consegna => $o->vede($u),
            default => false,
        });

        if ($o instanceof DocumentoAlunno) {
            return $this->riservato($allegato, $o);
        }

        return Storage::download($allegato->percorso, $allegato->nome);
    }

    /** Ogni lettura di un documento riservato resta nel registro delle attività, senza titolo né nome del file. */
    private function riservato(Allegato $allegato, DocumentoAlunno $documento)
    {
        try {
            $contenuto = app(ArchivioRiservato::class)->leggi($allegato);
        } catch (DecryptException|RuntimeException $e) {
            report($e);
            abort(500, 'Il file non si può aprire: avvisa chi gestisce il registro.');
        }
        LogAttivita::scrivi('lettura', $documento, ['alunno_id' => $documento->alunno_id, 'allegato_id' => $allegato->id]);

        return response()->streamDownload(fn () => print ($contenuto), $allegato->nome, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store, private']);
    }
}
