<?php

namespace App\Http\Controllers;

use App\Models\LogAttivita;
use App\Support\ImmagineSicura;
use App\Support\Testata;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Editor della testata di tutti i documenti. Solo dirigente e vicedirigenti. */
class TestataController extends Controller
{
    public function index()
    {
        $salvata = Testata::leggi();

        return view('impostazioni.testata', ['doc' => $salvata ?? Testata::modelli()['iniziale'], 'personale' => $salvata !== null, 'versione' => $this->versione(), 'modelli' => Testata::modelli(), 'dati' => Testata::dati(), 'loghi' => Testata::LOGHI]);
    }

    public function salva(Request $request)
    {
        // Due persone insieme: chi salva per secondo non cancella il lavoro dell'altro.
        if ($request->input('versione') !== $this->versione()) {
            return response()->json(['message' => 'Un\'altra persona ha cambiato la testata. Ricarica la pagina per vedere la versione più recente.'], 409);
        }
        Testata::scrivi(Testata::valida($request->input('doc')));
        LogAttivita::scrivi('impostazioni', null, ['sezione' => 'testata dei documenti']);

        return response()->json(['versione' => $this->versione()]);
    }

    public function ripristina()
    {
        Testata::scrivi(null);
        LogAttivita::scrivi('impostazioni', null, ['sezione' => 'testata dei documenti', 'ripristinata' => true]);

        return $this->fatto('I documenti hanno di nuovo la testata iniziale.', 'impostazioni.testata');
    }

    /** Documento di prova con la testata che si sta componendo, anche se non è salvata. */
    public function anteprima(Request $request)
    {
        $doc = Testata::valida(json_decode((string) $request->input('doc'), true), false);

        return Pdf::loadView('pdf.testata-prova', ['testata' => $doc])->setPaper('a4', $request->boolean('steso') ? 'landscape' : 'portrait')->stream('anteprima-testata.pdf');
    }

    public function carica(Request $request)
    {
        $file = $request->validate(['file' => 'required|file|mimes:png,jpg,jpeg,gif|max:4096'], ['file.mimes' => 'Si accettano immagini PNG, JPG e GIF.', 'file.max' => 'L\'immagine può pesare al massimo 4 MB.'])['file'];
        try {
            $i = ImmagineSicura::rifai($file->getContent(), 1200);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        $nome = Str::random(40).'.'.$i['estensione'];
        if (! Storage::put(Testata::CARTELLA.'/'.$nome, $i['dati'])) {
            throw ValidationException::withMessages(['file' => 'L\'immagine non è stata salvata.']);
        }

        return response()->json(['file' => $nome]);
    }

    public function immagine(string $file)
    {
        abort_unless(Storage::exists($percorso = Testata::CARTELLA.'/'.$file), 404);

        return Storage::response($percorso, null, ['Cache-Control' => 'private, max-age=86400', 'Content-Security-Policy' => "default-src 'none'"]);
    }

    public function fonte(string $fonte)
    {
        return response()->file(base_path("vendor/dompdf/dompdf/lib/fonts/$fonte.ttf"), ['Content-Type' => 'font/ttf', 'Cache-Control' => 'private, max-age=604800']);
    }

    private function versione(): string
    {
        return md5((string) impostazione(Testata::CHIAVE));
    }
}
