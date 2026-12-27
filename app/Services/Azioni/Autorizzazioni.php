<?php

namespace App\Services\Azioni;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\Autorizzazione;
use App\Models\Classe;
use App\Models\User;
use App\Services\ApprovazioneUscite;
use App\Services\AssenzeDocenti;
use App\Services\ControlliUscita;
use App\Services\Notifiche;
use App\Services\Protocollo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Uscite ed eventi: elenco, risposta delle famiglie e approvazione. Vale per le pagine e per le API. */
class Autorizzazioni extends Azione
{
    public function __construct(private Notifiche $notifiche, private ControlliUscita $controlli, private AssenzeDocenti $assenze, private ApprovazioneUscite $approvazione) {}

    /** Avvisi di sovrapposizione da mostrare dopo il salvataggio; gli errori bloccano. */
    public function controlla(Autorizzazione $a): string
    {
        ['errori' => $errori, 'avvisi' => $avvisi] = $this->controlli->iniziativa($a);
        if ($errori) {
            throw ValidationException::withMessages(['accompagnatori' => $errori]);
        }

        return $avvisi ? ' Attenzione: '.implode(' ', $avvisi) : '';
    }

    public function index(Request $request): array
    {
        $u = $request->user();
        $elenco = Autorizzazione::where('anno_scolastico_id', anno_corrente()?->id)->visibiliA($u)
            ->when($request->query('q'), fn ($q, $t) => $q->where('titolo', 'like', "%$t%"))
            ->when($request->query('periodo') !== 'passate', fn ($q) => $q->where('al', '>=', today()->format('Y-m-d'))->orderBy('dal'), fn ($q) => $q->where('al', '<', today()->format('Y-m-d'))->orderByDesc('dal'))->orderBy('id');
        if ($u->famiglia()) {
            $ids = $u->alunniSeguiti()->pluck('id');

            return ['autorizzazioni' => $elenco->with(['alunni' => fn ($q) => $q->whereIn('alunni.id', $ids), 'risposte' => fn ($q) => $q->whereIn('alunno_id', $ids)])->paginate(20)->withQueryString()];
        }

        return ['autorizzazioni' => $elenco->with(['alunni', 'risposte', 'accompagnatori', 'autore'])->paginate(20)->withQueryString(), 'crea' => $this->crea($request)];
    }

    public function crea(Request $request): bool
    {
        return $request->user()->gestione() || $request->user()->insegnante();
    }

    public function show(Request $request, Autorizzazione $autorizzazione): array
    {
        $u = $request->user();
        $a = $autorizzazione->load(['alunni', 'accompagnatori', 'allegati', 'autore']);
        if ($u->famiglia()) {
            $this->consenti($a->riguarda($u));
            $miei = $a->studentiDi($u);
            $a->load(['risposte' => fn ($q) => $q->with('user')->whereIn('alunno_id', $miei->pluck('id'))]);

            return ['a' => $a, 'studenti' => $miei];
        }
        $this->consenti($a->vede($u));

        return ['a' => $a->load('risposte.user'), 'gestisce' => $a->gestisce($u), 'tutti' => $a->vedeTutti($u), 'esiti' => $a->esiti(), 'classi' => $gruppi = $this->gruppi($request, $a), 'scelta' => $gruppi->firstWhere('classe.id', $request->integer('classe')), 'livello' => $livello = $a->approva ?? $this->approvazione->livello($a), 'approva' => $a->inAttesa() && $this->approvazione->puoApprovare($u, $a), 'diretta' => $livello === 'nessuna' || $this->approvazione->puoApprovare($u, $a, $livello), 'modificabile' => $a->pubblicata_il && ! $a->annullata_il && $a->al >= today()];
    }

    /** Studenti visibili all'utente, raggruppati per classe. */
    public function gruppi(Request $request, Autorizzazione $a): Collection
    {
        $visibili = $a->vedeTutti($request->user()) ? null : $a->classiVisibili($request->user());
        $alunni = $a->alunni->filter(fn ($s) => $visibili === null || $visibili->contains($s->pivot->classe_id));
        $perClasse = $alunni->toBase()->groupBy(fn ($s) => $s->pivot->classe_id);
        $classi = Classe::whereIn('id', $perClasse->keys())->orderBy('ordine')->orderBy('anno')->orderBy('sezione')->get();

        return $classi->map(fn ($c) => ['classe' => $c, 'alunni' => $perClasse[$c->id]])->toBase();
    }

