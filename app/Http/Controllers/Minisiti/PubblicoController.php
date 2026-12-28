<?php

namespace App\Http\Controllers\Minisiti;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ImpostazioniController;
use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoContenuto;
use App\Services\ArchivioSito;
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
            return response()->view('minisiti.mancante', ['m' => $m], 404);
        }
    }

    private function pagina(Request $request, Minisito $m, string $percorso, bool $anteprima): Response
    {
        $parti = explode('/', trim($percorso, '/'));
        $contenuti = fn (string $tipo) => $m->contenuti()->where('tipo', $tipo)->with('copertina')->when(! $anteprima, fn ($q) => $q->inLinea());
        $comune = ['m' => $m, 'anteprima' => $anteprima];

        return match (true) {
            $parti === [''] => response()->view('minisiti.home', $comune + [
                'home' => $m->contenuti()->where('tipo', 'home')->first(),
                'notizie' => $this->con($m, $contenuti('notizia')->inLinea()->latest('pubblicato_il')->latest('id')->limit(3)->get()),
                'pagine' => $this->con($m, $contenuti('pagina')->inLinea()->orderBy('ordine')->orderBy('titolo')->get()),
            ]),
            $parti === ['notizie'] => response()->view('minisiti.notizie', $comune + ['notizie' => tap($contenuti('notizia')->inLinea()->latest('pubblicato_il')->latest('id')->paginate(12), fn ($p) => $this->con($m, $p->getCollection()))]),
            count($parti) === 2 && in_array($parti[0], ['pagine', 'notizie'], true) => $this->contenuto($request, $m, $contenuti($parti[0] === 'pagine' ? 'pagina' : 'notizia')->where('slug', $parti[1])->first(), $comune),
            in_array($parti, [['privacy'], ['note-legali']], true) => ($c = $this->minisiti->legale($parti[0] === 'privacy' ? 'privacy' : 'note')) ? response()->view('minisiti.legale', $comune + ['c' => $c]) : abort(404),
            $parti === ['sitemap.xml'] && $m->visibile() => response()->view('sito.mappa', ['indirizzi' => $this->con($m, $m->contenuti()->inLinea()->get())->map(fn ($c) => [$m->canonico($c->percorso), $c->updated_at])])->header('Content-Type', 'application/xml'),
            $parti === ['robots.txt'] && $m->sulDominio() => response("User-agent: *\nDisallow:\n\nSitemap: ".$m->canonico('sitemap.xml')."\n")->header('Content-Type', 'text/plain; charset=UTF-8'),
            default => abort(404),
        };
    }

    private function contenuto(Request $request, Minisito $m, ?MinisitoContenuto $c, array $comune): Response
    {
        abort_unless((bool) $c, 404);
        $c->setRelation('minisito', $m);
        $proposta = $comune['anteprima'] && $c->proposta && $request->boolean('proposta');

        return response()->view('minisiti.contenuto', $comune + ['c' => $proposta ? $c->conProposta() : $c, 'proposta' => $proposta]);
    }

    private function con(Minisito $m, $contenuti)
    {
        return $contenuti->each->setRelation('minisito', $m);
    }
}
