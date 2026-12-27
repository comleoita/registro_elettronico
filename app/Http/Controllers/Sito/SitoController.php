<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LibroController;
use App\Models\Allegato;
use App\Models\Circolare;
use App\Models\ElencoLibri;
use App\Models\Protocollo\Pubblicazione;
use App\Models\Sito\Area;
use App\Models\Sito\Argomento;
use App\Models\Sito\AvvisoSito;
use App\Models\Sito\Contenuto;
use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Models\Sito\Voce;
use App\Services\ArchivioSito;
use App\Services\CopieProtocollate;
use App\Services\Segnatura;
use App\Services\Sito;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pagine pubbliche del sito della scuola. Ogni elenco parte da Contenuto::visibili(), che applica pubblicazione e destinatari. */
class SitoController extends Controller
{
    public function __construct(private Sito $sito) {}

    public function home(Request $request)
    {
        $anteprima = $request->boolean('anteprima') && $request->user()?->gestisceSito();

        return view('sito.home', [
            'avvisi' => AvvisoSito::attivi()->get(), 'anteprima' => $anteprima,
            'aree' => Area::whereNull('contenuto_id')->when(! $anteprima, fn ($q) => $q->where('visibile', true))->with(['elementi.contenuto.copertina', 'elementi.file'])->orderBy('ordine')->orderBy('id')->get(),
        ]);
    }

    private function visibili(Request $request, ?string $tipo = null)
    {
        return Contenuto::visibili($request->user())->with('copertina')->when($tipo, fn ($q) => $q->where('tipo', $tipo));
    }

    public function sezione(Request $request, string $sezione)
    {
        $v = $this->visibili($request);
        $dati = ['sezione' => $sezione, 'voce' => $this->sito->menu($request->user())->firstWhere('chiave', $sezione) ?? Voce::firstWhere('chiave', $sezione)];
        $dati += match ($sezione) {
            'scuola' => ['strutture' => (clone $v)->where('tipo', 'struttura')->orderBy('ordine')->limit(6)->get(), 'luoghi' => (clone $v)->where('tipo', 'luogo')->orderBy('ordine')->orderBy('titolo')->limit(6)->get(), 'documenti' => (clone $v)->where('tipo', 'documento')->recenti()->limit(4)->get(), 'numeri' => $this->sito->mostra('numeri') ? $this->sito->numeri() : []],
            'servizi' => ['servizi' => (clone $v)->where('tipo', 'servizio')->orderBy('ordine')->get(), 'percorsi' => (clone $v)->where('tipo', 'percorso')->orderBy('ordine')->orderBy('titolo')->get()],
            'novita' => ['notizie' => (clone $v)->where('tipo', 'notizia')->recenti()->limit(6)->get(), 'circolari' => $this->sito->circolari()->limit(4)->get(), 'eventi' => $this->prossimi($request)],
            default => ['percorsi' => (clone $v)->where('tipo', 'percorso')->orderBy('ordine')->orderBy('titolo')->get(), 'progetti' => (clone $v)->where('tipo', 'progetto')->recenti()->limit(6)->get(), 'attivita' => $this->sito->attivita()->limit(6)->get(), 'schede' => (clone $v)->where('tipo', 'scheda')->recenti()->limit(3)->get()],
        };

        return view('sito.sezione', $dati);
    }

    public function elenco(Request $request, string $tipo)
    {
        $q = trim((string) $request->query('q'));
        $cat = $request->query('categoria');
        $elenco = $this->visibili($request, $tipo)->when($q !== '', fn ($x) => $x->cerca($q))->when($cat, fn ($x) => $x->where('categoria', $cat));
        in_array($tipo, ['notizia', 'documento', 'progetto', 'scheda'], true) ? $elenco->recenti() : $elenco->orderBy('ordine')->orderBy('titolo');
        $usate = $this->visibili($request, $tipo)->whereNotNull('categoria')->distinct()->reorder()->pluck('categoria')->all();

        return view('sito.elenco', [
            'tipo' => $tipo, 'elenco' => $elenco->paginate($tipo === 'documento' ? 20 : 12)->withQueryString(), 'categorie' => array_values(array_intersect(config("sito.tipi.$tipo.categorie"), $usate)), 'q' => $q, 'categoria' => $cat,
            'attivita' => $tipo === 'progetto' && ! $cat ? $this->sito->attivita()->when($q !== '', fn ($x) => $x->where('titolo', 'like', "%$q%"))->limit(30)->get() : collect(),
        ]);
    }