    public function decidi(Request $request, Autorizzazione $autorizzazione): Esito
    {
        $a = $autorizzazione;
        abort_unless($a->inAttesa(), 422, 'La richiesta non è più in attesa.');
        $this->consenti($this->approvazione->puoApprovare($request->user(), $a));
        $dati = $request->validate(['esito' => 'required|in:approva,respingi', 'motivo_rifiuto' => 'required_if:esito,respingi|nullable|string|max:500'], ['motivo_rifiuto.required_if' => 'Scrivi il motivo, così il docente può correggere.']);
        $avvisi = '';
        if ($dati['esito'] === 'approva') {
            $avvisi = $this->controlla($a);
            DB::transaction(fn () => $this->approvata($a, $request->user()));
        } else {
            $a->update(['inviata_il' => null, 'approva' => null, 'approvatore_id' => $request->user()->id, 'motivo_rifiuto' => $dati['motivo_rifiuto']]);
        }
        app(Protocollo::class)->evento('esito_gita', $a->fresh());
        $this->notifiche->invia([$a->autore], 'autorizzazione', $a->approvata_il ? 'Uscita approvata' : 'Uscita non approvata', $a->approvata_il ? "{$a->titolo}: ora puoi avviare la raccolta delle adesioni." : "{$a->titolo}: {$a->motivo_rifiuto}", route('moduli.autorizzazioni.show', $a));

        return $this->fatto($a->approvata_il ? 'Uscita approvata. L\'organizzatore può avviare la raccolta delle adesioni.'.$avvisi : 'Uscita non approvata: il docente è stato avvisato.', 'moduli.autorizzazioni.index');
    }

    /** Da qui gli accompagnatori sono assenti nelle altre classi. */
    public function approvata(Autorizzazione $a, User $da): void
    {
        $a->update(['inviata_il' => $a->inviata_il ?? now(), 'approvata_il' => now(), 'approvatore_id' => $da->id, 'motivo_rifiuto' => null]);
        $this->assenze->accompagnatori($a);
        DB::afterCommit(fn () => $this->avvisaAccompagnatori($a, $a->accompagnatori->pluck('id')));
    }

    /** Avvisa i nuovi accompagnatori e la dirigenza, che deve provvedere alle sostituzioni. */
    public function avvisaAccompagnatori(Autorizzazione $a, Collection $docenti): void
    {
        if ($docenti->isEmpty()) {
            return;
        }
        $url = route('moduli.autorizzazioni.show', $a);
        $scelti = $a->accompagnatori->whereIn('id', $docenti);
        $this->notifiche->invia($scelti->map->user->filter(), 'autorizzazione', 'Sei accompagnatore', "{$a->titolo}, {$a->periodo}.", $url);
        $this->notifiche->invia(User::whereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente])->where('attivo', true)->get(), 'autorizzazione', 'Accompagnatori da sostituire', "{$a->titolo}, {$a->periodo}: ".$scelti->pluck('nominativo')->join(', ').'.', $url);
    }

    public function rispondi(Request $request, Autorizzazione $autorizzazione): Esito
    {
        $u = $request->user();
        $dati = $request->validate(['alunno_id' => 'required|integer', 'esito' => 'required|boolean', 'nota' => 'nullable|string|max:500']);
        $alunno = $autorizzazione->pubblicata_il ? $autorizzazione->alunni->firstWhere('id', (int) $dati['alunno_id']) : null;
        $this->consenti($alunno && Autorizzazione::puoFirmare($u, $alunno));
        if (! $autorizzazione->aperta()) {
            $this->rifiuta('Il termine per rispondere è passato: rivolgiti alla scuola.');
        }
        $this->registra($autorizzazione, $alunno, $u->id, $u->genitore ? 'genitore' : 'studente', $dati);
        if ($autorizzazione->esiti()[$alunno->id] === 'contrasto') {
            $this->notifiche->invia([$autorizzazione->autore], 'autorizzazione', 'Genitori in disaccordo', "{$autorizzazione->titolo}: {$alunno->nominativo}", route('moduli.autorizzazioni.show', $autorizzazione));
        }

        return $this->fatto('Risposta registrata. Puoi cambiarla fino al '.$autorizzazione->scadenza->format('d/m/Y').'.');
    }

    public function registra(Autorizzazione $a, Alunno $alunno, int $userId, string $come, array $dati): void
    {
        $a->risposte()->create(['alunno_id' => $alunno->id, 'user_id' => $userId, 'come' => $come, 'esito' => (bool) $dati['esito'], 'nota' => $dati['nota'] ?? null]);
        $a->unsetRelation('risposte');
    }
}
