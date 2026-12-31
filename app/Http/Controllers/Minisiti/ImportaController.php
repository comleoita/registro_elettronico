<?php

namespace App\Http\Controllers\Minisiti;

use App\Http\Controllers\Sito\Concerns\GestisceImportazioni;
use App\Models\Sito\Importazione;
use App\Models\Sito\Minisito;
use Illuminate\Http\Request;

/** Copia dei contenuti di un altro sito in un solo minisito: niente arriva nel sito della scuola o negli altri minisiti. */
class ImportaController extends BaseController
{
    use GestisceImportazioni;

    /** Chi importa dichiara che i contenuti sono della scuola: può farlo solo un adulto che amministra il minisito. */
    private function puo(Request $request, Minisito $m, ?Importazione $i = null): ?Importazione
    {
        $this->consenti($m->importa($request->user()));

        return $i ? $this->sua($i, $m) : null;
    }

    public function index(Request $request, Minisito $minisito)
    {
        $this->puo($request, $minisito);

        return $this->elencoImportazioni($minisito);
    }

    public function crea(Request $request, Minisito $minisito)
    {
        $this->puo($request, $minisito);

        return $this->apriImportazione($request, $minisito);
    }

    public function mostra(Request $request, Minisito $minisito, Importazione $importazione)
    {
        return $this->mostraImportazione($this->puo($request, $minisito, $importazione), $minisito);
    }

    public function avanza(Request $request, Minisito $minisito, Importazione $importazione)
    {
        return $this->avanzaImportazione($this->puo($request, $minisito, $importazione));
    }

    public function avvia(Request $request, Minisito $minisito, Importazione $importazione)
    {
        return $this->avviaImportazione($request, $this->puo($request, $minisito, $importazione), $minisito);
    }

    public function cerca(Request $request, Minisito $minisito, Importazione $importazione)
    {
        return $this->cercaDiNuovo($this->puo($request, $minisito, $importazione), $minisito);
    }

    public function ferma(Request $request, Minisito $minisito, Importazione $importazione)
    {
        return $this->fermaImportazione($this->puo($request, $minisito, $importazione));
    }

    public function pubblica(Request $request, Minisito $minisito, Importazione $importazione)
    {
        return $this->pubblicaImportazione($this->puo($request, $minisito, $importazione));
    }

    public function elimina(Request $request, Minisito $minisito, Importazione $importazione)
    {
        return $this->eliminaImportazione($this->puo($request, $minisito, $importazione), $minisito);
    }
}
