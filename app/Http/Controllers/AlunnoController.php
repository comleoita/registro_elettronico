<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\CreditoPrecedente;
use App\Models\DocumentoAlunno;
use App\Models\Genitore;
use App\Models\GruppoClasse;
use App\Models\LogAttivita;
use App\Models\PeriodoEstero;
use App\Models\Scrutinio;
use App\Services\Azioni\Anagrafica;
use App\Services\CreditiTriennio;
use App\Services\DocumentiProtocollo;
use App\Services\EsportaTabella;
use App\Services\ImportaAnagrafica;
use App\Services\Protocollo;
use App\Support\CodiceFiscale;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AlunnoController extends Controller
{
    public function __construct(private Anagrafica $anagrafica) {}

    public function index(Request $request)
    {
        return view('alunni.index', ['alunni' => $this->anagrafica->alunni($request)->paginate(25)->withQueryString(), 'classi' => Classe::correnti()->get()]);
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        $classe = Classe::find($request->integer('classe'));
        LogAttivita::scrivi('esportazione', null, ['elenco' => 'alunni', 'formato' => $formato, 'classe' => $classe?->nome]);
        $alunni = $this->anagrafica->alunni($request)->with('genitori')->get();
        $titolo = 'Elenco studenti'.($classe ? ' '.$classe->nome : '');
        if ($formato === 'pdf') {
            return $esporta->risposta('pdf', $titolo, ['N.', 'Cognome', 'Nome', 'Classe', 'Data di nascita', 'Luogo di nascita', 'Codice fiscale'],
                $alunni->values()->map(fn ($a, $i) => [$i + 1, $a->cognome, $a->nome, trim($a->classe?->nome.' '.$a->gruppo?->nome), $a->data_nascita?->format('d/m/Y'), $a->luogo_nascita, $a->codice_fiscale]));
        }
        // CSV ed Excel usano le stesse colonne dell'importazione, così il file si può modificare e ricaricare.
        $campi = ImportaAnagrafica::CAMPI['alunni'];

        return $esporta->risposta($formato, $titolo, array_column($campi, 0), $alunni->map(function ($a) use ($campi) {
            $riga = [];
            foreach (array_keys($campi) as $c) {
                if (preg_match('/^gen([12])_(\w+)$/', $c, $m)) {
                    $riga[] = $a->genitori[$m[1] - 1]?->{$m[2] === 'cf' ? 'codice_fiscale' : $m[2]} ?? '';
                } else {
                    $riga[] = match ($c) {
                        'data_nascita' => $a->data_nascita?->format('d/m/Y'),
                        'irc' => ['avvale' => 'Sì', 'non_avvale' => 'No'][$a->religione] ?? etichetta('religione', $a->religione),
                        'gruppo' => $a->gruppo?->nome ?? '',
                        'classe' => $a->classe ? $a->classe->anno.$a->classe->sezione : '',
                        default => $a->$c,
                    };
                }
            }

            return $riga;
        }));
    }

    public function create()
    {
        return view('alunni.form', ['alunno' => new Alunno(['religione' => 'avvale']), 'classi' => Classe::correnti()->get()]);
    }

    public function store(Request $request)
    {
        $dati = $this->valida($request);
        $classe = $request->validate(['classe_id' => ['nullable', GruppoClasse::regola()]])['classe_id'] ?? null;
        $alunno = Alunno::create($dati);
        if ($classe) {
            ImportaAnagrafica::iscrivi($alunno, ...GruppoClasse::daScelta($classe));
        }

        return $this->fatto('Studente inserito.', 'alunni.show', $alunno);
    }

    public function show(Request $request, Alunno $alunno)
    {
        $this->anagrafica->alunno($request, $alunno)->load(['iscrizioni.classe.annoScolastico', 'iscrizioni.gruppo', 'documenti.allegati', 'documenti.protocolli', 'formazioneLavoro', 'user']);

        $alunno->documenti->each->setRelation('alunno', $alunno);

        return view('alunni.show', ['alunno' => $alunno, 'documenti' => $alunno->documenti->filter->vede($request->user()), 'classi' => Classe::correnti()->get()]);
    }

    public function edit(Alunno $alunno)
    {
        return view('alunni.form', ['alunno' => $alunno, 'classi' => collect()]);
    }

    public function update(Request $request, Alunno $alunno)
    {
        $alunno->update($this->valida($request, $alunno));

        return $this->fatto('Dati aggiornati.', 'alunni.show', $alunno);
    }

    public function destroy(Alunno $alunno)
    {
        if ($alunno->iscrizioni()->exists() || $alunno->voti()->exists()) {
            return back()->withErrors('Lo studente ha una carriera scolastica registrata: chiudi l\'iscrizione invece di eliminarlo.');
        }
        $alunno->delete();

        return $this->fatto('Studente eliminato.', 'alunni.index');
    }

    private function valida(Request $request, ?Alunno $alunno = null): array
    {
        $request->merge(['codice_fiscale' => strtoupper((string) $request->codice_fiscale) ?: null]);

        $dati = $request->validate([
            'cognome' => 'required|string|max:80',
            'nome' => 'required|string|max:80',
            'codice_fiscale' => ['nullable', Rule::unique('alunni')->ignore($alunno), fn ($a, $v, $errore) => CodiceFiscale::valido($v) || $errore('Il codice fiscale non è valido.')],
            'matricola' => ['nullable', 'string', 'max:30', Rule::unique('alunni')->ignore($alunno)],
            'sesso' => 'nullable|in:M,F',
            'data_nascita' => 'nullable|date|before:today',
            'luogo_nascita' => 'nullable|string|max:80',
            'provincia_nascita' => 'nullable|alpha|size:2',
            'cittadinanza' => 'nullable|string|max:60',
            'indirizzo' => 'nullable|string|max:160',
            'cap' => 'nullable|digits:5',
            'comune' => 'nullable|string|max:80',
            'provincia' => 'nullable|alpha|size:2',
            'email' => 'nullable|email|max:255',
            'telefono' => 'nullable|string|max:30',
            'bes' => ['nullable', Rule::in(array_keys(config('registro.bes')))],
            'note_riservate' => 'nullable|string|max:5000',
            'religione' => ['sometimes', 'required', Rule::in(array_keys(config('registro.religione')))],
        ]) + ['uscita_autonoma' => $request->boolean('uscita_autonoma')];

        return isset($dati['religione']) || ! $request->has('irc') ? $dati : $dati + ['irc' => $request->boolean('irc')];
    }

    public function iscrivi(Request $request, Alunno $alunno)
    {
        $dati = $request->validate(['classe_id' => ['required', GruppoClasse::regola()], 'dal' => 'nullable|date']);
        [$classe, $gruppo] = GruppoClasse::daScelta($dati['classe_id']);
        ImportaAnagrafica::iscrivi($alunno, $classe, $gruppo, isset($dati['dal']) ? Carbon::parse($dati['dal']) : null);

        return $this->fatto('Iscrizione aggiornata.');
    }

    public function ritira(Request $request, Alunno $alunno)
    {
        $dati = $request->validate(['al' => 'required|date', 'motivo_uscita' => 'required|string|max:120']);
        $i = $alunno->iscrizioneCorrente;
        abort_unless($i && $i->al === null, 422);
        $i->update($dati);

        return $this->fatto('Iscrizione chiusa.');
    }

    /** Crediti degli anni passati che non risultano da uno scrutinio: li scrivono la segreteria, la dirigenza e il coordinatore. */
    public function crediti(Request $request, Alunno $alunno, CreditiTriennio $triennio)
    {
        $classe = $alunno->classe;
        $u = $request->user();
        $this->consenti($classe && ($u->gestione() || $u->coordina($classe)));
        abort_if(! $u->dirigente() && Scrutinio::where(['classe_id' => $classe->id, 'stato' => 'chiuso'])->whereRelation('periodo', 'finale', true)->exists(), 422, 'Lo scrutinio finale è chiuso: i crediti può cambiarli solo il dirigente scolastico.');
        $daScrutinio = array_keys(array_filter($triennio->precedenti($classe, collect([$alunno]))[$alunno->id] ?? [], fn ($c) => $c['scrutinio']));
        $anni = array_filter([3, 4], fn ($n) => $n < $classe->anno && ! in_array($n, $daScrutinio, true));
        $regole = collect($anni)->mapWithKeys(fn ($n) => ["credito.$n" => ['nullable', 'integer', 'between:'.implode(',', CreditiTriennio::LIMITI[$n])]])->all();
        $dati = $request->validate($regole + ['credito' => 'required|array'], ['between' => 'Il credito di quell\'anno va da :min a :max.']);
        foreach ($anni as $n) {
            $attuale = CreditoPrecedente::firstWhere(['alunno_id' => $alunno->id, 'anno_corso' => $n]);
            if (blank($dati['credito'][$n] ?? null)) {
                $attuale?->delete();
            } else {
                CreditoPrecedente::updateOrCreate(['alunno_id' => $alunno->id, 'anno_corso' => $n], ['credito' => $dati['credito'][$n]]);
            }
        }

        return $this->fatto('Crediti salvati.');
    }

    public function estero(Request $request, Alunno $alunno)
    {
        abort_unless($alunno->classe?->ordine === 'secondo_grado', 422, 'Lo studio all\'estero riguarda la secondaria di II grado.');
        $dati = $request->validate(['dal' => 'required|date', 'al' => 'required|date|after:dal', 'destinazione' => 'required|string|max:120', 'scuola' => 'nullable|string|max:160']);
        if ($alunno->periodiEstero()->where('dal', '<=', $dati['al'])->where('al', '>=', $dati['dal'])->exists()) {
            return back()->withInput()->withErrors(['dal' => 'C\'è già un periodo all\'estero in quelle date.']);
        }
        $alunno->periodiEstero()->create($dati);

        return $this->fatto('Periodo all\'estero salvato.');
    }

    public function eliminaEstero(Alunno $alunno, PeriodoEstero $periodo)
    {
        abort_unless($periodo->alunno_id === $alunno->id, 404);
        $periodo->delete();

        return $this->fatto('Periodo all\'estero eliminato.');
    }

    public function genitore(Request $request, Alunno $alunno)
    {
        $request->merge(['codice_fiscale' => strtoupper((string) $request->codice_fiscale) ?: null]);
        $dati = $request->validate([
            'cognome' => 'required|string|max:80',
            'nome' => 'required|string|max:80',
            'codice_fiscale' => ['nullable', fn ($a, $v, $errore) => CodiceFiscale::valido($v) || $errore('Il codice fiscale del genitore non è valido.')],
            'email' => 'nullable|email|max:255',
            'telefono' => 'nullable|string|max:30',
            'parentela' => ['required', Rule::in(array_keys(config('registro.parentele')))],
        ]);
        $parentela = $dati['parentela'];
        unset($dati['parentela']);
        // Lo stesso codice fiscale indica lo stesso genitore: serve per i fratelli.
        $genitore = $dati['codice_fiscale'] ? Genitore::firstOrCreate(['codice_fiscale' => $dati['codice_fiscale']], $dati) : Genitore::create($dati);
        $alunno->genitori()->syncWithoutDetaching([$genitore->id => ['parentela' => $parentela]]);

        return $this->fatto('Genitore collegato.');
    }

    public function scollega(Alunno $alunno, Genitore $genitore)
    {
        $alunno->genitori()->detach($genitore->id);

        return $this->fatto('Genitore scollegato: non può più vedere i dati dello studente.');
    }

    public function documento(Request $request, Alunno $alunno)
    {
        $this->consenti($request->user()->caricaNelFascicolo($alunno));
        $dati = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_documento')))], 'titolo' => 'required|string|max:160',
            'allegati' => 'required|array|max:5', 'allegati.*' => self::REGOLE_FILE,
        ]);
        $riservato = in_array($dati['tipo'], DocumentoAlunno::SEMPRE_RISERVATI, true) || $request->boolean('riservato');
        $doc = DB::transaction(function () use ($request, $alunno, $dati, $riservato) {
            $doc = $alunno->documenti()->create(['tipo' => $dati['tipo'], 'titolo' => $dati['titolo'], 'riservato' => $riservato, 'visibile_famiglia' => $request->boolean('visibile_famiglia'), 'autore_id' => $request->user()->id]);
            $this->allega($request, $doc);

            return $doc;
        });
        app(Protocollo::class)->evento(DocumentiProtocollo::tipoAlunno($doc), $doc);

        return $this->fatto($riservato && $request->user()->segreteria() ? 'Documento caricato e protetto: lo leggono solo dirigenza, consiglio di classe e responsabile BES.' : 'Documento caricato.');
    }

    public function eliminaDocumento(Request $request, Alunno $alunno, int $documento)
    {
        $doc = $alunno->documenti()->findOrFail($documento);
        $u = $request->user();
        $this->consenti($u->dirigenza() || $u->responsabileBes() || ($doc->autore_id === $u->id && $doc->vede($u)));
        $this->eliminaAllegati($doc);
        $doc->delete();

        return $this->fatto('Documento eliminato.');
    }
}