    public function scheda(Request $request, string $slug, string $tipo)
    {
        $c = Contenuto::where('tipo', $tipo)->where('slug', $slug)->with(['copertina', 'argomenti', 'allegati', 'galleria', 'genitore'])->firstOrFail();
        $u = $request->user();
        if (! $c->vede($u)) {
            // Un contenuto riservato si dichiara tale, senza titolo; tutto il resto per chi guarda non esiste.
            abort_unless($c->inLinea(), 404);

            return response()->view('sito.riservato', status: 403);
        }
        if (! $u?->gestisceSito()) {
            Contenuto::whereKey($c->id)->toBase()->increment('visite');
        }

        return view('sito.scheda', [
            'c' => $c, 'anteprima' => ! $c->inLinea(),
            'figli' => $c->figli()->visibili($u)->with('copertina')->get(),
            'aree' => $c->tipo === 'pagina' ? $c->aree()->where('visibile', true)->with(['elementi.contenuto.copertina', 'elementi.file'])->get() : collect(),
        ]);
    }

    public function numeri(Request $request)
    {
        abort_unless($this->sito->mostra('numeri'), 404);

        return view('sito.numeri', ['numeri' => $this->sito->numeri()]);
    }

    public function libri(Request $request)
    {
        abort_unless($this->sito->mostra('libri'), 404);
        $elenchi = $this->sito->elenchiLibri();

        return view('sito.libri', ['elenchi' => $elenchi, 'e' => $elenchi->firstWhere('id', $request->integer('classe')) ?? $elenchi->first()]);
    }

    public function pdfLibri(ElencoLibri $elenco)
    {
        abort_unless($this->sito->mostra('libri') && $elenco->pubblico(), 404);

        return LibroController::documento($elenco);
    }

    public function servizi(Request $request, string $per)
    {
        $nomi = ['personale' => 'Personale scolastico', 'famiglie' => 'Famiglie e studenti'];

        return view('sito.servizi', ['titolo' => $nomi[$per], 'servizi' => $this->visibili($request, 'servizio')->whereIn('categoria', [$nomi[$per], 'Tutti'])->orderBy('ordine')->orderBy('titolo')->get()]);
    }

    private function prossimi(Request $request, int $quanti = 4)
    {
        return $this->visibili($request, 'evento')->where(fn ($q) => $q->where('fine', '>=', today())->orWhere(fn ($w) => $w->whereNull('fine')->where('inizio', '>=', today())))->orderBy('inizio')->limit($quanti)->get();
    }

    public function eventi(Request $request)
    {
        $mese = rescue(fn () => Carbon::createFromFormat('Y-m-d', $request->query('mese').'-01')->startOfDay(), today()->startOfMonth(), false);
        $fine = $mese->copy()->endOfMonth();
        $eventi = $this->visibili($request, 'evento')->where('inizio', '<=', $fine)->where(fn ($q) => $q->where('fine', '>=', $mese)->orWhere(fn ($w) => $w->whereNull('fine')->where('inizio', '>=', $mese)))->orderBy('inizio')->get();
        $giorni = [];
        foreach ($eventi as $e) {
            foreach ($e->giorni($mese, $fine) as $g) {
                $giorni[$g->format('Y-m-d')][] = $e;
            }
        }

        return view('sito.eventi', ['mese' => $mese, 'giorni' => $giorni, 'prossimi' => $this->prossimi($request, 6)]);
    }

