<?php

namespace App\Http\Controllers\Minisiti;

use App\Models\Sito\File;
use App\Models\Sito\Impaginato;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoContenuto;
use App\Models\Sito\MinisitoGioco;
use App\Services\ArchivioSito;
use App\Services\Giornalino\Compositore;
use App\Services\Giornalino\Documento;
use App\Services\Giornalino\Gioco;
use App\Services\Giornalino\Modelli;
use App\Services\Giornalino\Stampa;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Impaginatore del giornalino: compone il numero in PDF. Solo per gli amministratori del minisito, col tema giornalino. */
class ImpaginatoreController extends BaseController
{
    private function entra(Request $request, Minisito $m, ?Impaginato $i = null): void
    {
        $this->amministra($request, $m);
        abort_unless($m->giornalino() && ($i === null || $i->minisito_id === $m->id), 404);
        $i?->setRelation('minisito', $m);
    }

    public function index(Request $request, Minisito $minisito)
    {
        $this->entra($request, $minisito);

        return view('minisiti.gestione.impaginati', [
            'm' => $minisito, 'numeri' => $minisito->impaginati()->with(['redattore', 'contenuto'])->latest('updated_at')->get(),
            'articoli' => $minisito->contenuti()->where('tipo', 'notizia')->latest('id')->limit(200)->get()->each->setRelation('minisito', $minisito),
            'proposto' => 'Numero '.($minisito->contenuti()->where('tipo', 'numero')->count() + $minisito->impaginati()->whereNull('contenuto_id')->count() + 1),
        ]);
    }

    public function crea(Request $request, Minisito $minisito)
    {
        $this->entra($request, $minisito);
        $d = $request->validate([
            'titolo' => 'required|string|max:200', 'data' => 'nullable|date', 'formato' => ['required', Rule::in(array_keys(Documento::FORMATI))],
            'articoli' => 'nullable|array|max:40', 'articoli.*' => ['integer', Rule::exists('minisito_contenuti', 'id')->where('minisito_id', $minisito->id)->where('tipo', 'notizia')->whereNull('deleted_at')],
        ]);
        $ordine = array_flip(array_map('intval', $d['articoli'] ?? []));
        $articoli = $minisito->contenuti()->findMany(array_keys($ordine))->each->setRelation('minisito', $minisito)
            ->sortBy(fn ($c) => [$c->in_evidenza ? 0 : 1, $ordine[$c->id]])->values();
        $i = $minisito->impaginati()->create(['titolo' => $d['titolo'], 'data' => $d['data'] ?? null, 'user_id' => $request->user()->id, 'documento' => (new Modelli($minisito, $d['formato']))->bozza($articoli, '{numero}', '{data}')]);

        return redirect()->route('gestione-minisiti.impaginatore.apri', [$minisito, $i]);
    }

    public function apri(Request $request, Minisito $minisito, Impaginato $impaginato)
    {
        $this->entra($request, $minisito, $impaginato);

        return view('minisiti.gestione.impaginatore', [
            'm' => $minisito, 'i' => $impaginato, 'stato' => $this->composto($impaginato) + ['documento' => $impaginato->documento, 'versione' => $impaginato->versione],
            'modelli' => (new Modelli($minisito, $impaginato->documento['formato']))->pronte(), 'foglio' => Documento::FORMATI[$impaginato->documento['formato']],
        ]);
    }

    private function compositore(Impaginato $i): Compositore
    {
        return new Compositore($i->documento, $i->minisito, ['titolo' => $i->titolo, 'data' => $i->data?->translatedFormat('j F Y') ?? '']);
    }

    /** Le pagine pronte da mostrare e gli indirizzi delle immagini usate. */
    private function composto(Impaginato $i): array
    {
        $c = $this->compositore($i);

        return ['pagine' => $c->pagine(), 'immagini' => (object) $c->immagini()->map(fn (File $f) => $f->indirizzo)->all()];
    }

    /** Salvataggio automatico: risponde con le pagine ricomposte. */
    public function salva(Request $request, Minisito $minisito, Impaginato $impaginato)
    {
        $this->entra($request, $minisito, $impaginato);
        abort_if(strlen($request->getContent()) > 4_000_000, 413, 'Il numero è troppo grande: togli qualche testo.');
        $d = $request->validate(['titolo' => 'required|string|max:200', 'data' => 'nullable|date', 'versione' => 'required|integer', 'documento' => 'required|array']);
        // Il formato si sceglie quando si crea il numero.
        $documento = Documento::pulisci(['formato' => $impaginato->documento['formato']] + $d['documento'], $minisito);
        $impaginato->fill(['titolo' => $d['titolo'], 'data' => $d['data'] ?? null, 'documento' => $documento, 'user_id' => $request->user()->id]);
        // Due persone sullo stesso numero: chi arriva secondo non cancella il lavoro del primo.
        $fatto = Impaginato::whereKey($impaginato->id)->where('versione', $d['versione'])->update(array_intersect_key($impaginato->getAttributes(), array_flip(['titolo', 'data', 'documento', 'user_id'])) + ['versione' => $d['versione'] + 1]);
        if (! $fatto) {
            return response()->json(['message' => 'Nel frattempo '.(Impaginato::find($impaginato->id)?->redattore?->nominativo ?? 'un\'altra persona').' ha modificato questo numero.'], 409);
        }

        return $this->composto($impaginato) + ['versione' => $d['versione'] + 1];
    }

