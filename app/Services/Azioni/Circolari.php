<?php

namespace App\Services\Azioni;

use App\Models\Alunno;
use App\Models\Avviso;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\LogAttivita;
use App\Models\Materia;
use App\Models\Plesso;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Registrazione;
use App\Services\CircolariDaFirmare;
use App\Services\DestinatariCircolare;
use App\Services\Notifiche;
use App\Services\Protocollo;
use App\Services\Sito;
use App\Support\TestoFormattato;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Circolari e comunicazioni: lettura, presa visione e pubblicazione. Vale per le pagine e per le API. */
class Circolari extends Azione
{
    public function __construct(private DestinatariCircolare $servizio, private Protocollo $protocollo, private CircolariDaFirmare $firme) {}

    public function index(Request $request): array
    {
        $u = $request->user();
        $vista = $request->query('vista', 'ricevute');
        $query = Circolare::with('autore')->where('anno_scolastico_id', anno_corrente()?->id)
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('titolo', 'like', "%$t%")->orWhere('numero', $t)))
            ->when($request->query('tipo'), fn ($q, $t) => $q->where('tipo', $t));
        if ($vista === 'gestite' && $u->personale()) {
            $query->when(! $u->gestione(), fn ($q) => $q->where('autore_id', $u->id))->withCount(['destinatari', 'destinatari as lette_count' => fn ($q) => $q->whereNotNull('letta_il')]);
        } else {
            $vista = 'ricevute';
            $query->whereNotNull('pubblicata_il')->whereHas('destinatari', fn ($q) => $q->where('users.id', $u->id))
                ->where(fn ($q) => $q->whereNull('visibile_fino')->orWhere('visibile_fino', '>=', today()->format('Y-m-d')))
                ->with(['destinatari' => fn ($q) => $q->where('users.id', $u->id)]);
        }

        return ['vista' => $vista, 'circolari' => $query->orderByRaw('pubblicata_il is null desc')->orderByDesc('pubblicata_il')->orderByDesc('id')->paginate(20)->withQueryString()];
    }

    private static function puoAlSito(Request $request): bool
    {
        return app(Sito::class)->attivo() && ($request->user()->gestione() || $request->user()->gestisceSito());
    }

    /** Classi e gruppi che l'utente può scegliere come destinatari. */
    public function opzioni(Request $request): array
    {
        $u = $request->user();
        $classi = Classe::correnti()->with('gruppi')->get();
        $gruppi = config('registro.gruppi_destinatari');
        if (! $u->gestione()) {
            $classi = $classi->filter(fn ($c) => $u->insegnaIn($c) || $u->coordina($c));
            $gruppi = array_intersect_key($gruppi, array_flip(['classe_docenti', 'classe_studenti', 'classe_genitori', 'classe_rappresentanti', 'classe_rappresentanti_genitori', 'classe_rappresentanti_studenti', 'gruppo_docenti', 'gruppo_studenti', 'gruppo_genitori', 'docente', 'alunno', 'alunno_genitori', 'dirigenza']));
        }
        if (self::puoAlSito($request)) {
            $gruppi += ['sito_web' => config('registro.gruppi_destinatari.sito_web')];
        } else {
            unset($gruppi['sito_web']);
        }
        $oggi = today()->format('Y-m-d');
        $articolate = $classi->flatMap(fn ($c) => $c->gruppi->map(fn ($g) => ['id' => $g->id, 'nome' => $c->nome.' '.$g->nome]))->pluck('nome', 'id');
        if ($articolate->isEmpty()) {
            $gruppi = array_filter($gruppi, fn ($g) => $g[1] !== 'gruppo');
        }
        // Plessi e ordini si vedono solo dove la scuola ne ha più di uno.
        $plessi = $u->gestione() ? Plesso::whereIn('nome', $classi->pluck('sede')->filter()->unique())->orderBy('nome')->pluck('nome', 'id') : collect();
        $ordini = $u->gestione() ? collect(array_keys(config('registro.ordini')))->mapWithKeys(fn ($o, $i) => [$i + 1 => $o])->intersect($classi->pluck('ordine')->unique())->map(fn ($o) => etichetta('ordini', $o)) : collect();
        $nascosti = [$plessi->count() > 1 ? null : 'plesso', $ordini->count() > 1 ? null : 'ordine'];
        $gruppi = array_filter($gruppi, fn ($g) => $g[1] === null || ! in_array($g[1], $nascosti, true));

        return [
            'gruppi' => $gruppi,
            'riferimenti' => ($plessi->count() > 1 ? ['plesso' => $plessi] : []) + ($ordini->count() > 1 ? ['ordine' => $ordini] : []) + ($articolate->isEmpty() ? [] : ['gruppo' => $articolate]) + [
                'classe' => $classi->mapWithKeys(fn ($c) => [$c->id => $c->nome_completo]),
                'materia' => Materia::orderBy('nome')->pluck('nome', 'id'),
                'docente' => Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo]),
                'alunno' => Alunno::whereHas('iscrizioni', fn ($q) => $q->whereIn('classe_id', $classi->pluck('id'))->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi)))
                    ->with('iscrizioneCorrente.classe')->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($a) => [$a->id => $a->nominativo.' ('.$a->classe?->nome.')']),
            ],
        ];
    }

    public function valida(Request $request): array
    {
        $opzioni = $this->opzioni($request);
        $dati = $request->validate([
            'tipo' => ['required', Rule::in($request->user()->gestione() ? ['circolare', 'comunicazione'] : ['comunicazione'])],
            'titolo' => 'required|string|max:200',
            'categoria' => 'nullable|string|max:60',
            'testo' => ['required', 'string', 'max:100000', fn ($a, $v, $no) => TestoFormattato::vuoto($v) ? $no('Scrivi il testo.') : null],
            'visibile_fino' => 'nullable|date|after_or_equal:today',
            'allegati' => 'nullable|array|max:10',
            'allegati.*' => self::REGOLE_FILE,
            'destinatari' => 'required|array|min:1',
            'destinatari.*' => 'string',
        ], ['destinatari.required' => 'Scegli almeno un destinatario.']);
        $regole = [];
        foreach (array_unique($dati['destinatari']) as $voce) {
            [$gruppo, $id] = explode(':', $voce.':');
            $tipo = $opzioni['gruppi'][$gruppo][1] ?? null;
            $valido = isset($opzioni['gruppi'][$gruppo]) && ($tipo === null ? $id === '' : isset($opzioni['riferimenti'][$tipo][(int) $id]));
            if (! $valido) {
                throw ValidationException::withMessages(['destinatari' => 'Uno dei destinatari non è consentito.']);
            }
            $regole[] = ['gruppo' => $gruppo, 'riferimento_id' => $tipo ? (int) $id : null];
        }
        $this->controllaSito(array_column($regole, 'gruppo'));
        unset($dati['destinatari'], $dati['allegati']);

        return [$dati + ['richiede_conferma' => $request->boolean('richiede_conferma'), 'richiede_adesione' => $request->boolean('richiede_adesione')], $regole];
    }

    /** Il sito è aperto a tutti: ciò che riguarda una persona sola non ci va. */
    private function controllaSito(array $gruppi): void
    {
        if (in_array('sito_web', $gruppi, true) && array_intersect(['alunno', 'alunno_genitori', 'docente'], $gruppi)) {
            throw ValidationException::withMessages(['destinatari' => 'Una circolare rivolta a una singola persona non può andare "Al sito web": la leggerebbe chiunque.']);
        }
    }

    /** Dopo la pubblicazione si può ancora mettere la circolare sul sito o toglierla. */
    public function sito(Request $request, Circolare $circolare): Esito
    {
        $this->consenti(self::puoAlSito($request) && $circolare->pubblicata_il !== null);
        $this->gestibileSito($request, $circolare);
        if ($circolare->alSito()) {
            $circolare->regole()->where('gruppo', 'sito_web')->delete();
            LogAttivita::scrivi('modifica', $circolare, ['sito' => false]);

            return $this->fatto('La circolare non è più sul sito.');
        }
        $this->controllaSito([...$circolare->regole->pluck('gruppo'), 'sito_web']);
        $circolare->regole()->create(['gruppo' => 'sito_web']);
        LogAttivita::scrivi('modifica', $circolare, ['sito' => true]);

        return $this->fatto('La circolare è sul sito della scuola, visibile a tutti.');
    }

    private function gestibileSito(Request $request, Circolare $c): void
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $c->autore_id === $u->id || ($u->gestisceSito() && $c->destinatari()->where('users.id', $u->id)->exists()));
    }

    public function salva(Request $request, Circolare $circolare): Esito
    {
        [$dati, $regole] = $this->valida($request);
        DB::transaction(function () use ($request, $circolare, $dati, $regole) {
            $circolare->fill($dati)->save();
            $circolare->regole()->delete();
            $circolare->regole()->createMany($regole);
            $this->allega($request, $circolare);
        });
        if ($request->input('azione') === 'pubblica') {
            return $this->pubblica($request, $circolare);
        }

        return $this->fatto('Bozza salvata.', 'circolari.show', $circolare);
    }

    public function store(Request $request): Esito
    {
        abort_unless(anno_corrente(), 422, 'Definire l\'anno scolastico corrente.');

        return $this->salva($request, new Circolare(['anno_scolastico_id' => anno_corrente()->id, 'autore_id' => $request->user()->id]));
    }

    public function gestibile(Request $request, Circolare $c): void
    {
        $this->consenti($request->user()->gestione() || ($request->user()->personale() && $c->autore_id === $request->user()->id));
    }

    public function update(Request $request, Circolare $circolare): Esito
    {
        $this->gestibile($request, $circolare);
        abort_if($circolare->pubblicata_il, 422, 'Una circolare pubblicata non si può modificare.');
        abort_if($circolare->inFirma(), 422, 'La circolare è in coda per la firma: per modificarla toglila dalla coda.');

        return $this->salva($request, $circolare);
    }

    /** Il numero progressivo si assegna alla pubblicazione, per anno scolastico e per tipo: le bozze non lasciano buchi. */
    public function pubblica(Request $request, Circolare $circolare): Esito
    {
        $this->gestibile($request, $circolare);
        abort_if($circolare->pubblicata_il, 422, 'Già pubblicata.');
        if ($circolare->inFirma()) {
            abort_unless($this->firme->firmata($circolare), 422, 'Si pubblica da sola dopo la firma digitale del dirigente.');
            $this->rendiPubblica($circolare);

            return $this->fatto("{$circolare->protocollo} pubblicata.", 'circolari.show', $circolare);
        }
        if (! $circolare->regole()->where('gruppo', 'sito_web')->exists() && $this->servizio->utenti($circolare->regole()->get())->isEmpty()) {
            return $this->fatto('', 'circolari.show', $circolare)->conAvvisi('Bozza salvata ma non pubblicata: nessun destinatario ha un\'utenza attiva.');
        }
        if ($this->firme->serve($circolare)) {
            try {
                $this->firme->chiedi($circolare);
            } catch (RuntimeException $e) {
                report($e);

                return $this->fatto('', 'circolari.show', $circolare)->conAvvisi('Bozza salvata ma non messa in coda per la firma. '.$e->getMessage());
            }

            return $this->fatto("{$circolare->protocollo} in coda per la firma del dirigente: si pubblica da sola appena è firmata.", 'circolari.show', $circolare);
        }
        Cache::lock('numerazione-circolari', 10)->block(5, fn () => DB::transaction(function () use ($circolare) {
            $circolare->update([
                'numero' => Circolare::prossimoNumero($circolare->anno_scolastico_id, $circolare->tipo),
                'pubblicata_il' => now(),
            ]);
            $this->servizio->aggiorna($circolare);
        }));

        $this->avvisa($circolare, $circolare->destinatari()->pluck('users.id'));
        app(Protocollo::class)->evento($circolare->tipo === 'circolare' ? 'circolare' : 'comunicazione', $circolare);

        return $this->fatto("{$circolare->protocollo} pubblicata.", 'circolari.show', $circolare);
    }

    /** Dopo la firma digitale: numero e protocollo ci sono già. */
    public function rendiPubblica(Circolare $circolare): void
    {
        $mia = DB::transaction(function () use ($circolare) {
            if (! Circolare::whereKey($circolare->id)->whereNull('pubblicata_il')->update(['pubblicata_il' => now()])) {
                return false;
            }
            $this->servizio->aggiorna($circolare->refresh());

            return true;
        });
        if ($mia) {
            $this->avvisa($circolare, $circolare->destinatari()->pluck('users.id'));
        }
    }

    /** Toglie la circolare dalla firma: torna una bozza e il protocollo già dato resta, annullato. */
    public function ritira(Request $request, Circolare $circolare): Esito
    {
        $this->gestibile($request, $circolare);
        abort_unless($circolare->inFirma() && ! $this->firme->firmata($circolare), 422, 'La circolare non è in coda per la firma.');
        $r = $circolare->ultimoProtocollo('circolare');
        $this->protocollo->annulla($r, 'Circolare ritirata prima della firma', "Ritiro disposto da {$request->user()->nominativo} il ".now()->format('d/m/Y').'.', $request->user());

        return $this->fatto('Circolare tolta dalla coda: è di nuovo una bozza.', 'circolari.show', $circolare);
    }

    public function aggiorna(Request $request, Circolare $circolare): Esito
    {
        $this->gestibile($request, $circolare);
        abort_unless($circolare->pubblicata_il, 422);

        $prima = $circolare->destinatari()->pluck('users.id');
        $nuovi = $this->servizio->aggiorna($circolare);
        $this->avvisa($circolare, $circolare->destinatari()->pluck('users.id')->diff($prima));

        return $this->fatto($nuovi.' nuovi destinatari aggiunti.');
    }

    public function avvisa(Circolare $c, iterable $utenti): void
    {
        app(Notifiche::class)->invia($utenti, $c->tipo, "{$c->protocollo}: {$c->titolo}", $c->richiede_adesione ? 'È richiesta una risposta.' : ($c->richiede_conferma ? 'È richiesta la presa visione.' : ''), route('circolari.show', $c));
    }

    public function show(Request $request, Circolare $circolare): array
    {
        $u = $request->user();
        $mia = $circolare->destinatari()->where('users.id', $u->id)->first()?->pivot;
        $gestibile = $u->gestione() || $circolare->autore_id === $u->id;
        $this->consenti($gestibile || ($mia && $circolare->pubblicata_il));
        if ($mia && ! $mia->letta_il) {
            $circolare->destinatari()->updateExistingPivot($u->id, ['letta_il' => now()]);
            Avviso::segnaLetti($u, route('circolari.show', $circolare));
        }

        return [
            'puoAlSito' => self::puoAlSito($request) && $circolare->pubblicata_il,
            'daFirmare' => $this->firme->serve($circolare), 'firmata' => $circolare->inFirma() && $this->firme->firmata($circolare),
            'circolare' => $circolare->load(['autore', 'allegati', 'regole']), 'mia' => $mia, 'gestibile' => $gestibile,
            'destinatari' => $gestibile ? $circolare->destinatari()->orderBy('cognome')->orderBy('nome')->paginate(50) : null,
            'lette' => $gestibile ? $circolare->destinatari()->whereNotNull('letta_il')->count() : 0,
        ];
    }

    public function rispondi(Request $request, Circolare $circolare): Esito
    {
        $mia = $circolare->destinatari()->where('users.id', $request->user()->id)->first()?->pivot;
        $this->consenti($mia !== null && $circolare->pubblicata_il !== null);
        $dati = ['confermata_il' => now()];
        if ($circolare->richiede_adesione) {
            $dati['adesione'] = $request->validate(['adesione' => 'required|boolean'])['adesione'];
        }
        $circolare->destinatari()->updateExistingPivot($request->user()->id, $dati);

        return $this->fatto('Risposta registrata.');
    }

    /**
     * Una bozza si cancella e basta. Una circolare pubblicata sparisce per tutti, anche dal sito, e libera il suo numero;
     * nel protocollo la registrazione resta, annullata e con il motivo: quel numero non si riassegna (art. 54, D.P.R. 445/2000).
     */
    public function destroy(Request $request, Circolare $circolare): Esito
    {
        $this->gestibile($request, $circolare);
        abort_if($circolare->inFirma(), 422, 'La circolare è in coda per la firma: prima toglila dalla coda.');
        if (! $circolare->pubblicata_il) {
            $this->eliminaAllegati($circolare);
            // Se è già stata alla firma, nel protocollo resta una registrazione annullata che la nomina.
            Registrazione::where(['origine_type' => $circolare->getMorphClass(), 'origine_id' => $circolare->id])->exists() ? $circolare->delete() : $circolare->forceDelete();

            return $this->fatto('Bozza eliminata.', 'circolari.index', ['vista' => 'gestite']);
        }
        $motivo = $request->validate(['motivo' => 'required|string|max:250'])['motivo'];
        $nome = $circolare->protocollo;
        $destinatari = $circolare->destinatari()->pluck('users.id');
        $annullate = Cache::lock('numerazione-circolari', 10)->block(5, fn () => DB::transaction(function () use ($circolare, $motivo, $nome, $request) {
            $u = $request->user();
            // Se era ancora in attesa del numero di protocollo, non deve più riceverlo.
            Attesa::where(['origine_type' => $circolare->getMorphClass(), 'origine_id' => $circolare->id])->whereNull('registrazione_id')->update(['stato' => 'annullata', 'dati' => null]);
            $registrazioni = $circolare->protocolli()->get();
            foreach ($registrazioni as $r) {
                $this->protocollo->annulla($r, mb_substr("$nome eliminata: $motivo", 0, 300), "Eliminazione disposta da {$u->nominativo} il ".now()->format('d/m/Y').'.', $u);
            }
            $circolare->update(['numero_eliminato' => $circolare->numero, 'numero' => null, 'eliminata_motivo' => $motivo]);
            $circolare->delete();

            return $registrazioni;
        }));
        Avviso::where('url', 'like', '%/circolari/'.$circolare->id)->delete();
        if ($request->boolean('avvisa')) {
            app(Notifiche::class)->invia($destinatari, $circolare->tipo, "$nome eliminata", "\"{$circolare->titolo}\" non è più valida.", route('circolari.index'));
        }

        return $this->fatto("$nome eliminata: il numero {$circolare->numero_eliminato} è di nuovo disponibile.".($annullate->isEmpty() ? '' : ' Nel protocollo resta annullata, con il motivo.'), 'circolari.index', ['vista' => 'gestite']);
    }
}
