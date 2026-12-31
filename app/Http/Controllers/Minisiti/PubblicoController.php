<?php

namespace App\Http\Controllers\Minisiti;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ImpostazioniController;
use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoContenuto;
use App\Models\Sito\Reindirizzamento;
use App\Services\ArchivioSito;
use App\Services\Giornalino\Gioco;
use App\Services\Minisiti;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Pagine pubbliche dei minisiti, uguali da /minisiti/{slug} e dal dominio apposito. */
class PubblicoController extends Controller
{
    public function __construct(private Minisiti $minisiti, private ArchivioSito $archivio) {}

    /** Dal sito della scuola: chi cura il minisito ha qui anche l'anteprima delle bozze. */
    public function mostra(Request $request, string $slug, string $percorso = ''): Response
    {
        $m = Minisito::where('slug', $slug)->firstOrFail();
        $redige = $m->redige($request->user());
        abort_unless($m->visibile() || $redige, 404);
        if (! $request->user() && $m->dominio && $m->dominio_principale) {
            // Durata breve: se il dominio cambia, i browser non restano legati a quello vecchio.
            return redirect()->away($m->canonico($percorso), 301, ['Cache-Control' => 'public, max-age=3600']);
        }

        return $this->pagina($request, $m, $percorso, $redige);
    }

    /** Dal dominio del minisito: nessuna sessione, nessun utente. */
    public function daDominio(Request $request, Minisito $m): Response
    {
        $p = trim($request->path(), '/');
        try {
            if ($p === 'logo-scuola') {
                return app(ImpostazioniController::class)->logo();
            }
            if (preg_match('#^(file|miniature)/(\d+)(?:/[^/]+)?$#', $p, $x)) {
                $f = File::find((int) $x[2]);
                abort_unless($f && $m->mostraFile($f), 404);

                return $this->archivio->risposta($f, $request->boolean('scarica'), $x[1] === 'miniature');
            }

            return $this->pagina($request, $m, $p, false);
        } catch (NotFoundHttpException) {
            if ($request->isMethod('GET') && $dove = Reindirizzamento::perMinisito($request, $m)) {
                return redirect()->away($dove, 301, ['Cache-Control' => 'public, max-age=3600']);
            }

            return response()->view('minisiti.mancante', ['m' => $m], 404);
        }
    }

    private function pagina(Request $request, Minisito $m, string $percorso, bool $anteprima): Response
    {
        $parti = explode('/', trim($percorso, '/'));
        $contenuti = fn (string $tipo) => $m->contenuti()->where('tipo', $tipo)->whereIn('tipo', $m->tipi())->with(['copertina', 'allegato'])->when(! $anteprima, fn ($q) => $q->inLinea());
        $comune = ['m' => $m, 'anteprima' => $anteprima];

        return match (true) {
            $m->giornalino() && ($r = $this->giornalino($request, $m, $parti, $contenuti, $comune)) !== null => $r,
            $parti === [''] => response()->view('minisiti.home', $comune + [
                'home' => $m->contenuti()->where('tipo', 'home')->first(),
                'notizie' => $this->con($m, $contenuti('notizia')->inLinea()->latest('pubblicato_il')->latest('id')->limit(3)->get()),
                'pagine' => $this->con($m, $contenuti('pagina')->inLinea()->orderBy('ordine')->orderBy('titolo')->get()),
            ]),
            $parti === ['notizie'] => response()->view('minisiti.notizie', $comune + ['notizie' => tap($contenuti('notizia')->inLinea()->latest('pubblicato_il')->latest('id')->paginate(12), fn ($p) => $this->con($m, $p->getCollection()))]),
            count($parti) === 2 && in_array($parti[0], ['pagine', 'notizie'], true) => $this->contenuto($request, $m, $contenuti($parti[0] === 'pagine' ? 'pagina' : 'notizia')->where('slug', $parti[1])->first(), $comune),
            $parti === ['giochi'] => response()->view('minisiti.giochi', $comune + ['giochi' => tap($m->giochi()->inLinea()->with('copertina')->latest('pubblicato_il')->latest('id')->paginate(24), fn ($p) => $this->con($m, $p->getCollection()))]),
            count($parti) === 2 && $parti[0] === 'giochi' => $this->gioco($m, $parti[1], $comune),
            in_array($parti, [['privacy'], ['note-legali']], true) => ($c = $this->minisiti->legale($parti[0] === 'privacy' ? 'privacy' : 'note')) ? response()->view('minisiti.legale', $comune + ['c' => $c]) : abort(404),
            $parti === ['sitemap.xml'] && $m->visibile() => response()->view('sito.mappa', ['indirizzi' => $this->con($m, $m->contenuti()->whereIn('tipo', $m->tipi())->inLinea()->get())->map(fn ($c) => [$m->canonico($c->percorso), $c->updated_at])->concat($m->giochi()->inLinea()->get()->map(fn ($g) => [$m->canonico('giochi/'.$g->slug), $g->updated_at]))])->header('Content-Type', 'application/xml'),
            $parti === ['robots.txt'] && $m->sulDominio() => response("User-agent: *\nDisallow:\n\nSitemap: ".$m->canonico('sitemap.xml')."\n")->header('Content-Type', 'text/plain; charset=UTF-8'),
            default => abort(404),
        };
    }

