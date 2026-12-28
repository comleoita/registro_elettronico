<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Models\Sito\Argomento;
use App\Services\Sito;
use App\Services\SitoAperto;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/** Mappa, feed, calendario e dati aperti: stesse informazioni delle pagine pubbliche, in formati per altri programmi. */
class ApertoController extends Controller
{
    public function __construct(private SitoAperto $aperto) {}

    private function risposta(string $testo, string $tipo): Response
    {
        return response($testo)->header('Content-Type', $tipo.'; charset=UTF-8')->header('Access-Control-Allow-Origin', '*')->header('Cache-Control', 'public, max-age=300');
    }

    /** Vale anche con il sito spento: in quel caso non c'è una mappa da indicare. */
    public function robots(Sito $sito)
    {
        $righe = ['User-agent: *', 'Disallow: /login', 'Disallow: /ricerca', 'Disallow: /gestione-sito', 'Disallow: /gestione-minisiti'];

        return $this->risposta(implode("\n", $righe)."\n".($sito->attivo() ? "\nSitemap: ".route('sito.mappa')."\n" : ''), 'text/plain');
    }

    public function mappa()
    {
        return $this->risposta(view('sito.mappa', ['indirizzi' => $this->aperto->mappa()])->render(), 'application/xml');
    }

    public function feed(?string $quale = null)
    {
        return $this->rss($this->aperto->novita($quale), $quale ? SitoAperto::FEED[$quale] : 'Notizie, circolari ed eventi');
    }

    public function argomento(string $slug)
    {
        $a = Argomento::where('slug', $slug)->firstOrFail();

        return $this->rss($this->aperto->novita(argomento: $a), $a->nome);
    }

    private function rss($voci, string $nome)
    {
        return $this->risposta(view('sito.feed', ['voci' => $voci, 'nome' => $nome])->render(), 'application/rss+xml');
    }

    public function calendario()
    {
        return $this->risposta($this->aperto->calendario(), 'text/calendar');
    }

    public function dati()
    {
        return view('sito.dati');
    }

    public function json(Request $request, string $cosa)
    {
        if ($cosa === 'scuola') {
            return $this->invia($this->aperto->scuola());
        }
        $d = validator($request->query(), ['tipo' => 'nullable|in:'.implode(',', SitoAperto::tipiInBlocco()), 'modificati_dal' => 'nullable|date_format:Y-m-d', 'pagina' => 'nullable|integer|between:1,100000'], ['tipo.in' => 'Tipo sconosciuto.', 'modificati_dal.date_format' => 'Scrivi la data come 2027-01-31.']);
        if ($d->fails()) {
            return $this->invia(['errore' => $d->errors()->first()], 422);
        }
        $d = $d->validated();
        $dopo = isset($d['modificati_dal']) ? Carbon::createFromFormat('Y-m-d', $d['modificati_dal'])->startOfDay() : null;
        [$q, $forma] = match ($cosa) {
            'contenuti' => [$this->aperto->contenutiInBlocco($d['tipo'] ?? null, $dopo), $this->aperto->contenuto(...)],
            'circolari' => [$this->aperto->circolari()->when($dopo, fn ($x) => $x->where('pubblicata_il', '>=', $dopo)), $this->aperto->circolare(...)],
            'trasparenza' => [$this->aperto->atti()->when($dopo, fn ($x) => $x->where('updated_at', '>=', $dopo)), $this->aperto->atto(...)],
        };
        $p = $q->paginate(50, pageName: 'pagina', page: (int) ($d['pagina'] ?? 1))->withQueryString();

        return $this->invia(['totale' => $p->total(), 'pagina' => $p->currentPage(), 'pagine' => $p->lastPage(), 'successiva' => $p->nextPageUrl(), 'elementi' => $p->getCollection()->map($forma)->values()]);
    }

    private function invia(array $dati, int $stato = 200): Response
    {
        return $this->risposta((string) json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE), 'application/json')->setStatusCode($stato);
    }
}
