<?php

namespace App\Http\Controllers;

use App\Models\Allegato;
use App\Models\DocumentoAlunno;
use App\Services\ArchivioRiservato;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

abstract class Controller
{
    protected const REGOLE_FILE = ['file', 'max:10240', 'mimes:pdf,doc,docx,odt,xls,xlsx,ods,ppt,pptx,odp,csv,txt,jpg,jpeg,png,zip,p7m'];

    protected function fatto(string $messaggio, ?string $rotta = null, mixed $parametri = []): RedirectResponse
    {
        return ($rotta ? redirect()->route($rotta, $parametri) : back())->with('ok', $messaggio);
    }

    protected function consenti(bool $condizione): void
    {
        abort_unless($condizione, 403);
    }

    /** Salva i file fuori dalla cartella pubblica: si scaricano solo passando dai controlli di accesso. */
    protected function allega(Request $request, Model $modello, string $campo = 'allegati'): void
    {
        $riservato = $modello instanceof DocumentoAlunno;
        foreach ((array) $request->file($campo, []) as $file) {
            $modello->allegati()->create([
                'nome' => mb_substr($file->getClientOriginalName(), 0, 200),
                'percorso' => $riservato ? app(ArchivioRiservato::class)->salva($file) : $file->store('allegati/'.now()->format('Y')),
                'mime' => $file->getMimeType(),
                'dimensione' => $file->getSize(),
            ] + ($riservato ? ['cifrato' => true] : []));
        }
    }

    protected function eliminaAllegati(Model $modello): void
    {
        $modello->allegati->each(function (Allegato $a) {
            Storage::delete($a->percorso);
            $a->delete();
        });
    }
}