    public function circolari(Request $request)
    {
        $q = trim((string) $request->query('q'));

        return view('sito.circolari', ['q' => $q, 'circolari' => $this->sito->circolari()->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('titolo', 'like', "%$q%")->orWhere('numero', $q)))->paginate(15)->withQueryString()]);
    }

    private function pubblica(int $id): Circolare
    {
        return $this->sito->circolari()->with('allegati')->findOrFail($id);
    }

    public function circolare(int $circolare)
    {
        return view('sito.circolare', ['circolare' => $this->pubblica($circolare)]);
    }

    public function allegatoCircolare(int $circolare, Allegato $allegato)
    {
        $c = $this->pubblica($circolare);
        abort_unless($c->allegati->contains($allegato), 404);

        return Storage::download($allegato->percorso, $allegato->nome);
    }

    public function pdfCircolare(int $circolare)
    {
        $c = $this->pubblica($circolare);

        // Tra i destinatari possono esserci classi: sul PDF pubblico resta solo l'indicazione generale.
        $pdf = Pdf::loadView('pdf.circolare', ['circolare' => $c->load('autore'), 'pubblico' => $c->pubblico, 'senzaNumero' => true])->output();
        $r = app(CopieProtocollate::class)->registrazione($c->tipo === 'circolare' ? 'circolare' : 'comunicazione', $c);

        // Stesso timbro dell'atto, ma senza contrassegno: l'originale riporta i destinatari.
        return CopieProtocollate::risposta(($r ? app(Segnatura::class)->applica($pdf, $r) : null) ?? $pdf, Str::slug($c->protocollo).'.pdf');
    }

    public function attivita(int $attivita)
    {
        return view('sito.attivita', ['a' => $this->sito->attivita()->findOrFail($attivita)]);
    }

    /** Atti in pubblicazione; quelli scaduti li cerca solo il personale (diritto all'oblio). */
    private function atti(Request $request, string $dove)
    {
        return Pubblicazione::where('dove', $dove)->when($this->storico($request), fn ($x) => $x->scadute(), fn ($x) => $x->inCorso())->when($dove === 'trasparenza', fn ($x) => $x->whereNull('annullata_il'));
    }

    private function storico(Request $request): bool
    {
        return $request->boolean('storico') && $request->user()?->personale();
    }

    private function pagina(Request $request, string $dove, array $voci, array $altro)
    {
        $q = trim((string) $request->query('q'));
        $atti = $this->atti($request, $dove)->with('registrazione.documenti')->when($voci, fn ($x) => $x->whereIn('voce', $voci))
            // "12/2026" è un numero dell'albo; "20416" può essere anche un protocollo.
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => preg_match('#^(\d+)/(\d{4})$#', $q, $m) ? $w->where(['numero' => $m[1], 'anno' => $m[2]])->orWhereHas('registrazione', fn ($r) => $r->where(['numero' => $m[1], 'anno' => $m[2]]))
                : $w->where('titolo', 'like', "%$q%")->when(ctype_digit($q), fn ($z) => $z->orWhere('numero', $q)->orWhereHas('registrazione', fn ($r) => $r->where('numero', $q)))));
        $dove === 'albo' ? $atti->orderByDesc('anno')->orderByDesc('numero') : $atti->orderByDesc('dal')->orderByDesc('id');

        return $altro + ['atti' => $atti->paginate(20)->withQueryString(), 'q' => $q, 'storico' => $this->storico($request), 'conteggi' => $this->atti($request, $dove)->toBase()->selectRaw('voce, count(*) as n')->groupBy('voce')->pluck('n', 'voce')];
    }

    public function albo(Request $request)
    {
        if ($url = $this->sito->indirizzoEsterno('albo')) {
            return redirect()->away($url);
        }
        $voce = in_array($request->query('tipologia'), config('sito.albo'), true) ? $request->query('tipologia') : null;

        return view('sito.albo', $this->pagina($request, 'albo', array_filter([$voce]), ['voce' => $voce]));
    }

    public function trasparenza(Request $request, ?string $voce = null)
    {
        if ($url = $this->sito->indirizzoEsterno('trasparenza')) {
            return redirect()->away($url);
        }
        $nome = $sezione = null;
        foreach ($voce ? config('sito.trasparenza') : [] as $s => [$voci]) {
            foreach ([$s, ...$voci] as $v) {
                if (Str::slug($v) === $voce) {
                    [$nome, $sezione] = [$v, $s];
                    break 2;
                }
            }
        }
        abort_if($voce && ! $nome, 404);

        return view('sito.trasparenza', $this->pagina($request, 'trasparenza', $nome === null ? [] : ($nome === $sezione ? [$sezione, ...config('sito.trasparenza')[$sezione][0]] : [$nome]), ['voce' => $nome, 'sezione' => $sezione]));
    }

    public function argomenti(Request $request)
    {
        $visibili = Contenuto::visibili($request->user())->select('sito_contenuti.id');

        return view('sito.argomenti', ['argomenti' => Argomento::whereHas('contenuti', fn ($q) => $q->whereIn('sito_contenuti.id', $visibili))->withCount(['contenuti' => fn ($q) => $q->whereIn('sito_contenuti.id', $visibili)])->orderBy('nome')->get()]);
    }

    public function argomento(Request $request, string $slug)
    {
        $a = Argomento::where('slug', $slug)->firstOrFail();

        return view('sito.argomento', ['argomento' => $a, 'contenuti' => $this->visibili($request)->whereHas('argomenti', fn ($q) => $q->whereKey($a->id))->recenti()->paginate(12)]);
    }

    public function ricerca(Request $request)
    {
        $q = mb_substr(trim((string) $request->query('q')), 0, 100);
        $tipo = isset(config('sito.tipi')[$request->query('tipo')]) ? $request->query('tipo') : null;
        $cerca = mb_strlen($q) >= 2;

        return view('sito.ricerca', [
            'q' => $q, 'tipo' => $tipo, 'cerca' => $cerca,
            'risultati' => $cerca ? $this->visibili($request, $tipo)->cerca($q)->recenti()->paginate(15)->withQueryString() : null,
            'circolari' => $cerca && ! $tipo ? $this->sito->circolari()->where(fn ($w) => $w->where('titolo', 'like', "%$q%")->orWhere('testo', 'like', "%$q%"))->limit(5)->get() : collect(),
        ]);
    }

    /** I file dei minisiti si vedono anche se il sito della scuola è spento. */
    private function apribile(Request $request, File $file): void
    {
        abort_unless(($file->minisito_id || $this->sito->raggiungibile($request->user())) && $file->vede($request->user()), 404);
    }

    public function file(Request $request, File $file)
    {
        $this->apribile($request, $file);

        return app(ArchivioSito::class)->risposta($file, $request->boolean('scarica'));
    }

    public function miniatura(Request $request, File $file)
    {
        $this->apribile($request, $file);

        return app(ArchivioSito::class)->risposta($file, mini: true);
    }

    public function minisiti()
    {
        return view('sito.minisiti', ['minisiti' => Minisito::visibili()->with('copertina')->orderBy('nome')->get()]);
    }

    public function mappa()
    {
        $url = collect(config('sito.sezioni'))->map(fn ($s) => [url($s[1]), null])->values()->prepend([url('/'), null])
            ->concat(Contenuto::visibili(null)->get()->map(fn ($c) => [$c->url, $c->updated_at]))
            ->concat(Minisito::visibili()->where('dominio_principale', false)->get()->map(fn ($m) => [$m->url(), $m->updated_at]))
            ->concat($this->sito->circolari()->get()->map(fn ($c) => [route('sito.circolare', $c), $c->pubblicata_il]));

        return response()->view('sito.mappa', ['indirizzi' => $url])->header('Content-Type', 'application/xml');
    }

    public function feed()
    {
        $voci = Contenuto::visibili(null)->whereIn('tipo', ['notizia', 'evento'])->recenti()->limit(30)->get()->map(fn ($c) => ['titolo' => $c->titolo, 'url' => $c->url, 'testo' => $c->abstract, 'data' => $c->data])
            ->concat($this->sito->circolari()->limit(30)->get()->map(fn ($c) => ['titolo' => $c->protocollo.': '.$c->titolo, 'url' => route('sito.circolare', $c), 'testo' => $c->pubblico, 'data' => $c->pubblicata_il]))->sortByDesc('data')->take(30);

        return response()->view('sito.feed', ['voci' => $voci])->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }
}
