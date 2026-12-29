<?php

namespace App\Http\Controllers\Magazzino;

use App\Enums\Ruolo;
use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Impostazione;
use App\Models\Inventario\Registro;
use App\Models\Inventario\Rilievo;
use App\Models\Inventario\Segnalazione;
use App\Models\Inventario\Variazione;
use App\Models\Magazzino\Bene;
use App\Models\User;
use App\Services\EsportaTabella;
use App\Services\ImportaAnagrafica;
use App\Services\Inventario;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** Inventari della scuola: elenco, iscrizione dei beni, correzioni, riporto, situazione e impostazioni. */
class InventarioController extends Controller
{
    public function __construct(private Inventario $inventario) {}

    public function index()
    {
        $situazione = $this->inventario->situazione('1900-01-01', today()->format('Y-m-d'))->keyBy(fn ($s) => $s['registro']->id);

        return view('magazzino.inventario.index', [
            'registri' => Registro::orderBy('categoria')->orderBy('concedente')->orderBy('id')->get(), 'situazione' => $situazione,
            'scadenze' => $this->inventario->scadenze(), 'dsga' => User::where('ruolo', Ruolo::Dsga)->where('attivo', true)->exists(),
            'segnalazioni' => Segnalazione::whereNull('vista_il')->count(),
            'daIscrivere' => Bene::whereNull('registro_id')->whereNull('dismesso_il')->where('valore', '>', Bene::SOGLIA)->count(),
        ]);
    }

    // --- Registri

    private function beni(Request $request, Registro $registro)
    {
        $q = trim((string) $request->query('q'));
        $mostra = $request->query('mostra', 'uso');

        return Bene::with('aula')->where('registro_id', $registro->id)
            ->when(ctype_digit($q), fn ($x) => $x->where('numero_inventario', (int) $q), fn ($x) => $x->cerca($q))
            ->when($mostra === 'uso', fn ($x) => $x->whereNull('dismesso_il'))->when($mostra === 'scaricati', fn ($x) => $x->whereNotNull('dismesso_il'))
            ->when($request->query('stato'), fn ($x, $s) => $x->where('stato', $s))->when($request->query('provenienza'), fn ($x, $p) => $x->where('provenienza', $p))
            ->orderBy('numero_inventario');
    }

