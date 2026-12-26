<?php

namespace App\Http\Controllers\Minisiti;

use App\Http\Controllers\Sito\ImmaginiController;
use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Models\User;
use App\Services\ArchivioSito;
use Illuminate\Http\Request;

/** Immagini e file di un minisito, separati da quelli del sito della scuola. */
class FileController extends BaseController
{
    public function __construct(private ArchivioSito $archivio) {}

    private function elenco(Request $request, Minisito $m, bool $immagini)
    {
        $this->redige($request, $m);
        $q = trim((string) $request->query('q'));

        return ['m' => $m, 'q' => $q, 'elimina' => fn (File $f) => $this->eliminabile($request->user(), $m, $f)]
            + ['file' => $m->file()->when($immagini, fn ($x) => $x->immagini(), fn ($x) => $x->senzaImmagini())->when($q !== '', fn ($x) => $x->cerca($q))->latest('id')->paginate(48)->withQueryString()];
    }

    public function immagini(Request $request, Minisito $minisito)
    {
        return view('minisiti.gestione.immagini', $this->elenco($request, $minisito, true));
    }

    public function file(Request $request, Minisito $minisito)
    {
        return view('minisiti.gestione.file', $this->elenco($request, $minisito, false));
    }

    public function caricaImmagini(Request $request, Minisito $minisito)
    {
        $this->redige($request, $minisito);
        $n = ImmaginiController::salva($request, $this->archivio, ['minisito_id' => $minisito->id]);

        return $this->fatto($n === 1 ? 'Immagine caricata.' : "$n immagini caricate.");
    }

    public function caricaFile(Request $request, Minisito $minisito)
    {
        $this->redige($request, $minisito);
        $request->validate(['file' => 'required|array|max:20', 'file.*' => ArchivioSito::REGOLE], [], ['file.*' => 'file']);
        foreach ($request->file('file') as $f) {
            $this->archivio->salva($f, ['minisito_id' => $minisito->id]);
        }

        return $this->fatto('Caricato.');
    }

    private function suo(Minisito $m, File $f): void
    {
        abort_unless($f->minisito_id === $m->id, 404);
    }

    public function aggiorna(Request $request, Minisito $minisito, File $file)
    {
        $this->redige($request, $minisito);
        $this->suo($minisito, $file);
        $file->update($request->validate(ImmaginiController::DATI));

        return $this->fatto('Aggiornato.');
    }

    /** Chi non può pubblicare elimina solo ciò che ha caricato. */
    private function eliminabile(User $u, Minisito $m, File $f): bool
    {
        return $m->pubblica($u) || $f->autore_id === $u->id;
    }

    public function elimina(Request $request, Minisito $minisito, File $file)
    {
        $this->redige($request, $minisito);
        $this->suo($minisito, $file);
        $this->consenti($this->eliminabile($request->user(), $minisito, $file));
        if ($usi = $minisito->usi($file)) {
            return back()->withErrors('Il file è ancora usato in: '.implode(', ', array_slice($usi, 0, 5)).'. Toglilo prima da lì.');
        }
        $this->archivio->elimina($file);

        return $this->fatto('Eliminato.');
    }

    // --- Per l'editor

    public function scegli(Request $request, Minisito $minisito)
    {
        $this->redige($request, $minisito);

        return ImmaginiController::elenco($minisito->file(), $request);
    }

    public function daEditor(Request $request, Minisito $minisito)
    {
        $this->redige($request, $minisito);
        $request->validate(['file' => ['required', ...ArchivioSito::REGOLE_IMMAGINE]]);
        $f = $request->file('file');

        return ['location' => $this->archivio->salva($f, ['minisito_id' => $minisito->id, 'etichetta' => mb_substr(pathinfo($f->getClientOriginalName(), PATHINFO_FILENAME), 0, 200)])->indirizzo];
    }

    /** Pagine e file da collegare. Gli indirizzi sono quelli ufficiali, validi da qualunque dominio. */
    public function collegamenti(Request $request, Minisito $minisito)
    {
        $this->redige($request, $minisito);
        $pagine = $minisito->contenuti()->orderBy('titolo')->get()->map(fn ($c) => ['title' => $c->titolo, 'value' => $minisito->canonico($c->percorso)]);
        $file = $minisito->file()->senzaImmagini()->orderBy('nome')->limit(500)->get()->map(fn ($f) => ['title' => $f->titolo, 'value' => $f->indirizzo]);

        return collect([['title' => 'Pagine e notizie', 'menu' => $pagine], ['title' => 'File', 'menu' => $file]])->filter(fn ($x) => $x['menu']->isNotEmpty())->values();
    }
}
