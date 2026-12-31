<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sito\Concerns\GestisceImportazioni;
use App\Models\Sito\Importazione;
use Illuminate\Http\Request;

/** Copia dei contenuti dal sito che la scuola aveva prima. */
class TrasferimentoController extends Controller
{
    use GestisceImportazioni;

    public function index()
    {
        return $this->elencoImportazioni(null);
    }

    public function crea(Request $request)
    {
        return $this->apriImportazione($request, null);
    }

    public function mostra(Importazione $importazione)
    {
        return $this->mostraImportazione($this->sua($importazione, null), null);
    }

    /** La pagina aperta chiede da sola il passo successivo. */
    public function avanza(Importazione $importazione)
    {
        return $this->avanzaImportazione($this->sua($importazione, null));
    }

    public function avvia(Request $request, Importazione $importazione)
    {
        return $this->avviaImportazione($request, $this->sua($importazione, null), null);
    }

    public function cerca(Importazione $importazione)
    {
        return $this->cercaDiNuovo($this->sua($importazione, null), null);
    }

    public function ferma(Importazione $importazione)
    {
        return $this->fermaImportazione($this->sua($importazione, null));
    }

    public function pubblica(Importazione $importazione)
    {
        return $this->pubblicaImportazione($this->sua($importazione, null));
    }

    public function elimina(Importazione $importazione)
    {
        return $this->eliminaImportazione($this->sua($importazione, null), null);
    }
}
