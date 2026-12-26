<?php

namespace App\Http\Controllers;

use App\Models\ImmagineTesto;
use App\Models\Sito\File;
use App\Services\ImmaginiTesto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Immagini inserite nei testi di circolari, verbali e altri documenti del registro. */
class ImmagineTestoController extends Controller
{
    public function __construct(private ImmaginiTesto $immagini) {}

    public function mostra(Request $request, ImmagineTesto $immagine)
    {
        // Chi non può vederla non sa nemmeno se esiste.
        abort_unless($this->immagini->vede($immagine, $request->user()) && Storage::exists($immagine->percorso), 404);

        return Storage::response($immagine->percorso, null, ['Content-Type' => $immagine->mime, 'Cache-Control' => 'private, no-store']);
    }

    public function carica(Request $request)
    {
        $this->consenti($this->immagini->puoCaricare($request->user()));
        $request->validate(['file' => ImmaginiTesto::REGOLE], ['file.dimensions' => 'Il file non è un\'immagine valida, oppure supera i 12.000 punti per lato.']);

        return ['location' => $this->immagini->salva($request->file('file'))->indirizzo];
    }

    /** Dalla raccolta del sito al documento: solo per chi gestisce il sito. */
    public function daRaccolta(Request $request)
    {
        $file = File::archivio()->immagini()->findOrFail($request->validate(['id' => 'required|integer'])['id']);

        return ['location' => $this->immagini->copia($file)->indirizzo];
    }
}