    public function registro(Request $request, Registro $registro)
    {
        // I beni riportati da un vecchio inventario possono non avere i dati che la categoria richiede.
        $servono = array_keys(array_filter(Registro::DETTAGLI[$registro->categoria], fn ($x) => $x[2]));
        $incompleti = $servono && ! $registro->chiuso_il ? Bene::where('registro_id', $registro->id)->whereNull('dismesso_il')->orderBy('numero_inventario')->get(['id', 'nome', 'numero_inventario', 'dettagli'])
            ->filter(fn ($b) => collect($servono)->contains(fn ($k) => trim((string) ($b->dettagli[$k] ?? '')) === ''))->values() : collect();

        return view('magazzino.inventario.registro', ['r' => $registro, 'incompleti' => $incompleti,
            'beni' => $this->beni($request, $registro)->paginate(50)->withQueryString(),
            'scritture' => $registro->variazioni()->orderByDesc('data')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    private static function nomeFile(Registro $r, string $che): string
    {
        return "$che, ".mb_strtolower($r->nome).($r->chiuso_il ? ', chiuso il '.$r->chiuso_il->format('d-m-Y') : '');
    }

    public function esporta(Request $request, Registro $registro, string $formato, EsportaTabella $esporta)
    {
        set_time_limit(600);

        return $esporta->risposta($formato, self::nomeFile($registro, 'Inventario'), ['Numero', 'Descrizione', 'Quantità', 'Matricola', 'Dove', 'Stato', 'Provenienza', 'Iscritto il', 'Valore'],
            $this->beni($request, $registro)->get()->map(fn ($b) => [$b->numero_inventario, $b->nome, $b->quantita, $b->seriale, $b->dove, $b->dismesso_il ? 'Scaricato' : Bene::STATI[$b->stato],
                trim((Inventario::PROVENIENZE[$b->provenienza][0] ?? '').($b->titolo_provenienza ? ": {$b->titolo_provenienza}" : '')), $b->inventariato_il?->format('d/m/Y'), number_format((float) $b->valore, 2, ',', '')]));
    }

    public function giornale(Registro $registro, string $formato, EsportaTabella $esporta)
    {
        set_time_limit(600);

        return $esporta->risposta($formato, self::nomeFile($registro, 'Giornale delle scritture'), ['Data', 'Numero', 'Scrittura', 'Descrizione', 'Causale', 'Variazione', 'Valore', 'Registrata da'],
            Variazione::where('registro_id', $registro->id)->orderBy('data')->orderBy('id')->get()->map(fn ($v) => [$v->data->format('d/m/Y'), $v->numero, Variazione::TIPI[$v->tipo], $v->descrizione, $v->causale, number_format((float) $v->variazione, 2, ',', ''), number_format((float) $v->valore, 2, ',', ''), $v->operatore]));
    }

    // --- Iscrizione

    public function nuovo(Request $request)
    {
        $rilievo = Rilievo::where('esito', 'non_iscritto')->whereNull('bene_id')->find($request->integer('rilievo'));
        $bene = null;
        if ($codice = trim((string) $request->query('codice'))) {
            $bene = preg_match('/^(?:B\W?)?0*(\d{1,9})$/i', $codice, $m) ? Bene::where('numero', $m[1])->first() : null;
        } elseif ($request->integer('bene')) {
            $bene = Bene::find($request->integer('bene'));
        }
        $avviso = match (true) {
            $codice !== '' && ! $bene => 'Nel magazzino non c\'è un bene con questo numero.',
            (bool) $bene?->registro_id => "{$bene->codice} è già iscritto in un inventario.",
            (bool) $bene?->dismesso_il => "{$bene->codice} non è più in uso.",
            default => null,
        };
        $bene = $avviso ? null : $bene;
        $categoria = array_key_exists((string) $request->query('categoria'), Registro::CATEGORIE) ? $request->query('categoria') : 'mobili';

        return view('magazzino.inventario.iscrivi', [
            'categoria' => $categoria, 'bene' => $bene, 'avviso' => $avviso, 'rilievo' => $rilievo,
            'daIscrivere' => Bene::whereNull('registro_id')->whereNull('dismesso_il')->where('valore', '>', Bene::SOGLIA)->orderBy('numero')->limit(300)->get(['id', 'numero', 'nome']),
            'categorie' => Bene::whereNotNull('categoria')->distinct()->orderBy('categoria')->pluck('categoria'), 'aule' => RichiesteController::aule($bene?->aula_id),
            'concedenti' => Registro::aperti()->where('categoria', $categoria)->whereNotNull('concedente')->pluck('concedente'),
        ]);
    }

    private static function regoleDettagli(string $categoria): array
    {
        $regole = [];
        foreach (Registro::DETTAGLI[$categoria] as $k => [, $tipo]) {
            $regole["dettagli.$k"] = ['nullable', ...match ($tipo) {
                'number' => ['numeric', 'between:0,999999999'], 'date' => ['date'], default => ['string', 'max:300']
            }];
        }

        return $regole;
    }

    private static function attributi(): array
    {
        $a = ['nome' => 'descrizione', 'seriale' => 'matricola', 'acquistato_il' => 'data di acquisto', 'titolo_provenienza' => 'titolo di provenienza', 'universalita' => 'insieme', 'data' => 'data di iscrizione'];
        foreach (Registro::DETTAGLI as $campi) {
            foreach ($campi as $k => [$etichetta]) {
                $a["dettagli.$k"] = $etichetta;
            }
        }

        return $a;
    }

    public function iscrivi(Request $request)
    {
        $categoria = $request->validate(['categoria' => ['required', Rule::in(array_keys(Registro::CATEGORIE))]])['categoria'];
        $gia = $request->filled('bene_id') ? Bene::findOrFail($request->integer('bene_id')) : null;
        $d = $request->validate([
            'nome' => 'required|string|max:150', 'categoria_bene' => 'nullable|string|max:60', 'seriale' => 'nullable|string|max:100', 'aula_id' => ['nullable', Rule::exists(Aula::class, 'id')], 'posto' => 'nullable|string|max:100',
            'stato' => ['required', Rule::in(array_keys(Bene::STATI))], 'valore' => [$categoria === 'valori' ? 'nullable' : 'required', 'numeric', 'between:0,999999999'], 'acquistato_il' => 'nullable|date|before_or_equal:today', 'fornitore' => 'nullable|string|max:150', 'note' => 'nullable|string|max:500',
            'provenienza' => ['required', Rule::in(array_keys(Inventario::PROVENIENZE))], 'titolo_provenienza' => 'nullable|string|max:200', 'universalita' => 'nullable|string|max:200',
            'concedente' => 'nullable|required_if:provenienza,concessione|string|max:150', 'titolo_concessione' => 'nullable|string|max:200', 'disposizioni' => 'nullable|string|max:1000',
            'data' => 'required|date', 'quanti' => 'nullable|integer|between:1,100', 'dettagli' => 'nullable|array',
        ] + self::regoleDettagli($categoria), ['concedente.required_if' => 'Scrivi quale ente ha concesso il bene.'], self::attributi());

        $campi = array_intersect_key($d, array_flip(['nome', 'seriale', 'aula_id', 'posto', 'stato', 'valore', 'acquistato_il', 'fornitore', 'note', 'provenienza', 'titolo_provenienza', 'universalita']));
        $campi['categoria'] = $d['categoria_bene'] ?? null;
        $campi['valore'] ??= 0;
        $campi['dettagli'] = array_filter(array_intersect_key($d['dettagli'] ?? [], Registro::DETTAGLI[$categoria]), fn ($v) => $v !== null) ?: null;
        $rilievo = Rilievo::with('ricognizione')->where('esito', 'non_iscritto')->whereNull('bene_id')->find($request->integer('rilievo_id'));
        $data = Carbon::parse($d['data'])->format('Y-m-d');

        // Se l'iscrizione è rifiutata non resta un inventario vuoto appena aperto.
        $beni = $this->inventario->scrive(function () use ($categoria, $d, $campi, $data, $gia, $rilievo) {
            $concedente = $campi['provenienza'] === 'concessione' ? ['concedente' => $d['concedente'], 'titolo_concessione' => $d['titolo_concessione'] ?? null, 'disposizioni' => $d['disposizioni'] ?? null] : [];
            $registro = $this->inventario->registro($categoria, $concedente, $data);
            $beni = $this->inventario->iscrivi($registro, $campi, $data, $rilievo ? 1 : (int) ($d['quanti'] ?? 1), $gia);
            if ($rilievo && ! $rilievo->ricognizione->chiusa_il) {
                Rilievo::where('ricognizione_id', $rilievo->ricognizione_id)->where('bene_id', $beni[0]->id)->delete();
                $rilievo->update(['bene_id' => $beni[0]->id, 'valore_prima' => $beni[0]->valore, 'valore_nuovo' => $beni[0]->valore]);
            }

            return $beni;
        });
        $primo = $beni[0];
        $messaggio = $beni->count() === 1 ? "Bene iscritto con il numero d'inventario {$primo->numero_inventario}." : "{$beni->count()} beni iscritti, dal numero {$primo->numero_inventario} al numero {$beni->last()->numero_inventario}.";
        if ($rilievo) {
            return $this->fatto($messaggio, 'magazzino.inventario.ricognizioni.show', $rilievo->ricognizione_id);
        }

        return $beni->count() === 1 ? $this->fatto($messaggio, 'magazzino.beni.show', $primo) : $this->fatto($messaggio, 'magazzino.etichette', ['beni' => $beni->pluck('id')->all()]);
    }

    public function correggi(Request $request, Bene $bene)
    {
        abort_unless($bene->registro_id, 404);
        $categoria = $bene->registro->categoria;
        $d = $request->validate([
            'nome' => 'required|string|max:150', 'seriale' => 'nullable|string|max:100', 'quantita' => 'required|integer|between:1,100000', 'valore' => [$categoria === 'valori' ? 'nullable' : 'required', 'numeric', 'between:0,999999999'],
            'acquistato_il' => 'nullable|date|before_or_equal:today', 'provenienza' => ['required', Rule::in(array_keys(Inventario::PROVENIENZE))], 'titolo_provenienza' => 'nullable|string|max:200', 'universalita' => 'nullable|string|max:200',
            'dettagli' => 'nullable|array', 'motivo' => 'required|string|max:200', 'data' => 'required|date',
        ] + self::regoleDettagli($categoria), ['motivo.required' => 'Scrivi il motivo della correzione.'], self::attributi());
        $campi = array_diff_key($d, array_flip(['motivo', 'data']));
        if (Registro::DETTAGLI[$categoria]) {
            $campi['dettagli'] = array_filter(array_intersect_key($d['dettagli'] ?? [], Registro::DETTAGLI[$categoria]), fn ($v) => $v !== null) ?: null;
        } else {
            unset($campi['dettagli']);
        }
        if ($categoria === 'valori') {
            unset($campi['valore']);
        }
        $this->inventario->correggi($bene, $campi, $d['motivo'], Carbon::parse($d['data'])->format('Y-m-d'));

        return $this->fatto('Correzione registrata.');
    }

    public function annulla(Request $request, Bene $bene)
    {
        $d = $request->validate(['motivo' => 'required|string|max:150', 'data' => 'required|date'], ['motivo.required' => 'Scrivi il motivo.']);
        $this->inventario->annullaIscrizione($bene, $d['motivo'], Carbon::parse($d['data'])->format('Y-m-d'));

        return $this->fatto('Iscrizione annullata: il numero non si riusa e il bene è di nuovo nel magazzino.');
    }

    // --- Riporto di un inventario già esistente

    public function riporto()
    {
        return view('magazzino.inventario.riporto');
    }

    public function modello(string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Modello riporto inventario', array_column(ImportaAnagrafica::CAMPI['inventario'], 0), []);
    }

    public function anteprima(Request $request, ImportaAnagrafica $lettore)
    {
        $d = $request->validate([
            'categoria' => ['required', Rule::in(array_keys(Registro::CATEGORIE))], 'data' => 'required|date|before_or_equal:today',
            'concedente' => 'nullable|string|max:150', 'titolo_concessione' => 'nullable|required_with:concedente|string|max:200',
            'file' => 'required|file|max:5120|extensions:csv,txt,xlsx,xls',
        ], ['titolo_concessione.required_with' => 'Indica con quale atto l\'ente ha concesso i beni.']);
        try {
            $letto = $lettore->leggi('inventario', $request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors('Il file non si legge: salvalo come Excel o CSV dal modello.');
        }
        if ($manca = array_diff(['numero', 'descrizione', 'valore'], $letto['campi'])) {
            return back()->withInput()->withErrors('Nella prima riga mancano le colonne: '.implode(', ', array_map(fn ($c) => ImportaAnagrafica::CAMPI['inventario'][$c][0], $manca)).'.');
        }
        if (! $letto['righe']) {
            return back()->withInput()->withErrors('Il file non contiene righe.');
        }
        if (count($letto['righe']) > ImportaAnagrafica::MAX_RIGHE) {
            return back()->withInput()->withErrors('Il file ha più di '.ImportaAnagrafica::MAX_RIGHE.' righe.');
        }
        $righe = self::controlla($letto['righe']);
        $chiave = Str::random(40);
        $dati = ['righe' => $righe, 'categoria' => $d['categoria'], 'data' => Carbon::parse($d['data'])->format('Y-m-d'), 'concedente' => $d['concedente'] ?? null, 'titolo_concessione' => $d['titolo_concessione'] ?? null];
        Cache::put("riporto-inventario:{$request->user()->id}:$chiave", $dati, 3600);

        return view('magazzino.inventario.anteprima', $dati + ['chiave' => $chiave, 'errate' => array_values(array_filter($righe, fn ($r) => $r['errori']))]);
    }

    /** @return list<array{riga: int, errori: list<string>, bene: array}> */
    private static function controlla(array $righe): array
    {
        $visti = [];

        return array_map(function ($r) use (&$visti) {
            $e = [];
            $numero = ctype_digit($r['numero']) ? (int) $r['numero'] : 0;
            if ($numero < 1 || $numero > 4000000000) {
                $e[] = 'Numero mancante o non valido';
            } elseif (isset($visti[$numero])) {
                $e[] = "Numero $numero ripetuto (già alla riga {$visti[$numero]})";
            }
            $visti[$numero] ??= $r['_riga'];
            foreach (['descrizione' => 150, 'categoria' => 60, 'matricola' => 100, 'titolo' => 200, 'note' => 500] as $campo => $massimo) {
                if (mb_strlen($r[$campo] ?? '') > $massimo) {
                    $e[] = ImportaAnagrafica::CAMPI['inventario'][$campo][0]." troppo lunga (al massimo $massimo caratteri)";
                }
            }
            if ($r['descrizione'] === '') {
                $e[] = 'Descrizione mancante';
            }
            // "1.234,50 €" oppure 1234.5
            $testo = str_replace(['€', ' '], '', $r['valore']);
            $testo = str_contains($testo, ',') ? str_replace(',', '.', str_replace('.', '', $testo)) : $testo;
            $valore = is_numeric($testo) && $testo >= 0 && $testo <= 999999999 ? round((float) $testo, 2) : null;
            if ($valore === null) {
                $e[] = 'Valore mancante o non valido';
            }
            $q = ($r['quantita'] ?? '') === '' ? '1' : $r['quantita'];
            if (! ctype_digit($q) || $q < 1 || $q > 100000) {
                $e[] = 'Quantità non valida';
            }
            $data = null;
            if (($r['data_acquisto'] ?? '') !== '') {
                $data = ImportaAnagrafica::data($r['data_acquisto']);
                if (! $data || $data > today()->format('Y-m-d')) {
                    $e[] = 'Data di acquisto non valida (usa gg/mm/aaaa)';
                }
            }

            return ['riga' => $r['_riga'], 'errori' => $e, 'bene' => [
                'numero_inventario' => $numero, 'nome' => $r['descrizione'], 'categoria' => ($r['categoria'] ?? '') ?: null, 'seriale' => ($r['matricola'] ?? '') ?: null, 'quantita' => (int) $q,
                'valore' => $valore, 'acquistato_il' => $data, 'titolo_provenienza' => ($r['titolo'] ?? '') ?: null, 'note' => ($r['note'] ?? '') ?: null,
            ]];
        }, $righe);
    }

    public function riporta(Request $request)
    {
        $chiave = "riporto-inventario:{$request->user()->id}:".$request->validate(['chiave' => 'required|string|size:40'])['chiave'];
        $d = Cache::get($chiave);
        if (! $d) {
            return redirect()->route('magazzino.inventario.riporto')->withErrors('L\'anteprima è scaduta: carica di nuovo il file.');
        }
        if (array_filter($d['righe'], fn ($r) => $r['errori'])) {
            return redirect()->route('magazzino.inventario.riporto')->withErrors('Il file contiene errori: correggili e caricalo di nuovo.');
        }
        set_time_limit(600);
        [$registro, $n] = $this->inventario->scrive(function () use ($d) {
            $registro = $this->inventario->registro($d['categoria'], ['concedente' => $d['concedente'], 'titolo_concessione' => $d['titolo_concessione']], $d['data']);

            return [$registro, $this->inventario->riporta($registro, array_column($d['righe'], 'bene'), $d['data'])];
        });
        Cache::forget($chiave);

        return $this->fatto($n === 1 ? 'Un bene riportato.' : "$n beni riportati con i loro numeri.", 'magazzino.inventario.registro', $registro);
    }

    // --- Situazione patrimoniale

    private function datiSituazione(Request $request): array
    {
        $primo = Variazione::min('data');
        $anni = range((int) today()->year, $primo ? (int) substr($primo, 0, 4) : (int) today()->year);
        $anno = in_array($request->integer('anno'), $anni, true) ? $request->integer('anno') : $anni[0];
        [$altrui, $scuola] = $this->inventario->situazione("$anno-01-01", "$anno-12-31")->partition(fn ($s) => (bool) $s['registro']->concedente);
        $totale = fn ($c) => collect(['inizio', 'aumenti', 'diminuzioni', 'fine', 'beni'])->mapWithKeys(fn ($k) => [$k => $c->sum($k)])->all();

        return ['anno' => $anno, 'anni' => array_combine($anni, $anni), 'scuola' => $scuola->values(), 'altrui' => $altrui->values(), 'totale' => $totale($scuola), 'totaleAltrui' => $totale($altrui)];
    }

    public function situazione(Request $request)
    {
        return view('magazzino.inventario.situazione', $this->datiSituazione($request));
    }

    public function esportaSituazione(Request $request, string $formato, EsportaTabella $esporta)
    {
        $d = $this->datiSituazione($request);
        $titolo = "Situazione patrimoniale {$d['anno']}";
        if ($formato === 'pdf') {
            return Pdf::loadView('pdf.inventario.situazione', $d + ['titolo' => $titolo])->setPaper('a4', 'landscape')->download("situazione-patrimoniale-{$d['anno']}.pdf");
        }
        $n = fn ($v) => number_format($v, 2, ',', '');
        $riga = fn (string $nome, array $s) => [$nome, $n($s['inizio']), $n($s['aumenti']), $n($s['diminuzioni']), $n($s['fine']), $s['beni']];
        $righe = [...$d['scuola']->map(fn ($s) => $riga(self::nomeRegistro($s['registro']), $s)), $riga('Totale dei beni della scuola', $d['totale'])];
        if ($d['altrui']->isNotEmpty()) {
            array_push($righe, ['', '', '', '', '', ''], ['Beni di altri enti, fuori dal totale', '', '', '', '', ''], ...$d['altrui']->map(fn ($s) => $riga(self::nomeRegistro($s['registro']), $s)), ...[$riga('Totale dei beni di altri enti', $d['totaleAltrui'])]);
        }

        return $esporta->risposta($formato, $titolo, ['Inventario', "Al 1° gennaio {$d['anno']}", 'Aumenti', 'Diminuzioni', "Al 31 dicembre {$d['anno']}", 'Beni'], $righe);
    }

    public static function nomeRegistro(Registro $r): string
    {
        return $r->nome.($r->chiuso_il ? ' (chiuso il '.$r->chiuso_il->format('d/m/Y').')' : '');
    }

    // --- Impostazioni

    private static function ammortamenti(): array
    {
        return (array) json_decode((string) impostazione('inventario_ammortamenti', '{}'), true);
    }

    public function impostazioni()
    {
        $quote = self::ammortamenti();
        $categorie = Bene::whereNotNull('categoria')->distinct()->pluck('categoria')->merge(array_keys($quote))->unique()->sort()->values();

        return view('magazzino.inventario.impostazioni', ['categorie' => $categorie, 'quote' => $quote]);
    }

    public function salvaImpostazioni(Request $request)
    {
        $d = $request->validate([
            'quote' => 'nullable|array|max:200', 'quote.*.categoria' => 'required|string|max:60', 'quote.*.percentuale' => 'nullable|numeric|between:0,100',
            'inventario_ultima_ricognizione' => 'nullable|date|before_or_equal:today', 'inventario_ultimo_rinnovo' => 'nullable|date|before_or_equal:today',
            'inventario_regolamento_delibera' => 'nullable|date|before_or_equal:today', 'inventario_regolamento_invio' => 'nullable|date|before_or_equal:today',
        ], ['quote.*.percentuale.between' => 'Le percentuali vanno da 0 a 100.']);
        $quote = collect($d['quote'] ?? [])->filter(fn ($q) => ($q['percentuale'] ?? null) !== null)->mapWithKeys(fn ($q) => [$q['categoria'] => (float) $q['percentuale']])->all();
        Impostazione::scrivi('inventario_ammortamenti', json_encode((object) $quote));
        foreach (['inventario_ultima_ricognizione', 'inventario_ultimo_rinnovo', 'inventario_regolamento_delibera', 'inventario_regolamento_invio'] as $k) {
            Impostazione::scrivi($k, isset($d[$k]) ? Carbon::parse($d[$k])->format('Y-m-d') : '');
        }

        return $this->fatto('Impostazioni salvate.');
    }
}