    /** Articoli da mettere in pagina; con "id" anche il testo di uno. */
    public function articoli(Request $request, Minisito $minisito)
    {
        $this->entra($request, $minisito);
        $q = $minisito->contenuti()->where('tipo', 'notizia');
        if ($request->filled('id')) {
            return Modelli::daArticolo($q->findOrFail($request->integer('id'))->setRelation('minisito', $minisito));
        }
        $cerca = mb_substr(trim((string) $request->query('q')), 0, 100);

        return $q->when($cerca !== '', fn ($x) => $x->where(fn ($y) => $y->where('titolo', 'like', "%$cerca%")->orWhere('firma', 'like', "%$cerca%")))->latest('id')->limit(60)->get()->each->setRelation('minisito', $minisito)
            ->map(fn (MinisitoContenuto $c) => ['id' => $c->id, 'titolo' => $c->titolo, 'nota' => implode(', ', array_filter([$c->rubrica['nome'] ?? null, $c->firma, $c->inLinea() ? null : 'bozza']))]);
    }

    public function gioco(Request $request, Minisito $minisito)
    {
        $this->entra($request, $minisito);
        $d = $request->validate(['tipo' => 'required|in:cruciverba,parole,sudoku']);

        return Gioco::genera($d['tipo'], Gioco::pulisci($d['tipo'], $request->all(), $minisito, true));
    }

    /** I giochi del minisito da mettere in pagina; con "id" il riquadro già compilato. */
    public function giochi(Request $request, Minisito $minisito)
    {
        $this->entra($request, $minisito);
        if ($request->filled('id')) {
            return Modelli::daGioco($minisito->giochi()->findOrFail($request->integer('id')));
        }

        return $minisito->giochi()->latest('id')->limit(100)->get()->reject(fn (MinisitoGioco $g) => Gioco::manca($g->tipo, $g->dati))->map(fn (MinisitoGioco $g) => ['id' => $g->id, 'titolo' => $g->titolo, 'nota' => $g->nome_tipo])->values();
    }

    public function pdf(Request $request, Minisito $minisito, Impaginato $impaginato)
    {
        $this->entra($request, $minisito, $impaginato);

        return response($this->stampa($impaginato)->pdf($this->nome($impaginato), $minisito->nome), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$this->file($impaginato).'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function stampa(Impaginato $i): Stampa
    {
        return new Stampa($i->documento, $this->compositore($i));
    }

    private function nome(Impaginato $i): string
    {
        return $i->minisito->nome.' - '.$i->titolo;
    }

    private function file(Impaginato $i): string
    {
        return Str::limit(Str::slug($this->nome($i)) ?: 'giornalino', 100, '');
    }

    /** Mette il PDF fra i numeri del minisito. Se era già pubblicato, sostituisce PDF e copertina allo stesso indirizzo. */
    public function pubblica(Request $request, Minisito $minisito, Impaginato $impaginato, ArchivioSito $archivio)
    {
        $this->entra($request, $minisito, $impaginato);
        $stampa = $this->stampa($impaginato);
        $metti = function (string $dati, string $est, string $mime) use ($archivio, $impaginato, $minisito): File {
            $via = tempnam(sys_get_temp_dir(), 'num');
            file_put_contents($via, $dati);
            try {
                return $archivio->salva(new UploadedFile($via, $this->file($impaginato).'.'.$est, $mime, null, true), ['minisito_id' => $minisito->id, 'etichetta' => mb_substr($this->nome($impaginato), 0, 200), 'descrizione' => $est === 'jpg' ? 'Prima pagina di '.mb_substr($this->nome($impaginato), 0, 180) : null]);
            } finally {
                @unlink($via);
            }
        };
        $pdf = $metti($stampa->pdf($this->nome($impaginato), $minisito->nome), 'pdf', 'application/pdf');
        $jpg = $stampa->copertina();
        $copertina = $jpg ? $metti($jpg, 'jpg', 'image/jpeg') : null;

        $c = $impaginato->contenuto;
        $prima = $c ? File::findMany(array_filter([$c->allegato_id, $c->copertina_id])) : collect();
        DB::transaction(function () use (&$c, $impaginato, $minisito, $pdf, $copertina, $request): void {
            $c ??= new MinisitoContenuto(['tipo' => 'numero', 'minisito_id' => $minisito->id, 'autore_id' => $request->user()->id]);
            $c->setRelation('minisito', $minisito);
            $c->fill(['titolo' => $impaginato->titolo, 'allegato_id' => $pdf->id, 'copertina_id' => $copertina?->id, 'stato' => 'pubblicato'])->save();
            $impaginato->update(['contenuto_id' => $c->id, 'pubblicato_il' => now()]);
        });
        // I file del numero precedente non servono più, se nessun altro li usa.
        $prima->filter(fn (File $f) => $f->minisito_id === $minisito->id && $minisito->usi($f) === [])->each(fn (File $f) => $archivio->elimina($f));

        return $this->fatto($minisito->visibile() ? 'Numero pubblicato: i lettori lo trovano in "Numeri".' : 'Numero pronto: si vedrà quando il minisito sarà in linea.', 'gestione-minisiti.impaginatore', $minisito);
    }

    /** Un numero nuovo con la stessa impaginazione. */
    public function duplica(Request $request, Minisito $minisito, Impaginato $impaginato)
    {
        $this->entra($request, $minisito, $impaginato);
        $minisito->impaginati()->create(['titolo' => mb_substr($impaginato->titolo, 0, 190).' (copia)', 'documento' => $impaginato->documento, 'user_id' => $request->user()->id]);

        return $this->fatto('Copia creata.');
    }

    public function elimina(Request $request, Minisito $minisito, Impaginato $impaginato)
    {
        $this->entra($request, $minisito, $impaginato);
        $impaginato->delete();

        return $this->fatto('Impaginazione eliminata. Il numero già pubblicato resta nel minisito.');
    }
}