    /** Prima pagina, rubriche, articoli e numeri; per il resto valgono le pagine comuni a tutti i minisiti. */
    private function giornalino(Request $request, Minisito $m, array $parti, callable $contenuti, array $comune): ?Response
    {
        $articoli = fn () => $contenuti('notizia')->inLinea()->latest('pubblicato_il')->latest('id');
        $numeri = fn () => $contenuti('numero')->inLinea()->latest('pubblicato_il')->latest('id');
        $elenco = fn ($q, array $dati) => response()->view('minisiti.giornalino.elenco', $comune + $dati + ['articoli' => tap($q->paginate(12)->withQueryString(), fn ($p) => $this->con($m, $p->getCollection())), 'cerca' => '']);
        if ($parti === ['']) {
            // Apre l'articolo in evidenza più recente; senza, l'ultimo uscito. Ogni pezzo compare una volta sola.
            $apertura = $articoli()->where('in_evidenza', true)->first() ?? $articoli()->first();
            $accanto = $apertura ? $articoli()->whereKeyNot($apertura->id)->limit(4)->get() : collect();
            $visti = $accanto->pluck('id')->push($apertura?->id)->filter()->all();
            $blocchi = collect($m->rubriche)->map(fn ($r) => ['rubrica' => $r, 'articoli' => $this->con($m, $articoli()->where('rubrica_id', $r['id'])->whereNotIn('id', $visti)->limit(3)->get())])->filter(fn ($b) => $b['articoli']->isNotEmpty());

            return response()->view('minisiti.giornalino.home', $comune + ['home' => $m->contenuti()->where('tipo', 'home')->first(), 'apertura' => $apertura?->setRelation('minisito', $m), 'accanto' => $this->con($m, $accanto), 'blocchi' => $blocchi, 'numeri' => $this->con($m, $numeri()->limit(4)->get()), 'giochi' => $this->con($m, $m->giochi()->inLinea()->with('copertina')->latest('pubblicato_il')->latest('id')->limit(4)->get())]);
        }
        if ($parti === ['notizie']) {
            $cerca = mb_substr(trim((string) $request->string('cerca')), 0, 80);

            return $elenco($articoli()->when($cerca !== '', fn ($q) => $q->where(fn ($w) => collect(['titolo', 'sommario', 'testo', 'firma'])->each(fn ($k) => $w->orWhereLike($k, '%'.addcslashes($cerca, '%_\\').'%')))), ['titolo' => 'Tutti gli articoli', 'indirizzo' => 'notizie', 'cerca' => $cerca]);
        }
        if (count($parti) === 2 && $parti[0] === 'rubriche') {
            $r = $m->rubrica($parti[1]) ?? abort(404);

            return $elenco($articoli()->where('rubrica_id', $r['id']), ['titolo' => $r['nome'], 'indirizzo' => 'rubriche/'.$parti[1]]);
        }
        if ($parti === ['numeri']) {
            return response()->view('minisiti.giornalino.numeri', $comune + ['numeri' => tap($numeri()->paginate(12), fn ($p) => $this->con($m, $p->getCollection()))]);
        }
        if (count($parti) === 2 && in_array($parti[0], ['notizie', 'numeri'], true)) {
            $c = $contenuti($parti[0] === 'notizie' ? 'notizia' : 'numero')->where('slug', $parti[1])->first();
            abort_unless((bool) $c, 404);
            $c->setRelation('minisito', $m);
            $proposta = $comune['anteprima'] && $c->proposta && $request->boolean('proposta');
            $altri = $c->tipo === 'notizia' && $c->rubrica ? $this->con($m, $articoli()->where('rubrica_id', $c->rubrica_id)->whereKeyNot($c->id)->limit(3)->get()) : collect();

            return response()->view('minisiti.giornalino.articolo', $comune + ['c' => $proposta ? $c->conProposta() : $c, 'proposta' => $proposta, 'altri' => $altri]);
        }

        return null;
    }

    private function contenuto(Request $request, Minisito $m, ?MinisitoContenuto $c, array $comune): Response
    {
        abort_unless((bool) $c, 404);
        $c->setRelation('minisito', $m);
        $proposta = $comune['anteprima'] && $c->proposta && $request->boolean('proposta');

        return response()->view('minisiti.contenuto', $comune + ['c' => $proposta ? $c->conProposta() : $c, 'proposta' => $proposta]);
    }

    /** Chi cura il minisito prova qui anche i giochi in bozza. */
    private function gioco(Minisito $m, string $slug, array $comune): Response
    {
        $g = $m->giochi()->where('slug', $slug)->with('copertina')->first();
        abort_unless($g && ($g->inLinea() || $comune['anteprima']) && Gioco::manca($g->tipo, $g->dati) === null, 404);
        $g->setRelation('minisito', $m);

        return response()->view('minisiti.gioco', $comune + ['g' => $g, 'altri' => $this->con($m, $m->giochi()->inLinea()->whereKeyNot($g->id)->with('copertina')->latest('pubblicato_il')->limit(4)->get())]);
    }

    private function con(Minisito $m, $contenuti)
    {
        return $contenuti->each->setRelation('minisito', $m);
    }
}
