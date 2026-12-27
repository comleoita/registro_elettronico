<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\LogAttivita;
use App\Models\Protocollo\Attesa;
use App\Models\Protocollo\Corrispondente;
use App\Models\Protocollo\Invio;
use App\Models\Protocollo\Messaggio;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Voce;
use App\Services\CaselleInArrivo;
use App\Services\Posta;
use App\Services\PostaProtocollata;
use App\Support\TestoFormattato;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/** Posta della scuola: si legge e si risponde, e ogni messaggio spedito ha il suo numero di protocollo. */
class PostaController extends Controller
{
    private const MEZZI = ['email', 'pec'];

    public function __construct(private PostaProtocollata $posta) {}

    public function index(Request $request, string $cartella = 'arrivo')
    {
        $q = trim((string) ($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));
        $u = $request->user();
        $arrivo = Attesa::aperte()->where('tipo', 'posta')->whereNull('origine_type');
        $righe = $cartella === 'arrivo' ? $arrivo->clone()->when($q !== '', fn ($w) => $w->where('oggetto', 'like', "%$q%"))->latest('id')
            : Registrazione::with(['soggetti.user.docente', 'soggetti.user.genitore', 'soggetti.alunno'])->whereIn('mezzo', self::MEZZI)->where('verso', $cartella === 'inviata' ? 'uscita' : 'entrata')->when($q !== '', fn ($w) => $w->cerca($q, $u))->latest('id');
        $righe = $righe->paginate(25)->withQueryString();

        return view('protocollo.posta.index', [
            'cartella' => $cartella, 'righe' => $righe, 'nuovi' => $arrivo->count(), 'spedisce' => $this->posta->caselle() !== [], 'legge' => (bool) array_filter(array_keys(Posta::CASELLE), app(CaselleInArrivo::class)->attiva(...)),
            'invii' => $cartella === 'inviata' ? Messaggio::with('invii')->whereIn('registrazione_id', $righe->pluck('id'))->get()->keyBy('registrazione_id') : collect(),
        ]);
    }

    /** Legge subito le caselle, senza aspettare l'orario previsto. */
    public function aggiorna(CaselleInArrivo $caselle)
    {
        $n = $caselle->leggi();
        $errori = array_filter(array_map(fn ($c) => $caselle->attiva($c) ? impostazione("casella_{$c}_errore") : null, array_keys(Posta::CASELLE)));
        $risposta = $this->fatto($n === 0 ? 'Nessun nuovo messaggio.' : ($n === 1 ? '1 nuovo messaggio.' : "$n nuovi messaggi."), 'protocollo.posta');

        return $errori ? $risposta->with('ok', null)->withErrors(array_values($errori)) : $risposta;
    }

    public function show(Request $request, Registrazione $registrazione)
    {
        $u = $request->user();
        $this->consenti($registrazione->vede($u) && $registrazione->apre($u));
        $messaggi = $this->posta->conversazione($registrazione)->filter(fn ($r) => $r->vede($u) && $r->apre($u))->values();
        foreach ($messaggi->filter->eRiservata() as $r) {
            LogAttivita::scrivi('lettura', $r, ['numero' => $r->numero_completo]);
        }
        $spediti = Messaggio::with('invii')->whereIn('registrazione_id', $messaggi->pluck('id'))->get()->keyBy('registrazione_id');
        $ultimo = $messaggi->whereNull('annullata_il')->last();

        return view('protocollo.posta.show', [
            'aperta' => $registrazione, 'ultimo' => $ultimo, 'spediti' => $spediti, 'caselle' => $this->posta->caselle(), 'voci' => Voce::scelte(),
            'messaggi' => $messaggi->map(fn ($r) => ['r' => $r, 'spedito' => $spediti->get($r->id), 'testo' => $spediti->has($r->id) ? null : ($this->posta->originale($r)['testo'] ?? null)]),
            'a' => $ultimo ? $ultimo->soggetti->where('ruolo', $ultimo->verso === 'entrata' ? 'mittente' : 'destinatario')->pluck('recapito')->filter(fn ($x) => filter_var($x, FILTER_VALIDATE_EMAIL))->implode(', ') : '',
        ]);
    }

    public function scrivi()
    {
        return view('protocollo.posta.scrivi', [
            'caselle' => $this->posta->caselle(), 'voci' => Voce::scelte(),
            'rubrica' => Corrispondente::where('attivo', true)->orderBy('nome')->limit(1000)->get(['nome', 'email', 'pec'])->flatMap(fn ($c) => array_filter([$c->email => $c->nome, $c->pec => $c->nome.' (PEC)'], fn ($k) => $k !== '', ARRAY_FILTER_USE_KEY)),
        ]);
    }

    public function invia(Request $request)
    {
        $request->merge(['indirizzi' => array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $request->input('a'))))))]);
        $d = $request->validate([
            'indirizzi' => 'required|array|max:100', 'indirizzi.*' => 'email:rfc|max:190', 'casella' => ['required', Rule::in(array_keys($this->posta->caselle()))], 'oggetto' => 'required|string|min:3|max:250', 'testo' => 'required|string|max:200000',
            'allegati' => 'nullable|array|max:10', 'allegati.*' => RegistrazioneController::FILE, 'voce_id' => ['nullable', Rule::exists('protocollo_voci', 'id')->where(fn ($q) => $q->where('livello', '>', 1))],
            'riservata' => 'nullable|boolean', 'risposta' => 'nullable|integer|exists:protocollo_registrazioni,id',
        ], ['indirizzi.required' => 'Scrivi almeno un indirizzo.', 'indirizzi.*.email' => 'Un indirizzo non è scritto bene: :input', 'casella.*' => 'Prima configura l\'invio in Impostazioni, Posta elettronica.'], ['indirizzi.*' => 'indirizzo', 'allegati.*' => 'allegato']);
        // I server di posta rifiutano messaggi più grandi, e la codifica li aumenta di un terzo.
        if (array_sum(array_map(fn ($f) => $f->getSize(), $request->file('allegati', []))) > 20 * 1048576) {
            throw ValidationException::withMessages(['allegati' => 'Gli allegati insieme superano 20 MB.']);
        }
        // Le immagini del registro sono riservate: chi riceve l'email non potrebbe aprirle.
        $testo = trim(preg_replace('#<img\b[^>]*>#i', '', (string) TestoFormattato::pulisci($d['testo'])));
        if (TestoFormattato::vuoto($testo)) {
            throw ValidationException::withMessages(['testo' => 'Scrivi il testo del messaggio.']);
        }
        $prima = isset($d['risposta']) ? Registrazione::with(['soggetti', 'documenti'])->findOrFail($d['risposta']) : null;
        if ($prima) {
            $this->consenti($prima->vede($request->user()) && $prima->apre($request->user()));
            abort_if($prima->annullata_il, 422, 'A un protocollo annullato non si risponde.');
        }
        set_time_limit(180);
        try {
            $r = $this->posta->scrivi($d['casella'], $d['indirizzi'], $d['oggetto'], $testo, $request->file('allegati', []), $prima, ['voce' => $d['voce_id'] ?? $prima?->voce_id, 'riservata' => $request->boolean('riservata') || (bool) $prima?->eRiservata()]);
        } catch (InvalidArgumentException|RuntimeException $e) {
            throw ValidationException::withMessages(['oggetto' => $e->getMessage()]);
        }
        $falliti = Invio::whereRelation('messaggio', 'registrazione_id', $r->id)->where('stato', 'errore')->count();
        $risposta = $this->fatto($falliti ? '' : "Inviata con protocollo n. {$r->numero_completo}.", 'protocollo.posta.show', $r);

        return $falliti ? $risposta->with('ok', null)->withErrors("Il protocollo n. {$r->numero_completo} è registrato, ma l'email non è partita. Controlla l'errore e premi Riprova: il numero resta lo stesso.") : $risposta;
    }

    public function riprova(Request $request, Invio $invio)
    {
        $r = $invio->messaggio->registrazione;
        $this->consenti($r->vede($request->user()) && $r->apre($request->user()));
        abort_unless($invio->ripetibile() && ! $r->annullata_il, 422, 'Questo invio non si può ripetere.');
        if ($invio->stato === 'coda') {
            $invio->update(['stato' => 'errore']);
        }

        return $this->posta->spedisci($invio) ? $this->fatto("Email inviata a {$invio->indirizzo}.") : back()->withErrors('L\'email non è partita: '.$invio->refresh()->errore);
    }
}
